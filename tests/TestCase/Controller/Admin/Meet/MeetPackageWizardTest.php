<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Meet;

use App\Service\Email\EmailTokenBuilder;
use App\Service\MeetEntries\ClubEntryExport;
use App\Service\MeetEntries\ClubEntryPayments;
use App\Service\MeetEntries\EntryCorrections;
use App\Service\MeetEntries\MeetFiles;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\FakeStripeTrait;
use App\Test\TestCase\Lib\Hytek\MeetEventsFileTest;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\Utility\Hash;
use Laminas\Diactoros\UploadedFile;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use ZipArchive;

/**
 * The host's meet package, from the wizard and from Entry Files.
 *
 * A new meet is filled in from it and gets its sessions and events from it when it is created;
 * an existing one is compared with it, and changes only where somebody ticked.
 */
class MeetPackageWizardTest extends AppTestCase
{
    use FakeStripeTrait;
    use IntegrationTestTrait;

    /** A name no other test or the reference data uses, to find the meet the wizard makes. */
    private const NAME = 'Package Wizard Test Open';
    private const MEET = 97301;
    private const ADMIN = '9c730000-0000-4000-8000-000000000001';
    private const MEMBER = '9c730000-0000-4000-8000-000000000002';
    private const SEASON = 97301;

    /**
     * @var array<string, list<int>>
     */
    private array $added = [];

