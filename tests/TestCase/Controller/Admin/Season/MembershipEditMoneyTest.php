<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Model\Entity\SeasonMembership;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The money on a membership's screens: the rebate form, the payments card, and taking a
 * payment back off the books.
 *
 * The edit screen's rebate form posted `amount` long after addRebate() had moved on to
 * `rebate_mode` and `value`, so every rebate entered there arrived as zero and was refused
 * with "Please select a rebate type and enter a valid amount." (FB-0044). Its payments card
 * listed a Stripe payment and the refund of it as two identical amounts, never said which
 * money was entered by hand, and offered no way to remove a cash payment typed in by
 * mistake (FB-0043).
 *
 * Deleting is for a manual payment recorded in error, and says nothing to the member. A
 * refund is for money really given back, and tells them. The rules between the two are what
 * most of this covers.
 */
class MembershipEditMoneyTest extends AppTestCase
{
    // EmailTrait swaps every transport for its own double; see ResendInviteTest.
    use EmailTrait;
    use IntegrationTestTrait;

    private const SEASON = 8443;
    private const PACKAGE = 8443;
    private const REBATE_TYPE = 8443;
    private const PAYMENT_TYPE = 84;
    private const CASH_TYPE = 85;
    private const EMAIL_TEMPLATE = 8443;
    private const EMAIL_TRIGGER = 8443;

    private const REGISTRAR = '8b443000-0000-4000-8000-000000000001';
    private const MEMBER = '8b443000-0000-4000-8000-000000000002';
    private const MEMBERSHIP = '8b443000-0000-4000-8000-0000000000a1';
    private const OTHER_MEMBERSHIP = '8b443000-0000-4000-8000-0000000000a2';

