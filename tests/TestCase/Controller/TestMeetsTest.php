<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Lib\EncryptedSetting;
use App\Lib\Hytek\MeetEventsFile;
use App\Service\MeetEntries\ClubEntryExport;
use App\Service\MeetEntries\ClubEntryPayments;
use App\Service\MeetEntries\MeetDetailsFromFile;
use App\Service\MeetEntries\TestMeets;
use App\Service\PaymentLedgerService;
use App\Service\SandboxStripe;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Lib\Hytek\MeetEventsFileTest;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\DateTime;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * A test meet: the entry workflow tried end to end on the card processor's sandbox. Seen and
 * registered for by executives only, its money out of every figure, its file named TEST-, and
 * ended with everything attached to it.
 */
class TestMeetsTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    private const TEST_MEET = 97901;
    private const REAL_MEET = 97902;
    private const SEASON = 97901;
    private const TEMPLATE = 97901;
    private const TRIGGER = 97901;
    private const CASH_TYPE = 97901;

    private const KEY_SETTINGS = [
        'stripe_secret_key', 'stripe_publishable_key', 'stripe_webhook_secret',
        'stripe_test_secret_key', 'stripe_test_publishable_key', 'stripe_test_webhook_secret',
    ];

    private const EXEC = '9c790000-0000-4000-8000-000000000001';
    private const ADMIN = '9c790000-0000-4000-8000-000000000002';
    private const MEMBER = '9c790000-0000-4000-8000-000000000003';
    private const SWIMMER = '9c790000-0000-4000-8000-000000000011';

    /**
     * Payments written by a test for somebody this test does not wipe by user.
     *
     * @var list<string>
     */
    private array $payments = [];

    /**
     * Whether this test added the pool place type.
     */
    private bool $placeType = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $users = [
            self::EXEC => ['tm-exec', 'user', 0],
            self::ADMIN => ['tm-admin', 'superuser', 1],
            self::MEMBER => ['tm-member', 'user', 0],
        ];
        foreach ($users as $id => [$username, $role, $super]) {
            $c->insert('users', [
                'id' => $id, 'username' => $username, 'email' => $username . '@example.test', 'password' => 'x',
                'role' => $role, 'is_superuser' => $super, 'active' => 1,
                'first_name' => 'Tm', 'last_name' => 'Tester', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        // The latest season with executives counts, so a far one makes this test's executive one.
        $c->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => date('Y-m-d', strtotime('+900 days')),
            'end_date' => date('Y-m-d', strtotime('+1200 days')),
        ]);
        $c->insert('club_executives', ['user_id' => self::EXEC, 'season_id' => self::SEASON, 'club_executive_role_id' => 1]);

        $start = date('Y-m-d 09:00:00', strtotime('+20 days'));
        foreach ([self::TEST_MEET => [1, 'TEST – Riverbend Fall Open'], self::REAL_MEET => [0, 'Riverbend Fall Open']] as $id => [$test, $name]) {
            $c->insert('meets', [
                'id' => $id, 'is_externally_hosted' => 1, 'has_club_registration' => 1,
                'start_datetime' => $start, 'end_datetime' => $start,
                'registration_deadline' => date('Y-m-d 23:59:00', strtotime('+10 days')),
                'is_published' => 1, 'is_test' => $test, 'age_rule' => 'age_on_dec31',
            ]);
            $c->insert('content_translations', ['model' => 'Meets', 'foreign_key' => $id, 'field' => 'name', 'locale' => 'en', 'content' => $name]);
        }
        $c->insert('meet_swimmers', [
            'id' => self::SWIMMER, 'meet_id' => self::TEST_MEET, 'user_id' => self::EXEC,
            'first_name' => 'Tm', 'last_name' => 'Tester', 'email' => 'tm-exec@example.test',
            'date_of_birth' => '1980-01-01', 'swim_gender_id' => 1,
        ]);
        $c->insert('meet_swimmer_registrations', [
            'id' => self::SWIMMER, 'meet_swimmer_id' => self::SWIMMER, 'registration_status' => 'confirmed',
            'payment_status' => 'pending', 'total_amount' => 30,
        ]);
        // A site with no settings at all is sent to setup.
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        if (!$c->selectQuery('id', 'payment_types')->where(['code' => 'cash'])->execute()->fetch()) {
            $c->insert('payment_types', ['id' => self::CASH_TYPE, 'code' => 'cash', 'is_system_type' => 1]);
        }
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testAPackageMakesANewMeetNamedTestThatIsPublishedForItsTesters(): void
    {
        $c = ConnectionManager::get('test');
        if (!$c->selectQuery('id', 'place_types')->where(['id' => 1])->execute()->fetch()) {
            $c->insert('place_types', ['id' => 1]);
            $this->placeType = true;
        }
        $proposal = (new MeetDetailsFromFile())->proposal(MeetEventsFile::read(MeetEventsFileTest::EV3, 'events.ev3'));

        $meet = (new MeetDetailsFromFile())->create($proposal, ['en'], false, true);

        $this->assertTrue($meet->is_test);
        $this->assertTrue($meet->is_published, 'its pages work for the executives testing it');
        $this->assertSame('TEST – Riverbend Fall Open', $meet->name);
        $differences = (new MeetDetailsFromFile())->differences($meet, $proposal);
        $this->assertNotContains('name', array_column($differences, 'field'), 'reading the file again keeps the TEST name');
        (new TestMeets())->end($meet);
        $this->assertFalse(TableRegistry::getTableLocator()->get('Meets')->exists(['Meets.id' => $meet->id]));
    }

    public function testOnlyExecutivesSeeItOnTheHomePage(): void
    {
        $this->signIn(self::EXEC);
        $this->get('/');
        $this->assertResponseContains('TEST – Riverbend Fall Open');

        foreach ([self::ADMIN, self::MEMBER, null] as $who) {
            $this->signIn($who);
            $this->get('/');
            $this->assertResponseOk();
            $this->assertResponseNotContains('TEST – Riverbend Fall Open', 'not on the home page of ' . ($who ?? 'a visitor'));
            $this->assertResponseContains('Riverbend Fall Open', 'the real meet is');
        }
    }

    #[WithoutErrorHandler]
    public function testMembersAndThePublicCannotOpenIt(): void
    {
        $this->get('/meets');
        $this->assertResponseNotContains('TEST – Riverbend Fall Open');

        foreach ([self::MEMBER, null] as $who) {
            $this->signIn($who);
            $this->get('/meets/view/' . self::TEST_MEET);
            $this->assertRedirect('/meets');
            $this->get('/meets/register/' . self::TEST_MEET);
            $this->assertRedirect('/meets');
        }

        $this->signIn(self::ADMIN);
        $this->get('/meets/view/' . self::TEST_MEET);
        $this->assertResponseOk('an administrator can look at it');
    }

    #[WithoutErrorHandler]
    public function testOnlyExecutivesMayRegisterWithNoMembershipAsked(): void
    {
        $this->signIn(self::ADMIN);
        $this->get('/meets/register/' . self::TEST_MEET);
        $this->assertRedirect('/meets/view/' . self::TEST_MEET);
        $this->assertFlashMessage('This is a test meet. Only the club’s executives can register for it.');

        // Their own entry is elsewhere, so the wizard opens rather than saying they are registered.
        ConnectionManager::get('test')->updateQuery('meet_swimmers')->set(['user_id' => self::MEMBER, 'email' => 'tm-member@example.test'])
            ->where(['id' => self::SWIMMER])->execute();
        $this->signIn(self::EXEC);
        $this->get('/meets/register/' . self::TEST_MEET);
        $this->assertResponseOk('an executive with no paid membership registers');
    }

    public function testItsPaymentsAreMarkedAndBelongToNoSeason(): void
    {
        $ledger = new PaymentLedgerService();
        $item = ['model' => 'MeetSwimmerRegistrations', 'foreign_key' => self::SWIMMER, 'amount' => 30];
        $paid = $ledger->record(['userId' => self::EXEC, 'amount' => 30, 'method' => 'cash', 'items' => [$item]]);
        $refund = $ledger->refund([
            'userId' => self::EXEC, 'amount' => 30, 'method' => 'cash', 'items' => [$item],
            'refundedPaymentId' => $paid->id,
        ]);
        $real = $ledger->record([
            'userId' => self::MEMBER, 'amount' => 10, 'method' => 'cash',
            'items' => [['model' => 'StoreOrders', 'foreign_key' => '1', 'amount' => 10]],
        ]);
        $this->payments[] = $real->id;

        $this->assertTrue($paid->is_test);
        $this->assertTrue($refund->is_test, 'a refund is marked as the payment it gives back');
        $this->assertFalse($real->is_test);
        $seasons = TableRegistry::getTableLocator()->get('PaymentItems')->unhydratedFind('paymentSeasons')->all()->toList();
        $placed = array_column($seasons, 'payment_id');
        $this->assertNotContains($paid->id, $placed, 'no season counts it');
        $this->assertNotContains($refund->id, $placed);
    }

    public function testItsEmailsSayTestInTheSubject(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('email_templates', [
            'id' => self::TEMPLATE, 'slug' => 'tm-pay', 'name' => 'Pay', 'category' => 'system', 'is_active' => 1,
            'body_html' => '{{body}}', 'subject' => 'Pay for your entry', 'default_body' => '<p>Pay.</p>',
        ]);
        $c->insert('email_triggers', [
            'id' => self::TRIGGER, 'event_key' => ClubEntryPayments::EVENT,
            'email_template_id' => self::TEMPLATE, 'recipient_roles' => '["subject"]', 'is_active' => 1,
        ]);
        $this->get('/meets'); // the routes, which the link in the email is made from
        $registration = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->get(self::SWIMMER);
        $registration->set('payment_token', str_repeat('ab', 24));

        $this->assertTrue((new ClubEntryPayments())->request($registration, self::ADMIN));

        $this->assertMailSentTo('tm-exec@example.test');
        $this->assertMailSubjectContains('[TEST] Pay for your entry');
    }

    public function testItsEntryFileIsNamedTest(): void
    {
        $name = ClubEntryExport::forMeet(self::TEST_MEET)->fileName(new DateTime('2026-12-20'));

        $this->assertSame('TEST-Riverbend-Fall-Open-entries-2026-12-20.sd3', $name);
        $this->assertSame(
            'Riverbend-Fall-Open-entries-2026-12-20.sd3',
            ClubEntryExport::forMeet(self::REAL_MEET)->fileName(new DateTime('2026-12-20')),
        );
    }

    public function testTheSandboxTakesTestKeysOnly(): void
    {
        $this->assertTrue((new SandboxStripe('sk_test_a', 'pk_test_b'))->isConfigured());
        $this->assertFalse((new SandboxStripe('sk_live_a', 'pk_test_b'))->isConfigured(), 'never a live key');
        $this->assertFalse((new SandboxStripe('sk_test_a', 'pk_live_b'))->isConfigured());
        $this->assertFalse((new SandboxStripe('sk_test_a', ''))->isConfigured(), 'no card form without its key');
        $this->assertInstanceOf(SandboxStripe::class, TestMeets::stripe(true));
    }

    public function testEndingTheTestDeletesItWithItsMoneyAndNothingElse(): void
    {
        $ledger = new PaymentLedgerService();
        $ledger->record(['userId' => self::EXEC, 'amount' => 30, 'method' => 'cash', 'items' => [
            ['model' => 'MeetSwimmerRegistrations', 'foreign_key' => self::SWIMMER, 'amount' => 30],
        ]]);
        $real = $ledger->record([
            'userId' => self::MEMBER, 'amount' => 10, 'method' => 'cash',
            'items' => [['model' => 'StoreOrders', 'foreign_key' => '1', 'amount' => 10]],
        ]);
        $this->payments[] = $real->id;

        ConnectionManager::get('test')->insert('card_checkouts', [
            'payment_intent_id' => 'pi_tm_unfinished', 'kind' => 'meet', 'is_test' => 1,
            'foreign_key' => self::SWIMMER, 'payload' => '{"meet_id":' . self::TEST_MEET . '}',
            'created' => gmdate('Y-m-d H:i:s'),
        ]);

        $this->signIn(self::ADMIN);
        $this->post('/admin/meet/entry-files/end-test/' . self::REAL_MEET);
        $this->assertFlashMessage('That meet is not a test meet, so it is not ended this way.');
        $this->post('/admin/meet/entry-files/end-test/' . self::TEST_MEET);
        $this->assertRedirectContains('/admin/meet/entry-files/start');

        $locator = TableRegistry::getTableLocator();
        $this->assertFalse($locator->get('Meets')->exists(['Meets.id' => self::TEST_MEET]));
        $this->assertTrue($locator->get('Meets')->exists(['Meets.id' => self::REAL_MEET]));
        $this->assertFalse($locator->get('MeetSwimmerRegistrations')->exists(['id' => self::SWIMMER]));
        $this->assertFalse($locator->get('PaymentItems')->exists(['foreign_key' => self::SWIMMER]));
        $this->assertSame(0, $locator->get('Payments')->find()->where(['user_id' => self::EXEC])->count());
        $this->assertTrue($locator->get('Payments')->exists(['id' => $real->id]), 'a real payment stays');
        $this->assertFalse(
            $locator->get('CardCheckouts')->exists(['payment_intent_id' => 'pi_tm_unfinished']),
            'a late word from the processor finds nothing to deliver',
        );
    }

    /**
     * The sandbox's own test keys on a site taking real payments; the site's, when the site itself
     * runs on test keys; never one key of each, and never a live one.
     */
    public function testTheSandboxUsesItsOwnTestKeysOrASandboxSitesKeys(): void
    {
        $c = ConnectionManager::get('test');
        $set = function (array $settings) use ($c): void {
            $c->deleteQuery('site_settings')->where(['setting_key IN' => self::KEY_SETTINGS])->execute();
            foreach ($settings as $key => $value) {
                $c->insert('site_settings', ['setting_key' => $key, 'setting_value' => $value]);
            }
            TableRegistry::getTableLocator()->get('SiteSettings')->remember();
        };
        $secret = fn(string $value): string => EncryptedSetting::encrypt($value);
        try {
            $set([
                'stripe_secret_key' => $secret('sk_live_x'), 'stripe_publishable_key' => 'pk_live_x',
                'stripe_test_secret_key' => $secret('sk_test_own'), 'stripe_test_publishable_key' => 'pk_test_own',
                'stripe_test_webhook_secret' => $secret('whsec_own'),
            ]);
            $sandbox = new SandboxStripe();
            $this->assertTrue($sandbox->isConfigured());
            $this->assertSame('pk_test_own', $sandbox->publishableKey());
            $this->assertFalse($sandbox->isTheSitesKeys());
            $this->assertTrue($sandbox->hasWebhookSecret());

            // A sandbox site: its own keys are the sandbox, and its events reach the ordinary address.
            $set([
                'stripe_secret_key' => $secret('sk_test_site'), 'stripe_publishable_key' => 'pk_test_site',
                'stripe_webhook_secret' => $secret('whsec_site'),
            ]);
            $sandbox = new SandboxStripe();
            $this->assertSame('pk_test_site', $sandbox->publishableKey());
            $this->assertTrue($sandbox->isTheSitesKeys());
            $this->assertFalse(SandboxStripe::own()->isConfigured(), 'the sandbox address has keys of its own or none');

            // Half a pair of its own, on a live site: no sandbox, rather than a key from each account.
            $set([
                'stripe_secret_key' => $secret('sk_live_x'), 'stripe_publishable_key' => 'pk_live_x',
                'stripe_test_secret_key' => $secret('sk_test_own'),
            ]);
            $this->assertFalse((new SandboxStripe())->isConfigured());
        } finally {
            $set([]);
        }
    }

    public function testMakingItTheRealMeetKeepsTheSetupAndDropsTheRehearsal(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('content_translations', [
            'model' => 'Meets', 'foreign_key' => self::TEST_MEET, 'field' => 'name', 'locale' => 'fr',
            'content' => 'TEST – Omnium d’automne',
        ]);
        $c->insert('meet_fees', ['meet_id' => self::TEST_MEET, 'fee_type' => 'base', 'amount' => 30]);
        $c->insert('meet_volunteers', [
            'meet_id' => self::TEST_MEET, 'user_id' => self::EXEC, 'first_name' => 'Tm', 'last_name' => 'Tester',
            'email' => 'tm-exec@example.test', 'city' => 'Riverbend',
        ]);
        $c->insert('card_checkouts', [
            'payment_intent_id' => 'pi_tm_unfinished', 'kind' => 'meet', 'is_test' => 1,
            'foreign_key' => self::SWIMMER, 'payload' => '{"meet_id":' . self::TEST_MEET . '}',
            'created' => gmdate('Y-m-d H:i:s'),
        ]);
        $ledger = new PaymentLedgerService();
        $ledger->record(['userId' => self::EXEC, 'amount' => 30, 'method' => 'cash', 'items' => [
            ['model' => 'MeetSwimmerRegistrations', 'foreign_key' => self::SWIMMER, 'amount' => 30],
        ]]);

        $this->signIn(self::EXEC);
        $this->post('/admin/meet/entry-files/go-live/' . self::REAL_MEET);
        $this->assertFlashMessage('That meet is not a test meet, so it is already real.');
        $this->post('/admin/meet/entry-files/go-live/' . self::TEST_MEET);
        $this->assertRedirectContains('/admin/meet/entry-files/index/' . self::TEST_MEET);

        $locator = TableRegistry::getTableLocator();
        $meet = $locator->get('Meets')->find('translations')->where(['Meets.id' => self::TEST_MEET])->firstOrFail();
        $this->assertFalse($meet->get('is_test'));
        $this->assertFalse($meet->get('is_published'), 'opened to members when the club is ready');
        $names = array_map(fn($t) => $t->get('name'), $meet->get('_translations'));
        $this->assertSame(['en' => 'Riverbend Fall Open', 'fr' => 'Omnium d’automne'], $names);
        $this->assertTrue($locator->get('MeetFees')->exists(['meet_id' => self::TEST_MEET]), 'its setup stays');
        $this->assertFalse($locator->get('MeetSwimmers')->exists(['meet_id' => self::TEST_MEET]));
        $this->assertFalse($locator->get('MeetSwimmerRegistrations')->exists(['id' => self::SWIMMER]));
        $this->assertFalse($locator->get('MeetVolunteers')->exists(['meet_id' => self::TEST_MEET]));
        $this->assertFalse($locator->get('CardCheckouts')->exists(['payment_intent_id' => 'pi_tm_unfinished']));
        $this->assertSame(0, $locator->get('Payments')->find()->where(['user_id' => self::EXEC])->count());
    }

    private function signIn(?string $userId): void
    {
        $this->_session = [];
        if ($userId !== null) {
            $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($userId)]);
        }
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $users = [self::EXEC, self::ADMIN, self::MEMBER];
        $rows = $c->selectQuery('id', 'payments')->where(['user_id IN' => $users])->execute()->fetchAll('assoc');
        $paymentIds = array_merge($this->payments, array_column($rows, 'id'));
        if ($paymentIds !== []) {
            $c->deleteQuery('payment_items')->where(['payment_id IN' => $paymentIds])->execute();
            $c->deleteQuery('payments')->where(['id IN' => $paymentIds])->execute();
        }
        $c->deleteQuery('card_checkouts')->where(['payment_intent_id' => 'pi_tm_unfinished'])->execute();
        $c->deleteQuery('meet_fees')->where(['meet_id IN' => [self::TEST_MEET, self::REAL_MEET]])->execute();
        $c->deleteQuery('meet_volunteers')->where(['meet_id IN' => [self::TEST_MEET, self::REAL_MEET]])->execute();
        $c->deleteQuery('meet_swimmer_registrations')->where(['id' => self::SWIMMER])->execute();
        $c->deleteQuery('meet_swimmers')->where(['id' => self::SWIMMER])->execute();
        $c->deleteQuery('meets')->where(['id IN' => [self::TEST_MEET, self::REAL_MEET]])->execute();
        $c->deleteQuery('content_translations')->where(['model' => 'Meets', 'foreign_key IN' => [self::TEST_MEET, self::REAL_MEET]])->execute();
        $c->deleteQuery('club_executives')->where(['season_id' => self::SEASON])->execute();
        $c->deleteQuery('seasons')->where(['id' => self::SEASON])->execute();
        $c->deleteQuery('email_triggers')->where(['id' => self::TRIGGER])->execute();
        $c->deleteQuery('email_templates')->where(['id' => self::TEMPLATE])->execute();
        $c->deleteQuery('email_logs')->where(['email_template_id' => self::TEMPLATE])->execute();
        $c->deleteQuery('users')->where(['id IN' => $users])->execute();
        $c->deleteQuery('site_settings')->where(['setting_key' => 'locales'])->execute();
        $c->deleteQuery('payment_types')->where(['id' => self::CASH_TYPE])->execute();
        if ($this->placeType) {
            $c->deleteQuery('place_types')->where(['id' => 1])->execute();
            $this->placeType = false;
        }
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        $this->payments = [];
    }
}
