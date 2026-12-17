<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\OrphanedUserReferences;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;

/**
 * Records left naming a deleted account: found, and each kind given the treatment it is due.
 *
 * One deleted account (GONE, never inserted) and one live one (HERE). Everything HERE touches must
 * come through untouched; everything GONE touches is cleared, deleted or kept by its kind.
 */
class OrphanedUserReferencesTest extends AppTestCase
{
    private const GONE = '9d430000-0000-4000-8000-0000000000ff';
    private const HERE = '9d430000-0000-4000-8000-000000000001';
    private const SEASON = 9443;
    private const DRAFT = '9d430000-0000-4000-8000-0000000000d1';
    private const PAID = '9d430000-0000-4000-8000-0000000000d2';
    private const LIVE_DRAFT = '9d430000-0000-4000-8000-0000000000d3';
    private const PAYMENT = '9d430000-0000-4000-8000-0000000000e1';
    private const EVENT = 9443;

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Users.table', 'App.Users');
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('users', [
            'id' => self::HERE, 'username' => 'orphan-here', 'email' => 'orphan-here@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        // Stamped by the deleted account: the stamp is cleared, the season stays.
        $conn->insert('seasons', [
            'id' => self::SEASON, 'start_date' => '2026-09-01', 'end_date' => '2027-06-30',
            'created_by' => self::GONE, 'modified_by' => self::HERE,
        ]);
        $membership = fn(string $id, string $user, int $paid) => $conn->insert('season_memberships', [
            'id' => $id, 'user_id' => $user, 'season_id' => self::SEASON, 'is_paid' => $paid,
            'is_complete' => $paid, 'is_cancelled' => 0, 'wizard_step' => 3, 'created' => '2026-09-02 00:00:00',
        ]);
        $membership(self::DRAFT, self::GONE, 0);
        $membership(self::PAID, self::GONE, 1);
        $membership(self::LIVE_DRAFT, self::HERE, 0);
        $conn->insert('payments', [
            'id' => self::PAYMENT, 'payment_type_id' => 9443, 'user_id' => self::GONE, 'direction' => 'inbound', 'amount' => 10,
            'fee' => 0, 'provider' => 'cash', 'status' => 'succeeded', 'created' => '2026-09-02 00:00:00',
        ]);
        $conn->insert('club_event_participants', ['user_id' => self::GONE, 'club_event_id' => self::EVENT]);
        $conn->insert('club_event_participants', ['user_id' => self::HERE, 'club_event_id' => self::EVENT]);
        $conn->insert('user_duplicate_dismissals', ['user_a_id' => self::HERE, 'user_b_id' => self::GONE]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testItFindsEachKindAndSaysWhatWouldBeDone(): void
    {
        $found = [];
        foreach ((new OrphanedUserReferences())->scan() as $row) {
            $found[$row['key']] = [$row['action'], $row['rows'], $row['actionable']];
        }

        $this->assertSame([OrphanedUserReferences::CLEAR, 1, 1], $found['seasons.created_by'] ?? null);
        $this->assertArrayNotHasKey('seasons.modified_by', $found, 'a live account is not an orphan');
        $this->assertSame([OrphanedUserReferences::DRAFTS, 2, 1], $found['season_memberships.user_id'] ?? null);
        $this->assertSame([OrphanedUserReferences::KEEP, 1, 0], $found['payments.user_id'] ?? null);
        $this->assertSame([OrphanedUserReferences::DELETE, 1, 1], $found['club_event_participants.user_id'] ?? null);
        $this->assertSame([OrphanedUserReferences::DELETE, 1, 1], $found['user_duplicate_dismissals.user_b_id'] ?? null);
    }

    /** The count on the admin's first page is kept for an hour, but not past a clean-up. */
    public function testTheKeptCountIsCountedAgainAfterACleanUp(): void
    {
        Cache::clear(OrphanedUserReferences::CACHE_CONFIG);
        $service = new OrphanedUserReferences();
        $before = $service->actionable();

        $service->clean(['club_event_participants.user_id']);

        $this->assertSame($before - 1, $service->actionable());
        Cache::clear(OrphanedUserReferences::CACHE_CONFIG);
    }

    public function testCleaningDoesWhatItSaidAndLeavesTheLivingAlone(): void
    {
        $result = (new OrphanedUserReferences())->clean([
            'seasons.created_by',
            'season_memberships.user_id',
            'club_event_participants.user_id',
            'user_duplicate_dismissals.user_b_id',
            // Posted, but kept whatever the form says.
            'payments.user_id',
        ]);

        $this->assertSame(['changed' => 4, 'columns' => 4, 'failed' => []], $result);
        $conn = ConnectionManager::get('test');

        $season = $conn->selectQuery(['created_by', 'modified_by'], 'seasons')->where(['id' => self::SEASON])
            ->execute()->fetch('assoc');
        $this->assertSame([null, self::HERE], [$season['created_by'], $season['modified_by']]);

        $this->assertEqualsCanonicalizing([self::PAID, self::LIVE_DRAFT], $this->column(
            'season_memberships',
            'id',
            ['season_id' => self::SEASON],
        ), 'the unfinished registration goes, the paid one and the living member\'s stay');
        $this->assertSame([self::GONE], $this->column('payments', 'user_id', ['id' => self::PAYMENT]));
        $this->assertSame([self::HERE], $this->column('club_event_participants', 'user_id', ['club_event_id' => self::EVENT]));
        $this->assertSame([], $this->column('user_duplicate_dismissals', 'id', ['user_a_id' => self::HERE]));
    }

    /**
     * @param array<string, mixed> $where
     * @return list<mixed>
     */
    private function column(string $table, string $column, array $where): array
    {
        $rows = ConnectionManager::get('test')->selectQuery([$column], $table)->where($where)
            ->execute()->fetchAll('num');

        return array_column($rows, 0);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->deleteQuery('payments')->where(['id' => self::PAYMENT])->execute();
        $conn->deleteQuery('season_memberships')->where(['season_id' => self::SEASON])->execute();
        $conn->deleteQuery('seasons')->where(['id' => self::SEASON])->execute();
        $conn->deleteQuery('club_event_participants')->where(['club_event_id' => self::EVENT])->execute();
        $conn->deleteQuery('user_duplicate_dismissals')->where(['user_a_id' => self::HERE])->execute();
        $conn->deleteQuery('users')->where(['id' => self::HERE])->execute();
    }
}
