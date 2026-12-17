<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Entity\User;
use App\Service\CoachPayoutSetup;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\FakeStripeTrait;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Setting up a coach to be paid to their bank account (SEC-64): the club asks by email, and the
 * coach does it. The button once took the treasurer's own browser to the form for the coach's bank
 * details, while the screen said the coach had been written to.
 */
class PayoutSetupTest extends AppTestCase
{
    use EmailTrait;
    use FakeStripeTrait;
    use IntegrationTestTrait;

    private const ID = 98986;
    private const ADMIN = '9cb86000-0000-4000-8000-000000000001';
    private const COACH = '9cb86000-0000-4000-8000-000000000002';
    private const MEMBER = '9cb86000-0000-4000-8000-000000000003';

    private string $coach;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        Cache::clear('rate_limit');
        $this->startFakeStripe();
        $this->enableCsrfToken();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('site_settings', ['setting_key' => 'full_base_url', 'setting_value' => 'http://localhost']);
        $c->insert('seasons', [
            'id' => self::ID, 'start_date' => date('Y-m-d', strtotime('-1 month')),
            'end_date' => date('Y-m-d', strtotime('+6 months')),
        ]);
        foreach ([self::ADMIN => 'Addie', self::COACH => 'Coco', self::MEMBER => 'Mel'] as $id => $name) {
            $c->insert('users', [
                'id' => $id, 'username' => $name . 'setup', 'email' => strtolower($name) . '.setup@example.test',
                'password' => 'x', 'role' => 'user', 'is_superuser' => (int)($id === self::ADMIN), 'active' => 1,
                'first_name' => $name, 'last_name' => 'Setup',
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('club_coaches', [
            'user_id' => self::COACH, 'season_id' => self::ID, 'fee' => 40, 'fee_type' => 'practice',
        ]);
        $this->coach = (string)TableRegistry::getTableLocator()->get('ClubCoaches')->find()
            ->where(['user_id' => self::COACH])->firstOrFail()->get('id');
        $c->insert('email_templates', [
            'id' => self::ID, 'slug' => 'setup_test', 'name' => 'Setup', 'category' => 'system', 'is_active' => 1,
            'subject' => 'Get paid', 'body_html' => '{{body}}',
            'default_body' => '<p>Hi {{user.first_name}}: {{payouts.setup_url}}</p>',
        ]);
        foreach (['subject' => 'Get paid', 'default_body' => '<p>Hi {{user.first_name}}: {{payouts.setup_url}}</p>'] as $f => $text) {
            $c->insert('content_translations', [
                'locale' => 'en', 'model' => 'EmailTemplates', 'foreign_key' => self::ID, 'field' => $f, 'content' => $text,
            ]);
        }
        $c->insert('email_triggers', [
            'id' => self::ID, 'event_key' => CoachPayoutSetup::EVENT, 'email_template_id' => self::ID,
            'recipient_roles' => '["subject"]', 'is_active' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        $this->stopFakeStripe();
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testInvitingACoachWritesToTheCoach(): void
    {
        $this->signInAs(self::ADMIN);

        $this->post($this->inviteUrl());

        $this->assertRedirect('/admin/payment/staff-payouts/unpaid');
        $this->assertMailCount(1);
        $this->assertMailSentTo('coco.setup@example.test');
        $this->assertMailContains('Hi Coco: http://localhost/payout-setup');
        $this->assertNotNull(CoachPayoutSetup::invitedAt($this->user(self::COACH)));
        $this->assertSame([], $this->processor->onboarding, 'the form is for the coach to open');
    }

    /** Nobody is told that something was sent when nothing was. */
    #[WithoutErrorHandler]
    public function testItSaysSoWhenTheEmailIsSwitchedOff(): void
    {
        ConnectionManager::get('test')->update('email_triggers', ['is_active' => 0], ['id' => self::ID]);
        $this->signInAs(self::ADMIN);

        $this->post($this->inviteUrl());

        $this->assertNoMailSent();
        $this->assertFlashElement('flash/error');
        $this->assertNull(CoachPayoutSetup::invitedAt($this->user(self::COACH)));
    }

    #[WithoutErrorHandler]
    public function testSomebodyWhoIsReadyIsNotAskedAgain(): void
    {
        $this->hasAccount();
        $this->processor->accountTransfers = 'active';
        $this->signInAs(self::ADMIN);

        $this->post($this->inviteUrl());

        $this->assertNoMailSent();
        $this->assertTrue((bool)$this->user(self::COACH)->provider_payout_onboarding_complete);
    }

    #[WithoutErrorHandler]
    public function testALinkCannotInviteAnybody(): void
    {
        $this->signInAs(self::ADMIN);

        $this->get($this->inviteUrl());

        // Refused: PostOnlyRedirectMiddleware sends the reader on rather than show a 405.
        $this->assertRedirect('/admin');
        $this->assertNoMailSent();
    }

    /** A form inside the payout form is one the browser throws away, and its button does nothing. */
    #[WithoutErrorHandler]
    public function testTheInviteButtonHasAFormOfItsOwn(): void
    {
        $this->hasCoached();
        $this->signInAs(self::ADMIN);

        $this->get('/admin/payment/staff-payouts/pay/' . $this->coach);

        $this->assertResponseOk();
        $page = (string)$this->_response->getBody();
        $invite = strpos($page, 'action="' . $this->inviteUrl() . '"');
        $this->assertNotFalse($invite);
        $this->assertLessThan($invite, strpos($page, '</form>', (int)strpos($page, 'id="payout-form"')));
    }

    /** A coach who wants a cheque has no account with the provider, and is still owed the money. */
    #[WithoutErrorHandler]
    public function testACoachWithNoAccountCanStillBePaidFromTheUnpaidList(): void
    {
        $this->hasCoached();
        $this->signInAs(self::ADMIN);

        $this->get('/admin/payment/staff-payouts/unpaid?season_id=' . self::ID);

        $this->assertResponseContains('/admin/payment/staff-payouts/pay/' . $this->coach);
    }

    // ── The coach's side ──────────────────────────────────────────────────────

    /** The email reaches somebody who is signed out: they sign in, and come back to it. */
    #[WithoutErrorHandler]
    public function testTheLinkAsksForASignInAndLeadsBack(): void
    {
        $this->get('/payout-setup');

        $this->assertRedirectContains('/login');
        $this->assertRedirectContains('payout-setup');
    }

    #[WithoutErrorHandler]
    public function testTheCoachIsAskedForTheirPasswordFirst(): void
    {
        $this->signInAs(self::COACH);

        $this->get('/payout-setup');
        $this->assertResponseOk();
        $this->assertResponseContains('Set it up with Stripe');

        $this->post('/payout-setup');
        $this->assertRedirectContains('/users/step-up');
        $this->assertNull($this->user(self::COACH)->provider_payout_account_id);
    }

    /** Stripe sends the coach back to the site's own address, whatever name this was asked under. */
    #[WithoutErrorHandler]
    public function testThenTheCoachGoesToTheForm(): void
    {
        ConnectionManager::get('test')->update(
            'site_settings',
            ['setting_value' => 'https://club.example.test'],
            ['setting_key' => 'full_base_url'],
        );
        $before = Router::fullBaseUrl();
        try {
            $this->signInAs(self::COACH, ['stepUpAt' => time()]);
            $this->configRequest(['environment' => ['HTTP_HOST' => 'elsewhere.example.test']]);
            $this->post('/payout-setup');
        } finally {
            Router::fullBaseUrl($before);
        }

        $this->assertRedirect('https://connect.example.test/start');
        $this->assertSame('acct_new', $this->user(self::COACH)->provider_payout_account_id);
        $back = 'https://club.example.test/payout-setup?back=1';
        $this->assertSame([$back, $back], $this->processor->onboarding);
    }

    /** Coming back is not having finished: only the provider's word is. */
    #[WithoutErrorHandler]
    public function testComingBackAsksTheProviderWhereTheyStand(): void
    {
        $this->hasAccount();
        $this->signInAs(self::COACH);

        $this->get('/payout-setup');
        $this->assertResponseContains('This is not finished yet');
        $this->assertFalse((bool)$this->user(self::COACH)->provider_payout_onboarding_complete);

        $this->processor->accountTransfers = 'active';
        $this->get('/payout-setup?back=1');
        $this->assertResponseContains('All set');
        $this->assertTrue((bool)$this->user(self::COACH)->provider_payout_onboarding_complete);
    }

    #[WithoutErrorHandler]
    public function testItIsNotForSomebodyWhoDoesNotCoach(): void
    {
        $this->signInAs(self::MEMBER, ['stepUpAt' => time()]);

        $this->post('/payout-setup');

        $this->assertResponseCode(404);
        $this->assertNull($this->user(self::MEMBER)->provider_payout_account_id);
    }

    private function inviteUrl(): string
    {
        return '/admin/payment/staff-payouts/invite/' . self::COACH;
    }

    /** One practice, given and not paid. */
    private function hasCoached(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('places', ['id' => self::ID]);
        $c->insert('season_practices', [
            'id' => self::ID, 'season_id' => self::ID, 'place_id' => self::ID,
            'date' => date('Y-m-d', strtotime('-3 days')), 'start_time' => '18:00:00', 'end_time' => '19:00:00',
            'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);
        $c->insert('club_coaches_season_practices', [
            'club_coach_id' => $this->coach, 'season_practice_id' => self::ID, 'is_paid' => 0,
        ]);
    }

    private function hasAccount(): void
    {
        ConnectionManager::get('test')->update(
            'users',
            ['provider_payout_account_id' => 'acct_coco'],
            ['id' => self::COACH],
        );
    }

    private function user(string $id): User
    {
        /** @var \App\Model\Entity\User $user */
        $user = TableRegistry::getTableLocator()->get('Users')->get($id);

        return $user;
    }

    /** @param array<string, mixed> $more */
    private function signInAs(string $id, array $more = []): void
    {
        $this->session(['Auth' => $this->user($id)] + $more);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->delete('email_logs', ['email_template_id' => self::ID]);
        $c->delete('email_triggers', ['id' => self::ID]);
        $c->delete('content_translations', ['model' => 'EmailTemplates', 'foreign_key' => self::ID]);
        $c->delete('email_templates', ['id' => self::ID]);
        $c->delete('club_coaches_season_practices', ['season_practice_id' => self::ID]);
        $c->delete('season_practices', ['id' => self::ID]);
        $c->delete('places', ['id' => self::ID]);
        $c->delete('club_coaches', ['season_id' => self::ID]);
        $c->delete('seasons', ['id' => self::ID]);
        $c->delete('users', ['id IN' => [self::ADMIN, self::COACH, self::MEMBER]]);
        $c->delete('site_settings', ['setting_key IN' => ['locales', 'full_base_url']]);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
