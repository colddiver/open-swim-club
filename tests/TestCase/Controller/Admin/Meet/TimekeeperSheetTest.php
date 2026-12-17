<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Meet;

use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\QueryLogTrait;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Times saved from the timekeeper sheet: one for each swim however often Save is pressed (BUG-05),
 * and the member's own (BUG-06).
 *
 * The 50 is swum twice in this meet: heats in the first session, the final in the second.
 */
class TimekeeperSheetTest extends AppTestCase
{
    use IntegrationTestTrait;
    use QueryLogTrait;

    private const BLOCK = 98701;
    private const FINAL = 98702;
    private const OTHER_MEET = 98703;
    private const ADMIN = '9c987000-0000-4000-8000-000000000001';
    private const MEMBER = '9c987000-0000-4000-8000-000000000002';
    private const SWIMMER = '9c987000-0000-4000-8000-000000000003';
    private const GUEST = '9c987000-0000-4000-8000-000000000004';
    private const STRANGER = '9c987000-0000-4000-8000-000000000005';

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
        $this->ensure('swim_age_groups', ['id' => 1, 'min_age' => 0, 'max_age' => 120]);
        $c->insert('swim_event_definitions', [
            'id' => self::BLOCK, 'swim_event_type_id' => 1, 'swim_stroke_id' => 4, 'distance' => 52,
            'is_custom_distance' => 0, 'is_relay' => 0,
        ]);
        $c->insert('swim_events', ['id' => self::BLOCK, 'swim_event_definition_id' => self::BLOCK, 'swim_gender_id' => 2]);
        foreach ([self::BLOCK, self::OTHER_MEET] as $id) {
            $c->insert('meets', [
                'id' => $id, 'is_externally_hosted' => 0, 'has_club_registration' => 0, 'swim_course_id' => 1,
                'start_datetime' => '2026-11-14 08:00:00', 'end_datetime' => '2026-11-14 18:00:00', 'is_published' => 1,
            ]);
        }
        $c->insert('users', $this->user(self::ADMIN, 1));
        $c->insert('users', $this->user(self::MEMBER, 0));
        $this->swimmer(self::SWIMMER, self::BLOCK, self::MEMBER);
        $this->swimmer(self::GUEST, self::BLOCK, null);
        $this->swimmer(self::STRANGER, self::OTHER_MEET, self::MEMBER);
        foreach ([self::BLOCK, self::FINAL] as $id) {
            $c->insert('meet_session_events', [
                'id' => $id, 'meet_session_id' => $id, 'swim_event_id' => self::BLOCK, 'event_number' => $id - 98700,
                'is_open' => 1, 'display_order' => 1,
            ]);
            $c->insert('meet_sessions', [
                'id' => $id, 'meet_id' => self::BLOCK, 'date' => '2026-11-14', 'start_time' => '09:00:00',
                'swim_course_id' => 1, 'heat_sheet_json' => json_encode($this->heatSheet($id)),
                'timekeeper_json' => json_encode([
                    'timekeepers_per_lane' => 2, 'has_automatic_timing' => false,
                    'splits' => [$id => ['enabled' => true, 'interval' => 25]],
                ]),
            ]);
        }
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
    public function testSavingAgainDoesNotAddTheTimeAgain(): void
    {
        $this->save([$this->row(self::SWIMMER, '31.00')]);
        $this->save([$this->row(self::SWIMMER, '31.00'), $this->row(self::GUEST, '35.20')]);

        $this->assertSame([[self::SWIMMER, 3100], [self::GUEST, 3520]], $this->stored());
    }

    #[WithoutErrorHandler]
    public function testACorrectedTimeReplacesTheFirst(): void
    {
        $this->save([$this->row(self::SWIMMER, '31.00', ['splits' => [25 => 15000]])]);
        $this->save([$this->row(self::SWIMMER, '30.50')]);

        $this->assertSame([[self::SWIMMER, 3050]], $this->stored());
        $this->assertSame([1500], $this->splits(), 'nothing said about splits: they stay');

        $this->save([$this->row(self::SWIMMER, '30.50', ['splits' => [25 => 14800]])]);
        $this->assertSame([1480], $this->splits());

        $this->save([$this->row(self::SWIMMER, null, ['invalid_reason_code' => 'DQ'])]);
        $this->assertSame([[self::SWIMMER, null]], $this->stored());
    }

