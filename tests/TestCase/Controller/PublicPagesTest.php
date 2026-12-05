<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * What an anonymous visitor gets, page by page.
 *
 * The companion of PermissionRulesTest::testTheDoorsOpenToAnonymousVisitorsAreExactlyThese: that
 * one pins the list of public rules, this one dispatches the pages behind them and says which
 * answer each is meant to give. A rule that drifts loose shows up there; a page that starts
 * asking for a sign-in it never used to need, or stops asking for one it did, shows up here.
 */
class PublicPagesTest extends AppTestCase
{
    use IntegrationTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        ConnectionManager::get('test')->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function openToEveryone(): array
    {
        return [
            'the home page' => ['/'],
            'the news' => ['/news'],
            'the events' => ['/events'],
            'the workouts' => ['/workouts'],
            'the meets' => ['/meets'],
            'the contact form' => ['/contact'],
            'sign in' => ['/login'],
            'sign up' => ['/register'],
            'a forgotten password' => ['/users/request-reset-password'],
            'a sign-in link' => ['/users/request-login-link'],
            'a confirmation resend' => ['/users/resend-token-validation'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function askForASignIn(): array
    {
        return [
            // Public by rule, so the wizard can greet a newcomer; the controller asks for the
            // sign-in itself once there is something to protect.
            'the store' => ['/store'],
            'the season registration' => ['/seasons/register'],
            // Members only, since 2026-09-14: the roster named everyone at every practice.
            'the practices' => ['/season-practices'],
            'a member profile' => ['/users/profile'],
            'the admin' => ['/admin'],
        ];
    }

    #[DataProvider('openToEveryone')]
    #[WithoutErrorHandler]
    public function testAnyoneMayRead(string $url): void
    {
        $this->get($url);
        $this->assertResponseOk($url);
    }

    #[DataProvider('askForASignIn')]
    #[WithoutErrorHandler]
    public function testStrangersAreSentToSignIn(string $url): void
    {
        $this->get($url);
        $this->assertRedirectContains('/login', $url);
    }

    /**
     * The one open door that guards itself rather than being harmless.
     *
     * Every other rule on the anonymous list is open because what is behind it is public — a page,
     * a store front, a sign-in form. The Feedback machine API is open because a build script cannot
     * fill in a login form, and what is behind it can close somebody's bug report. So it belongs in
     * neither provider above: it answers 401, not 200 and not a redirect.
     *
     * The redirect is the part worth pinning. A machine cannot follow one, and a 302 to a sign-in
     * page read as success is exactly how a broken integration looks like a working one.
     */
    #[WithoutErrorHandler]
    public function testTheFeedbackApiIsOpenToRoutingButNotToAnybody(): void
    {
        $this->get('/feedback/api/reports/FB-0001');
        $this->assertResponseCode(401, 'reading a report without a token');

        $this->post('/feedback/api/reports/FB-0001/status', ['status' => 'released']);
        $this->assertResponseCode(401, 'and writing to one without a token');
        $this->assertResponseNotContains('login', 'a machine is refused, not redirected');
    }

    private function wipe(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
