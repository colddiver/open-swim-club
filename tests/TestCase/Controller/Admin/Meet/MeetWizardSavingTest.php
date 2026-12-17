<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Meet;

use App\Service\MeetEntries\MeetPackage;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The meet wizards save everything or nothing, and say what stopped them.
 *
 * Each step's rows were saved one by one, unchecked: one refused was left out of the meet, and the page
 * said the meet was saved. The editor had already deleted the fees and rules it was to replace.
 */
class MeetWizardSavingTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const MEET = 99101;
    private const COURSE = 99101;
    private const STROKE = 99101;
    private const EVENT = 99101;
    private const ADMIN = '9cb95100-0000-4000-8000-000000000001';
    private const NEW_WIZARD = '/admin/meet/meets/wizard/';
    private const EDITOR = '/admin/meet/meets/edit-wizard/' . self::MEET . '/';

    /**
     * @var list<string>
     */
    private array $folders = [];

    /**
     * @var array<string, list<int>>
     */
    private array $added = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $this->ensure('place_types', ['id' => 1]);
        $this->ensure('swim_genders', ['id' => 1, 'applies_to_individuals' => 1, 'applies_to_events' => 1]);
        $this->ensure('swim_event_types', ['id' => 1]);
        $this->ensure('swim_event_types', ['id' => 2]);
        $this->ensure('swim_relay_sizes', ['id' => 1, 'team_size' => 4]);
        $this->ensure('swim_relay_sizes', ['id' => 2, 'team_size' => 8]);
        $c->insert('swim_courses', ['id' => self::COURSE, 'distance' => 50]);
        $c->insert('swim_strokes', ['id' => self::STROKE, 'code' => 'FR']);
        $c->insert('swim_event_definitions', [
            'id' => self::EVENT, 'swim_event_type_id' => 1, 'swim_stroke_id' => self::STROKE, 'distance' => 50,
            'is_custom_distance' => 0, 'is_relay' => 0,
        ]);
        $c->insert('swim_events', ['id' => self::EVENT, 'swim_event_definition_id' => self::EVENT, 'swim_gender_id' => 1]);
        $c->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 0, 'has_club_registration' => 0, 'place_type_id' => 1,
            'swim_course_id' => self::COURSE, 'start_datetime' => '2027-02-13 07:30:00',
            'end_datetime' => '2027-02-14 12:00:00', 'is_published' => 1, 'age_rule' => 'age_on_dec31',
            'manager_name' => 'Before',
        ]);
        $c->insert('meet_sessions', [
            'id' => self::MEET, 'meet_id' => self::MEET, 'date' => '2027-02-13', 'start_time' => '09:00:00',
            'swim_course_id' => self::COURSE,
        ]);
        $c->insert('meet_session_events', [
            'id' => self::MEET, 'meet_session_id' => self::MEET, 'swim_event_id' => self::EVENT, 'event_number' => 1,
            'is_open' => 1, 'display_order' => 1,
        ]);
        $c->insert('meet_fees', [
            'id' => self::MEET, 'meet_id' => self::MEET, 'fee_type' => 'per_event', 'amount' => 8.5, 'label' => 'Each swim',
        ]);
        $c->insert('meet_rule_groups', [
            'id' => self::MEET, 'meet_id' => self::MEET, 'rule_type' => 'max_events', 'scope' => 'meet',
            'logic' => 'OR', 'max_allowed' => 4,
        ]);
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'wizard-saving', 'email' => 'wizard-saving@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Wizard', 'last_name' => 'Tester', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        $this->carry([]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->added as $table => $ids) {
            $c->deleteQuery($table)->where(['id IN' => $ids])->execute();
        }
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        foreach ($this->folders as $dir) {
            $path = WWW_ROOT . 'files' . DS . 'meets' . DS . 'meet_package_file' . DS . $dir;
            array_map('unlink', glob($path . DS . '*') ?: []);
            if (is_dir($path)) {
                rmdir($path);
            }
        }
        parent::tearDown();
    }

    // ── A new meet ────────────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testANewMeetKeepsWhatEachStepSaid(): void
    {
        $this->create($this->newMeet());

        $meet = $this->made();
        $this->assertNotNull($meet);
        $this->assertSame(
            ['base' => null, 'late' => 'After the deadline'],
            $this->fees($meet->id),
            'the label a fee was given is what swimmers see on the bill',
        );
        $session = $this->table('MeetSessions')->find()->where(['MeetSessions.meet_id' => $meet->id])->firstOrFail();
        $this->assertSame(self::COURSE, $session->swim_course_id);
        $this->assertSame(1, $this->table('MeetSessionEvents')->find()->where(['meet_session_id' => $session->id])->count());
        $this->assertSame(1, $this->table('MeetRuleGroups')->find()->where(['meet_id' => $meet->id])->count());
    }

    #[WithoutErrorHandler]
    public function testANewMeetWithAFeeThatCannotBeSavedIsNotMade(): void
    {
        $data = $this->newMeet();
        $data['step7']['fees'][0]['label'] = str_repeat('x', 201);

        $this->create($data);

        $this->assertNull($this->made(), 'not a meet short of a fee');
        $this->assertRedirectContains(self::NEW_WIZARD . '7');
        $this->assertFlashMessageContains('Nothing was saved');
        $this->assertSame('wizard-saving', $_SESSION['MeetWizard']['step1']['manager_name'] ?? null, 'what was typed is kept');
    }

    /** The database refuses some rows itself, with an exception and not a message. */
    #[WithoutErrorHandler]
    public function testANewMeetAtAPoolThatIsGoneIsNotMade(): void
    {
        $data = $this->newMeet();
        $data['step2']['sessions'][0]['place_id'] = '999999';

        $this->create($data);

        $this->assertNull($this->made());
        $this->assertRedirectContains(self::NEW_WIZARD . '2');
        $this->assertFlashMessageContains('Nothing was saved');
    }

    #[WithoutErrorHandler]
    public function testANewMeetWithAnEventThatIsGoneIsNotMade(): void
    {
        $data = $this->newMeet();
        $data['step3']['assignments'][0]['swim_event_id'] = '999999';

        $this->create($data);

        $this->assertNull($this->made());
        $this->assertRedirectContains(self::NEW_WIZARD . '3');
        $this->assertFlashMessageContains('Nothing was saved');
    }

    /** BUG-67: a session with no course was a 25 m one. */
    #[WithoutErrorHandler]
    public function testASessionWithNoCourseTakesTheMeets(): void
    {
        $data = $this->newMeet();
        $data['step2']['sessions'][0]['swim_course_id'] = '';

        $this->create($data);

        $meet = $this->made();
        $this->assertNotNull($meet);
        $session = $this->table('MeetSessions')->find()->where(['MeetSessions.meet_id' => $meet->id])->firstOrFail();
        $this->assertSame(self::COURSE, $session->swim_course_id);
    }

    #[WithoutErrorHandler]
    public function testACourseNobodyChoseIsAskedFor(): void
    {
        $data = $this->newMeet();
        $data['step1']['swim_course_id'] = '';
        $data['step2']['sessions'][0]['swim_course_id'] = '';

        $this->create($data);

        $this->assertNull($this->made());
        $this->assertRedirectContains(self::NEW_WIZARD . '2');
        $this->assertFlashMessageContains('course');
    }

    // ── The editor ────────────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testTheEditorKeepsAFeesLabel(): void
    {
        $this->open();

        $this->post(self::EDITOR . '8', ['_wizard_action' => 'save']);

        $this->assertFlashMessageContains('The meet has been updated successfully.');
        $this->assertSame(['per_event' => 'Each swim'], $this->fees(self::MEET));
    }

    /** BUG-29: the fees and rules were deleted first, and what could not be saved again was lost. */
    #[WithoutErrorHandler]
    public function testAnEditThatCannotBeSavedChangesNothing(): void
    {
        $this->open();
        $step1 = ['manager_name' => 'After'] + $_SESSION['MeetWizardEdit'][self::MEET]['step1'];
        $this->post(self::EDITOR . '1', ['_wizard_action' => 'next'] + $step1);
        $this->carry((array)$_SESSION);
        $this->post(self::EDITOR . '7', ['_wizard_action' => 'next', 'fees' => [
            ['fee_type' => 'per_event', 'amount' => '9.00', 'label' => str_repeat('x', 201)],
        ]]);
        $this->carry((array)$_SESSION);

        $this->post(self::EDITOR . '8', ['_wizard_action' => 'save']);

        $this->assertRedirectContains(self::EDITOR . '7');
        $this->assertFlashMessageContains('Nothing was saved');
        $this->assertSame(['per_event' => 'Each swim'], $this->fees(self::MEET));
        $this->assertTrue($this->table('MeetRuleGroups')->exists(['id' => self::MEET]), 'the same rule, not a copy');
        $this->assertSame('Before', $this->table('Meets')->get(self::MEET)->manager_name);
        $this->assertSame('After', $_SESSION['MeetWizardEdit'][self::MEET]['step1']['manager_name'], 'still there to correct');
    }

    /** BUG-64: a step posted after the sign-in had expired was the only step there was, and was saved so. */
    #[WithoutErrorHandler]
    public function testAStepPostedWithoutTheEditorsCopyIsNotSaved(): void
    {
        $this->post(self::EDITOR . '7', ['_wizard_action' => 'next', 'fees' => [
            ['fee_type' => 'per_event', 'amount' => '9.00', 'label' => ''],
        ]]);

        $this->assertRedirectContains(self::EDITOR . '7');
        $this->assertFlashMessageContains('not saved');
        $copy = $_SESSION['MeetWizardEdit'][self::MEET];
        $this->assertSame('Before', $copy['step1']['manager_name'] ?? null, 'the meet as it is');
        $this->assertSame('8.50', (string)($copy['step7']['fees'][0]['amount'] ?? ''));
        $this->carry((array)$_SESSION);

        $this->post(self::EDITOR . '8', ['_wizard_action' => 'save']);

        $this->assertSame([self::MEET], $this->table('MeetSessionEvents')->find()
            ->where(['meet_session_id' => self::MEET])->all()->extract('id')->toList());
    }

    // ── Events made from the wizard ───────────────────────────────────────────

    /** BUG-63: the distance as it was typed was dropped, and only the metres were left. */
    #[WithoutErrorHandler]
    public function testAnOpenWaterEventKeepsTheDistanceAsTyped(): void
    {
        $made = $this->makeEvent([
            'distance' => '10000', 'is_relay' => '0', 'event_type_id' => '2',
            'custom_distance_original' => '10', 'custom_distance_unit' => 'km',
        ]);

        $this->assertStringStartsWith('10 km', $made['events'][0]['label']);
        $event = $this->table('SwimEvents')->get($made['events'][0]['id'], contain: ['SwimEventDefinitions', 'SwimGenders']);
        $this->assertSame('10.00', (string)$event->custom_distance_original);
        $this->assertSame('km', $event->custom_distance_unit);
        $this->assertSame('10000.00', (string)$event->custom_distance_in_metres);
        $this->assertStringStartsWith('10 km', $event->label, 'and on the pages that name the event');
    }

    /** Open water is swum freestyle, which was looked for by its English name: in French, no event could be made. */
    #[WithoutErrorHandler]
    public function testFreestyleIsKnownByItsCode(): void
    {
        ConnectionManager::get('test')->insert('content_translations', [
            'model' => 'SwimStrokes', 'foreign_key' => self::STROKE, 'field' => 'name', 'locale' => 'en',
            'content' => 'Style libre',
        ]);
        $this->carry(['MeetWizard' => $this->newMeet()]);

        $this->get(self::NEW_WIZARD . '3');

        $this->assertResponseOk();
        $this->assertResponseRegExp('/freestyleStrokeId\s*=\s*\d+/');
    }

    #[WithoutErrorHandler]
    public function testARelayOfEightIsNotGivenAsTheRelayOfFour(): void
    {
        $relay = ['distance' => '400', 'is_relay' => '1', 'event_type_id' => '1'];
        $four = $this->makeEvent($relay + ['relay_size_id' => '1']);
        $eight = $this->makeEvent($relay + ['relay_size_id' => '2']);

        $this->assertCount(1, $four['events']);
        $this->assertStringContainsString('4 swimmers', $eight['error'] ?? '');
        $this->assertStringContainsString('400m', $this->makeEvent($relay + ['relay_size_id' => '1'])['events'][0]['label']);
    }

    #[WithoutErrorHandler]
    public function testARelaysSizeAndAnEventsKindAreNotGuessed(): void
    {
        $noSize = $this->makeEvent(['distance' => '400', 'is_relay' => '1', 'event_type_id' => '1']);
        $noKind = $this->makeEvent(['distance' => '400', 'is_relay' => '0']);

        $this->assertArrayHasKey('error', $noSize);
        $this->assertArrayHasKey('error', $noKind);
        $this->assertSame(0, $this->table('SwimEventDefinitions')->find()
            ->where(['swim_stroke_id' => self::STROKE, 'distance' => 400])->count());
    }

    // ── The meet's document ───────────────────────────────────────────────────

    /** BUG-93: deleting either meet empties the folder, and takes the other's document with it. */
    #[WithoutErrorHandler]
    public function testADocumentIsOneMeetsOnly(): void
    {
        [$dir, $file] = (array)MeetPackage::storeDocument('package.pdf', 'pdf', "%PDF-1.4\nwizard saving");
        $this->folders[] = $dir;
        $data = $this->newMeet();
        $data['step1'] = ['_pkg_dir' => $dir, '_pkg_file' => $file] + $data['step1'];
        $this->carry(['MeetPackageUploads' => [$dir]]);
        $this->create($data);
        $first = $this->made();
        $this->assertSame($dir, $first?->meet_package_dir);

        // The browser's back button, and the same step 1 posted again.
        $this->carry(['MeetPackageUploads' => [$dir]]);
        $this->create($data);

        $second = $this->table('Meets')->find()
            ->where(['Meets.manager_name' => 'wizard-saving', 'Meets.id !=' => $first->id])
            ->firstOrFail();
        $this->assertNull($second->meet_package_dir);
        $this->assertFalse($this->table('MeetFiles')->exists(['meet_id' => $second->id]));
        $this->assertFlashMessageContains('belongs to another meet');
    }

    // ── helpers ───────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    private function newMeet(): array
    {
        return [
            'step1' => [
                '_translations' => ['en' => ['name' => 'Wizard Saving Meet']], 'place_type_id' => '1',
                'is_externally_hosted' => '0', 'has_club_registration' => '0', 'start_datetime' => '2027-02-13T08:00',
                'end_datetime' => '2027-02-14T18:00', 'registration_deadline' => '', 'registration_change_deadline' => '',
                'manager_name' => 'wizard-saving', 'manager_email' => '', 'age_rule' => 'age_on_dec31',
                'age_rule_date' => '', 'place_id' => '', 'swim_course_id' => (string)self::COURSE,
                'base_swimmer_fee' => '20',
            ],
            'step2' => ['sessions' => [[
                '_translations' => ['en' => ['name' => 'Morning']], 'swim_course_id' => (string)self::COURSE,
                'date' => '2027-02-13', 'start_time' => '09:00', 'end_time' => '', 'warm_up_start_time' => '',
                'warm_up_end_time' => '', 'place_id' => '', 'lanes' => '[]',
            ]]],
            'step3' => ['assignments' => [[
                'session_index' => '0', 'swim_event_id' => (string)self::EVENT, 'event_number' => '1',
                'is_open' => '1', 'sort_order' => '1',
            ]]],
            'step4' => ['rules' => [[
                'rule_type' => 'max_events', 'scope' => 'meet', 'logic' => 'OR', 'max_allowed' => '3', 'description' => '',
            ]]],
            'step7' => ['fees' => [['fee_type' => 'late', 'amount' => '5', 'label' => 'After the deadline']]],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function create(array $data): void
    {
        $this->carry(['MeetWizard' => $data] + $this->carried);
        $this->post(self::NEW_WIZARD . '8', ['_wizard_action' => 'create']);
    }

    private function open(): void
    {
        $this->get(self::EDITOR . '1');
        $this->assertResponseOk();
        $this->carry((array)$_SESSION);
    }

    /**
     * @param array<string, string> $fields
     * @return array<string, mixed>
     */
    private function makeEvent(array $fields): array
    {
        $this->carry([]);
        $this->post('/admin/meet/meets/wizard-event-create', $fields + [
            'stroke_id' => (string)self::STROKE, 'gender_ids' => ['1'],
        ]);

        return (array)json_decode((string)$this->_response->getBody(), true);
    }

    /**
     * @var array<string, mixed>
     */
    private array $carried = [];

    /**
     * @param array<string, mixed> $session
     */
    private function carry(array $session): void
    {
        $this->carried = $session;
        $this->session(['Auth' => $this->table('Users')->get(self::ADMIN)] + $session);
        $this->enableCsrfToken();
    }

    private function made(): ?object
    {
        return $this->table('Meets')->find()->where(['Meets.manager_name' => 'wizard-saving'])->first();
    }

    /**
     * @return array<string, string|null> Label by type.
     */
    private function fees(int $meetId): array
    {
        return $this->table('MeetFees')->find()->where(['meet_id' => $meetId])->orderBy(['fee_type' => 'ASC'])->all()
            ->combine('fee_type', 'label')->toArray();
    }

    private function table(string $name): Table
    {
        return TableRegistry::getTableLocator()->get($name);
    }

    private function ensure(string $table, array $row): void
    {
        $c = ConnectionManager::get('test');
        if (!$c->selectQuery('id', $table)->where(['id' => $row['id']])->execute()->fetch()) {
            $c->insert($table, $row);
            $this->added[$table][] = (int)$row['id'];
        }
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $ids = fn(string $table, array $where): array => array_merge([self::MEET], array_map(
            intval(...),
            array_column($c->selectQuery('id', $table)->where($where)->execute()->fetchAll('assoc'), 'id'),
        ));
        $meets = $ids('meets', ['manager_name' => 'wizard-saving']);
        $sessions = $ids('meet_sessions', ['meet_id IN' => $meets]);
        foreach (['Meets' => $meets, 'MeetSessions' => $sessions] as $model => $keys) {
            $c->deleteQuery('content_translations')->where(['model' => $model, 'foreign_key IN' => $keys])->execute();
        }
        $c->deleteQuery('meet_session_events')->where(['meet_session_id IN' => $sessions])->execute();
        foreach (['meet_sessions', 'meet_fees', 'meet_rule_groups', 'meet_files'] as $table) {
            $c->deleteQuery($table)->where(['meet_id IN' => $meets])->execute();
        }
        $c->deleteQuery('meets')->where(['id IN' => $meets])->execute();
        $definitions = $ids('swim_event_definitions', ['swim_stroke_id' => self::STROKE]);
        $c->deleteQuery('swim_events')->where(['swim_event_definition_id IN' => $definitions])->execute();
        $c->deleteQuery('swim_event_definitions')->where(['id IN' => $definitions])->execute();
        $c->delete('swim_strokes', ['id' => self::STROKE]);
        $c->delete('content_translations', ['model' => 'SwimStrokes', 'foreign_key' => self::STROKE]);
        $c->delete('swim_courses', ['id' => self::COURSE]);
        $c->delete('users', ['id' => self::ADMIN]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
