<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Meet;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Saving the meet editor changes the meet's sessions; it does not replace them.
 *
 * Until a swimmer had registered, every save deleted the sessions and made them again. The database
 * took each session's volunteers, and each event's relay teams, with it.
 */
class EditWizardKeepsSessionsTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const BLOCK = 98201;
    private const SECOND = 98202;
    private const ADMIN = '9c982000-0000-4000-8000-000000000001';
    private const WIZARD = '/admin/meet/meets/edit-wizard/' . self::BLOCK . '/';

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
        $this->ensure('swim_genders', ['id' => 2, 'applies_to_individuals' => 1, 'applies_to_events' => 1]);
        $this->ensure('swim_strokes', ['id' => 4, 'code' => 'FL']);
        $this->ensure('swim_courses', ['id' => 1, 'distance' => 25]);
        $this->ensure('place_types', ['id' => 1]);
        $c->insert('meet_roles', ['id' => self::BLOCK]);
        foreach ([self::BLOCK => 25, self::SECOND => 50] as $id => $distance) {
            $c->insert('swim_event_definitions', ['id' => $id, 'swim_event_type_id' => 1, 'swim_stroke_id' => 4, 'distance' => $distance, 'is_custom_distance' => 0, 'is_relay' => 0]);
            $c->insert('swim_events', ['id' => $id, 'swim_event_definition_id' => $id, 'swim_gender_id' => 2]);
        }
        $c->insert('meets', [
            'id' => self::BLOCK, 'is_externally_hosted' => 0, 'has_club_registration' => 0, 'swim_course_id' => 1,
            'start_datetime' => '2027-02-13 07:30:00', 'end_datetime' => '2027-02-14 12:00:00',
            'is_published' => 1, 'age_rule' => 'age_on_start_date', 'place_type_id' => 1,
        ]);
        foreach ([self::BLOCK => '2027-02-13', self::SECOND => '2027-02-14'] as $id => $date) {
            $c->insert('meet_sessions', [
                'id' => $id, 'meet_id' => self::BLOCK, 'date' => $date, 'start_time' => '09:00:00', 'swim_course_id' => 1,
            ]);
            foreach (['name' => 'Session ' . $id, 'event_notes' => 'Notes ' . $id] as $field => $text) {
                $c->insert('content_translations', [
                    'model' => 'MeetSessions', 'foreign_key' => $id, 'field' => $field, 'locale' => 'en', 'content' => $text,
                ]);
            }
            $c->insert('meet_session_events', [
                'id' => $id, 'meet_session_id' => $id, 'swim_event_id' => $id, 'event_number' => $id - 98200,
                'age_max' => 8, 'is_open' => 1, 'display_order' => 1,
            ]);
            $c->insert('meet_volunteer_assignments', [
                'id' => $id, 'meet_volunteer_id' => self::BLOCK, 'meet_session_id' => $id, 'meet_role_id' => self::BLOCK,
            ]);
        }
        $c->insert('meet_session_role_requirements', ['id' => self::BLOCK, 'meet_session_id' => self::BLOCK, 'meet_role_id' => self::BLOCK, 'required_count' => 4]);
        $c->insert('meet_volunteers', [
            'id' => self::BLOCK, 'meet_id' => self::BLOCK, 'first_name' => 'Alex', 'last_name' => 'Timer', 'email' => 'timer@example.test',
        ]);
        $c->insert('meet_relay_teams', ['id' => self::BLOCK, 'meet_session_event_id' => self::BLOCK, 'team_name' => 'A']);
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'wizard-keeps', 'email' => 'wizard-keeps@example.test', 'password' => 'x',
            'role' => 'user', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Wizard', 'last_name' => 'Tester', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->enableCsrfToken();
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

    /** BUG-04: opened and saved, nothing changed. */
    #[WithoutErrorHandler]
    public function testASaveThatChangesNothingKeepsVolunteersAndRelayTeams(): void
    {
        $this->open(1);

        $this->saveWizard();

        $this->assertSame([self::BLOCK, self::SECOND], $this->ids('MeetVolunteerAssignments'));
        $this->assertSame([self::BLOCK], $this->ids('MeetRelayTeams'));
        $this->assertSame([self::BLOCK, self::SECOND], $this->ids('MeetSessions'));
        $this->assertSame([self::BLOCK, self::SECOND], $this->ids('MeetSessionEvents'));
        $event = TableRegistry::getTableLocator()->get('MeetSessionEvents')->get(self::BLOCK);
        $this->assertSame(8, $event->age_max);
        $this->assertSame(
            [4],
            TableRegistry::getTableLocator()->get('MeetSessionRoleRequirements')->find()
                ->where(['meet_session_id' => self::BLOCK])->all()->extract('required_count')->toList(),
        );
    }

    /** The sessions step posted as the page has it, with the first session an hour later. */
    #[WithoutErrorHandler]
    public function testAChangedSessionIsTheSameSession(): void
    {
        $this->open(2);
        $sessions = $this->sessionsOnThePage();
        $sessions[0]['start_time'] = '10:00';
        $sessions[0]['_translations']['en']['name'] = 'Heats';
        $this->sessionsStep($sessions);

        $this->saveWizard();

        $this->assertSame([self::BLOCK, self::SECOND], $this->ids('MeetVolunteerAssignments'));
        $session = TableRegistry::getTableLocator()->get('MeetSessions')->get(self::BLOCK);
        $this->assertSame('10:00', $session->start_time->format('H:i'));
        $this->assertSame('Heats', $session->name);
        $this->assertSame('Notes ' . self::BLOCK, $session->event_notes);
    }

    /** BUG-07: the lanes chosen were left out of the save, so heats were seeded into all of the pool's. */
    #[WithoutErrorHandler]
    public function testTheLanesChosenForASessionAreSaved(): void
    {
        $this->open(2);
        $sessions = $this->sessionsOnThePage();
        $sessions[0]['lanes'] = '[2,3,4]';
        $this->sessionsStep($sessions);

        $this->saveWizard();

        $this->assertSame('[2,3,4]', TableRegistry::getTableLocator()->get('MeetSessions')->get(self::BLOCK)->lanes);
        $this->open(2);
        $this->assertSame('[2,3,4]', $this->sessionsOnThePage()[0]['lanes'], 'and shown again');
    }

    #[WithoutErrorHandler]
    public function testNotesClearedInTheWizardAreCleared(): void
    {
        $this->open(3);
        $step3 = (array)$_SESSION['MeetWizardEdit'][self::BLOCK]['step3'];
        $step3['event_notes'] = [0 => ['en' => ''], 1 => ['en' => 'Notes ' . self::SECOND]];
        $this->post(self::WIZARD . '3', ['_wizard_action' => 'next'] + $step3);
        $this->keepSession();

        $this->saveWizard();

        $this->assertSame('', (string)TableRegistry::getTableLocator()->get('MeetSessions')->get(self::BLOCK)->event_notes);
    }

    #[WithoutErrorHandler]
    public function testARemovedSessionWithVolunteersIsKeptAndSaidSo(): void
    {
        $this->open(2);
        $sessions = $this->sessionsOnThePage();
        unset($sessions[1]);
        $this->sessionsStep($sessions);

        $this->saveWizard();

        $this->assertSame([self::BLOCK, self::SECOND], $this->ids('MeetVolunteerAssignments'));
        $this->assertFlashMessageContains('Session ' . self::SECOND);
    }

    #[WithoutErrorHandler]
    public function testARemovedSessionNobodySignedUpForIsRemovedAndANewOneAdded(): void
    {
        ConnectionManager::get('test')->delete('meet_volunteer_assignments', ['id' => self::SECOND]);
        $this->open(2);
        $sessions = $this->sessionsOnThePage();
        unset($sessions[1]);
        $sessions[2] = ['_translations' => ['en' => ['name' => 'Finals']], 'date' => '2027-02-14'] + $sessions[0];
        $sessions[2]['_db_id'] = '';
        $this->sessionsStep($sessions);

        $this->saveWizard();

        $names = TableRegistry::getTableLocator()->get('MeetSessions')->find()
            ->where(['MeetSessions.meet_id' => self::BLOCK])->orderBy(['MeetSessions.id' => 'ASC'])->all()
            ->extract('name')->toList();
        $this->assertSame(['Session ' . self::BLOCK, 'Finals'], $names);
        $this->assertSame([self::BLOCK], $this->ids('MeetVolunteerAssignments'));
    }

    /** An event taken out of its session goes; one with a relay team entered stays, and the editor says so. */
    #[WithoutErrorHandler]
    public function testARemovedEventGoesUnlessARelayTeamIsEntered(): void
    {
        $this->open(3);
        $step3 = (array)$_SESSION['MeetWizardEdit'][self::BLOCK]['step3'];
        $step3['assignments'] = [];
        $this->post(self::WIZARD . '3', ['_wizard_action' => 'next'] + $step3);
        $this->keepSession();

        $this->saveWizard();

        $this->assertSame([self::BLOCK], $this->ids('MeetSessionEvents'));
        $this->assertSame([self::BLOCK], $this->ids('MeetRelayTeams'));
    }

    /** The id the page carries is the visitor's to write. */
    #[WithoutErrorHandler]
    public function testASessionOfAnotherMeetIsNotTakenOver(): void
    {
        ConnectionManager::get('test')->insert('meets', [
            'id' => self::SECOND, 'is_externally_hosted' => 0, 'has_club_registration' => 0, 'swim_course_id' => 1,
            'start_datetime' => '2027-03-13 07:30:00', 'end_datetime' => '2027-03-14 12:00:00', 'is_published' => 1,
        ]);
        ConnectionManager::get('test')->insert('meet_sessions', ['id' => 98203, 'meet_id' => self::SECOND, 'date' => '2027-03-13']);
        $this->open(2);
        $sessions = $this->sessionsOnThePage();
        $sessions[2] = ['_db_id' => '98203', 'date' => '2027-02-14'] + $sessions[0];
        $this->sessionsStep($sessions);

        $this->saveWizard();

        $other = TableRegistry::getTableLocator()->get('MeetSessions')->get(98203);
        $this->assertSame(self::SECOND, $other->meet_id);
        $this->assertSame('2027-03-13', $other->date->format('Y-m-d'));
    }

    /** The session fields the sessions step really renders, so a field it lost is lost here too. */
    private function sessionsOnThePage(): array
    {
        $html = (string)$this->_response->getBody();
        $html = substr($html, 0, (int)strpos($html, 'id="session-template"'));
        $dom = new DOMDocument();
        $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $pairs = [];
        foreach ((new DOMXPath($dom))->query('//*[starts-with(@name, "sessions[")]') as $field) {
            $value = $field->getAttribute('value');
            if ($field->nodeName === 'select') {
                $value = '';
                foreach ($field->getElementsByTagName('option') as $option) {
                    if ($option->hasAttribute('selected')) {
                        $value = $option->getAttribute('value');
                    }
                }
            }
            $pairs[] = urlencode($field->getAttribute('name')) . '=' . urlencode($value);
        }
        parse_str(implode('&', $pairs), $posted);

        return $posted['sessions'];
    }

    private function open(int $step): void
    {
        $this->get(self::WIZARD . $step);
        $this->assertResponseOk();
        $this->keepSession();
    }

    private function sessionsStep(array $sessions): void
    {
        $this->post(self::WIZARD . '2', ['_wizard_action' => 'next', 'sessions' => $sessions]);
        $this->assertRedirectContains(self::WIZARD . '3');
        $this->keepSession();
    }

    private function saveWizard(): void
    {
        $this->post(self::WIZARD . '8', ['_wizard_action' => 'save']);
        $this->assertFlashMessageContains('The meet has been updated successfully.');
    }

    private function keepSession(): void
    {
        $this->session((array)($_SESSION ?? []));
    }

    /**
     * @return list<int>
     */
    private function ids(string $table): array
    {
        $t = TableRegistry::getTableLocator()->get($table);
        $mine = match ($table) {
            'MeetSessions' => ['meet_id' => self::BLOCK],
            'MeetVolunteerAssignments' => ['meet_volunteer_id' => self::BLOCK],
            'MeetSessionEvents' => ['swim_event_id IN' => [self::BLOCK, self::SECOND]],
            default => ['id' => self::BLOCK],
        };

        return $t->find()->select(['id' => $table . '.id'])->where($mine)->orderBy([$table . '.id' => 'ASC'])
            ->all()->extract('id')->toList();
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
        $sessions = $c->selectQuery('id', 'meet_sessions')->where(['meet_id IN' => [self::BLOCK, self::SECOND]])->execute()->fetchAll('assoc');
        $sessions = array_merge([self::BLOCK, self::SECOND], array_map(intval(...), array_column($sessions, 'id')));
        $c->deleteQuery('content_translations')->where(['model' => 'MeetSessions', 'foreign_key IN' => $sessions])->execute();
        $c->deleteQuery('meet_session_events')->where(['meet_session_id IN' => $sessions])->execute();
        $c->deleteQuery('meet_session_role_requirements')->where(['meet_session_id IN' => $sessions])->execute();
        $c->delete('meet_volunteer_assignments', ['meet_volunteer_id' => self::BLOCK]);
        $c->deleteQuery('meet_sessions')->where(['id IN' => $sessions])->execute();
        $c->delete('meet_roles', ['id' => self::BLOCK]);
        $c->delete('meet_volunteers', ['id' => self::BLOCK]);
        $c->delete('meet_relay_teams', ['id' => self::BLOCK]);
        $c->deleteQuery('meets')->where(['id IN' => [self::BLOCK, self::SECOND]])->execute();
        $c->deleteQuery('swim_events')->where(['id IN' => [self::BLOCK, self::SECOND]])->execute();
        $c->deleteQuery('swim_event_definitions')->where(['id IN' => [self::BLOCK, self::SECOND]])->execute();
        $c->delete('users', ['id' => self::ADMIN]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
