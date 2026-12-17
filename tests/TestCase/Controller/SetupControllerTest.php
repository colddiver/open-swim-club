<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Service\SetupAccess;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Controller\Admin\Season\SeasonChecksFixtureTrait;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The first-run wizard makes a superuser, so it opens once.
 */
class SetupControllerTest extends AppTestCase
{
    use IntegrationTestTrait;
    use SeasonChecksFixtureTrait;

    protected function setUp(): void
    {
        parent::setUp();
        SetupAccess::finish();
        $this->seedSeasons();
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        SetupAccess::finish();
        $this->wipeSeasons();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testItIsClosedOnceThereIsAnAccount(): void
    {
        foreach (['/setup', '/setup/site-info', '/setup/admin-user', '/setup/run'] as $page) {
            $this->get($page);
            $this->assertRedirect('/', $page);
        }
        // The settings lost, or not yet written: there is still an account.
        ConnectionManager::get('test')->execute('DELETE FROM site_settings');
        $this->get('/setup');
        $this->assertRedirect('/');
        $this->get('/login');
        $this->assertResponseOk('and the site does not send anybody back and forth');
    }

    /** After a reset it is the superuser who reset it, or whoever reads the server's files, who goes on. */
    #[WithoutErrorHandler]
    public function testAfterAResetItAsksForTheCode(): void
    {
        $this->emptySite();
        $code = SetupAccess::requireCode();

        $this->get('/setup');
        $this->assertResponseOk();
        $this->assertResponseNotContains('locales[]');
        $this->assertResponseNotContains($code);
        $this->get('/setup/run');
        $this->assertRedirectContains('/setup');

        $this->post('/setup/unlock', ['code' => 'not-it']);
        $this->assertRedirectContains('/setup');
        $this->get('/setup');
        $this->assertResponseNotContains('locales[]');

        $this->session([SetupAccess::SESSION => $code]);
        $this->get('/setup');
        $this->assertResponseOk();
        $this->assertResponseContains('locales[]');
    }

    #[WithoutErrorHandler]
    public function testTheCodeOpensIt(): void
    {
        $this->emptySite();
        $code = SetupAccess::requireCode();

        $this->post('/setup/unlock', ['code' => " $code\n"]);

        $this->assertRedirectContains('/setup');
        $this->assertSession($code, SetupAccess::SESSION);
    }

    #[WithoutErrorHandler]
    public function testANewSiteIsAskedItsAddress(): void
    {
        $this->emptySite();

        $this->session(['setup' => ['locales' => ['en']]]);
        $this->configRequest(['headers' => ['Host' => 'club.example', 'X-Forwarded-Proto' => 'https']]);
        $this->get('/setup/site-info');
        $this->assertResponseOk();
        $this->assertResponseContains('name="full_base_url"');

        $this->session(['setup' => ['locales' => ['en']]]);
        $this->post('/setup/site-info', ['site_name' => ['en' => 'Club'], 'full_base_url' => 'club.example']);
        $this->assertResponseOk();
        $this->assertResponseContains('https://www.yourclub.ca');
    }

    /** No account and no settings, as a new database is. */
    private function emptySite(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->execute('DELETE FROM users');
        $c->execute('DELETE FROM site_settings');
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
    }
}
