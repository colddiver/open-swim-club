<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\UserMergeService;
use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;

/**
 * Merging one account into another: everything the duplicate owned follows the person, a row that
 * would collide with one the survivor already has is dropped, and the duplicate is gone.
 */
class UserMergeServiceTest extends AppTestCase
{
    private const SURVIVOR = '9b981000-0000-4000-8000-000000000001';
    private const LOSER = '9b981000-0000-4000-8000-000000000002';
    private const OTHER = '9b981000-0000-4000-8000-000000000003';
    private const OTHER2 = '9b981000-0000-4000-8000-000000000004';
    private const IDS = [self::SURVIVOR, self::LOSER, self::OTHER, self::OTHER2];

    private Connection $conn;

    protected function setUp(): void
    {
        parent::setUp();
        $conn = ConnectionManager::get('test');
        assert($conn instanceof Connection);
        $this->conn = $conn;
        // config/users.php, which the suite does not load: the social-accounts table needs it.
        Configure::write('Users.table', 'App.Users');
        $this->wipe();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testEveryUuidColumnNamedForAUserIsAReference(): void
    {
        $found = (new UserMergeService($this->conn))->referenceColumns();

        // The same question asked of the server directly.
        $expected = array_map(
            fn(array $r): array => [$r['t'], $r['c']],
            $this->conn->execute(
                "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE()
                    AND COLUMN_NAME IN ('user_id', 'created_by', 'modified_by', 'sent_by', 'changed_by',
                                        'fulfilled_by')
                    AND DATA_TYPE IN ('char', 'varchar') AND CHARACTER_MAXIMUM_LENGTH = 36
               ORDER BY TABLE_NAME, COLUMN_NAME",
            )->fetchAll('assoc'),
        );

        // The order is the merge's business, not this test's.
        sort($expected);
        sort($found);
        $this->assertSame($expected, $found);
        $this->assertContains(['audit_logs', 'user_id'], $found);
        $this->assertContains(['user_swim_services', 'user_id'], $found);
        // An integer column with a user-ish name is somebody else's key, not a users.id.
        $this->assertNotContains(['place_types', 'created_by'], $found);
    }

    public function testTheSummaryCountsWhatAnAccountOwns(): void
    {
        $this->user(self::LOSER, '2026-01-02 00:00:00');
        $this->service(self::LOSER, 'swimcloud', '1');
        $this->service(self::LOSER, 'swimcloud', '2');

        $service = new UserMergeService($this->conn);
        $this->assertSame(['user_swim_services' => 2], $service->contentSummary(self::LOSER));
        $this->assertSame([], $service->contentSummary(self::SURVIVOR));
    }

    public function testAMergeMovesTheContentDropsCollisionsAndRemovesTheDuplicate(): void
    {
        $this->user(self::SURVIVOR, '2026-01-01 00:00:00');
        $this->user(self::LOSER, '2026-01-02 00:00:00');
        $this->service(self::SURVIVOR, 'swimcloud', '1');
        $this->service(self::LOSER, 'swimcloud', '1'); // the survivor already has this one
        $this->service(self::LOSER, 'swimcloud', '2');
        $this->conn->insert('audit_logs', [
            'transaction_key' => '9b981000-0000-4000-8000-0000000000a1', 'type' => 'update',
            'source' => 'users', 'primary_key' => self::LOSER, 'user_id' => self::LOSER,
            'created' => '2026-01-03 00:00:00',
        ]);

        $moved = (new UserMergeService($this->conn))->merge(self::SURVIVOR, self::LOSER, [
            'first_name' => 'Merged',
            'date_of_birth' => '1990-01-02',
        ]);

        $this->assertSame(1, $moved['user_swim_services.user_id']);
        $this->assertSame(1, $moved['audit_logs.user_id']);

        $this->assertSame(
            ['1', '2'],
            array_column($this->rows(
                'SELECT external_id FROM user_swim_services WHERE user_id = ? ORDER BY external_id',
                [self::SURVIVOR],
            ), 'external_id'),
        );
        $this->assertSame([], $this->rows('SELECT id FROM users WHERE id = ?', [self::LOSER]));
        $this->assertSame([], $this->rows('SELECT id FROM audit_logs WHERE user_id = ?', [self::LOSER]));

        $survivor = $this->rows('SELECT first_name, date_of_birth FROM users WHERE id = ?', [self::SURVIVOR])[0];
        $this->assertSame(['first_name' => 'Merged', 'date_of_birth' => '1990-01-02'], $survivor);
    }

    /**
     * A ruling that the duplicate and somebody else are two people is a ruling about the survivor
     * now. The pair stays stored smaller id first; a pair of the two merged accounts, or one the
     * survivor already has, has nothing left to say.
     */
    public function testDismissalsFollowTheSurvivor(): void
    {
        foreach ([self::SURVIVOR, self::LOSER, self::OTHER, self::OTHER2] as $i => $id) {
            $this->user($id, '2026-01-0' . ($i + 1) . ' 00:00:00');
        }
        $this->dismissal(99811, self::LOSER, self::OTHER);
        $this->dismissal(99812, self::SURVIVOR, self::LOSER);
        $this->dismissal(99813, self::LOSER, self::OTHER2);
        $this->dismissal(99814, self::SURVIVOR, self::OTHER2);

        (new UserMergeService($this->conn))->merge(self::SURVIVOR, self::LOSER);

        $this->assertSame([
            ['id' => 99811, 'user_a_id' => self::SURVIVOR, 'user_b_id' => self::OTHER],
            ['id' => 99814, 'user_a_id' => self::SURVIVOR, 'user_b_id' => self::OTHER2],
        ], $this->dismissals());

        // A survivor whose id sorts last: the pair is turned round to keep the smaller id first.
        (new UserMergeService($this->conn))->merge(self::OTHER2, self::SURVIVOR);

        $this->assertSame([
            ['id' => 99811, 'user_a_id' => self::OTHER, 'user_b_id' => self::OTHER2],
        ], $this->dismissals());
    }

    private function dismissal(int $id, string $a, string $b): void
    {
        $this->conn->insert('user_duplicate_dismissals', [
            'id' => $id, 'user_a_id' => $a, 'user_b_id' => $b, 'created' => '2026-01-01 00:00:00',
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function dismissals(): array
    {
        return $this->rows(
            'SELECT id, user_a_id, user_b_id FROM user_duplicate_dismissals WHERE id BETWEEN 99811 AND 99819 ORDER BY id',
        );
    }

    private function user(string $id, string $created): void
    {
        $this->conn->insert('users', [
            'id' => $id, 'username' => 'merge-' . substr($id, -2), 'email' => substr($id, -2) . '@example.invalid',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Pat', 'last_name' => 'Merge',
            'created' => $created, 'modified' => $created,
        ]);
    }

    private function service(string $userId, string $service, string $externalId): void
    {
        $this->conn->insert('user_swim_services', [
            'user_id' => $userId, 'service_identifier' => $service, 'external_id' => $externalId,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    /**
     * @param array<int, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    private function rows(string $sql, array $params = []): array
    {
        return $this->conn->execute($sql, $params)->fetchAll('assoc') ?: [];
    }

    private function wipe(): void
    {
        $in = "'" . implode("','", self::IDS) . "'";
        $this->conn->execute("DELETE FROM user_swim_services WHERE user_id IN ($in)");
        $this->conn->execute("DELETE FROM audit_logs WHERE user_id IN ($in) OR primary_key IN ($in)");
        $this->conn->execute("DELETE FROM user_duplicate_dismissals WHERE user_a_id IN ($in) OR user_b_id IN ($in)");
        $this->conn->execute("DELETE FROM users WHERE id IN ($in)");
    }
}
