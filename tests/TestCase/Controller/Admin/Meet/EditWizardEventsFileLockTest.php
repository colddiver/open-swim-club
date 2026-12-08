<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Meet;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The edit wizard does not save over age groups it cannot show.
 *
 * Its event screen keeps one event per swim event in each session, and saving rebuilds the
 * sessions from that screen. A meet read from the host's events file can hold the same swim event
 * twice in a session -- the 25 fly for girls 8 and under (1A) and for girls 9-10 (1C) -- and a save
 * would keep one and lose the other. So such a meet's sessions are locked, and the wizard says why.
 */
class EditWizardEventsFileLockTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const MEET = 97601;
    private const SESSION = 97601;
    private const EVENT = 97601;
    private const OTHER_EVENT = 97602;
    private const ADMIN = '9c760000-0000-4000-8000-000000000001';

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
        $this->ensure('swim_genders', [['id' => 2, 'applies_to_individuals' => 1, 'applies_to_events' => 1]]);
        $this->ensure('swim_strokes', [['id' => 4, 'code' => 'FL']]);
        $this->ensure('swim_courses', [['id' => 1, 'distance' => 25]]);
        $this->ensure('place_types', [['id' => 1]]);
        $c->insert('swim_event_definitions', ['id' => self::EVENT, 'swim_event_type_id' => 1, 'swim_stroke_id' => 4, 'distance' => 25, 'is_custom_distance' => 0, 'is_relay' => 0]);
        $c->insert('swim_events', ['id' => self::EVENT, 'swim_event_definition_id' => self::EVENT, 'swim_gender_id' => 2]);
        // A second swim event, so that an event read from the file does not by itself lock the sessions.
        $c->insert('swim_event_definitions', ['id' => self::OTHER_EVENT, 'swim_event_type_id' => 1, 'swim_stroke_id' => 4, 'distance' => 50, 'is_custom_distance' => 0, 'is_relay' => 0]);
        $c->insert('swim_events', ['id' => self::OTHER_EVENT, 'swim_event_definition_id' => self::OTHER_EVENT, 'swim_gender_id' => 2]);
        $c->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 1, 'has_club_registration' => 1, 'swim_course_id' => 1,
            'start_datetime' => '2026-12-12 07:30:00', 'end_datetime' => '2026-12-12 12:00:00',
            'is_published' => 0, 'age_rule' => 'age_on_start_date', 'place_type_id' => 1,
        ]);
        $c->insert('meet_sessions', ['id' => self::SESSION, 'meet_id' => self::MEET, 'date' => '2026-12-12', 'swim_course_id' => 1]);
        $c->insert('meet_session_events', ['id' => 97601, 'meet_session_id' => self::SESSION, 'swim_event_id' => self::EVENT, 'event_number' => 1, 'event_letter' => 'A', 'age_max' => 8, 'is_open' => 1, 'display_order' => 1]);
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'wizard-lock-admin', 'email' => 'wizard-lock-admin@example.test', 'password' => 'x',
            'role' => 'superuser', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Wizard', 'last_name' => 'Tester', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');

        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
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
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testOneAgeGroupOfASwimEventLeavesTheWizardOpen(): void
    {
        $this->get('/admin/meet/meets/edit-wizard/' . self::MEET . '/3');

        $this->assertResponseOk();
        $this->assertResponseNotContains('Event assignments are locked');
    }

    #[WithoutErrorHandler]
    public function testTwoAgeGroupsOfOneSwimEventLockItAndSayWhy(): void
    {
        ConnectionManager::get('test')->insert('meet_session_events', [
            'id' => 97602, 'meet_session_id' => self::SESSION, 'swim_event_id' => self::EVENT,
            'event_number' => 1, 'event_letter' => 'C', 'age_min' => 9, 'age_max' => 10, 'is_open' => 1, 'display_order' => 1,
        ]);

        $this->get('/admin/meet/meets/edit-wizard/' . self::MEET . '/3');

        $this->assertResponseOk();
        $this->assertResponseContains('Event assignments are locked');
        $this->assertResponseContains('came from the host’s meet events file');
        $this->assertResponseNotContains('Swimmer registrations exist for this meet');
    }

    /**
     * The defect: the editor was opened, the host's file was read into the meet, and the editor's
     * save rebuilt the sessions from the copy it opened with -- deleting every event the file added.
     */
    #[WithoutErrorHandler]
    public function testASaveFromACopyOpenedBeforeTheEventsWereReadIsRefused(): void
    {
        $this->get('/admin/meet/meets/edit-wizard/' . self::MEET . '/1');
        $this->assertResponseOk();
        $this->keepSession();

        $this->eventReadFromTheFile();

        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->post('/admin/meet/meets/edit-wizard/' . self::MEET . '/8', ['_wizard_action' => 'save']);

        $this->assertRedirectContains('/admin/meet/meets/edit-wizard/' . self::MEET . '/1');
        $this->assertFlashMessage('This meet was changed somewhere else after you opened it here, so your changes were not saved. It is shown again as it is now; make them again.');
        $this->assertTrue(
            TableRegistry::getTableLocator()->get('MeetSessionEvents')->exists(['id' => 97603]),
            'the event read from the file must survive the old copy',
        );
    }

    #[WithoutErrorHandler]
    public function testOpeningAnOutOfDateCopySaysSoAndShowsTheMeetAsItIs(): void
    {
        $this->get('/admin/meet/meets/edit-wizard/' . self::MEET . '/1');
        $this->keepSession();

        $this->eventReadFromTheFile();
        $this->get('/admin/meet/meets/edit-wizard/' . self::MEET . '/3');

        $this->assertResponseOk();
        $this->assertResponseContains('This meet was changed somewhere else after you opened it here');
        $copy = (array)($_SESSION['MeetWizardEdit'][self::MEET] ?? []);
        $this->assertStringContainsString('"event_number":"2"', (string)json_encode($copy), 'the reloaded copy should hold event 2');
    }

    /** What reading the host's file does to the meet: an event added under the host's number. */
    private function eventReadFromTheFile(): void
    {
        ConnectionManager::get('test')->insert('meet_session_events', [
            'id' => 97603, 'meet_session_id' => self::SESSION, 'swim_event_id' => self::OTHER_EVENT,
            'event_number' => 2, 'is_open' => 1, 'display_order' => 2,
        ]);
    }

    private function keepSession(): void
    {
        $this->session((array)($_SESSION ?? []));
    }

    /**
     * Insert lookup rows the test database does not have, remembering which were ours.
     *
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
        $c->deleteQuery('meet_session_events')->where(['meet_session_id' => self::SESSION])->execute();
        $c->deleteQuery('meet_sessions')->where(['id' => self::SESSION])->execute();
        $c->deleteQuery('meets')->where(['id' => self::MEET])->execute();
        $c->deleteQuery('swim_events')->where(['id IN' => [self::EVENT, self::OTHER_EVENT]])->execute();
        $c->deleteQuery('swim_event_definitions')->where(['id IN' => [self::EVENT, self::OTHER_EVENT]])->execute();
        $c->deleteQuery('users')->where(['id' => self::ADMIN])->execute();
        $c->deleteQuery('site_settings')->where(['setting_key' => 'locales'])->execute();
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
