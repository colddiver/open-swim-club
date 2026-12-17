<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\Log\Engine\ArrayLog;
use Cake\Log\Log;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * What a browser says the security policy would have refused.
 */
class CspReportsControllerTest extends AppTestCase
{
    use IntegrationTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::clear('rate_limit');
        $settings = ConnectionManager::get('test');
        $settings->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
        $settings->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        Log::setConfig('csp_test', ['className' => ArrayLog::class, 'levels' => ['warning'], 'scopes' => null]);
    }

    protected function tearDown(): void
    {
        Log::drop('csp_test');
        Cache::clear('rate_limit');
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testEachIsLoggedOnceWithoutItsQuery(): void
    {
        $this->report('https://evil.example/x.js?who=kim');
        $this->report('https://evil.example/x.js?who=lee');
        $this->report("https://evil.example/y.js\n2026 error: forged");

        $logged = $this->logged();
        $this->assertCount(2, $logged);
        $this->assertStringContainsString('script-src would have refused https://evil.example/x.js on', $logged[0]);
        $this->assertStringNotContainsString('kim', $logged[0]);
        $this->assertStringNotContainsString("\n", $logged[1]);
    }

    #[WithoutErrorHandler]
    public function testAFloodStopsAndWhatIsNoReportIsIgnored(): void
    {
        $this->post('/csp-report', 'nonsense');
        $this->assertResponseCode(204);
        Cache::write('csp_' . date('Ymd'), 200, 'rate_limit');

        $this->report('https://evil.example/z.js');

        $this->assertSame([], $this->logged());
    }

    private function report(string $blocked): void
    {
        $this->post('/csp-report', (string)json_encode(['csp-report' => [
            'document-uri' => 'https://club.example/login?token=abc',
            'effective-directive' => 'script-src',
            'blocked-uri' => $blocked,
        ]]));
        $this->assertResponseCode(204);
    }

    /**
     * @return list<string>
     */
    private function logged(): array
    {
        $engine = Log::engine('csp_test');
        assert($engine instanceof ArrayLog);

        return array_values(array_filter($engine->read(), fn(string $line): bool => str_contains($line, '[CSP]')));
    }
}
