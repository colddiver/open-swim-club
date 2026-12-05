<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * What `prune_registrations` may delete, and how far back the two admin cards look.
 *
 * The pruning finder is the one where a wrong answer costs somebody's history. `active` false is
 * also how a former member is retired, so the test that matters most here is the deactivated
 * member who must never qualify, however old the account.
 */
class NeverConfirmedFinderTest extends AppTestCase
{
    use LocatorAwareTrait;

    /** A block of ids of this class's own, because fixture ids collide across test classes. */
    private const BOT = '9c720000-0000-4000-8000-000000000001';
    private const RECENT_BOT = '9c720000-0000-4000-8000-000000000002';
    private const RETIRED = '9c720000-0000-4000-8000-000000000003';
    private const SIGNED_IN = '9c720000-0000-4000-8000-000000000004';
    private const OLD_STALLED = '9c720000-0000-4000-8000-000000000005';
    private const NEW_STALLED = '9c720000-0000-4000-8000-000000000006';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();

        $owes = '{"needs_profile":true}';
        // Never confirmed, never signed in, two months old. What the command is for.
        $this->insertUser(self::BOT, 0, $owes, 60);
        // The same, but a week old: its link may still be sitting in an inbox.
        $this->insertUser(self::RECENT_BOT, 0, $owes, 7);
        // A member who finished signing up years ago, then left and was deactivated.
        $this->insertUser(self::RETIRED, 0, null, 900, activated: true, signedIn: true);
        // Never activated, still owes a profile, but has signed in: something about it worked.
        $this->insertUser(self::SIGNED_IN, 0, $owes, 60, signedIn: true);
        // Confirmed and stalled on the profile form, long ago and recently.
        $this->insertUser(self::OLD_STALLED, 1, $owes, 60, activated: true);
        $this->insertUser(self::NEW_STALLED, 1, $owes, 5, activated: true);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testOnlyTheAccountThatNeverWorkedIsPruned(): void
    {
        $this->assertSame([self::BOT], $this->ids('neverConfirmed'));
    }

    public function testADeactivatedMemberIsNeverPruned(): void
    {
        $this->assertNotContains(self::RETIRED, $this->ids('neverConfirmed', olderThanDays: 7));
    }

    public function testTheUnconfirmedCardStopsAtItsWindow(): void
    {
        $this->assertContains(self::BOT, $this->ids('waitingToConfirm'));
        $windowed = $this->ids('waitingToConfirm', withinDays: 30);
        $this->assertContains(self::RECENT_BOT, $windowed);
        $this->assertNotContains(self::BOT, $windowed);
    }

    public function testTheStalledCardStopsAtItsWindow(): void
    {
        $windowed = $this->ids('stalledProfile', withinDays: 30);
        $this->assertSame([self::NEW_STALLED], $windowed);
        $this->assertContains(self::OLD_STALLED, $this->ids('stalledProfile'));
    }

    /**
     * @param mixed ...$args Named finder arguments.
     * @return list<string>
     */
    private function ids(string $finder, mixed ...$args): array
    {
        $ours = [self::BOT, self::RECENT_BOT, self::RETIRED, self::SIGNED_IN, self::OLD_STALLED, self::NEW_STALLED];

        return $this->fetchTable('Users')->find($finder, ...$args)
            ->where(['Users.id IN' => $ours])
            ->all()->extract('id')->toList();
    }

    private function insertUser(
        string $id,
        int $active,
        ?string $additional,
        int $daysOld,
        bool $activated = false,
        bool $signedIn = false,
    ): void {
        // Instants are stored UTC (AppTestCase runs the suite in another zone).
        $created = gmdate('Y-m-d H:i:s', time() - $daysOld * 86400);
        ConnectionManager::get('test')->insert('users', [
            'id' => $id,
            'username' => 'prune-probe-' . substr($id, -1),
            'email' => 'prune-probe-' . substr($id, -1) . '@example.test',
            'password' => 'x',
            'role' => 'user',
            'is_superuser' => 0,
            'active' => $active,
            'additional_data' => $additional,
            'activation_date' => $activated ? $created : null,
            'last_login' => $signedIn ? $created : null,
            'created' => $created,
            'modified' => $created,
        ]);
    }

    private function wipe(): void
    {
        ConnectionManager::get('test')->deleteQuery('users')
            ->where(['id IN' => [
                self::BOT, self::RECENT_BOT, self::RETIRED, self::SIGNED_IN, self::OLD_STALLED, self::NEW_STALLED,
            ]])
            ->execute();
    }
}