    /** The final is another swim of the same event, on the same day. */
    #[WithoutErrorHandler]
    public function testTheFinalDoesNotReplaceTheHeat(): void
    {
        $this->save([$this->row(self::SWIMMER, '31.00')]);
        $this->save([$this->row(self::SWIMMER, '30.10', ['meet_session_event_id' => self::FINAL])]);

        $this->assertSame([[self::SWIMMER, 3010], [self::SWIMMER, 3100]], $this->stored());
    }

    #[WithoutErrorHandler]
    public function testAMembersTimeIsAmongTheMeetsResults(): void
    {
        $this->save([$this->row(self::SWIMMER, '31.00'), $this->row(self::GUEST, '35.20')]);

        $link = TableRegistry::getTableLocator()->get('SwimTimeEntrySwimmers')->find()
            ->where(['meet_swimmer_id' => self::SWIMMER])->firstOrFail();
        $this->assertSame(self::MEMBER, $link->user_id);
        $this->get('/admin/meet/meets/view/' . self::BLOCK);
        $this->assertResponseContains('31.00');
        $this->assertResponseNotContains('35.20', 'a guest has no account to show it under');
    }

    /** Ids the page did not offer: another meet's swimmer, and its events. */
    #[WithoutErrorHandler]
    public function testNothingIsSavedForAnotherMeet(): void
    {
        $this->save([$this->row(self::STRANGER, '31.00')]);
        $this->post('/admin/meet/meets/save-time-entries/' . self::OTHER_MEET, ['entries' => [$this->row(self::STRANGER, '31.00')]]);

        $this->assertSame([], $this->stored());
    }

    #[WithoutErrorHandler]
    public function testTheSheetShowsWhatIsSaved(): void
    {
        $this->save([
            $this->row(self::SWIMMER, '31.00', ['splits' => [25 => 15000]]),
            $this->row(self::GUEST, null, ['invalid_reason_code' => 'NS']),
        ]);

        $this->get('/admin/meet/meets/times/' . self::BLOCK);

        $this->assertResponseOk();
        $html = (string)$this->_response->getBody();
        $this->assertSame(1, substr_count($html, 'data-saved="31.00"'), 'in the heat, not in the final');
        $this->assertSame(1, substr_count($html, 'data-saved="NS"'));
        $this->assertSame(1, substr_count($html, 'data-saved="15.00"'), 'the split');
    }

    /** The whole sheet is sent each time: an event and a swimmer were looked up for every lane of it. */
    #[WithoutErrorHandler]
    public function testASheetIsReadOnceNotOncePerLane(): void
    {
        $rows = [
            $this->row(self::SWIMMER, '31.00'),
            $this->row(self::GUEST, '35.20'),
            $this->row(self::SWIMMER, '30.10', ['meet_session_event_id' => self::FINAL]),
        ];
        $this->save($rows);

        $queries = $this->queriesDuring(fn() => $this->save($rows));

        $this->assertCount(3, $this->stored());
        $this->assertCount(1, (array)preg_grep('/^SELECT .*MeetSwimmers__date_of_birth/s', $queries));
        $this->assertCount(1, (array)preg_grep('/^SELECT .*MeetSessionEvents__event_number/s', $queries));
        $this->assertCount(1, (array)preg_grep('/^SELECT .*SwimTimeEntries__time/s', $queries));
    }

    #[WithoutErrorHandler]
    public function testTheMeetsPageCountsItsEntriesInOneGo(): void
    {
        $this->entry(self::SWIMMER, 'confirmed', 'paid');
        $this->entry(self::GUEST, 'pending_payment', 'unpaid');

        $queries = $this->queriesDuring(fn() => $this->get('/admin/meet/meets/manage/' . self::BLOCK));

        $this->assertResponseOk();
        $this->assertSame([2, 1, 1, 1], array_map(
            $this->viewVariable(...),
            ['totalRegs', 'confirmedRegs', 'paidRegs', 'pendingRegs'],
        ));
        $this->assertCount(1, (array)preg_grep('/COUNT.*FROM `?meet_swimmer_registrations/s', $queries));
    }

    /**
     * @param list<array<string, mixed>> $entries
     */
    private function save(array $entries): void
    {
        $this->post('/admin/meet/meets/save-time-entries/' . self::BLOCK, ['entries' => $entries]);
        $this->assertResponseOk();
    }