    private const STRIPE = '8b443000-0000-4000-8000-0000000000b1';
    private const STRIPE_REFUND = '8b443000-0000-4000-8000-0000000000b2';
    private const CASH = '8b443000-0000-4000-8000-0000000000b3';
    private const CASH_REFUND = '8b443000-0000-4000-8000-0000000000b4';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('payment_types', ['id' => self::PAYMENT_TYPE, 'code' => 'fb-0043', 'is_system_type' => 1]);
        // A refund handed back by hand is written under the method it went back by.
        $conn->insert('payment_types', ['id' => self::CASH_TYPE, 'code' => 'cash', 'is_system_type' => 1]);
        // Relative to today: a season that ended is closed for money once its grace period runs
        // out, and these tests are about an open one.
        $conn->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => date('Y-m-d', strtotime('-1 month')),
            'end_date' => date('Y-m-d', strtotime('+6 months')),
        ]);
        $conn->insert('season_membership_packages', [
            'id' => self::PACKAGE, 'season_id' => self::SEASON, 'fee' => 300.00,
            'available_start_date' => date('Y-m-d', strtotime('-2 months')),
            'available_end_date' => date('Y-m-d', strtotime('+6 months')),
        ]);
        $conn->insert('season_rebate_types', [
            'id' => self::REBATE_TYPE, 'code' => 'executive', 'is_percentage' => 1, 'amount' => 100,
        ]);

        foreach ([self::REGISTRAR => 'Reggie', self::MEMBER => 'Exec'] as $id => $first) {
            $conn->insert('users', [
                'id' => $id, 'username' => strtolower($first) . '-fb0043',
                'email' => strtolower($first) . '-fb0043@example.test',
                'password' => 'x', 'role' => 'user',
                'is_superuser' => $id === self::REGISTRAR ? 1 : 0, 'active' => 1,
                'first_name' => $first, 'last_name' => 'Member',
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }

        $conn->insert('season_memberships', [
            'id' => self::MEMBERSHIP, 'user_id' => self::MEMBER, 'season_id' => self::SEASON,
            'season_membership_package_id' => self::PACKAGE, 'total_cost' => 300.00,
            'is_cancelled' => 0, 'is_paid' => 0,
        ]);

        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::REGISTRAR)]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /**
     * The edit screen posts what addRebate() reads, and a rebate for the whole fee goes through.
     */
    #[WithoutErrorHandler]
    public function testARebateCoveringTheWholeFeeCanBeAppliedFromTheEditScreen(): void
    {
        $this->get('/admin/season/memberships/edit/' . self::MEMBERSHIP);
        $this->assertResponseOk();
        $this->assertResponseContains('name="rebate_mode"');
        $this->assertResponseContains('name="value"');
        $this->assertResponseContains('name="return_to" value="edit"');

        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->post('/admin/season/memberships/add-rebate/' . self::MEMBERSHIP, [
            'return_to' => 'edit',
            'season_rebate_type_id' => self::REBATE_TYPE,
            'rebate_mode' => 'percent',
            'value' => '100',
            'notes' => 'Executive',
        ]);

        $this->assertRedirectContains('/admin/season/memberships/edit/' . self::MEMBERSHIP);
        $this->assertFlashMessageAt(0, 'Rebate applied. The member has been emailed the new total.');

        $membership = $this->membership();
        $this->assertEqualsWithDelta(0.0, (float)$membership->total_cost, 0.001, 'the rebate covers the whole fee');
        $this->assertTrue((bool)$membership->is_paid, 'a member who owes nothing is paid');
    }

    /**
     * A Stripe payment, its full refund and a cash payment are told apart on the edit screen,
     * and only the cash one can be deleted.
     */
    #[WithoutErrorHandler]
    public function testThePaymentsCardSaysWhichIsARefundAndWhichWasEnteredByHand(): void
    {
        $this->payment(self::STRIPE, 'inbound', 'stripe', 'ch_fb0043', '-3 days');
        $this->payment(self::STRIPE_REFUND, 'outbound', 'stripe', 're_fb0043', '-2 days', self::STRIPE);
        $this->payment(self::CASH, 'inbound', 'cash', 'offline', '-1 day');

        $this->get('/admin/season/memberships/edit/' . self::MEMBERSHIP);

        $this->assertResponseOk();
        $this->assertResponseContains('Refunded', 'a refund is marked as one, not shown as a second payment');
        $this->assertResponseContains('Stripe');
        $this->assertResponseContains('Manual', 'money entered by hand is tagged as such');
        $this->assertResponseContains('Refund or delete?', 'the registrar is told which to use when');
        $this->assertResponseContains('/admin/season/memberships/delete-payment/' . self::MEMBERSHIP . '/' . self::CASH);
        $this->assertResponseNotContains(
            '/admin/season/memberships/delete-payment/' . self::MEMBERSHIP . '/' . self::STRIPE,
            'a card payment is never offered for deletion',
        );
        // The card's forms must come after the edit form has closed, or the browser drops them.
        $body = (string)$this->_response->getBody();
        $this->assertGreaterThan(
            strpos($body, 'Save Changes'),
            strpos($body, 'id="payments"'),
            'the payments card sits outside the edit form',
        );
    }

    /**
     * A cash payment entered by mistake goes, with its line item, the paid flag follows, and
     * nobody is emailed.
     */
    #[WithoutErrorHandler]
    public function testAManualPaymentEnteredInErrorCanBeDeletedWithoutTellingTheMember(): void
    {
        $this->enableEmailTrigger();
        $this->payment(self::CASH, 'inbound', 'cash', 'offline', '-1 day');
        ConnectionManager::get('test')->update('season_memberships', ['is_paid' => 1], ['id' => self::MEMBERSHIP]);

        $this->postDelete(self::CASH, '/admin/season/memberships/edit/' . self::MEMBERSHIP);

        $this->assertRedirectContains('/admin/season/memberships/edit/' . self::MEMBERSHIP);
        // Currency and date are the club's formats, which are not what is being tested here.
        $this->assertFlashMessageContains('$300.00 payment recorded on');
        $this->assertFlashMessageContains('has been deleted. The member was not notified.');
        $this->assertFalse($this->paymentExists(self::CASH));
        $this->assertSame(0, $this->itemCount(self::CASH), 'its line item goes with it');
        $this->assertFalse((bool)$this->membership()->is_paid, 'with the money gone, the fee is owed again');
        $this->assertNoMailSent();
    }

    /**
     * A card payment cannot be deleted, only refunded.
     */
    #[WithoutErrorHandler]
    public function testACardPaymentCannotBeDeleted(): void
    {
        $this->payment(self::STRIPE, 'inbound', 'stripe', 'ch_fb0043', '-1 day');

        $this->postDelete(self::STRIPE);

        $this->assertFlashMessageAt(0, 'Only a payment recorded by hand can be deleted. A card payment is given back with a refund, which also tells the member.');
        $this->assertTrue($this->paymentExists(self::STRIPE));
    }

    /**
     * A manual payment with a refund against it stays, and the registrar is told why -- on the
     * screen before they try, and in the refusal if they do.
     */
    #[WithoutErrorHandler]
    public function testARefundedManualPaymentCannotBeDeletedAndTheReasonIsGiven(): void
    {
        $this->payment(self::CASH, 'inbound', 'cash', 'offline', '-2 days');
        $this->payment(self::CASH_REFUND, 'outbound', 'cash', 'offline', '-1 day', self::CASH, 50.00);

        $this->postDelete(self::CASH);

        $this->assertFlashMessageContains('This payment cannot be deleted. ');
        $this->assertFlashMessageContains('$50.00 of it has already been refunded, and the refund is recorded against it. Deleting it would leave a refund of nothing and a balance that no longer adds up.');
        $this->assertTrue($this->paymentExists(self::CASH));

        $this->get('/admin/season/memberships/view/' . self::MEMBERSHIP);
        $this->assertResponseOk();
        $this->assertResponseContains('$50.00 of it has already been refunded');
        $this->assertResponseNotContains('/admin/season/memberships/delete-payment/' . self::MEMBERSHIP . '/' . self::CASH);
    }

    /**
     * A payment that also pays for another record cannot be deleted from this one.
     */
    #[WithoutErrorHandler]
    public function testAPaymentSharedWithAnotherRecordCannotBeDeleted(): void
    {
        $this->payment(self::CASH, 'inbound', 'cash', 'offline', '-1 day');
        ConnectionManager::get('test')->insert('payment_items', [
            'payment_id' => self::CASH, 'model' => 'SeasonMemberships',
            'foreign_key' => self::OTHER_MEMBERSHIP, 'amount' => 100.00,
        ]);

        $this->postDelete(self::CASH);

        $this->assertFlashMessageAt(0, 'This payment cannot be deleted. It also pays for something other than this membership, and deleting it here would remove that money too.');
        $this->assertTrue($this->paymentExists(self::CASH));
    }

    /**
     * Closed books are closed to deletion too, and the screen does not offer it.
     */
    #[WithoutErrorHandler]
    public function testNothingCanBeDeletedOnceTheSeasonsBooksAreClosed(): void
    {
        $this->payment(self::CASH, 'inbound', 'cash', 'offline', '-1 day');
        ConnectionManager::get('test')->update(
            'seasons',
            ['financials_locked_at' => date('Y-m-d H:i:s', strtotime('-1 hour'))],
            ['id' => self::SEASON],
        );

        $this->get('/admin/season/memberships/edit/' . self::MEMBERSHIP);
        $this->assertResponseOk();
        $this->assertResponseNotContains('/admin/season/memberships/delete-payment/');

        $this->postDelete(self::CASH);

        $this->assertFlashMessageContains('This season’s accounts are closed');
        $this->assertTrue($this->paymentExists(self::CASH));
    }

    /**
     * Refunding a manual payment tells the member, as every refund does, once the club has the
     * refund notice switched on.
     */
    #[WithoutErrorHandler]
    public function testRefundingAManualPaymentTellsTheMember(): void
    {
        $this->enableEmailTrigger();
        $this->payment(self::CASH, 'inbound', 'cash', 'offline', '-1 day');

        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->post('/admin/season/memberships/refund/' . self::MEMBERSHIP, [
            'payment_id' => self::CASH,
            'refund_type' => 'full',
            'refund_method' => 'cash',
            'refund_form_token' => bin2hex(random_bytes(16)),
        ]);

        $this->assertRedirect();
        $this->assertMailCount(1);
        $this->assertMailSentTo('exec-fb0043@example.test');
        $this->assertMailContains('$300.00');
    }

    private function postDelete(string $paymentId, ?string $redirect = null): void
    {
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->post(
            '/admin/season/memberships/delete-payment/' . self::MEMBERSHIP . '/' . $paymentId,
            $redirect === null ? [] : ['redirect' => $redirect],
        );
    }

    private function payment(
        string $id,
        string $direction,
        string $provider,
        string $reference,
        string $when,
        ?string $refunds = null,
        float $amount = 300.00,
    ): void {
        $conn = ConnectionManager::get('test');
        $conn->insert('payments', [
            'id' => $id, 'payment_type_id' => self::PAYMENT_TYPE, 'user_id' => self::MEMBER,
            'direction' => $direction, 'amount' => $amount, 'fee' => 0,
            'provider' => $provider, 'provider_transaction_id' => $reference,
            'status' => 'succeeded', 'created' => date('Y-m-d 12:00:00', strtotime($when)),
            'refunded_payment_id' => $refunds,
        ]);
        $conn->insert('payment_items', [
            'payment_id' => $id, 'model' => 'SeasonMemberships',
            'foreign_key' => self::MEMBERSHIP, 'amount' => $amount,
        ]);
    }

    /**
     * The refund notice, switched on. The reference data ships every trigger off so that it
     * can never email anybody; a club turns the ones it wants on.
     */
    private function enableEmailTrigger(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('email_templates', [
            'id' => self::EMAIL_TEMPLATE, 'slug' => 'fb0043-refund', 'name' => 'Refund Issued',
            'category' => 'system', 'is_active' => 1,
            'body_html' => '{{body}}',
            'subject' => 'A refund of {{refund.amount}} is on its way',
            'default_body' => '<p>Hi {{user.first_name}}, a refund of {{refund.amount}} for {{refund.for}}.</p>',
        ]);
        $conn->insert('email_triggers', [
            'id' => self::EMAIL_TRIGGER, 'event_key' => 'payment.refund_issued',
            'email_template_id' => self::EMAIL_TEMPLATE, 'recipient_roles' => '["subject"]',
            'is_active' => 1,
        ]);
    }

    private function membership(): SeasonMembership
    {
        /** @var \App\Model\Entity\SeasonMembership */
        return TableRegistry::getTableLocator()->get('SeasonMemberships')->get(self::MEMBERSHIP);
    }

    private function paymentExists(string $id): bool
    {
        return TableRegistry::getTableLocator()->get('Payments')->exists(['id' => $id]);
    }

    private function itemCount(string $paymentId): int
    {
        return TableRegistry::getTableLocator()->get('PaymentItems')->find()->where(['payment_id' => $paymentId])->count();
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM payment_items WHERE payment_id LIKE '8b443000-%'");
        $conn->execute("DELETE FROM payments WHERE user_id = '" . self::MEMBER . "'");
        $conn->execute('DELETE FROM payment_types WHERE id IN (' . self::PAYMENT_TYPE . ', ' . self::CASH_TYPE . ')');
        $conn->execute('DELETE FROM email_triggers WHERE id = ' . self::EMAIL_TRIGGER);
        $conn->execute('DELETE FROM email_templates WHERE id = ' . self::EMAIL_TEMPLATE);
        $conn->execute("DELETE FROM season_membership_rebates WHERE season_membership_id = '" . self::MEMBERSHIP . "'");
        $conn->execute('DELETE FROM season_memberships WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM season_rebate_types WHERE id = ' . self::REBATE_TYPE);
        $conn->execute('DELETE FROM season_membership_packages WHERE id = ' . self::PACKAGE);
        $conn->execute("DELETE FROM users WHERE id LIKE '8b443000-%'");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
