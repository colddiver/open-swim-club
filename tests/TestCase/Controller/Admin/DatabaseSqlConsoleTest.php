<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Log\Engine\ArrayLog;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The SQL console runs what it is given, and -- because nothing it writes reaches Change History --
 * leaves the statement and who ran it in the log.
 */
class DatabaseSqlConsoleTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SUPERUSER = '9b981000-0000-4000-8000-0000000000c1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        // AppController sends every request to the first-run setup wizard while site_settings is
        // empty, so an integration test needs the site to look installed before anything else.
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('users', [
            'id' => self::SUPERUSER, 'username' => 'console9981', 'email' => 'console9981@example.test',
            'password' => 'x', 'role' => 'superuser', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Console', 'last_name' => 'Person',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        Log::setConfig('sql_console_test', ['className' => ArrayLog::class, 'levels' => ['warning'], 'scopes' => null]);
        $this->enableCsrfToken();
    }

    protected function tearDown(): void
    {
        Log::drop('sql_console_test');
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAStatementRunsAndIsLoggedWithWhoRanIt(): void
    {
        $user = TableRegistry::getTableLocator()->get('Users')->get(self::SUPERUSER);
        $this->session(['Auth' => $user, 'stepUpAt' => time()]);

        $this->post('/admin/database/execute-sql', ['sql' => 'SELECT 9981 AS n']);

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame([['n' => 9981]], $body['rows']);

        $engine = Log::engine('sql_console_test');
        assert($engine instanceof ArrayLog);
        $logged = implode("\n", $engine->read());
        $this->assertStringContainsString('console9981', $logged);
        $this->assertStringContainsString('SELECT 9981 AS n', $logged);
    }

    /** A second statement used to run with nothing said about how it went. */
    #[WithoutErrorHandler]
    public function testSeveralStatementsAtOnceAreRefused(): void
    {
        $user = TableRegistry::getTableLocator()->get('Users')->get(self::SUPERUSER);
        $this->session(['Auth' => $user, 'stepUpAt' => time()]);

        $this->post('/admin/database/execute-sql', ['sql' => "SELECT 1 AS n; UPDATE users SET first_name = 'Second'"]);

        $this->assertArrayHasKey('error', json_decode((string)$this->_response->getBody(), true));
        $this->assertSame('Console', TableRegistry::getTableLocator()->get('Users')->get(self::SUPERUSER)->first_name);
    }

    /** A restore or a reset takes the database's own record of it away. */
    #[WithoutErrorHandler]
    public function testEveryToolLeavesWhoUsedItInTheLog(): void
    {
        $user = TableRegistry::getTableLocator()->get('Users')->get(self::SUPERUSER);
        $tools = [
            'partial-export' => ['tables' => ['swim_strokes'], 'mode' => ['swim_strokes' => 'data']],
            'reset' => ['confirm' => 'no'],
            'confirm-restore' => ['confirm' => 'no', 'stored' => 'of-a-day.zip'],
            'delete-stored-backup' => ['name' => 'not-there.zip'],
        ];
        foreach ($tools as $tool => $data) {
            $this->session(['Auth' => $user, 'stepUpAt' => time()]);
            $this->post('/admin/database/' . $tool, $data);
        }

        $engine = Log::engine('sql_console_test');
        assert($engine instanceof ArrayLog);
        $logged = implode("\n", $engine->read());
        foreach (['partialExport: swim_strokes', 'used reset', 'of-a-day.zip', 'not-there.zip'] as $expected) {
            $this->assertStringContainsString($expected, $logged);
        }
        $this->assertStringContainsString('console9981', $logged);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id = '" . self::SUPERUSER . "'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
