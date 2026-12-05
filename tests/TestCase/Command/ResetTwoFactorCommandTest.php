<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Test\TestCase\AppTestCase;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;
use Cake\Log\Engine\ArrayLog;
use Cake\Log\Log;

/**
 * The last-resort two-factor reset: it clears the secret, and leaves a line in the log saying whose,
 * since nothing done from the command line reaches Change History.
 */
class ResetTwoFactorCommandTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;

    private const USER = '9b981000-0000-4000-8000-0000000000e1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        Log::setConfig('reset_2fa_test', ['className' => ArrayLog::class, 'levels' => ['info'], 'scopes' => null]);
    }

    protected function tearDown(): void
    {
        Log::drop('reset_2fa_test');
        $this->wipe();
        parent::tearDown();
    }

    public function testAVerifiedSecretIsClearedAndTheResetLogged(): void
    {
        $this->user('JBSWY3DPEHPK3PXP', true);

        $this->exec('reset_two_factor locked9981');

        $this->assertExitSuccess();
        $this->assertSame(['secret' => null, 'secret_verified' => 0], $this->state());
        $engine = Log::engine('reset_2fa_test');
        assert($engine instanceof ArrayLog);
        $logged = implode("\n", $engine->read());
        $this->assertStringContainsString('locked9981', $logged);
        $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', $logged);
    }

    /**
     * Half-way through enrolling: a secret stored, never confirmed. Still something to clear.
     */
    public function testAnUnconfirmedSecretIsClearedToo(): void
    {
        $this->user('JBSWY3DPEHPK3PXP', false);

        $this->exec('reset_two_factor locked9981');

        $this->assertExitSuccess();
        $this->assertSame(['secret' => null, 'secret_verified' => 0], $this->state());
    }

    private function user(?string $secret, bool $verified): void
    {
        ConnectionManager::get('test')->insert('users', [
            'id' => self::USER, 'username' => 'locked9981', 'email' => 'locked9981@example.test',
            'password' => 'x', 'role' => 'admin', 'is_superuser' => 0, 'active' => 1,
            'secret' => $secret, 'secret_verified' => (int)$verified,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        $row = ConnectionManager::get('test')
            ->execute('SELECT secret, secret_verified FROM users WHERE id = ?', [self::USER])
            ->fetch('assoc');

        return ['secret' => $row['secret'], 'secret_verified' => (int)$row['secret_verified']];
    }

    private function wipe(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM users WHERE id = '" . self::USER . "'");
    }
}
