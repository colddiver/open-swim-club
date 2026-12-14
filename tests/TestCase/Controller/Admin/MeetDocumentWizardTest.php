<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\MeetDocumentExtraction;
use App\Service\MeetEntries\MeetDocumentProposals;
use App\Service\MeetEntries\MeetPackage;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Service\MeetEntries\MeetDocumentSample;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;

/**
 * The meet wizard reading the meet document (Docs/ai-assistance.md, section 6): step 1 filled from
 * it, and each later step offering what it says, matched to the club's records in code.
 */
class MeetDocumentWizardTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9b962700-0000-4000-8000-000000000001';
    private const STROKES = [96271 => 'FR', 96272 => 'BK', 96273 => 'BR', 96274 => 'FL', 96275 => 'IM', 96276 => 'MR'];
    private const COURSE_25 = 96271;
    private const PLACE = 96271;
    private const MEET = 96271;
    // swim event id => [definition id, stroke, distance, relay, gender]
    private const EVENTS = [
        96271 => [96271, 96271, 200, 0, 2], // 200 free, female
        96272 => [96271, 96271, 200, 0, 1], // 200 free, male
        96273 => [96272, 96273, 50, 0, 2],  // 50 breast, female
        96274 => [96273, 96274, 25, 0, 1],  // 25 fly, male
        96275 => [96274, 96271, 200, 1, 3], // 200 free relay, mixed
    ];

    /**
     * @var list<string>
     */
    private array $folders = [];
    /**
     * @var list<int>
     */
    private array $addedGenders = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'full_base_url', 'setting_value' => 'http://localhost']);
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        foreach (['ai_connection_1_type' => 'fixture', 'ai_connection_1_model' => 'fixture-model', 'ai_category_extraction' => '{"connection":1}'] as $k => $v) {
            $c->insert('site_settings', ['setting_key' => $k, 'setting_value' => $v]);
        }
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'md-admin', 'email' => 'md-admin@example.invalid',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Md', 'last_name' => 'Admin', 'date_of_birth' => '1990-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00', 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        // swim_events refers to swim_genders, which other tests fill as they need (see HostedEntriesImportTest).
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ([1, 2, 3] as $gender) {
            if (!$c->selectQuery('id', 'swim_genders')->where(['id' => $gender])->execute()->fetch()) {
                $c->insert('swim_genders', ['id' => $gender, 'applies_to_individuals' => 1, 'applies_to_events' => 1]);
                $this->addedGenders[] = $gender;
            }
        }
        foreach (self::STROKES as $id => $code) {
            $c->insert('swim_strokes', ['id' => $id, 'code' => $code]);
        }
        $c->insert('swim_courses', ['id' => self::COURSE_25, 'distance' => 25]);
        $definitions = [];
        foreach (self::EVENTS as $eventId => [$definition, $stroke, $distance, $relay, $gender]) {
            if (!isset($definitions[$definition])) {
                $c->insert('swim_event_definitions', [
                    'id' => $definition, 'swim_event_type_id' => 1, 'swim_stroke_id' => $stroke,
                    'distance' => $distance, 'is_custom_distance' => 0, 'is_relay' => $relay,
                ]);
                $definitions[$definition] = true;
            }
            $c->insert('swim_events', ['id' => $eventId, 'swim_event_definition_id' => $definition, 'swim_gender_id' => $gender]);
        }
        $c->insert('places', ['id' => self::PLACE]);
        $c->insert('content_translations', ['locale' => 'en', 'model' => 'Places', 'foreign_key' => self::PLACE, 'field' => 'name', 'content' => 'Lakeside Aquatic Centre']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        foreach ($this->folders as $dir) {
            $path = WWW_ROOT . 'files' . DS . 'meets' . DS . 'meet_package_file' . DS . $dir;
            array_map('unlink', glob($path . DS . '*') ?: []);
            if (is_dir($path)) {
                rmdir($path);
            }
        }
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        parent::tearDown();
    }

    public function testTheDocumentFillsStepOne(): void
    {
        $data = $this->read(MeetDocumentSample::pdf());

        $this->assertSame('ok', $data['ai']);
        $f = $data['fields'];
        $this->assertSame('Riverbend Winter Invitational', $f['_translations[en][name]']);
        $this->assertSame('Riverbend Winter Invitational', $f['_translations[fr][name]']);
        $this->assertSame('2027-02-13T08:00', $f['start_datetime'], 'from the first warm-up');
        $this->assertSame('2027-02-14T18:00', $f['end_datetime']);
        $this->assertSame('2027-01-30T23:59', $f['registration_deadline']);
        $this->assertSame((string)self::COURSE_25, $f['swim_course_id']);
        $this->assertSame('age_on_start_date', $f['age_rule']);
        $this->assertSame((string)self::PLACE, $f['place_id'], 'the venue, matched to the club’s place');
        $this->assertSame('meets@example.invalid', $f['manager_email']);
        $this->assertSame('5.00', $f['base_swimmer_fee'], 'the per-swimmer fee is step 1’s');
        $this->assertSame('entries are due by January 30, 2027', $data['quotes']['registration_deadline']);
        $this->assertSame([2, 3, 4, 7], $data['steps']);
        $this->assertStringContainsString('Proof of time', implode(' ', $data['notes']));
        $this->assertFalse($data['scanned']);
    }

    public function testEachLaterStepOffersWhatTheDocumentSaysAndAddsItWhenAsked(): void
    {
        $dir = $this->readAndStartWizard();

        // Step 2: sessions
        $this->get('/admin/meet/meets/wizard/2');
        $this->assertResponseOk();
        $this->assertResponseContains('From the meet document');
        $this->assertResponseContains('Session 1');
        $this->assertResponseContains('data-document-action="ai_apply"');
        // The page starts with one blank session, and posts it with the button.
        $starter = ['_translations' => [], 'date' => '2027-02-13', 'start_time' => '', 'place_id' => '', 'swim_course_id' => '1'];
        $this->post('/admin/meet/meets/wizard/2', ['sessions' => [$starter], '_wizard_action' => 'ai_apply']);
        $this->wizard();
        $this->assertRedirect('/admin/meet/meets/wizard/2');
        $sessions = $this->wizard()['step2']['sessions'];
        $this->assertCount(2, $sessions);
        $this->assertSame(['2027-02-13', '09:00', '08:00', '09:00', (string)self::PLACE, (string)self::COURSE_25], [
            $sessions[0]['date'], $sessions[0]['start_time'], $sessions[0]['warm_up_start_time'],
            $sessions[0]['warm_up_end_time'], $sessions[0]['place_id'], $sessions[0]['swim_course_id'],
        ]);
        $this->assertSame('Session 1', $sessions[0]['_translations']['fr']['name'] ?? null, 'named in each of the meet\'s languages');
        $this->assertArrayNotHasKey('_quote', $sessions[0]);
        $this->get('/admin/meet/meets/wizard/2');
        $this->assertResponseNotContains('From the meet document', 'offered once');

        // Step 3: events, matched by stroke, distance and gender
        $this->post('/admin/meet/meets/wizard/2', ['sessions' => $sessions]);
        $this->wizard();
        $this->get('/admin/meet/meets/wizard/3');
        $this->assertResponseContains('Event 1: Female 11-12 200 Freestyle');
        $this->assertResponseContains('Event 5', 'the 400 IM the club has no event for is named');
        $this->post('/admin/meet/meets/wizard/3', ['_wizard_action' => 'ai_apply']);
        $this->wizard();
        $assignments = $this->wizard()['step3']['assignments'];
        $this->assertEqualsCanonicalizing(['0_96271', '0_96272', '0_96273', '0_96275', '1_96274'], array_keys($assignments));
        $this->assertSame('4', $assignments['0_96275']['event_number'], 'the mixed relay');
        $this->assertSame('', $assignments['0_96271']['is_open'], 'an age group is not open');

        // Step 4: limits, naming the meet's events
        // Step 3 numbers each session's events itself (1, 2, 3…, relays from 101) when it loads.
        $renumbered = $assignments;
        foreach (['0_96271' => 1, '0_96272' => 2, '0_96273' => 3, '0_96275' => 101, '1_96274' => 1] as $key => $number) {
            $renumbered[$key]['event_number'] = (string)$number;
        }
        $this->post('/admin/meet/meets/wizard/3', ['assignments' => $renumbered]);
        $this->wizard();
        $this->get('/admin/meet/meets/wizard/4');
        $this->assertResponseContains('per day. — Session 1');
        $this->assertResponseContains('per day. — Session 2', 'each session the per-day limit became is named');
        $this->post('/admin/meet/meets/wizard/4', ['_wizard_action' => 'ai_apply']);
        $rules = $this->wizard()['step4']['rules'];
        $this->assertCount(3, $rules, 'a per-day limit is a per-session one when each day has one session');
        $this->assertSame([['max_events', 'session', 0, 3, 'individual'], ['max_events', 'session', 1, 3, 'individual']], array_map(
            fn(array $r): array => [$r['rule_type'], $r['scope'], $r['session_idx'], $r['max_allowed'], $r['event_category']],
            array_slice($rules, 0, 2),
        ));
        $this->assertSame('exclusive', $rules[2]['rule_type']);
        $this->assertSame('XOR', $rules[2]['logic']);
        $this->assertSame([96272, 96274], array_column($rules[2]['items'], 'item_id'), 'events 2 and 6, by what they are');

        // Step 7: fees
        $this->post('/admin/meet/meets/wizard/7', ['_wizard_action' => 'ai_apply']);
        $this->wizard();
        $fees = $this->wizard()['step7']['fees'];
        $this->assertSame([['per_event', '8.00'], ['per_relay', '12.00'], ['late', '20.00']], array_map(
            fn(array $f): array => [$f['fee_type'], $f['amount']],
            $fees,
        ));
        $this->assertSame($dir, $this->wizard()['step1']['_pkg_dir']);
    }

    public function testWhatTheStepHoldsIsKeptAndDismissPutsTheProposalsAway(): void
    {
        $this->readAndStartWizard();
        $typed = [['_translations' => ['en' => ['name' => 'Prelims']], 'date' => '2027-02-13', 'start_time' => '09:00']];

        $this->post('/admin/meet/meets/wizard/2', ['sessions' => $typed, '_wizard_action' => 'ai_apply']);

        $this->wizard();
        $sessions = $this->wizard()['step2']['sessions'];
        $this->assertCount(2, $sessions, 'the typed session kept, the one already there not added twice');
        $this->assertSame('Prelims', $sessions[0]['_translations']['en']['name']);
        $this->assertSame('2027-02-14', $sessions[1]['date']);

        $this->post('/admin/meet/meets/wizard/7', ['_wizard_action' => 'ai_dismiss']);

        $this->wizard();
        $this->assertSame([], (array)($this->wizard()['step7']['fees'] ?? []));
        $this->get('/admin/meet/meets/wizard/7');
        $this->assertResponseNotContains('From the meet document');
    }

    public function testAReadingStaysWithItsDocument(): void
    {
        $this->readAndStartWizard();

        $this->post('/admin/meet/meets/wizard/1', $this->step1('0b6f5d5e-0000-4000-8000-000000000000'));

        $this->wizard();
        $this->get('/admin/meet/meets/wizard/2');

        $this->assertResponseNotContains('From the meet document', 'another document in step 1');
    }

    public function testAScanIsTranscribedFirst(): void
    {
        FixtureProvider::queue(MeetDocumentExtraction::TRANSCRIBE, MeetDocumentSample::text());

        $data = $this->read(MeetDocumentSample::scannedPdf());

        $this->assertSame('ok', $data['ai']);
        $this->assertTrue($data['scanned']);
        $this->assertSame(MeetDocumentExtraction::TRANSCRIBE, FixtureProvider::$received[0]->task);
        $this->assertCount(1, FixtureProvider::$received[0]->images);
        $this->assertStringContainsString('Riverbend Winter Invitational', FixtureProvider::$received[1]->prompt);
    }

    public function testAScanTheModelCannotReadIsSaidSo(): void
    {
        FixtureProvider::queue(MeetDocumentExtraction::TRANSCRIBE, '');

        $data = $this->read(MeetDocumentSample::scannedPdf(), false);

        $this->assertSame('unavailable', $data['ai']);
        $this->assertStringContainsString('reads images', $data['error']);
    }

    public function testAModelThatFailsLeavesTheWizardAsItWas(): void
    {
        FixtureProvider::queue(MeetDocumentExtraction::TASK, 'not json at all');

        $data = $this->read(MeetDocumentSample::pdf(), false);

        $this->assertSame('unavailable', $data['ai']);
        $this->assertArrayNotHasKey('ai', (array)($_SESSION['MeetWizard'] ?? []));
    }

    public function testWithoutAModelNothingIsRead(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE setting_key = 'ai_category_extraction'");

        $data = $this->read(MeetDocumentSample::pdf(), false);

        $this->assertSame(['ai' => 'off'], $data);
        $this->assertSame([], FixtureProvider::$received);
    }

    public function testOnlyADocumentThisSessionUploadedIsRead(): void
    {
        [$dir, $file] = (array)MeetPackage::storeDocument('meet.pdf', 'pdf', MeetDocumentSample::pdf());
        $this->folders[] = $dir;
        $this->signIn();
        $this->enableCsrfToken();

        $this->post('/admin/meet/meets/wizard-read-document', ['dir' => $dir, 'file' => $file]);

        $data = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('unavailable', $data['ai']);
        $this->assertSame([], FixtureProvider::$received);
    }

    public function testTheMeetsEditorReadsTheMeetsOwnDocument(): void
    {
        FixtureProvider::queue(MeetDocumentExtraction::TASK, (string)json_encode(MeetDocumentSample::answer()));
        [$dir, $file] = (array)MeetPackage::storeDocument('meet.pdf', 'pdf', MeetDocumentSample::pdf());
        $this->folders[] = $dir;
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 1, 'has_club_registration' => 1,
            'start_datetime' => '2027-02-13 08:00:00', 'end_datetime' => '2027-02-14 18:00:00',
            'meet_package_dir' => $dir, 'meet_package_file' => $file,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        $this->signIn(['MeetWizardEdit' => [self::MEET => ['step1' => ['_pkg_dir' => $dir, '_pkg_file' => $file]]]]);
        $this->enableCsrfToken();

        // Not uploaded by this session, but the meet's own: the editor may read it.
        $this->post('/admin/meet/meets/wizard-read-document', ['dir' => $dir, 'file' => $file, 'meet_id' => self::MEET]);

        $data = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('ok', $data['ai']);
        $this->assertSame([2, 3, 4, 7], $data['steps']);
        $this->assertSame($dir, $_SESSION['MeetWizardEdit'][self::MEET]['ai']['dir'], 'kept with the meet’s copy of the wizard');
        $this->assertArrayNotHasKey('MeetWizard', $_SESSION, 'not with a new meet’s');
    }

    public function testTheEventsFilesRuleIsKeptOverTheDocuments(): void
    {
        $doc = MeetDocumentExtraction::check(MeetDocumentSample::answer(), MeetDocumentSample::text());
        $doc['limits'][0] = ['scope' => 'meet', 'date' => null] + $doc['limits'][0];
        $wizard = ['step4' => ['rules' => [[
            'rule_type' => 'max_events', 'scope' => 'meet', 'session_idx' => null, 'event_category' => 'individual',
            'max_allowed' => 4, 'min_required' => null, 'description' => 'At most 4 individual events', 'items' => [],
        ]]]];

        $panel = (new MeetDocumentProposals($doc))->panel(4, $wizard);

        $this->assertNotContains('Swimmers may enter a maximum of 3 individual events per day.', array_column($panel['items'], 'text'));
        $this->assertStringContainsString('At most 4 individual events', implode(' ', $panel['warnings']));
        $this->assertStringContainsString('names events not in this meet', implode(' ', $panel['warnings']), 'step 3 is empty');
    }

    /**
     * Store the document as the page's upload does, and have it read.
     *
     * @return array<string, mixed>
     */
    private function read(string $pdf, bool $queueAnswer = true): array
    {
        if ($queueAnswer) {
            FixtureProvider::queue(MeetDocumentExtraction::TASK, (string)json_encode(MeetDocumentSample::answer()));
        }
        [$dir, $file] = (array)MeetPackage::storeDocument('winter meet.pdf', 'pdf', $pdf);
        $this->folders[] = $dir;
        $this->signIn(['MeetPackageUploads' => [$dir]]);
        $this->enableCsrfToken();
        $this->post('/admin/meet/meets/wizard-read-document', ['dir' => $dir, 'file' => $file]);
        $this->assertResponseOk();

        return json_decode((string)$this->_response->getBody(), true);
    }

    /** Read the sample and go through step 1 with its document; the document's folder. */
    private function readAndStartWizard(): string
    {
        $this->read(MeetDocumentSample::pdf());
        $dir = (string)$this->wizard()['ai']['dir'];
        $this->post('/admin/meet/meets/wizard/1', $this->step1($dir));
        $this->assertRedirect('/admin/meet/meets/wizard/2');
        $this->wizard();

        return $dir;
    }

    /**
     * @return array<string, mixed>
     */
    private function step1(string $dir): array
    {
        return [
            '_translations' => ['en' => ['name' => 'Riverbend Winter Invitational'], 'fr' => ['name' => 'Invitation d’hiver']],
            'is_externally_hosted' => '0', 'has_club_registration' => '0',
            'start_datetime' => '2027-02-13T08:00', 'end_datetime' => '2027-02-14T18:00',
            'place_id' => (string)self::PLACE, 'swim_course_id' => (string)self::COURSE_25,
            '_pkg_dir' => $dir, '_pkg_file' => 'winter_meet.pdf',
        ];
    }

    /**
     * The wizard's session as the last request left it, carried into the next. Read from the
     * superglobal: under PHPUnit a read through the request's session restarts and empties it
     * (see StepUpTest::stampedStepUpAt()).
     *
     * @return array<string, mixed>
     */
    private function wizard(): array
    {
        $wizard = (array)($_SESSION['MeetWizard'] ?? []);
        $this->signIn([
            'MeetWizard' => $wizard,
            'MeetPackageUploads' => (array)($_SESSION['MeetPackageUploads'] ?? []),
        ]);
        $this->enableCsrfToken();

        return $wizard;
    }

    /**
     * @param array<string, mixed> $more
     */
    private function signIn(array $more = []): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)] + $more);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->execute("DELETE FROM ai_runs WHERE task IN ('" . MeetDocumentExtraction::TASK . "','" . MeetDocumentExtraction::TRANSCRIBE . "')");
        $c->execute("DELETE FROM content_translations WHERE model = 'Places' AND foreign_key = " . self::PLACE);
        $c->execute('DELETE FROM meets WHERE id = ' . self::MEET);
        $c->execute('DELETE FROM places WHERE id = ' . self::PLACE);
        $c->execute('DELETE FROM swim_events WHERE id IN (' . implode(',', array_keys(self::EVENTS)) . ')');
        $c->execute('DELETE FROM swim_event_definitions WHERE id BETWEEN 96271 AND 96274');
        $c->execute('DELETE FROM swim_courses WHERE id = ' . self::COURSE_25);
        $c->execute('DELETE FROM swim_strokes WHERE id IN (' . implode(',', array_keys(self::STROKES)) . ')');
        if ($this->addedGenders !== []) {
            $c->execute('DELETE FROM swim_genders WHERE id IN (' . implode(',', $this->addedGenders) . ')');
            $this->addedGenders = [];
        }
        $c->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $c->execute("DELETE FROM site_settings WHERE setting_key IN ('full_base_url','locales','ai_connection_1_type','ai_connection_1_model','ai_category_extraction')");
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
