<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Meet;

use App\Lib\SwimmerStats;
use App\Model\Entity\SwimTimeEntry;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * A relay's time on the timekeeper sheet: one time for the team, and its swimmers linked to it.
 */
class RelayTimesTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const BLOCK = 98901;
    private const OTHER = 98902;
    private const RED = 98901;
    private const BLUE = 98902;
    private const ELSEWHERE = 98903;
    private const ADMIN = '9c989000-0000-4000-8000-000000000001';
    private const MEMBER = '9c989000-0000-4000-8000-000000000002';
    private const FIRST_LEG = '9c989000-0000-4000-8000-000000000003';
    private const GUEST_LEG = '9c989000-0000-4000-8000-000000000004';
    private const RESERVE = '9c989000-0000-4000-8000-000000000005';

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
        $c->insert('swim_event_definitions', [
            'id' => self::BLOCK, 'swim_event_type_id' => 1, 'swim_stroke_id' => 4, 'distance' => 204,
            'is_custom_distance' => 0, 'is_relay' => 1,
        ]);
        $c->insert('swim_events', ['id' => self::BLOCK, 'swim_event_definition_id' => self::BLOCK, 'swim_gender_id' => 2]);
        $c->insert('meets', [
            'id' => self::BLOCK, 'is_externally_hosted' => 0, 'has_club_registration' => 0, 'swim_course_id' => 1,
            'start_datetime' => '2026-11-14 08:00:00', 'end_datetime' => '2026-11-14 18:00:00', 'is_published' => 1,
        ]);
        foreach ([self::ADMIN => 1, self::MEMBER => 0] as $id => $super) {
            $c->insert('users', [
                'id' => $id, 'username' => 'relay-' . $super, 'email' => "relay-$super@example.test", 'password' => 'x',
                'role' => 'user', 'is_superuser' => $super, 'active' => 1, 'first_name' => 'Morgan', 'last_name' => 'Relayleg',
                'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $swimmers = [
            self::FIRST_LEG => [self::MEMBER, 'Morgan', 'Relayleg'], self::GUEST_LEG => [null, 'Visiting', 'Guestleg'],
            self::RESERVE => [null, 'Standing', 'Reserve'],
        ];
        foreach ($swimmers as $id => [$user, $first, $last]) {
            $c->insert('meet_swimmers', [
                'id' => $id, 'meet_id' => self::BLOCK, 'user_id' => $user, 'first_name' => $first, 'last_name' => $last,
                'email' => 'leg@example.test', 'date_of_birth' => '1990-05-05', 'swim_gender_id' => 2,
            ]);
            $c->insert('meet_swimmer_registrations', [
                'id' => $id, 'meet_swimmer_id' => $id, 'registration_status' => 'confirmed',
                'payment_status' => 'not_required', 'wizard_step' => 0,
            ]);
        }
        $teams = [self::RED => [self::BLOCK, 'Red Caps'], self::BLUE => [self::BLOCK, 'Blue Caps'], self::ELSEWHERE => [self::OTHER, 'Elsewhere']];
        foreach ($teams as $id => [$event, $name]) {
            $c->insert('meet_relay_teams', ['id' => $id, 'meet_session_event_id' => $event, 'team_name' => $name]);
        }
        foreach ([1 => self::FIRST_LEG, 2 => self::GUEST_LEG] as $position => $swimmer) {
            $c->insert('meet_relay_team_members', [
                'meet_relay_team_id' => self::RED, 'meet_swimmer_id' => $swimmer, 'position' => $position,
            ]);
        }
        foreach ([self::BLOCK, self::OTHER] as $id) {
            $c->insert('meet_session_events', [
                'id' => $id, 'meet_session_id' => $id, 'swim_event_id' => self::BLOCK, 'event_number' => 1,
                'is_open' => 1, 'display_order' => 1,
            ]);
        }
        $lanes = [];
        foreach ([3 => self::RED, 4 => self::BLUE] as $lane => $team) {
            $lanes[] = [
                'lane' => $lane, 'empty' => false, 'team_id' => $team, 'team_name' => $teams[$team][1],
                'club_code' => null, 'seed_time' => null, 'team_members' => [],
            ];
        }
        $c->insert('meet_sessions', [
            'id' => self::BLOCK, 'meet_id' => self::BLOCK, 'date' => '2026-11-14', 'start_time' => '09:00:00',
            'swim_course_id' => 1,
            'heat_sheet_json' => json_encode(['lane_nums' => [3, 4], 'events' => [[
                'id' => self::BLOCK, 'event_number' => '1', 'label' => '204m Butterfly', 'is_relay' => true,
                'heats' => [['heat_number' => 1, 'start_time' => null, 'lanes' => $lanes]],
            ]]]),
            'timekeeper_json' => json_encode(['timekeepers_per_lane' => 2, 'has_automatic_timing' => false, 'splits' => []]),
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

    #[WithoutErrorHandler]
    public function testATeamHasOneTimeWithItsSwimmers(): void
    {
        $this->save(self::RED, '2:10.50');
        $this->save(self::RED, '2:09.80');
        $this->save(self::BLUE, '2:15.00');

        $this->assertSame([[self::RED, 12980], [self::BLUE, 13500]], $this->stored());
        $this->assertSame([[self::FIRST_LEG, self::MEMBER], [self::GUEST_LEG, null]], $this->legs());
    }

    #[WithoutErrorHandler]
    public function testATeamOfAnotherEventIsNotSaved(): void
    {
        $this->save(self::ELSEWHERE, '2:10.50');

        $this->assertResponseContains('"saved":[]');
        $this->assertSame([], $this->stored());
    }

    #[WithoutErrorHandler]
    public function testTheSheetShowsTheSavedTime(): void
    {
        $this->save(self::RED, '2:10.50');

        $this->get('/admin/meet/meets/times/' . self::BLOCK);

        $html = (string)$this->_response->getBody();
        $this->assertStringContainsString('data-swimmer-id="relay-' . self::BLUE . '"', $html);
        $this->assertSame(1, substr_count($html, 'data-saved="2:10.50"'));
    }

    /** Somebody else swam the second leg after all: the time is theirs. */
    #[WithoutErrorHandler]
    public function testChangingTheTeamAfterwardsChangesWhoseTimeItIs(): void
    {
        $this->save(self::RED, '2:10.50');

        $this->post('/admin/meet/meets/set-relay-member', [
            'team_id' => self::RED, 'position' => 2, 'meet_swimmer_id' => self::RESERVE,
        ]);
        $this->assertResponseContains('"success":true');
        $this->assertSame([[self::FIRST_LEG, self::MEMBER], [self::RESERVE, null]], $this->legs());

        $this->post('/admin/meet/meets/set-relay-member', ['team_id' => self::RED, 'position' => 2, 'meet_swimmer_id' => '']);
        $this->assertSame([[self::FIRST_LEG, self::MEMBER]], $this->legs());
    }

    #[WithoutErrorHandler]
    public function testATeamWithATimeIsNotDeleted(): void
    {
        $this->save(self::RED, '2:10.50');

        $this->post('/admin/meet/meets/delete-relay-team', ['team_id' => self::RED]);
        $this->assertResponseContains('"success":false');
        $this->post('/admin/meet/meets/delete-relay-team', ['team_id' => self::BLUE]);
        $this->assertResponseContains('"success":true');

        $this->assertSame([[self::RED, 13050]], $this->stored());
    }

    /** One line for the team in the results, and neither a personal best nor a club record. */
    #[WithoutErrorHandler]
    public function testWhereARelayTimeShows(): void
    {
        $this->save(self::RED, '2:10.50');

        foreach (['/meets/results/', '/admin/meet/meets/view/'] as $page) {
            $this->get($page . self::BLOCK);
            $this->assertResponseOk();
            $html = (string)$this->_response->getBody();
            $this->assertSame(1, substr_count($html, '2:10.50'), $page);
            $this->assertStringContainsString('Red Caps', $html);
            $this->assertStringContainsString('Relayleg', $html);
            $this->assertStringNotContainsString('Guestleg', $html, 'a guest has no account to show it under');
        }
        $entries = TableRegistry::getTableLocator()->get('SwimTimeEntries');
        $this->assertSame([[self::BLOCK => 1], [self::BLOCK => 1]], $entries->resultCountsByMeet([self::BLOCK]));
        $this->assertStringNotContainsString('13050', (string)json_encode(SwimmerStats::loadPersonalBests(self::MEMBER)));
        $this->assertStringNotContainsString('13050', (string)json_encode($entries->clubRecords('en')));
    }

    /** One of its swimmers unlinks an import service: what that service brought goes, not the team's time. */
    #[WithoutErrorHandler]
    public function testUnlinkingAServiceKeepsTheTeamsTime(): void
    {
        $this->save(self::RED, '2:10.50');
        $c = ConnectionManager::get('test');
        $c->insert('meet_external_ids', ['meet_id' => self::BLOCK, 'service_identifier' => 'relaytest', 'external_id' => '1']);

        TableRegistry::getTableLocator()->get('SwimTimeEntries')->deleteBroughtBy(self::MEMBER, 'relaytest', '1');
        $c->delete('meet_external_ids', ['service_identifier' => 'relaytest']);

        $this->assertSame([[self::RED, 13050]], $this->stored());
    }

    private function save(int $team, string $time): void
    {
        $this->post('/admin/meet/meets/save-time-entries/' . self::BLOCK, ['entries' => [[
            'meet_session_event_id' => self::BLOCK, 'swimmer_id' => 'relay-' . $team, 'times' => [$time], 'splits' => [],
        ]]]);
        $this->assertResponseOk();
    }

    /**
     * @return list<array{0: int, 1: int}>
     */
    private function stored(): array
    {
        return TableRegistry::getTableLocator()->get('SwimTimeEntries')->find()
            ->where(['meet_id' => self::BLOCK])->orderBy(['time' => 'ASC'])->all()
            ->map(fn(SwimTimeEntry $entry) => [$entry->meet_relay_team_id, $entry->time])->toList();
    }

    /**
     * @return list<array{0: string, 1: string|null}> Red Caps' swimmers, as linked to its time.
     */
    private function legs(): array
    {
        return TableRegistry::getTableLocator()->get('SwimTimeEntrySwimmers')->find()
            ->innerJoinWith('SwimTimeEntries')
            ->where(['SwimTimeEntries.meet_relay_team_id' => self::RED])
            ->orderBy(['SwimTimeEntrySwimmers.id' => 'ASC'])->all()
            ->map(fn($link) => [$link->meet_swimmer_id, $link->user_id])->toList();
    }

    /**
     * @param array<string, mixed> $row
     */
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
        $mine = [self::BLOCK, self::OTHER, self::ELSEWHERE];
        $entries = $c->selectQuery('id', 'swim_time_entries')->where(['meet_id IN' => $mine])->execute()->fetchAll('assoc');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        if ($entries) {
            $ids = array_column($entries, 'id');
            $c->deleteQuery('swim_time_entry_swimmers')->where(['swim_time_entry_id IN' => $ids])->execute();
            $c->deleteQuery('swim_time_entries')->where(['id IN' => $ids])->execute();
        }
        $tables = ['meet_relay_teams', 'meet_session_events', 'meet_sessions', 'meets', 'swim_events', 'swim_event_definitions'];
        foreach ($tables as $table) {
            $c->deleteQuery($table)->where(['id IN' => $mine])->execute();
        }
        $c->deleteQuery('meet_relay_team_members')->where(['meet_relay_team_id IN' => $mine])->execute();
        foreach (['meet_swimmers', 'meet_swimmer_registrations'] as $table) {
            $c->deleteQuery($table)->where(['id IN' => [self::FIRST_LEG, self::GUEST_LEG, self::RESERVE]])->execute();
        }
        $c->deleteQuery('users')->where(['id IN' => [self::ADMIN, self::MEMBER]])->execute();
        $c->delete('site_settings', ['setting_key' => 'locales']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
