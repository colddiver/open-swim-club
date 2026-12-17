<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\QueryLogTrait;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * What every request pays before its action runs (EFF-01). Wording, pictures, menus, widgets and the
 * list of seasons are for a page's layout, and were read for every autocomplete and attendance tick.
 */
class RequestCostTest extends AppTestCase
{
    use IntegrationTestTrait;
    use QueryLogTrait;

    private const USER = '9cb91000-0000-4000-8000-000000000001';

    /** What only a layout shows. */
    private const FOR_A_LAYOUT = '/\b(cms_tokens|cms_media_items|cms_theme_blocks|cms_menus|cms_widgets)\b/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('users', [
            'id' => self::USER, 'username' => 'costuser', 'email' => 'cost@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Cost', 'last_name' => 'Counter',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAnAnswerWithNoPageAroundItReadsNothingForOne(): void
    {
        $this->signIn();

        $queries = $this->queriesOf('/users/keepalive');

        $this->assertResponseSuccess();
        $this->assertSame([], array_values((array)preg_grep(self::FOR_A_LAYOUT, $queries)));
        $this->assertSame([], array_values((array)preg_grep('/FROM `?seasons`?\b/', $queries)));
    }

    #[WithoutErrorHandler]
    public function testAnAdminPageDoesNotReadThePublicOnes(): void
    {
        $this->signIn();

        $queries = $this->queriesOf('/admin/club/event-types');

        $this->assertResponseOk();
        $public = '/\b(cms_tokens|cms_theme_blocks|cms_menus|cms_widgets)\b/';
        $this->assertSame([], array_values((array)preg_grep($public, $queries)));
    }

    /** Counting records that name a deleted account described every table, on every visit. */
    #[WithoutErrorHandler]
    public function testTheAdminsFirstPageDoesNotDescribeTheDatabaseEachTime(): void
    {
        $this->signIn();
        $this->get('/admin');
        $this->signIn();

        $queries = $this->queriesOf('/admin');

        $this->assertResponseOk();
        $this->assertSame([], array_values((array)preg_grep('/information_schema|SHOW /i', $queries)));
    }

    /** Once for the address the site answers on, once for everything else. */
    #[WithoutErrorHandler]
    public function testThePageReadsTheSettingsOnce(): void
    {
        $this->signIn();

        foreach (['/', '/admin/club/event-types'] as $url) {
            $reads = preg_grep('/FROM `?site_settings`?\b/', $this->queriesOf($url));

            $this->assertResponseOk();
            $this->assertLessThanOrEqual(2, count((array)$reads), $url . "\n" . implode("\n", (array)$reads));
        }
    }

    /** Each of the site's own scripts carries the time it changed, so a browser fetches it again only then. */
    #[WithoutErrorHandler]
    public function testOurScriptsAndStylesCarryTheirDate(): void
    {
        foreach (['/', '/admin/club/event-types'] as $url) {
            $this->signIn();
            $this->get($url);
            $this->assertResponseOk();
            preg_match_all('~(?:src|href)="(/(?:js|css)/[^"]+)"~', (string)$this->_response->getBody(), $found);

            $this->assertNotSame([], $found[1]);
            foreach ($found[1] as $asset) {
                [$path, $stamp] = explode('?', $asset) + [1 => ''];
                $this->assertSame((string)filemtime(WWW_ROOT . ltrim($path, '/')), $stamp, $asset);
            }
        }
    }

    private function signIn(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::USER)]);
    }

    /** @return list<string> */
    private function queriesOf(string $url): array
    {
        $queries = $this->queriesDuring(fn() => $this->get($url));
        if (getenv('COST')) {
            fwrite(STDERR, count($queries) . ' ' . $url . "\n");
        }

        return $queries;
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->delete('users', ['id' => self::USER]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