    /**
     * The highest swim event and definition ids before the test: the import makes the ones it needs,
     * and they are taken away again, since other tests insert theirs under fixed ids.
     *
     * @var array<string, int>
     */
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        foreach (['swim_events', 'swim_event_definitions'] as $table) {
            $q = $c->selectQuery([], $table);
            $this->before[$table] = (int)$q->select(['m' => $q->func()->max('id')])->execute()->fetchColumn(0);
        }
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $this->ensure('swim_genders', [
            ['id' => 1, 'applies_to_individuals' => 1, 'applies_to_events' => 1],
            ['id' => 2, 'applies_to_individuals' => 1, 'applies_to_events' => 1],
            ['id' => 3, 'applies_to_individuals' => 0, 'applies_to_events' => 1],
        ]);
        $this->ensure('swim_strokes', [
            ['id' => 1, 'code' => 'FR'], ['id' => 2, 'code' => 'BK'], ['id' => 3, 'code' => 'BR'],
            ['id' => 4, 'code' => 'FL'], ['id' => 5, 'code' => 'IM'], ['id' => 6, 'code' => 'MR'],
        ]);
        $this->ensure('swim_courses', [['id' => 1, 'distance' => 25], ['id' => 2, 'distance' => 50]]);
        $this->ensure('swim_event_types', [['id' => 1]]);
        $this->ensure('swim_relay_sizes', [['id' => 1, 'team_size' => 4]]);
        $this->ensure('place_types', [['id' => 1]]);
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'package-admin', 'email' => 'package-admin@example.test', 'password' => 'x',
            'role' => 'superuser', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Package', 'last_name' => 'Tester', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');

        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        // A comparison left waiting keeps its events file; the test's own go with it.
        foreach ((array)($_SESSION['MeetEventsFiles'] ?? []) as $token => $name) {
            if (is_file(TMP . 'meet_events' . DS . $token)) {
                unlink(TMP . 'meet_events' . DS . $token);
            }
        }
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->added as $table => $ids) {
            $c->deleteQuery($table)->where(['id IN' => $ids])->execute();
        }
        foreach ($this->before as $table => $max) {
            $c->deleteQuery($table)->where(['id >' => $max])->execute();
        }
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testANewMeetIsMadeFromThePackage(): void
    {
        $this->post('/admin/meet/meets/wizard-read-package', ['meet_package' => self::upload(self::zip(), 'Meet Events.zip')]);
        $this->keepSession();
        $this->assertResponseOk();
        $read = json_decode((string)$this->_response->getBody(), true);
        $this->assertNotEmpty($read['token']);
        $this->assertSame(self::NAME, $read['fields']['_translations[en][name]']);
        $this->assertSame('2026-11-14T09:00', $read['fields']['start_datetime']);
        $this->assertStringContainsString('3 events in 2 sessions', $read['summary']['events']);

        // Step 1 as the page leaves it once the file has filled it in.
        $step1 = ['_translations' => ['en' => ['name' => self::NAME]], '_events_token' => $read['token']];
        foreach ($read['fields'] as $name => $value) {
            if (!str_starts_with($name, '_translations')) {
                $step1[$name] = str_replace('T', ' ', $value);
            }
        }
        // The rest of the form, as the page posts it.
        $step1 += ['place_type_id' => '1', 'place_id' => '', 'registration_change_deadline' => '', 'manager_name' => '', 'manager_email' => ''];
        $this->post('/admin/meet/meets/wizard/1', $step1 + ['_wizard_action' => 'next']);
        $this->keepSession();
        $this->assertRedirectContains('/admin/meet/meets/wizard/4', 'sessions and events come from the file: steps 2 and 3 are skipped');
        $rules = (array)Hash::get($_SESSION ?? [], 'MeetWizard.step4.rules');
        $this->assertSame([6, 5, 1], array_column($rules, 'max_allowed'), 'the host’s limits are the rules step 4 shows');

        $this->post('/admin/meet/meets/wizard/4', ['rules' => $rules, '_wizard_action' => 'next']);
        $this->keepSession();
        $this->assertRedirectContains('/admin/meet/meets/wizard/8', 'nothing is sold at another club’s meet');
        $this->get('/admin/meet/meets/wizard/8');
        $this->keepSession();
        $this->assertResponseOk();
        $this->assertResponseNotContains('No store products selected.');
        $this->post('/admin/meet/meets/wizard/4', ['rules' => $rules, '_wizard_action' => 'create']);

        $meet = TableRegistry::getTableLocator()->get('Meets')->find()
            ->innerJoin(['t' => 'content_translations'], ['t.model' => 'Meets', 't.foreign_key = Meets.id', 't.field' => 'name', 't.content' => self::NAME])
            ->firstOrFail();
        $this->assertSame([1, 'age_on_dec31'], [$meet->get('swim_course_id'), $meet->get('age_rule')]);
        $sessions = TableRegistry::getTableLocator()->get('MeetSessions')->find()->where(['meet_id' => $meet->get('id')])->all()->extract('id')->toList();
        $this->assertCount(2, $sessions);
        $this->assertSame(3, TableRegistry::getTableLocator()->get('MeetSessionEvents')->find()->where(['meet_session_id IN' => $sessions])->count());
        $this->assertSame(3, TableRegistry::getTableLocator()->get('MeetRuleGroups')->find()->where(['meet_id' => $meet->get('id')])->count());
        $this->assertSame(50.0, (float)TableRegistry::getTableLocator()->get('MeetFees')->find()->where(['meet_id' => $meet->get('id'), 'fee_type' => 'base'])->firstOrFail()->get('amount'));
        $this->assertRedirectContains('/admin/meet/meets/view/' . $meet->get('id'), 'nothing left to compare');
        $this->assertSame([], glob(TMP . 'meet_events' . DS . $read['token']) ?: [], 'the file is gone once used');
    }

    /**
     * Swimmers who enter with the host themselves still swim the host's program: the file's events
     * are the meet's, as step 1 says they will be, and saving the meet again keeps them.
     */
    #[WithoutErrorHandler]
    public function testAMeetEachSwimmerEntersGetsTheEventsToo(): void
    {
        $this->post('/admin/meet/meets/wizard-read-package', ['meet_package' => self::upload(self::zip(), 'Meet Events.zip')]);
        $this->keepSession();
        $read = json_decode((string)$this->_response->getBody(), true);

        $step1 = ['_translations' => ['en' => ['name' => self::NAME]], '_events_token' => $read['token']];
        foreach ($read['fields'] as $name => $value) {
            if (!str_starts_with($name, '_translations')) {
                $step1[$name] = str_replace('T', ' ', $value);
            }
        }
        $step1 = ['has_club_registration' => '0'] + $step1;
        $step1 += ['place_type_id' => '1', 'place_id' => '', 'registration_change_deadline' => '', 'manager_name' => '', 'manager_email' => ''];
        // Step 1 is the only step of such a meet: its button creates it.
        $this->post('/admin/meet/meets/wizard/1', $step1 + ['_wizard_action' => 'create']);
        $this->keepSession();

        $meet = TableRegistry::getTableLocator()->get('Meets')->find()
            ->innerJoin(['t' => 'content_translations'], ['t.model' => 'Meets', 't.foreign_key = Meets.id', 't.field' => 'name', 't.content' => self::NAME])
            ->firstOrFail();
        $id = (int)$meet->get('id');
        $this->assertSame([1, 0], [(int)$meet->get('is_externally_hosted'), (int)$meet->get('has_club_registration')]);
        $this->assertRedirectContains('/admin/meet/meets/view/' . $id, 'no entry file to compare for a meet the club does not enter');
        $this->assertSame([2, 3], $this->sessionsAndEvents($id));
        $this->assertSame([], glob(TMP . 'meet_events' . DS . $read['token']) ?: [], 'the file is gone once used');

        $this->get('/admin/meet/meets/view/' . $id);
        $this->assertResponseOk();
        $this->assertResponseContains('The program: 3 events');
        $this->assertResponseContains('Who’s coming');
        $this->assertResponseNotContains('/admin/meet/meets/manage/' . $id, 'nothing for the club to manage');
        $this->get('/admin/meet/meets/manage/' . $id);
        $this->assertRedirectContains('/admin/meet/meets/view/' . $id);

        // The editor has no session steps for this meet, so nothing to rebuild the sessions from.
        $this->get('/admin/meet/meets/edit-wizard/' . $id . '/1');
        $this->keepSession();
        unset($step1['_events_token']);
        $this->post('/admin/meet/meets/edit-wizard/' . $id . '/1', $step1 + ['_wizard_action' => 'save']);
        $this->assertRedirectContains('/admin/meet/meets/view/' . $id);
        $this->assertSame([2, 3], $this->sessionsAndEvents($id), 'saving the meet again keeps its program');
    }

    /**
     * The host's files arrive separately, one per day: every one is kept with the meet, and each
     * further events file brings its day's events when the meet is saved.
     */
    #[WithoutErrorHandler]
    public function testANewMeetTakesEveryFileOfTheHost(): void
    {
        $this->post('/admin/meet/meets/wizard-read-package', ['meet_package' => self::upload(self::zip(true), 'Meet Events.zip')]);
        $this->keepSession();
        $first = json_decode((string)$this->_response->getBody(), true);
        $this->assertCount(1, $first['docs']);
        $this->assertCount(2, $first['hashes'], 'the .hyv beside the .ev3 is the same events, not another file');

        $dayTwo = explode("\r\n", self::ev3())[0] . "\r\n"
            . "4;4;F;1;I;F;0;109;100;B;0;;;N;0;;;;;;;3;4;2;09:00AM;S;6;5;2;0*>\r\n";
        $this->post('/admin/meet/meets/wizard-read-package', [
            'meet_package' => self::upload($dayTwo, 'Day 2.ev3'),
            'seen' => implode(',', $first['hashes']),
        ]);
        $this->keepSession();
        $second = json_decode((string)$this->_response->getBody(), true);
        $this->assertCount(1, $second['events']);

        $this->post('/admin/meet/meets/wizard-read-package', [
            'meet_package' => self::upload($dayTwo, 'Day 2 (1).ev3'),
            'seen' => implode(',', array_merge($first['hashes'], $second['hashes'])),
        ]);
        $this->keepSession();
        $again = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame([], $again['events']);
        $this->assertStringContainsString('a file already chosen here', $again['duplicates'][0]);

        $step1 = [
            '_translations' => ['en' => ['name' => self::NAME]],
            '_events_token' => $first['token'],
            '_events_more' => $second['events'][0]['token'],
            '_pkg_dir' => $first['dir'],
            '_pkg_file' => $first['file'],
            'has_club_registration' => '0',
        ];
        foreach ($first['fields'] as $name => $value) {
            if (!str_starts_with($name, '_translations')) {
                $step1[$name] = str_replace('T', ' ', $value);
            }
        }
        $step1 += ['place_type_id' => '1', 'place_id' => '', 'registration_change_deadline' => '', 'manager_name' => '', 'manager_email' => ''];
        $this->post('/admin/meet/meets/wizard/1', $step1 + ['_wizard_action' => 'create']);
        $this->keepSession();

        $id = (int)TableRegistry::getTableLocator()->get('Meets')->find()
            ->innerJoin(['t' => 'content_translations'], ['t.model' => 'Meets', 't.foreign_key = Meets.id', 't.field' => 'name', 't.content' => self::NAME])
            ->firstOrFail()->get('id');
        $files = (new MeetFiles())->current($id);
        $this->assertSame(['Meet Events.ev3', 'Day 2.ev3', 'Meet Package.pdf'], array_map(fn($f) => $f->name, $files));
        $this->assertSame([], array_filter(array_map(fn($f) => $f->suggests_replacing_id, $files)), 'another day is not a new version');
        $this->assertSame(4, $this->sessionsAndEvents($id)[1], 'day 2’s event is added to day 1’s three');
        $this->assertSame($first['dir'], TableRegistry::getTableLocator()->get('Meets')->get($id)->get('meet_package_dir'));
    }

    /** @return array{0: int, 1: int} */
    private function sessionsAndEvents(int $meetId): array
    {
        $sessions = TableRegistry::getTableLocator()->get('MeetSessions')->find()->where(['meet_id' => $meetId])->all()->extract('id')->toList();

        return [
            count($sessions),
            $sessions ? TableRegistry::getTableLocator()->get('MeetSessionEvents')->find()->where(['meet_session_id IN' => $sessions])->count() : 0,
        ];
    }

    #[WithoutErrorHandler]
    public function testAMeetThatExistsChangesOnlyWhereTicked(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 1, 'has_club_registration' => 1, 'swim_course_id' => 2,
            'start_datetime' => '2026-11-14 08:00:00', 'end_datetime' => '2026-11-15 17:00:00',
            'registration_deadline' => '2026-10-24 23:59:00', 'is_published' => 0, 'age_rule' => 'age_on_start_date',
        ]);
        $c->insert('content_translations', ['model' => 'Meets', 'foreign_key' => self::MEET, 'field' => 'name', 'locale' => 'en', 'content' => self::NAME]);

        $this->post('/admin/meet/entry-files/import-events/' . self::MEET, ['files' => [self::upload(self::ev3(), 'Meet Events.ev3.txt')]]);
        $this->keepSession();
        $this->assertRedirectContains('/admin/meet/entry-files/index/' . self::MEET);
        $this->assertFlashMessage('Meet Events.ev3: Read 3 events from the host’s file: 3 added, 0 updated, 0 already right.');
        $meet = TableRegistry::getTableLocator()->get('Meets')->get(self::MEET);
        $this->assertSame([2, 'age_on_start_date'], [$meet->get('swim_course_id'), $meet->get('age_rule')], 'reading the events changes no detail of the meet');

        $this->get('/admin/meet/entry-files/index/' . self::MEET);
        $this->keepSession();
        $this->assertResponseContains('The host’s file says something else about this meet');
        $this->assertResponseContains('value="course"');
        $this->assertResponseContains('value="deadline"');

        $this->post('/admin/meet/entry-files/apply-details/' . self::MEET, ['fields' => ['course', 'max_individual']]);
        $this->keepSession();
        $meet = TableRegistry::getTableLocator()->get('Meets')->get(self::MEET);
        $this->assertSame([1, '2026-10-24'], [$meet->get('swim_course_id'), $meet->get('registration_deadline')->format('Y-m-d')]);
        $this->assertSame(1, TableRegistry::getTableLocator()->get('MeetRuleGroups')->find()->where(['meet_id' => self::MEET])->count());

        $this->get('/admin/meet/entry-files/index/' . self::MEET);
        $this->assertResponseNotContains('The host’s file says something else about this meet', 'the comparison is done with');
    }

    #[WithoutErrorHandler]
    public function testInAHurryAMeetIsMadeFromThePackageAlone(): void
    {
        $this->post('/admin/meet/entry-files/start', ['files' => [self::upload(self::zip(true), 'Meet Events.zip')]]);
        $this->keepSession();
        $this->assertRedirectContains('/admin/meet/entry-files/match/');
        $token = basename((string)$this->_response->getHeaderLine('Location'));

        $this->get('/admin/meet/entry-files/match/' . $token);
        $this->keepSession();
        $this->assertResponseOk();
        $this->assertSame('new', $this->viewVariable('chosen'), 'no meet is on its dates, so a new one is offered');
        $this->assertSame('Meet Package.pdf', $this->viewVariable('documentName'));

        $this->post('/admin/meet/entry-files/match/' . $token, ['meet' => 'new', 'publish' => '0']);
        $meet = TableRegistry::getTableLocator()->get('Meets')->find()
            ->innerJoin(['t' => 'content_translations'], ['t.model' => 'Meets', 't.foreign_key = Meets.id', 't.field' => 'name', 't.content' => self::NAME])
            ->firstOrFail();
        $id = (int)$meet->get('id');
        $this->assertRedirectContains('/admin/meet/meets/manage/' . $id, 'straight to its manager');
        $this->assertSame([1, 1, 0, 1], [
            (int)$meet->get('is_externally_hosted'), (int)$meet->get('has_club_registration'),
            (int)$meet->get('is_published'), (int)$meet->get('swim_course_id'),
        ]);
        $this->assertSame('2026-11-14', $meet->get('start_datetime')->format('Y-m-d'));
        $sessions = TableRegistry::getTableLocator()->get('MeetSessions')->find()->where(['meet_id' => $id])->all()->extract('id')->toList();
        $this->assertSame(3, TableRegistry::getTableLocator()->get('MeetSessionEvents')->find()->where(['meet_session_id IN' => $sessions])->count());
        $this->assertSame(3, TableRegistry::getTableLocator()->get('MeetRuleGroups')->find()->where(['meet_id' => $id])->count());
        $this->assertSame('Meet_Package.pdf', $meet->get('meet_package_file'), 'the package’s document is the meet’s');
        $dir = WWW_ROOT . 'files' . DS . 'meets' . DS . 'meet_package_file' . DS . $meet->get('meet_package_dir');
        $this->assertFileExists($dir . DS . 'Meet_Package.pdf');
        unlink($dir . DS . 'Meet_Package.pdf');
        rmdir($dir);
        $this->assertSame([], glob(TMP . 'meet_events' . DS . $token) ?: [], 'nothing of the package is left behind');
    }

    #[WithoutErrorHandler]
    public function testInAHurryTheMeetOnTheSameDatesIsOffered(): void
    {
        $this->insertMeet('2026-11-14 08:00:00', '2026-11-15 17:00:00');

        $this->post('/admin/meet/entry-files/start', ['files' => [self::upload(self::ev3(), 'Meet Events.ev3.txt')]]);
        $this->keepSession();
        $token = basename((string)$this->_response->getHeaderLine('Location'));
        $this->get('/admin/meet/entry-files/match/' . $token);
        $this->keepSession();
        $this->assertSame((string)self::MEET, $this->viewVariable('chosen'), 'same dates and name: it is offered first');
        $this->assertResponseContains('A new meet, made from the file', 'a new one stays a choice');

        $this->post('/admin/meet/entry-files/match/' . $token, ['meet' => (string)self::MEET]);
        $this->assertRedirectContains('/admin/meet/entry-files/index/' . self::MEET);
        $sessions = TableRegistry::getTableLocator()->get('MeetSessions')->find()->where(['meet_id' => self::MEET])->all()->extract('id')->toList();
        $this->assertSame(3, TableRegistry::getTableLocator()->get('MeetSessionEvents')->find()->where(['meet_session_id IN' => $sessions])->count());
        $named = ConnectionManager::get('test')->selectQuery('foreign_key', 'content_translations')
            ->where(['model' => 'Meets', 'field' => 'name', 'content' => self::NAME])->execute()->fetchAll();
        $this->assertCount(1, $named, 'no second meet was made');
    }

    #[WithoutErrorHandler]
    public function testTheHostsFilesArriveTogetherAndOnlyOnce(): void
    {
        $this->insertMeet('2026-11-14 08:00:00', '2026-11-15 17:00:00');
        $url = '/admin/meet/entry-files/import-events/' . self::MEET;
        $pdf = "%PDF-1.4\n% one\n%%EOF\n";
        $this->post($url, ['files' => [
            self::upload(self::ev3(), 'Meet Events.ev3'),
            self::upload($pdf, 'Meet Package.pdf'),
        ]]);
        $this->keepSession();
        $this->assertFlashMessageAt(0, 'Meet Events.ev3: Read 3 events from the host’s file: 3 added, 0 updated, 0 already right.');
        $this->assertFlashMessageAt(1, 'Meet Package.pdf is kept with the meet.');
        $files = new MeetFiles();
        $this->assertSame(['Meet Events.ev3', 'Meet Package.pdf'], array_map(fn($f) => $f->name, $files->current(self::MEET)));
        $this->assertNotEmpty(TableRegistry::getTableLocator()->get('Meets')->get(self::MEET)->meet_package_file);

        $this->post($url, ['files' => [self::upload(self::ev3(), 'Meet Events (1).ev3')]]);
        $this->keepSession();
        $this->assertFlashMessageContains('is not taken: it is the same file as Meet Events.ev3');

        $this->post($url, ['files' => [self::upload("%PDF-1.4\n% two\n%%EOF\n", 'Meet Package v2.pdf')]]);
        $this->keepSession();
        $this->assertFlashMessageContains('Meet Package v2.pdf looks like a new version of Meet Package.pdf');
        $this->get('/admin/meet/entry-files/index/' . self::MEET);
        $this->keepSession();
        $this->assertResponseContains('Does it replace it?');

        $newer = array_values(array_filter($files->current(self::MEET), fn($f) => $f->name === 'Meet Package v2.pdf'))[0];
        $this->post('/admin/meet/entry-files/replace-file/' . self::MEET . '/' . $newer->id);
        $this->keepSession();
        $this->assertSame(['Meet Events.ev3', 'Meet Package v2.pdf'], array_map(fn($f) => $f->name, $files->current(self::MEET)));

        // The editor's drop zone refuses what the meet already has, before anything is stored.
        $this->post('/admin/meet/meets/wizard-read-package', [
            'meet_package' => self::upload($pdf, 'Meet Package.pdf'),
            'meet_id' => self::MEET,
        ]);
        $body = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame([], $body['docs']);
        $this->assertStringContainsString('the meet was given it before, as Meet Package.pdf', $body['duplicates'][0]);
    }

    #[WithoutErrorHandler]
    public function testAFileForOtherDatesIsNotReadIntoAMeet(): void
    {
        $this->insertMeet('2026-12-19 08:00:00', '2026-12-20 17:00:00');

        $this->post('/admin/meet/entry-files/import-events/' . self::MEET, ['files' => [self::upload(self::ev3(), 'Meet Events.ev3')]]);
        $this->assertRedirectContains('/admin/meet/entry-files/index/' . self::MEET);
        $this->assertFlashMessageContains('so nothing was read into it');
        $this->assertSame(0, TableRegistry::getTableLocator()->get('MeetSessions')->find()->where(['meet_id' => self::MEET])->count());
    }

    private function insertMeet(string $start, string $end): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 1, 'has_club_registration' => 1, 'swim_course_id' => 2,
            'start_datetime' => $start, 'end_datetime' => $end, 'place_type_id' => 1,
            'registration_deadline' => '2026-10-24 23:59:00', 'is_published' => 0, 'age_rule' => 'age_on_start_date',
        ]);
        $c->insert('content_translations', ['model' => 'Meets', 'foreign_key' => self::MEET, 'field' => 'name', 'locale' => 'en', 'content' => self::NAME]);
    }

    /**
     * A meet another club hosts and the club enters is run from the meet manager, like one it hosts:
     * who is entered and who owes it, with only the tabs that are the club's to use.
     */
    #[WithoutErrorHandler]
    public function testAMeetTheClubEntersIsRunFromTheMeetManager(): void
    {
        $this->enterMarina(['payment' => 'request', 'amount' => '']);
        $manager = '/admin/meet/meets/manage/' . self::MEET;

        $this->get('/admin/meet/meets/view/' . self::MEET);
        $this->keepSession();
        $this->assertResponseOk();
        $this->assertResponseContains('href="' . $manager . '"');
        $this->assertResponseNotContains('Entered so far', 'the manager says it');
        $this->assertResponseContains('Who’s coming');
        foreach (['meet/meets/finances/', 'meet/meets/times/', 'swim/meet-import/'] as $apart) {
            $this->assertResponseContains('href="/admin/' . $apart . self::MEET . '"');
        }

        $this->get($manager);
        $this->keepSession();
        $this->assertResponseOk();
        $this->assertResponseContains('Entered so far');
        $this->assertResponseContains('Marina Testeuse');
        $this->assertResponseContains('has not paid yet');
        $this->assertResponseContains('Members cannot register online until the meet is published.');
        $this->assertResponseContains('/admin/meet/entry-files/entries/' . self::MEET);
        $this->assertResponseNotContains('Clubs Registered');

        $hosts = ['store-orders', 'volunteers', 'psych-sheet', 'heat-sheet', 'finances', 'times'];
        foreach ([$manager, '/admin/meet/entry-files/index/' . self::MEET] as $page) {
            $this->get($page);
            $this->keepSession();
            foreach (['manage', 'registrations', 'relay-management'] as $tab) {
                $this->assertResponseContains('href="/admin/meet/meets/' . $tab . '/' . self::MEET . '"', $page);
            }
            $this->assertResponseContains('href="/admin/meet/entry-files/index/' . self::MEET . '"', $page);
            foreach ($hosts as $tab) {
                $this->assertResponseNotContains('/admin/meet/meets/' . $tab . '/' . self::MEET, $page);
            }
            $this->assertResponseNotContains('/admin/swim/meet-import/' . self::MEET, $page);
        }
    }

    /** The list begins with the newest meet, so that one just made is not on its last page. */
    #[WithoutErrorHandler]
    public function testTheListBeginsWithTheNewestMeet(): void
    {
        $this->insertMeet('2096-11-14 08:00:00', '2096-11-15 17:00:00');

        $this->get('/admin/meet/meets');

        $this->assertResponseOk();
        $this->assertSame(self::MEET, $this->viewVariable('meets')->toArray()[0]->id);
        $this->assertResponseContains('/admin/meet/meets/manage/' . self::MEET);
    }

    /** With the host's events in, an unpublished meet is offered publication, and taking it publishes it. */
    #[WithoutErrorHandler]
    public function testAMeetWithItsEventsIsNoLongerTentative(): void
    {
        $this->insertMeet('2026-11-14 08:00:00', '2026-11-15 17:00:00');
        $this->get('/admin/meet/meets/view/' . self::MEET);
        $this->assertResponseNotContains('This meet is still tentative', 'no events yet: it may well be tentative');

        $this->post('/admin/meet/entry-files/import-events/' . self::MEET, ['files' => [self::upload(self::ev3(), 'Meet Events.ev3')]]);
        $this->keepSession();
        $this->get('/admin/meet/meets/view/' . self::MEET);
        $this->assertResponseContains('This meet is still tentative');
        $this->assertResponseContains('The program: 3 events');

        $this->post('/admin/meet/meets/publish/' . self::MEET);
        $this->assertRedirectContains('/admin/meet/meets/view/' . self::MEET);
        $this->assertTrue((bool)TableRegistry::getTableLocator()->get('Meets')->get(self::MEET)->get('is_published'));
    }

    /** The quick editor shows the record as it is, and saving it changes only what was changed. */
    #[WithoutErrorHandler]
    public function testTheQuickEditorKeepsWhatItWasNotAskedToChange(): void
    {
        $this->insertMeet('2026-11-14 08:00:00', '2026-11-15 17:00:00');
        $this->get('/admin/meet/meets/edit/' . self::MEET);
        $this->assertResponseOk();
        $this->assertResponseContains('value="2026-11-14T08:00:00"', 'a date the picker can read, not the locale’s');
        $this->assertResponseContains('value="2026-10-24T23:59:00"');

        // The form as the browser posts it back, one field changed.
        $this->post('/admin/meet/meets/edit/' . self::MEET, [
            '_translations' => ['en' => ['name' => self::NAME, 'description' => '', 'url' => '']],
            'start_datetime' => '2026-11-14T08:00:00', 'end_datetime' => '2026-11-15T17:00:00',
            'registration_deadline' => '2026-10-24T23:59:00', 'registration_change_deadline' => '',
            'is_externally_hosted' => '1', 'has_club_registration' => '1',
            'place_type_id' => '1', 'place_id' => '', 'swim_course_id' => '2',
            'age_rule' => 'age_on_start_date', 'age_rule_date' => '',
            'manager_name' => 'Jo Host', 'manager_email' => 'jo@example.invalid',
            'per_meet_sanction_fee' => '', 'per_swimmer_fee' => '', 'is_published' => '0',
            'financials_locked_at' => '2026-01-01 00:00:00',
        ]);
        $this->assertRedirectContains('/admin/meet/meets/view/' . self::MEET);
        $meet = TableRegistry::getTableLocator()->get('Meets')->get(self::MEET);
        $this->assertSame('Jo Host', $meet->get('manager_name'));
        $this->assertSame('2026-11-14 08:00', $meet->get('start_datetime')->format('Y-m-d H:i'));
        $this->assertSame('2026-10-24 23:59', $meet->get('registration_deadline')->format('Y-m-d H:i'));
        $this->assertSame([2, 'age_on_start_date'], [$meet->get('swim_course_id'), $meet->get('age_rule')]);
        $this->assertNull($meet->get('financials_locked_at'), 'only the record’s own fields are taken');

        $this->get('/admin/meet/meets/view/' . self::MEET);
        $this->assertResponseContains('jo@example.invalid');
        $this->assertResponseContains('Another club hosts it; the club sends the entries');
    }

    #[WithoutErrorHandler]
    public function testTheClubEntersAMemberEventByEvent(): void
    {
        $this->insertMeet('2026-11-14 08:00:00', '2026-11-15 17:00:00');
        $this->post('/admin/meet/entry-files/import-events/' . self::MEET, ['files' => [self::upload(self::ev3(), 'Meet Events.ev3')]]);
        $this->keepSession();
        $this->insertMember();
        $events = TableRegistry::getTableLocator()->get('MeetSessionEvents')->find()
            ->innerJoin(['ms' => 'meet_sessions'], ['ms.id = MeetSessionEvents.meet_session_id'])
            ->where(['ms.meet_id' => self::MEET])
            ->all()->combine('event_number', 'id')->toArray();

        $this->get('/admin/meet/entry-files/entries/' . self::MEET);
        $this->keepSession();
        $this->assertSame([self::MEMBER => 'Marina Testeuse (2000)'], $this->viewVariable('members'));
        $this->get('/admin/meet/entry-files/entries/' . self::MEET . '?user_id=' . self::MEMBER);
        $this->keepSession();
        $this->assertRedirectContains('/admin/meet/entry-files/swimmer/' . self::MEET . '/' . self::MEMBER);

        $this->get('/admin/meet/entry-files/swimmer/' . self::MEET . '/' . self::MEMBER);
        $this->keepSession();
        $shown = array_merge(...array_map(fn($s) => array_column($s['events'], 'id'), $this->viewVariable('sessions')));
        $this->assertSame([$events[1], $events[2]], $shown, 'the open event and her age group; not the relay');

        $this->post('/admin/meet/entry-files/swimmer/' . self::MEET . '/' . self::MEMBER, ['payment' => 'none', 'events' => [
            $events[1] => ['entered' => '1', 'seed' => '2:31.4'],
            $events[2] => ['entered' => '1', 'seed' => ''],
        ]]);
        $this->keepSession();
        $this->assertRedirectContains('/admin/meet/entry-files/entries/' . self::MEET);
        $registration = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->find()
            ->innerJoinWith('MeetSwimmers', fn($q) => $q->where(['MeetSwimmers.user_id' => self::MEMBER]))
            ->contain(['MeetRegistrationEvents'])
            ->firstOrFail();
        $this->assertSame(['confirmed', 'not_required'], [$registration->get('registration_status'), $registration->get('payment_status')]);
        $seeds = array_column(array_map(fn($r) => $r->toArray(), $registration->get('meet_registration_events')), 'seed_time', 'meet_session_event_id');
        $this->assertEquals([$events[1] => 15140, $events[2] => null], $seeds);
        $plan = ClubEntryExport::forMeet(self::MEET)->plan();
        $this->assertSame('Marina', $plan['dropped'][0]['swimmer']->get('first_name'), 'the entry file sees her (and asks for her number)');

        $this->post('/admin/meet/entry-files/swimmer/' . self::MEET . '/' . self::MEMBER, ['events' => [
            $events[1] => ['entered' => '1', 'seed' => 'abc'],
        ]]);
        $this->keepSession();
        $this->assertFlashMessageContains('abc is not a time');

        $this->post('/admin/meet/entry-files/swimmer/' . self::MEET . '/' . self::MEMBER, ['events' => []]);
        $registration = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->get($registration->get('id'), contain: ['MeetRegistrationEvents']);
        $this->assertSame('cancelled', $registration->get('registration_status'), 'nothing ticked withdraws her');
        $this->assertSame([], $registration->get('meet_registration_events'));
    }

    #[WithoutErrorHandler]
    public function testAMemberTheClubEnteredPaysThroughTheirLink(): void
    {
        $this->prepareMeet();
        $this->post('/admin/meet/entry-files/charge/' . self::MEET, ['club_charge_percent' => '3', 'club_charge_fixed' => '0,30']);
        $this->keepSession();
        $registration = $this->enterMarina(['payment' => 'request', 'amount' => '']);

        // Two events: 5 + 2 × 10 from the host, plus 3 % and 0.30 for the club.
        $this->assertSame('pending', $registration->get('payment_status'));
        $this->assertEqualsWithDelta(26.05, (float)$registration->get('total_amount'), 0.001);
        $token = (string)$registration->get('payment_token');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{48}$/', $token);
        $this->assertFlashMessageContains('/meet-payments/pay/' . $token, 'flash', 'emails are off here: the link is shown to send by hand');

        $this->get('/admin/meet/entry-files/index/' . self::MEET);
        $this->assertResponseContains('1 swimmer the club entered has not paid yet');

        // The link, signed out.
        $this->session(['Auth' => null]);
        $this->get('/meet-payments/pay/' . $token);
        $this->assertResponseOk();
        $this->assertResponseContains('$26.05');
        $this->get('/meet-payments/pay/' . str_repeat('0', 48));
        $this->assertResponseCode(404);

        // The member closed the tab after paying: the webhook records it, once.
        $intent = (object)['id' => 'pi_club_entry_test', 'status' => 'succeeded', 'amount_received' => 2605, 'metadata' => [ClubEntryPayments::METADATA_KEY => $registration->get('id')]];
        $this->assertTrue((new ClubEntryPayments())->settleFromWebhook($intent));
        (new ClubEntryPayments())->settleFromWebhook($intent);
        $registration = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->get($registration->get('id'));
        $this->assertSame(['paid', 'pi_club_entry_test'], [$registration->get('payment_status'), $registration->get('provider_payment_reference')]);
        $payments = TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['notes' => 'meet_registration:' . $registration->get('id')])->contain(['PaymentItems'])->all()->toList();
        $this->assertCount(1, $payments);
        $this->assertEqualsWithDelta(26.05, (float)$payments[0]->get('amount'), 0.001);
        $this->assertSame('MeetSwimmerRegistrations', $payments[0]->get('payment_items')[0]->get('model'));
        $this->assertFalse((new ClubEntryPayments())->settleFromWebhook((object)['id' => 'pi_other', 'metadata' => []]), 'not ours');

        $this->get('/meet-payments/pay/' . $token);
        $this->assertResponseContains('Thank you');
    }

    #[WithoutErrorHandler]
    public function testAMemberWhoPaidTheClubByHand(): void
    {
        $registration = $this->enterMarina(['payment' => 'paid', 'method' => 'etransfer', 'amount' => '20']);

        $this->assertSame(['paid', 'etransfer'], [$registration->get('payment_status'), $registration->get('provider_payment_reference')]);
        $payment = TableRegistry::getTableLocator()->get('Payments')->find()
            ->contain(['PaymentTypes'])
            ->where(['notes' => 'meet_registration:' . $registration->get('id')])->firstOrFail();
        $this->assertSame('etransfer', $payment->get('payment_type')->get('code'));
        $this->assertEqualsWithDelta(20.0, (float)$payment->get('amount'), 0.001);

        // Saved again as owing nothing: the money is in the books, and stays there.
        $registration = $this->enterMarina(['payment' => 'none', 'amount' => '']);
        $this->assertSame('paid', $registration->get('payment_status'));
        $this->assertFlashMessageContains('Already paid');

        $this->get('/admin/meet/entry-files/index/' . self::MEET);
        $this->assertResponseNotContains('has not paid yet');
    }

    /** Anybody's id in the address opened a form that entered them. */
    #[WithoutErrorHandler]
    public function testOnlyAMemberWithACompleteRegistrationIsEntered(): void
    {
        $this->prepareMeet();
        ConnectionManager::get('test')->update('season_memberships', ['is_complete' => 0], ['user_id' => self::MEMBER]);

        $this->get('/admin/meet/entry-files/entries/' . self::MEET);
        $this->keepSession();
        $this->assertSame([], $this->viewVariable('members'));

        $this->post('/admin/meet/entry-files/swimmer/' . self::MEET . '/' . self::MEMBER, [
            'payment' => 'none', 'events' => [$this->eventIds()[1] => ['entered' => '1', 'seed' => '']],
        ]);
        $this->assertFlashMessageContains('whose registration is complete');
        $this->assertFalse(TableRegistry::getTableLocator()->get('MeetSwimmers')->exists(['meet_id' => self::MEET]));
    }

    /** A member who registered and paid on the site had a dash for a payment, and nothing said for which events. */
    #[WithoutErrorHandler]
    public function testTheListsShowWhoPaidAndForWhichEvents(): void
    {
        $registration = $this->enterMarina(['payment' => 'none', 'amount' => '']);
        ConnectionManager::get('test')->update(
            'meet_swimmer_registrations',
            ['wizard_data' => '{}', 'payment_status' => 'paid', 'total_amount' => 50],
            ['id' => $registration->get('id')],
        );

        foreach (['/admin/meet/entry-files/entries/', '/admin/meet/meets/registrations/', '/admin/meet/meets/manage/'] as $page) {
            $this->get($page . self::MEET);
            $this->keepSession();
            $this->assertResponseOk();
            $this->assertResponseRegExp('~2 events<i~', $page);
            $this->assertResponseRegExp('~<tr id="events-[^"]+" class="js-events-row" hidden>.*>1</td>.*>2</td>~s', $page);
            $this->assertResponseRegExp('~\$50\.00~', $page);
        }
        $this->get('/admin/meet/meets/registrations/' . self::MEET);
        $this->assertResponseContains('/admin/meet/entry-files/entries/' . self::MEET);
    }

    #[WithoutErrorHandler]
    public function testASwimmerSeesTheirEventsAndCorrectsThemOnlyWhereTheClubAllowsIt(): void
    {
        $registration = $this->enterMarina(['payment' => 'request', 'amount' => '20']);
        $events = $this->eventIds();
        $link = (string)$registration->get('payment_token');
        $correction = ['events' => [$events[1] => ['entered' => '1', 'seed' => '2:31.4']]];
        $this->session(['Auth' => null]);

        // Off, as it is to begin with.
        $this->get('/meet-payments/pay/' . $link);
        $this->keepSession();
        $this->assertResponseRegExp('~>1</td>.*>2</td>~s');
        $this->assertResponseNotContains('/meet-payments/entries/');
        $this->post('/meet-payments/entries/' . $link, $correction);
        $this->keepSession();
        $this->assertRedirectContains('/meet-payments/pay/' . $link);
        $this->assertSame([2, 20.0], $this->entriesAndDebt($registration));

        $this->letSwimmersCorrect();
        $this->get('/meet-payments/pay/' . $link);
        $this->keepSession();
        $this->assertResponseContains('/meet-payments/entries/' . $link);
        $this->get('/meet-payments/entries/' . $link);
        $this->keepSession();
        $this->assertResponseOk();

        foreach ([[], ['events' => [$events[1] => ['entered' => '1', 'seed' => 'abc']]]] as $refused) {
            $this->post('/meet-payments/entries/' . $link, $refused);
            $this->keepSession();
            $this->assertResponseContains('Nothing was saved');
        }
        // The relay is not theirs to enter.
        $this->post('/meet-payments/entries/' . $link, ['events' => [$events[3] => ['entered' => '1', 'seed' => '']]]);
        $this->keepSession();
        $this->assertSame([2, 20.0], $this->entriesAndDebt($registration));

        // One event less is 10 less than the 20 the club had set.
        $this->post('/meet-payments/entries/' . $link, $correction);
        $this->keepSession();
        $this->assertRedirectContains('/meet-payments/pay/' . $link);
        $this->assertSame([1, 10.0], $this->entriesAndDebt($registration));
        $saved = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->get($registration->get('id'));
        $this->assertNotNull(EntryCorrections::correctedAt($saved));

        ConnectionManager::get('test')
            ->update('meet_swimmer_registrations', ['payment_status' => 'paid'], ['id' => $registration->get('id')]);
        $this->post('/meet-payments/entries/' . $link, [
            'events' => [$events[2] => ['entered' => '1', 'seed' => '']],
        ]);
        $this->assertFlashMessageContains('can no longer be changed');
        $this->assertSame([1, 10.0], $this->entriesAndDebt($registration));
    }

    #[WithoutErrorHandler]
    public function testNothingIsCorrectedOnceTheMeetTakesNoMoreChanges(): void
    {
        $registration = $this->enterMarina(['payment' => 'request', 'amount' => '20']);
        $this->letSwimmersCorrect();
        ConnectionManager::get('test')
            ->update('meets', ['registration_change_deadline' => date('Y-m-d H:i:s', strtotime('-1 day'))], ['id' => self::MEET]);

        $this->post('/meet-payments/entries/' . $registration->get('payment_token'), [
            'events' => [$this->eventIds()[1] => ['entered' => '1', 'seed' => '']],
        ]);

        $this->assertFlashMessageContains('can no longer be changed');
        $this->assertSame([2, 20.0], $this->entriesAndDebt($registration));
    }

    /** A card form left open for the old amount would take money the site then refuses. */
    #[WithoutErrorHandler]
    public function testACorrectionClosesThePaymentOpenedForTheOldAmount(): void
    {
        $registration = $this->enterMarina(['payment' => 'request', 'amount' => '20']);
        $events = $this->eventIds();
        $link = (string)$registration->get('payment_token');
        $this->letSwimmersCorrect();
        $this->startFakeStripe();
        try {
            $this->post('/meet-payments/intent/' . $link);
            $this->keepSession();
            $this->post('/meet-payments/entries/' . $link, ['events' => [$events[1] => ['entered' => '1', 'seed' => '']]]);
            $this->keepSession();
            $this->assertSame('canceled', $this->processor->intents['pi_fake1']['status']);
            $this->assertSame([1, 10.0], $this->entriesAndDebt($registration));

            $this->post('/meet-payments/intent/' . $link);
            $this->keepSession();
            $this->assertSame(1000, $this->processor->intents['pi_fake2']['amount']);
            $this->processor->intents['pi_fake2']['status'] = 'processing';
            $this->post('/meet-payments/entries/' . $link, ['events' => [$events[2] => ['entered' => '1', 'seed' => '']]]);
            $this->keepSession();
            $this->assertResponseContains('under way');
            $this->post('/meet-payments/intent/' . $link);
            $this->assertCount(2, $this->processor->intents, 'nor is a second payment opened');
        } finally {
            $this->stopFakeStripe();
        }
    }

    /** A test meet's page is closed to members, but one the club enters must be able to pay for it. */
    #[WithoutErrorHandler]
    public function testAMemberEnteredInATestMeetPaysForItOnTheSandbox(): void
    {
        $this->prepareMeet();
        ConnectionManager::get('test')->update('meets', ['is_test' => 1], ['id' => self::MEET]);
        $registration = $this->enterMarina(['payment' => 'request', 'amount' => '20']);
        $link = (string)$registration->get('payment_token');
        $member = TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER);

        $this->startFakeStripe();
        try {
            $this->liveSiteWithASandbox();
            foreach ([null, $member] as $who) {
                $this->session(['Auth' => $who]);
                $this->get('/meet-payments/pay/' . $link);
                $this->assertResponseOk();
                $this->assertResponseContains('4242 4242 4242 4242');
            }
            $this->post('/meet-payments/intent/' . $link);
            $this->assertSame(['sk_test_rehearsal_not_real'], $this->keysAskedFor('/v1/payment_intents'));
            $intent = (string)array_key_first($this->processor->intents);
            $this->payIntent($intent);
            $this->get('/meet-payments/done/' . $link . '?payment_intent=' . $intent);
            $this->assertRedirectContains('/meet-payments/pay/' . $link);
            $this->get('/meet-payments/pay/' . $link);
            $this->assertResponseContains('Thank you');
        } finally {
            $this->stopFakeStripe();
        }

        // The meet's page is closed to them, so what they are emailed leads to their own link.
        $paid = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->get($registration->get('id'));
        $tokens = (new EmailTokenBuilder())->build('MeetSwimmerRegistrations', $paid, 'en');
        $this->assertStringEndsWith('/meet-payments/pay/' . $link, $tokens['meet.view_url']);
    }

    private function letSwimmersCorrect(): void
    {
        $settings = TableRegistry::getTableLocator()->get('SiteSettings');
        $settings->saveOrFail($settings->newEntity(['setting_key' => EntryCorrections::SETTING, 'setting_value' => '1']));
        // The meet's own dates are past.
        ConnectionManager::get('test')
            ->update('meets', ['registration_change_deadline' => date('Y-m-d H:i:s', strtotime('+1 day'))], ['id' => self::MEET]);
    }

    /** @return array<int, int> The meet's events, by the host's number. */
    private function eventIds(): array
    {
        return TableRegistry::getTableLocator()->get('MeetSessionEvents')->find()
            ->innerJoin(['ms' => 'meet_sessions'], ['ms.id = MeetSessionEvents.meet_session_id'])
            ->where(['ms.meet_id' => self::MEET])
            ->all()->combine('event_number', 'id')->toArray();
    }

    /** @return array{int, float} */
    private function entriesAndDebt(EntityInterface $registration): array
    {
        $now = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')
            ->get($registration->get('id'), contain: ['MeetRegistrationEvents']);

        return [count($now->get('meet_registration_events')), (float)$now->get('total_amount')];
    }

    /**
     * Marina entered by the club in the two events she can swim.
     *
     * @param array<string, string> $payment
     */
    private function enterMarina(array $payment): EntityInterface
    {
        $this->prepareMeet();
        $events = TableRegistry::getTableLocator()->get('MeetSessionEvents')->find()
            ->innerJoin(['ms' => 'meet_sessions'], ['ms.id = MeetSessionEvents.meet_session_id'])
            ->where(['ms.meet_id' => self::MEET])
            ->all()->combine('event_number', 'id')->toArray();
        $this->post('/admin/meet/entry-files/swimmer/' . self::MEET . '/' . self::MEMBER, $payment + ['events' => [
            $events[1] => ['entered' => '1', 'seed' => ''],
            $events[2] => ['entered' => '1', 'seed' => ''],
        ]]);
        $this->keepSession();
        $this->assertRedirectContains('/admin/meet/entry-files/entries/' . self::MEET);

        return TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->find()
            ->innerJoinWith('MeetSwimmers', fn($q) => $q->where(['MeetSwimmers.user_id' => self::MEMBER]))
            ->firstOrFail();
    }

    /** The meet with the host's events, Marina a member, and host fees of 5 + 10 an event. */
    private function prepareMeet(): void
    {
        if (!TableRegistry::getTableLocator()->get('Meets')->exists(['Meets.id' => self::MEET])) {
            $this->insertMeet('2026-11-14 08:00:00', '2026-11-15 17:00:00');
            $this->post('/admin/meet/entry-files/import-events/' . self::MEET, ['files' => [self::upload(self::ev3(), 'Meet Events.ev3')]]);
            $this->keepSession();
            $this->insertMember();
            $c = ConnectionManager::get('test');
            // The books file money by payment type, found by code; fixed ids, as types are cached by code.
            foreach (['stripe' => 97301, 'etransfer' => 97302] as $code => $id) {
                if (!$c->selectQuery('id', 'payment_types')->where(['code' => $code])->execute()->fetch()) {
                    $this->ensure('payment_types', [['id' => $id, 'code' => $code, 'is_system_type' => 1]]);
                }
            }
            $c->deleteQuery('meet_fees')->where(['meet_id' => self::MEET])->execute();
            foreach (['base' => 5, 'per_event' => 10] as $type => $amount) {
                $c->insert('meet_fees', ['meet_id' => self::MEET, 'fee_type' => $type, 'amount' => $amount]);
            }
        }
    }

    private function insertMember(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('users', [
            'id' => self::MEMBER, 'username' => 'marina-test', 'email' => 'marina@example.test', 'password' => 'x',
            'role' => 'user', 'is_superuser' => 0, 'active' => 1, 'first_name' => 'Marina', 'last_name' => 'Testeuse',
            'date_of_birth' => '2000-05-01', 'swim_gender_id' => 2, 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('seasons', ['id' => self::SEASON, 'start_date' => '2026-09-01', 'end_date' => '2027-08-31']);
        $c->insert('season_memberships', [
            'id' => '9c730000-0000-4000-8000-0000000000a1', 'user_id' => self::MEMBER, 'season_id' => self::SEASON,
            // As the site leaves them: neither flag set.
            'is_complete' => 1, 'is_cancelled' => 0, 'is_coach_membership' => null, 'wizard_step' => 0,
        ]);
    }

    /**
     * What the last request left in the session, for the next, as a browser would keep it.
     *
     * Read from `$_SESSION`, not the harness's session object: Cake closes the session after each
     * request, and reopening it on the command line starts it empty. (A request that sets a flash
     * message happens to write it all back first, which is why the redirects alone would pass.)
     */
    private function keepSession(): void
    {
        $this->session((array)($_SESSION ?? []));
    }

    private static function ev3(): string
    {
        return str_replace('Riverbend Fall Open;', self::NAME . ';', MeetEventsFileTest::EV3);
    }

    private static function zip(bool $withDocument = false): string
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('Meet Events.ev3', self::ev3());
        $zip->addFromString('Meet Events.hyv', MeetEventsFileTest::HYV);
        if ($withDocument) {
            $zip->addFromString('Meet Package.pdf', "%PDF-1.4\n%%EOF\n");
        }
        $zip->close();
        $bytes = (string)file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    private static function upload(string $bytes, string $name): UploadedFile
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $bytes);
        rewind($handle);

        return new UploadedFile($handle, strlen($bytes), UPLOAD_ERR_OK, $name, 'application/octet-stream');
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function ensure(string $table, array $rows): void
    {
        $c = ConnectionManager::get('test');
        foreach ($rows as $row) {
            if (!$c->selectQuery('id', $table)->where(['id' => $row['id']])->execute()->fetch()) {
                $c->insert($table, $row);
                $this->added[$table][] = (int)$row['id'];
            }
        }
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->delete('site_settings', ['setting_key' => EntryCorrections::SETTING]);
        $meetIds = array_column($c->selectQuery('foreign_key', 'content_translations')
            ->where(['model' => 'Meets', 'field' => 'name', 'content' => self::NAME])->execute()->fetchAll('num'), 0);
        $meetIds[] = self::MEET;
        $sessionIds = array_column($c->selectQuery('id', 'meet_sessions')->where(['meet_id IN' => $meetIds])->execute()->fetchAll('num'), 0);
        if ($sessionIds) {
            $c->deleteQuery('meet_session_events')->where(['meet_session_id IN' => $sessionIds])->execute();
            $c->deleteQuery('meet_sessions')->where(['id IN' => $sessionIds])->execute();
        }
        foreach (['meet_rule_groups', 'meet_fees'] as $table) {
            $c->deleteQuery($table)->where(['meet_id IN' => $meetIds])->execute();
        }
        // The host's files, and their copies on disk: deleted one by one, so each takes its folder.
        $files = TableRegistry::getTableLocator()->get('MeetFiles');
        foreach ($files->find()->where(['meet_id IN' => $meetIds])->all() as $file) {
            $files->delete($file);
        }
        $swimmerIds = array_column($c->selectQuery('id', 'meet_swimmers')->where(['meet_id IN' => $meetIds])->execute()->fetchAll('num'), 0);
        if ($swimmerIds) {
            $registrationIds = array_column($c->selectQuery('id', 'meet_swimmer_registrations')
                ->where(['meet_swimmer_id IN' => $swimmerIds])->execute()->fetchAll('num'), 0);
            if ($registrationIds) {
                $notes = array_map(fn($id) => 'meet_registration:' . $id, $registrationIds);
                $paymentIds = array_column($c->selectQuery('id', 'payments')->where(['notes IN' => $notes])->execute()->fetchAll('num'), 0);
                if ($paymentIds) {
                    $c->deleteQuery('payment_items')->where(['payment_id IN' => $paymentIds])->execute();
                    $c->deleteQuery('payments')->where(['id IN' => $paymentIds])->execute();
                }
                $c->deleteQuery('meet_registration_events')->where(['meet_swimmer_registration_id IN' => $registrationIds])->execute();
                $c->deleteQuery('meet_swimmer_registrations')->where(['id IN' => $registrationIds])->execute();
            }
            $c->deleteQuery('meet_swimmers')->where(['id IN' => $swimmerIds])->execute();
        }
        $c->deleteQuery('season_memberships')->where(['user_id' => self::MEMBER])->execute();
        $c->deleteQuery('seasons')->where(['id' => self::SEASON])->execute();
        $c->deleteQuery('users')->where(['id' => self::MEMBER])->execute();
        $c->deleteQuery('content_translations')->where(['model' => 'Meets', 'foreign_key IN' => $meetIds])->execute();
        $c->deleteQuery('meets')->where(['id IN' => $meetIds])->execute();
        $c->deleteQuery('users')->where(['id' => self::ADMIN])->execute();
        $c->deleteQuery('site_settings')->where(['setting_key' => 'locales'])->execute();
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
