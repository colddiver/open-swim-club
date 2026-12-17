<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Meet;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Who swims when: heats, ages, the psych sheet, relays (BUG-26 to BUG-28, BUG-30 to BUG-32, BUG-66,
 * BUG-67, BUG-75, SEC-62). One pool meet of four lanes, on 14 November 2026, whose ages are on
 * 31 December: an individual 50 in the first session, and in the second another and a mixed relay.
 */
class HeatSheetTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const MEET = 98994;
    private const OTHER_MEET = 98995;
    private const FIRST = 98994;
    private const SECOND = 98995;
    private const ELSEWHERE = 98996;
    private const INDIVIDUAL = 98994;
    private const LATER = 98995;
    private const RELAY = 98996;
    private const TEAM = 98994;
    private const FEMALE = 98992;
    private const MIXED = 98993;
    private const ADMIN = '9cb94000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'heatadmin', 'email' => 'heat@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Heat', 'last_name' => 'Maker',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        foreach ([self::FEMALE => ['Female', 'Féminin', 1], self::MIXED => ['Mixed', 'Mixte', 0]] as $id => $g) {
            $c->insert('swim_genders', ['id' => $id, 'applies_to_individuals' => $g[2], 'applies_to_events' => 1]);
            $this->translate('SwimGenders', $id, 'name', $g[0], $g[1]);
        }
        foreach ([[98991, 9, 10], [98992, 11, 12], [98993, 100, 104]] as [$id, $min, $max]) {
            $c->insert('swim_age_groups', ['id' => $id, 'min_age' => $min, 'max_age' => $max]);
            $this->translate('SwimAgeGroups', $id, 'label', "$min-$max", "$min-$max");
        }
        foreach ([self::INDIVIDUAL => [0, self::FEMALE], self::RELAY => [1, self::MIXED]] as $id => [$relay, $gender]) {
            $c->insert('swim_event_definitions', [
                'id' => $id, 'swim_event_type_id' => 1, 'swim_stroke_id' => 1, 'distance' => 50 + $relay,
                'is_custom_distance' => 0, 'is_relay' => $relay,
            ]);
            $c->insert('swim_events', [
                'id' => $id, 'swim_event_definition_id' => $id, 'swim_gender_id' => $gender,
            ]);
        }
        foreach ([self::MEET, self::OTHER_MEET] as $id) {
            $c->insert('meets', [
                'id' => $id, 'is_externally_hosted' => 0, 'has_club_registration' => 0, 'swim_course_id' => 1,
                'place_type_id' => 1, 'age_rule' => 'age_on_dec31', 'is_published' => 1,
                'start_datetime' => '2026-11-14 08:00:00', 'end_datetime' => '2026-11-15 18:00:00',
            ]);
        }
        $sessions = [
            self::FIRST => [self::MEET, '2026-11-14'], self::SECOND => [self::MEET, '2026-11-15'],
            self::ELSEWHERE => [self::OTHER_MEET, '2026-11-14'],
        ];
        foreach ($sessions as $id => [$meet, $date]) {
            $c->insert('meet_sessions', [
                'id' => $id, 'meet_id' => $meet, 'date' => $date, 'start_time' => '13:05:00',
                'swim_course_id' => 1, 'lanes' => '[1,2,3,4]',
            ]);
        }
        $events = [
            self::INDIVIDUAL => [self::FIRST, self::INDIVIDUAL], self::LATER => [self::SECOND, self::INDIVIDUAL],
            self::RELAY => [self::SECOND, self::RELAY],
        ];
        foreach ($events as $id => [$session, $event]) {
            $c->insert('meet_session_events', [
                'id' => $id, 'meet_session_id' => $session, 'swim_event_id' => $event,
                'event_number' => $id - 98993, 'is_open' => 1, 'display_order' => $id - 98993,
            ]);
        }
        $c->insert('meet_relay_teams', ['id' => self::TEAM, 'meet_session_event_id' => self::RELAY]);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        $this->signIn('en');
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /** No time is the slowest there is: the first heat, not the middle of the last. */
    #[WithoutErrorHandler]
    public function testASwimmerWithNoTimeIsInTheFirstHeat(): void
    {
        foreach ([3000, 3100, 3200, 3300, null] as $n => $seed) {
            $this->enter($n + 1, $seed);
        }

        $heats = $this->generate()[0]['events'][0]['heats'];

        $this->assertSame([[2 => 'S5'], [1 => 'S3', 2 => 'S1', 3 => 'S2', 4 => 'S4']], [
            $this->lanes($heats[0]), $this->lanes($heats[1]),
        ]);
    }

    #[WithoutErrorHandler]
    public function testARelayTeamWithNoTimeIsInTheFirstHeat(): void
    {
        $c = ConnectionManager::get('test');
        foreach ([1 => 12000, 2 => 12100, 3 => 12200, 4 => 12300] as $n => $seed) {
            $c->insert('meet_relay_teams', [
                'id' => self::TEAM + $n, 'meet_session_event_id' => self::RELAY, 'seed_time' => $seed,
            ]);
        }

        $heats = $this->generate()[0]['events'][0]['heats'];

        $this->assertSame([self::TEAM], array_column($heats[0]['lanes'], 'team_id'));
    }

    /** Somebody who started registering and never paid is in no lane, and on no sheet. */
    #[WithoutErrorHandler]
    public function testOnlyConfirmedEntriesAreSeeded(): void
    {
        $this->enter(1, 3000);
        $this->enter(2, 3100, ['status' => 'draft']);
        $this->enter(3, 3200, ['status' => 'pending_payment']);

        $heats = $this->generate()[0]['events'][0]['heats'];
        $this->assertSame([[2 => 'S1']], array_map($this->lanes(...), $heats));

        $this->get('/admin/meet/meets/psych-sheet/' . self::MEET);
        $this->assertCount(1, $this->viewVariable('registrations'));

        $this->get('/admin/meet/meets/manage/' . self::MEET);
        $this->assertSame(1, $this->viewVariable('pendingRegs'));
    }

    #[WithoutErrorHandler]
    public function testByAgeGroupIsYoungestFirst(): void
    {
        $this->enter(1, 3000, ['born' => '1925-01-01']);
        $this->enter(2, 3100, ['born' => '2016-01-01']);
        $this->enter(3, 3200, ['born' => '2014-01-01']);

        $heats = $this->generate(['optimization' => 'age_group'])[0]['events'][0]['heats'];

        // The last of the order has the centre lane, 2; then 3, then 1.
        $this->assertSame([1 => 'S2', 2 => 'S1', 3 => 'S3'], $this->lanes($heats[0]));
    }

    /** Born in December: ten on the day of the meet, and eleven by the meet's rule. */
    #[WithoutErrorHandler]
    public function testAgesFollowTheMeetsRule(): void
    {
        $id = $this->enter(1, 3000, ['born' => '2015-12-01']);

        $this->get('/admin/meet/meets/psych-sheet/' . self::MEET);
        $this->assertSame([['age' => 11, 'age_group' => '11-12']], array_values($this->viewVariable('swimmerAgeData')));

        $lane = $this->generate()[0]['events'][0]['heats'][0]['lanes'][0];
        $this->assertSame('11-12', $lane['age_group']);

        $this->saveTimes($id, ['31.00']);
        $this->assertSame(98992, $this->time($id)->swim_age_group_id);

        ConnectionManager::get('test')->update('meets', ['age_rule' => 'age_on_start_date'], ['id' => self::MEET]);
        $this->saveTimes($id, ['31.00']);
        $this->assertSame(98991, $this->time($id)->swim_age_group_id);

        $this->get('/admin/meet/meets/manage/' . self::MEET);
        $this->assertSame(['9-10'], array_keys($this->viewVariable('ageGenderStats')));
    }

    #[WithoutErrorHandler]
    public function testThePsychSheetStartsWithTheFirstSession(): void
    {
        $this->enter(1, 3000, ['events' => [self::LATER, self::INDIVIDUAL]]);

        $this->get('/admin/meet/meets/psych-sheet/' . self::MEET);

        $events = $this->viewVariable('registrations')[0]->meet_registration_events;
        $this->assertSame([self::INDIVIDUAL, self::LATER], array_column($events, 'meet_session_event_id'));
    }

    /** Everybody in the second session withdrew: its old sheet goes, or its PDF still names them. */
    #[WithoutErrorHandler]
    public function testASessionWithNobodyLeftLosesItsSheet(): void
    {
        $this->enter(1, 3000, ['events' => [self::INDIVIDUAL, self::LATER]]);
        ConnectionManager::get('test')->delete('meet_relay_teams', ['id' => self::TEAM]);
        $this->assertCount(2, $this->generate());

        ConnectionManager::get('test')->delete('meet_registration_events', ['meet_session_event_id' => self::LATER]);
        $this->assertCount(1, $this->generate());

        $this->assertSame([self::FIRST], $this->sessionsWithASheet());

        ConnectionManager::get('test')->delete('meet_registration_events', ['meet_session_event_id' => self::INDIVIDUAL]);
        $this->generate();
        $this->assertSame([], $this->sessionsWithASheet());
    }

    /** One in, one out: as many as before, and not the same. */
    #[WithoutErrorHandler]
    public function testASwapIsNoticed(): void
    {
        $this->enter(1, 3000);
        $this->generate();
        $this->get('/admin/meet/meets/heat-sheet/' . self::MEET);
        $this->assertSame([], $this->viewVariable('staleSessionIds'));

        ConnectionManager::get('test')->delete('meet_registration_events', ['meet_session_event_id' => self::INDIVIDUAL]);
        $this->enter(2, 3000);
        $this->get('/admin/meet/meets/heat-sheet/' . self::MEET);

        $this->assertNotSame([], $this->viewVariable('staleSessionIds'));
    }

    /** Times of day are for whoever reads the sheet, not for whoever made it. */
    #[WithoutErrorHandler]
    public function testHeatTimesAreInTheReadersLanguage(): void
    {
        $this->enter(1, 3000);
        $this->generate();
        $this->signIn('fr');

        $this->get('/admin/meet/meets/heat-sheet/' . self::MEET);

        $this->assertResponseContains('13:05');
        $this->assertResponseNotContains('1:05 PM');
    }

    #[WithoutErrorHandler]
    public function testAMixedRelayIsFilledInFrench(): void
    {
        $girl = $this->enter(1, 3000);
        $this->signIn('fr');

        $this->assertTrue($this->toRelay($girl, 1)['success']);

        $this->get('/admin/meet/meets/relay-management/' . self::MEET);
        $this->assertResponseContains('data-mixed="1"');
        $this->assertTrue($this->generate()[1]['events'][0]['is_mixed']);
    }

    /** What the page offers is what the server takes: entered in this meet, and once in a team. */
    #[WithoutErrorHandler]
    public function testARelayTakesOnlyThisMeetsSwimmersAndEachOnce(): void
    {
        $in = $this->enter(1, 3000);
        $draft = $this->enter(2, 3000, ['status' => 'draft']);
        $stranger = $this->enter(3, 3000, ['meet' => self::OTHER_MEET]);

        $this->assertFalse($this->toRelay($draft, 1)['success']);
        $this->assertFalse($this->toRelay($stranger, 1)['success']);
        $this->assertTrue($this->toRelay($in, 1)['success']);
        $this->assertFalse($this->toRelay($in, 2)['success']);
        $this->assertTrue($this->toRelay($in, 1)['success'], 'the same place again');

        $this->post('/admin/meet/meets/save-relay-team', ['meet_session_event_id' => self::INDIVIDUAL]);
        $this->assertFalse(json_decode((string)$this->_response->getBody(), true)['success'], 'not a relay');
    }

    #[WithoutErrorHandler]
    public function testTheTimekeepersSettingsAreThisMeets(): void
    {
        $this->post('/admin/meet/meets/times/' . self::MEET, ['session_id' => self::ELSEWHERE]);

        $session = TableRegistry::getTableLocator()->get('MeetSessions')->get(self::ELSEWHERE);
        $this->assertNull($session->timekeeper_json);
    }

    /** Four watches: the mean of the middle two. */
    #[WithoutErrorHandler]
    public function testFourWatchesAgreeOnTheMiddle(): void
    {
        $id = $this->enter(1, 3000);

        $this->saveTimes($id, ['31.00', '31.10', '31.30', '39.00']);

        $this->assertSame(3120, $this->time($id)->time);
    }

    /** Nothing known of their age or gender: no age group, and the event's gender. */
    #[WithoutErrorHandler]
    public function testWhatIsNotKnownOfASwimmerIsNotMadeUp(): void
    {
        $id = $this->enter(1, 3000, ['born' => null, 'gender' => null]);

        $this->saveTimes($id, ['31.00']);

        $this->assertNull($this->time($id)->swim_age_group_id);
        $this->assertSame(self::FEMALE, $this->time($id)->swim_gender_id);
    }

    /**
     * @param array<string, mixed> $more
     */
    private function enter(int $n, ?int $seed, array $more = []): string
    {
        $c = ConnectionManager::get('test');
        $id = sprintf('9cb94000-0000-4000-8000-0000000001%02d', $n);
        $c->insert('meet_swimmers', [
            'id' => $id, 'meet_id' => $more['meet'] ?? self::MEET, 'first_name' => 'S' . $n, 'last_name' => 'Heat',
            'email' => "s$n@example.test", 'club_code' => 'RAC',
            'date_of_birth' => array_key_exists('born', $more) ? $more['born'] : '2014-01-01',
            'swim_gender_id' => array_key_exists('gender', $more) ? $more['gender'] : self::FEMALE,
        ]);
        $registration = str_replace('0000000001', '0000000002', $id);
        $c->insert('meet_swimmer_registrations', [
            'id' => $registration, 'meet_swimmer_id' => $id, 'registration_status' => $more['status'] ?? 'confirmed',
            'payment_status' => 'not_required', 'wizard_step' => 0,
        ]);
        foreach ($more['events'] ?? [self::INDIVIDUAL] as $event) {
            $c->insert('meet_registration_events', [
                'meet_swimmer_registration_id' => $registration, 'meet_session_event_id' => $event, 'seed_time' => $seed,
            ]);
        }

        return $id;
    }

    /**
     * @param array<string, string> $config
     * @return list<array<string, mixed>>
     */
    private function generate(array $config = []): array
    {
        $this->post('/admin/meet/meets/heat-sheet/' . self::MEET, $config);
        $this->assertResponseOk();

        return $this->viewVariable('sessions');
    }

    /**
     * @param array<string, mixed> $heat
     * @return array<int, string>
     */
    private function lanes(array $heat): array
    {
        return array_column($heat['lanes'], 'first_name', 'lane');
    }

    /** @return list<int> */
    private function sessionsWithASheet(): array
    {
        return TableRegistry::getTableLocator()->get('MeetSessions')->find()
            ->where(['meet_id' => self::MEET, 'heat_sheet_json IS NOT' => null])->all()->extract('id')->toList();
    }

    /** @return array<string, mixed> */
    private function toRelay(string $swimmer, int $position): array
    {
        $this->post('/admin/meet/meets/set-relay-member', [
            'team_id' => self::TEAM, 'position' => $position, 'meet_swimmer_id' => $swimmer,
        ]);

        return json_decode((string)$this->_response->getBody(), true);
    }

    /** @param list<string> $watches */
    private function saveTimes(string $swimmer, array $watches): void
    {
        $this->post('/admin/meet/meets/save-time-entries/' . self::MEET, ['entries' => [[
            'meet_session_event_id' => self::INDIVIDUAL, 'swimmer_id' => $swimmer, 'times' => $watches, 'splits' => [],
        ]]]);
        $this->assertResponseOk();
    }

    private function time(string $swimmer): object
    {
        return TableRegistry::getTableLocator()->get('SwimTimeEntrySwimmers')->find()
            ->contain(['SwimTimeEntries'])->where(['meet_swimmer_id' => $swimmer])->firstOrFail()->swim_time_entry;
    }

    private function signIn(string $language): void
    {
        $admin = TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN);
        $this->session(['Auth' => $admin, 'App' => ['lang' => $language]]);
        $this->enableCsrfToken();
    }

    private function translate(string $model, int $id, string $field, string $english, string $french): void
    {
        foreach (['en' => $english, 'fr' => $french] as $locale => $content) {
            ConnectionManager::get('test')->insert('content_translations', [
                'locale' => $locale, 'model' => $model, 'foreign_key' => $id, 'field' => $field, 'content' => $content,
            ]);
        }
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $block = range(98990, 98999);
        $entries = $c->selectQuery(['id'], 'swim_time_entries')->where(['meet_id IN' => $block]);
        $c->deleteQuery('swim_time_entry_swimmers')->where(['swim_time_entry_id IN' => $entries])->execute();
        $c->deleteQuery('swim_time_entries')->where(['meet_id IN' => $block])->execute();
        $mine = ['meet_registration_events' => 'meet_swimmer_registration_id', 'meet_swimmer_registrations' => 'id',
            'meet_swimmers' => 'id', 'meet_relay_team_members' => 'meet_swimmer_id', 'users' => 'id'];
        foreach ($mine as $table => $column) {
            $c->deleteQuery($table)->where([$column . ' LIKE' => '9cb94000-%'])->execute();
        }
        $tables = ['meet_relay_teams', 'meet_session_events', 'meet_sessions', 'meets', 'swim_events',
            'swim_event_definitions', 'swim_genders', 'swim_age_groups'];
        foreach ($tables as $table) {
            $c->deleteQuery($table)->where(['id IN' => $block])->execute();
        }
        $c->deleteQuery('content_translations')
            ->where(['foreign_key IN' => $block, 'model IN' => ['SwimGenders', 'SwimAgeGroups']])->execute();
        $c->delete('site_settings', ['setting_key' => 'locales']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