    private function entry(string $swimmer, string $status, string $payment): void
    {
        ConnectionManager::get('test')->insert('meet_swimmer_registrations', [
            'id' => str_replace('9c987000', '9c987001', $swimmer), 'meet_swimmer_id' => $swimmer,
            'registration_status' => $status, 'payment_status' => $payment,
        ]);
    }

    /**
     * @param array<string, mixed> $more
     * @return array<string, mixed>
     */
    private function row(string $swimmer, ?string $time, array $more = []): array
    {
        return $more + [
            'meet_session_event_id' => self::BLOCK, 'swimmer_id' => $swimmer,
            'times' => $time === null ? [] : [$time], 'splits' => [],
        ];
    }

    /**
     * @return list<array{0: string, 1: int|null}>
     */
    private function stored(): array
    {
        return TableRegistry::getTableLocator()->get('SwimTimeEntrySwimmers')->find()
            ->contain(['SwimTimeEntries'])
            ->where(['SwimTimeEntries.meet_id IN' => [self::BLOCK, self::OTHER_MEET]])
            ->orderBy(['SwimTimeEntries.time' => 'ASC'])->all()
            ->map(fn($link) => [$link->meet_swimmer_id, $link->swim_time_entry->time])->toList();
    }

    /**
     * @return list<int>
     */
    private function splits(): array
    {
        return TableRegistry::getTableLocator()->get('SwimTimeEntrySplits')->find()
            ->innerJoinWith('SwimTimeEntries')->where(['SwimTimeEntries.meet_id' => self::BLOCK])
            ->all()->extract('cumulative_time')->toList();
    }

    /**
     * @return array<string, mixed>
     */
    private function heatSheet(int $event): array
    {
        $lanes = [];
        foreach ([3 => self::SWIMMER, 4 => self::GUEST] as $lane => $swimmer) {
            $lanes[] = [
                'lane' => $lane, 'empty' => false, 'swimmer_id' => $swimmer, 'first_name' => 'Lane', 'last_name' => (string)$lane,
                'club_code' => null, 'age_group' => null, 'seed_time' => null,
            ];
        }

        return ['lane_nums' => [3, 4], 'events' => [[
            'id' => $event, 'event_number' => '1', 'label' => '50m Butterfly', 'is_relay' => false,
            'heats' => [['heat_number' => 1, 'start_time' => null, 'lanes' => $lanes]],
        ]]];
    }

    private function swimmer(string $id, int $meet, ?string $user): void
    {
        ConnectionManager::get('test')->insert('meet_swimmers', [
            'id' => $id, 'meet_id' => $meet, 'user_id' => $user, 'first_name' => 'Sheet', 'last_name' => 'Swimmer',
            'email' => 'sheet@example.test', 'date_of_birth' => '1990-05-05', 'swim_gender_id' => 2,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function user(string $id, int $super): array
    {
        return [
            'id' => $id, 'username' => 'sheet-' . $super, 'email' => "sheet-$super@example.test", 'password' => 'x',
            'role' => 'user', 'is_superuser' => $super, 'active' => 1, 'first_name' => 'Sheet', 'last_name' => 'Tester',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ];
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
        $mine = [self::BLOCK, self::FINAL, self::OTHER_MEET];
        $entries = $c->selectQuery('id', 'swim_time_entries')->where(['meet_id IN' => $mine])->execute()->fetchAll('assoc');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        if ($entries) {
            $ids = array_column($entries, 'id');
            $c->deleteQuery('swim_time_entry_swimmers')->where(['swim_time_entry_id IN' => $ids])->execute();
            $c->deleteQuery('swim_time_entry_splits')->where(['swim_time_entry_id IN' => $ids])->execute();
            $c->deleteQuery('swim_time_entries')->where(['id IN' => $ids])->execute();
        }
        foreach (['meet_session_events', 'meet_sessions', 'meets', 'swim_events', 'swim_event_definitions'] as $table) {
            $c->deleteQuery($table)->where(['id IN' => $mine])->execute();
        }
        $c->execute("DELETE FROM meet_swimmer_registrations WHERE id LIKE '9c987001-%'");
        $c->deleteQuery('meet_swimmers')->where(['id IN' => [self::SWIMMER, self::GUEST, self::STRANGER]])->execute();
        $c->deleteQuery('users')->where(['id IN' => [self::ADMIN, self::MEMBER]])->execute();
        $c->delete('site_settings', ['setting_key' => 'locales']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
