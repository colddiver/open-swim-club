<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\AbandonedSignups;
use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;

/**
 * What the bulk delete offers, what it refuses, and that it takes the abandoned drafts with it.
 *
 * Every account here is ordinary-looking on purpose: the guards are the point, so each one that
 * must survive differs from a deletable one by exactly the thing that protects it.
 */
class AbandonedSignupsTest extends AppTestCase
{
    private const SEASON = 9441;

    private const ADMIN = '9d410000-0000-4000-8000-000000000001';
    private const BOT = '9d410000-0000-4000-8000-000000000002';
    private const YOUNG = '9d410000-0000-4000-8000-000000000003';
    private const RETIRED = '9d410000-0000-4000-8000-000000000004';
    private const STALLED = '9d410000-0000-4000-8000-000000000005';
    private const STALLED_PAID = '9d410000-0000-4000-8000-000000000006';
    private const STALLED_CLUB_DRAFT = '9d410000-0000-4000-8000-000000000007';
    private const STALLED_PAYMENT_LINE = '9d410000-0000-4000-8000-000000000008';
    private const STALLED_ADMIN = '9d410000-0000-4000-8000-000000000009';
    private const MEMBER = '9d410000-0000-4000-8000-00000000000a';

    private const DRAFT = '9d410000-0000-4000-8000-0000000000d1';
    private const PAID = '9d410000-0000-4000-8000-0000000000d2';
    private const CLUB_DRAFT = '9d410000-0000-4000-8000-0000000000d3';
    private const LINED_DRAFT = '9d410000-0000-4000-8000-0000000000d4';

    private const USERS = [
        self::ADMIN, self::BOT, self::YOUNG, self::RETIRED, self::STALLED, self::STALLED_PAID,
        self::STALLED_CLUB_DRAFT, self::STALLED_PAYMENT_LINE, self::STALLED_ADMIN, self::MEMBER,
    ];

    private const MEMBERSHIPS = [self::DRAFT, self::PAID, self::CLUB_DRAFT, self::LINED_DRAFT];

