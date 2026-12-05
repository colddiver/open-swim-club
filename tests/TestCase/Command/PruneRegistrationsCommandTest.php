<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Test\TestCase\AppTestCase;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;

/**
 * `prune_registrations` lists by default and deletes only when told, and only what never worked.
 * Which accounts qualify is pinned in NeverConfirmedFinderTest; this is about the command's manners.
 */
class PruneRegistrationsCommandTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;

    private const BOT = '9c730000-0000-4000-8000-000000000001';
    private const RETIRED = '9c730000-0000-4000-8000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $created = gmdate('Y-m-d H:i:s', time() - 60 * 86400);
        $conn = ConnectionManager::get('test');
        $conn->insert('users', [
            'id' => self::BOT, 'username' => 'prune-cmd-bot', 'email' => 'prune-cmd-bot@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 0,
            'additional_data' => '{"needs_profile":true}', 'created' => $created, 'modified' => $created,
        ]);
        $conn->insert('users', [
            'id' => self::RETIRED, 'username' => 'prune-cmd-retired', 'email' => 'prune-cmd-retired@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 0,
            'activation_date' => $created, 'last_login' => $created,
            'created' => $created, 'modified' => $created,
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testWithoutDeleteItOnlyLists(): void
    {
        $this->exec('prune_registrations');

        $this->assertExitSuccess();
        $this->assertOutputContains('prune-cmd-bot');
        $this->assertOutputNotContains('prune-cmd-retired');
        $this->assertSame([self::BOT, self::RETIRED], $this->remaining());
    }

    public function testWithDeleteItDeletesTheBotAndNobodyElse(): void
    {
        $this->exec('prune_registrations --delete');

        $this->assertExitSuccess();
        $this->assertSame([self::RETIRED], $this->remaining());
    }

    public function testItRefusesAWindowShorterThanALinkLasts(): void
    {
        $this->exec('prune_registrations --days=3 --delete');

        $this->assertExitError();
        $this->assertSame([self::BOT, self::RETIRED], $this->remaining());
    }

    /** @return list<string> */
    private function remaining(): array
    {
        $rows = ConnectionManager::get('test')->selectQuery('id', 'users')
            ->where(['id IN' => [self::BOT, self::RETIRED]])
            ->orderBy(['id' => 'ASC'])
            ->execute()->fetchAll('num');

        return array_column($rows, 0);
    }

    private function wipe(): void
    {
        ConnectionManager::get('test')->deleteQuery('users')
            ->where(['id IN' => [self::BOT, self::RETIRED]])
            ->execute();
    }
}