    protected function setUp(): void
    {
        parent::setUp();
        // config/users.php, which the suite does not load: the social-accounts table needs it.
        Configure::write('Users.table', 'App.Users');
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $old = gmdate('Y-m-d H:i:s', time() - 60 * 86400);
        $new = gmdate('Y-m-d H:i:s', time() - 2 * 86400);
        $owes = '{"needs_profile":true}';

        // [id, role, active, additional_data, created, activation_date / last_login]
        $people = [
            [self::ADMIN, 'user', 1, null, $old, $old],
            [self::BOT, 'user', 0, $owes, $old, null],
            [self::YOUNG, 'user', 0, $owes, $new, null],
            [self::RETIRED, 'user', 0, null, $old, $old],
            [self::STALLED, 'user', 1, $owes, $old, $old],
            [self::STALLED_PAID, 'user', 1, $owes, $old, $old],
            [self::STALLED_CLUB_DRAFT, 'user', 1, $owes, $old, $old],
            [self::STALLED_PAYMENT_LINE, 'user', 1, $owes, $old, $old],
            [self::STALLED_ADMIN, 'user', 1, $owes, $old, $old],
            [self::MEMBER, 'user', 1, '{}', $old, $old],
        ];
        foreach ($people as $i => [$id, $role, $active, $data, $created, $activated]) {
            $conn->insert('users', [
                'id' => $id, 'username' => 'abandoned-' . $i, 'email' => 'abandoned-' . $i . '@example.test',
                'password' => 'x', 'role' => $role, 'active' => $active,
                // The one stalled account the role guard must keep: a superuser's.
                'is_superuser' => $id === self::STALLED_ADMIN ? 1 : 0,
                'additional_data' => $data, 'activation_date' => $activated, 'last_login' => $activated,
                'created' => $created, 'modified' => $created,
            ]);
        }

        $conn->insert('seasons', ['id' => self::SEASON, 'start_date' => '2026-09-01', 'end_date' => '2027-06-30']);
        $membership = fn(string $id, string $user, int $paid, string $by) => $conn->insert('season_memberships', [
            'id' => $id, 'user_id' => $user, 'season_id' => self::SEASON, 'is_paid' => $paid,
            'is_complete' => $paid, 'is_cancelled' => 0, 'wizard_step' => 3,
            'created_by' => $by, 'created' => $old,
        ]);
        $membership(self::DRAFT, self::STALLED, 0, self::STALLED);
        $membership(self::PAID, self::STALLED_PAID, 1, self::STALLED_PAID);
        $membership(self::CLUB_DRAFT, self::STALLED_CLUB_DRAFT, 0, self::ADMIN);
        $membership(self::LINED_DRAFT, self::STALLED_PAYMENT_LINE, 0, self::STALLED_PAYMENT_LINE);
        $conn->insert('payment_items', [
            'payment_id' => '9d410000-0000-4000-8000-0000000000e1', 'model' => 'SeasonMemberships',
            'foreign_key' => self::LINED_DRAFT, 'amount' => 10.00,
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testItOffersOnlyTheSignupsThatNeverWorked(): void
    {
        $groups = (new AbandonedSignups())->candidates(30);

        $this->assertSame([self::BOT], $this->ids($groups[AbandonedSignups::UNCONFIRMED]));
        $this->assertEqualsCanonicalizing(
            [self::STALLED, self::STALLED_PAID, self::STALLED_CLUB_DRAFT, self::STALLED_PAYMENT_LINE],
            $this->ids($groups[AbandonedSignups::STALLED]),
            'too young, retired, an administrator and a finished member are not candidates at all',
        );
    }

    public function testOnlyTheirOwnUntouchedDraftsGoWithThem(): void
    {
        $rows = [];
        foreach ((new AbandonedSignups())->candidates(30) as $group) {
            foreach ($group as $row) {
                $rows[(string)$row['user']->id] = $row;
            }
        }

        $this->assertTrue($rows[self::BOT]['deletable']);
        $this->assertTrue($rows[self::STALLED]['deletable']);
        $this->assertSame([self::DRAFT], $rows[self::STALLED]['drafts']);

        foreach ([self::STALLED_PAID, self::STALLED_CLUB_DRAFT, self::STALLED_PAYMENT_LINE] as $kept) {
            $this->assertFalse($rows[$kept]['deletable'], $kept . ' holds a registration that is not an abandoned draft');
            $this->assertSame(['season_memberships' => 1], $rows[$kept]['holds']);
        }
    }

    public function testDeleteRemovesWhatWasOfferedAndNothingElse(): void
    {
        $result = (new AbandonedSignups())->delete(self::USERS, 30);

        $this->assertSame(['accounts' => 2, 'drafts' => 1, 'skipped' => 8, 'failed' => 0], $result);
        $this->assertEqualsCanonicalizing(
            array_values(array_diff(self::USERS, [self::BOT, self::STALLED])),
            $this->remaining('users', self::USERS),
        );
        $this->assertEqualsCanonicalizing(
            [self::PAID, self::CLUB_DRAFT, self::LINED_DRAFT],
            $this->remaining('season_memberships', self::MEMBERSHIPS),
            'the deleted account\'s draft goes with it, nobody else\'s does',
        );
    }

    public function testTheWindowCannotBeShorterThanALinkLasts(): void
    {
        $groups = (new AbandonedSignups())->candidates(1);

        $this->assertNotContains(self::YOUNG, $this->ids($groups[AbandonedSignups::UNCONFIRMED]));
    }

    /**
     * @param list<array{user: \App\Model\Entity\User}> $rows
     * @return list<string>
     */
    private function ids(array $rows): array
    {
        return array_values(array_filter(
            array_map(fn($row) => (string)$row['user']->id, $rows),
            fn($id) => in_array($id, self::USERS, true),
        ));
    }

    /**
     * @param list<string> $ids
     * @return list<string>
     */
    private function remaining(string $table, array $ids): array
    {
        $rows = ConnectionManager::get('test')->selectQuery('id', $table)
            ->where(['id IN' => $ids])
            ->execute()->fetchAll('num');

        return array_column($rows, 0);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->deleteQuery('payment_items')->where(['foreign_key IN' => self::MEMBERSHIPS])->execute();
        $conn->deleteQuery('season_memberships')->where(['id IN' => self::MEMBERSHIPS])->execute();
        $conn->deleteQuery('seasons')->where(['id' => self::SEASON])->execute();
        $conn->deleteQuery('users')->where(['id IN' => self::USERS])->execute();
    }
}
