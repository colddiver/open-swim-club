<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Model\Entity\Payment;
use App\Model\Table\PaymentRefundReasonsTable;
use App\Service\RefundService;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\FakeStripeTrait;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestEmailTransport;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * What the member and the books are told about money going back on a membership: what really went
 * (BUG-89), one row for each refund made at the processor (BUG-91), and once each.
 */
class CancellationRefundTest extends AppTestCase
{
    use EmailTrait;
    use FakeStripeTrait;
    use IntegrationTestTrait;

    private const ID = 98981;
    private const ADMIN = '9cb81000-0000-4000-8000-000000000001';
    private const MEMBER = '9cb81000-0000-4000-8000-000000000002';
    private const MEMBERSHIP = '9cb81000-0000-4000-8000-000000000003';
    private const PAYMENT = '9cb81000-0000-4000-8000-000000000004';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->startFakeStripe();
        $this->enableCsrfToken();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('payment_types', ['id' => self::ID, 'code' => 'stripe', 'is_system_type' => 1]);
        foreach (['refunded_at_provider', 'charged_back', 'membership_cancelled'] as $i => $code) {
            $c->insert('payment_refund_reasons', ['id' => self::ID + $i, 'code' => $code]);
        }
        // The real one remembers each code's id for the life of the process.
        TableRegistry::getTableLocator()->set('PaymentRefundReasons', new class ([
            'alias' => 'PaymentRefundReasons', 'table' => 'payment_refund_reasons', 'connection' => $c,
        ]) extends PaymentRefundReasonsTable {
            public function idForCode(string $code): ?int
            {
                return $this->find()->where(['PaymentRefundReasons.code' => $code])->first()?->id;
            }
        });
        $c->insert('seasons', [
            'id' => self::ID, 'start_date' => date('Y-m-d', strtotime('-1 month')),
            'end_date' => date('Y-m-d', strtotime('+6 months')),
        ]);
        $c->insert('season_membership_packages', [
            'id' => self::ID, 'season_id' => self::ID, 'fee' => 300,
            'available_start_date' => date('Y-m-d', strtotime('-2 months')),
            'available_end_date' => date('Y-m-d', strtotime('+6 months')),
        ]);
        foreach ([self::ADMIN => 'Addie', self::MEMBER => 'Mo'] as $id => $name) {
            $c->insert('users', [
                'id' => $id, 'username' => 'cr-' . $name, 'email' => strtolower("cr-$name@example.test"),
                'password' => 'x', 'role' => 'user', 'is_superuser' => (int)($id === self::ADMIN), 'active' => 1,
                'first_name' => $name, 'last_name' => 'Cancel',
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('season_memberships', [
            'id' => self::MEMBERSHIP, 'user_id' => self::MEMBER, 'season_id' => self::ID,
            'season_membership_package_id' => self::ID, 'total_cost' => 300, 'is_cancelled' => 0, 'is_paid' => 1,
        ]);
        $c->insert('payments', [
            'id' => self::PAYMENT, 'payment_type_id' => self::ID, 'user_id' => self::MEMBER, 'direction' => 'inbound',
            'amount' => 300, 'fee' => 9, 'provider' => 'stripe', 'provider_transaction_id' => 'ch_paid',
            'status' => 'succeeded', 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('payment_items', [
            'payment_id' => self::PAYMENT, 'model' => 'SeasonMemberships', 'foreign_key' => self::MEMBERSHIP, 'amount' => 300,
        ]);
        $text = 'Refund issued: {{membership.refund_amount}}.';
        $c->insert('email_templates', [
            'id' => self::ID, 'slug' => 'cr-cancelled', 'name' => 'cr-cancelled', 'category' => 'system',
            'subject' => 'Cancelled', 'body_html' => '{{body}}', 'default_body' => $text, 'is_active' => 1,
        ]);
        foreach (['subject' => 'Cancelled', 'default_body' => $text] as $field => $content) {
            $c->insert('content_translations', [
                'model' => 'EmailTemplates', 'foreign_key' => self::ID, 'field' => $field, 'locale' => 'en',
                'content' => $content,
            ]);
        }
        $c->insert('email_triggers', [
            'id' => self::ID, 'event_key' => 'season_membership.cancelled', 'email_template_id' => self::ID,
            'recipient_roles' => '["subject"]', 'is_active' => 1,
        ]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    protected function tearDown(): void
    {
        $this->stopFakeStripe();
        $this->wipe();
        parent::tearDown();
    }

    // ── BUG-89 ────────────────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testARefundThatFailedIsNotPromised(): void
    {
        $this->processor->refuseRefunds = true;

        $this->cancel('100');

        $this->assertTrue((bool)$this->membership()->is_cancelled);
        $this->assertSame([], $this->givenBack());
        $this->assertStringContainsString('Refund issued: none.', $this->emailed());
    }

    #[WithoutErrorHandler]
    public function testTheEmailSaysWhatWentBack(): void
    {
        $this->cancel('100');

        $this->assertSame([['re_fake1', 100.0]], $this->givenBack());
        $this->assertStringContainsString('Refund issued: CA$100.00.', $this->emailed());
    }

    /** A double click: the second starts while the first is at the processor. */
    #[WithoutErrorHandler]
    public function testPressingTwiceSendsOneRefund(): void
    {
        $this->processor->onRefund = function (): void {
            ConnectionManager::get('test')->update(
                'season_memberships',
                ['is_cancelled' => 0],
                ['id' => self::MEMBERSHIP],
            );
        };
        $this->cancel('100');
        $this->cancel('100');

        $this->assertCount(1, $this->processor->refunds);
        $this->assertSame([['re_fake1', 100.0]], $this->givenBack());
    }

    /** The processor's own message about our refund can get here before its answer to us is written. */
    #[WithoutErrorHandler]
    public function testOurOwnRefundReportedBackFirstIsStillOurs(): void
    {
        $this->processor->onRefund = fn() => (new RefundService())->reconcileFromProvider($this->payment());

        $this->cancel('100');

        $refunds = TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['refunded_payment_id' => self::PAYMENT])->all()->toList();
        $this->assertCount(1, $refunds);
        $this->assertSame(self::ID + 2, $refunds[0]->payment_refund_reason_id, 'why the club sent it');
        $this->assertStringContainsString('Refund issued: CA$100.00.', $this->emailed());
    }

    // ── BUG-91 ────────────────────────────────────────────────────────────────

    public function testEachRefundMadeAtTheProcessorHasItsOwnRow(): void
    {
        $this->dashboardRefund('re_one', 20, '-2 days');
        $this->dashboardRefund('re_two', 30, '-1 day');

        $result = (new RefundService())->reconcileFromProvider($this->payment());

        $this->assertSame(50.0, $result['recorded']);
        $this->assertSame([['re_one', 20.0], ['re_two', 30.0]], $this->givenBack());
        (new RefundService())->reconcileFromProvider($this->payment());
        $this->assertCount(2, $this->givenBack(), 'once each');
    }

    /** One was already written down, with the older one's money in it, as this used to do. */
    public function testWhatIsAlreadyInTheBooksIsNotCountedAgain(): void
    {
        $this->dashboardRefund('re_one', 20, '-3 days');
        $this->dashboardRefund('re_two', 30, '-2 days');
        ConnectionManager::get('test')->insert('payments', [
            'id' => '9cb81000-0000-4000-8000-000000000005', 'payment_type_id' => self::ID, 'user_id' => self::MEMBER,
            'direction' => 'outbound', 'amount' => 50, 'provider' => 'stripe', 'provider_transaction_id' => 're_two',
            'status' => 'succeeded', 'refunded_payment_id' => self::PAYMENT,
            'created' => '2026-01-02 00:00:00', 'modified' => '2026-01-02 00:00:00',
        ]);
        $this->dashboardRefund('re_three', 10, '-1 day');

        $this->assertSame(10.0, (new RefundService())->reconcileFromProvider($this->payment())['recorded']);
        $this->assertSame([['re_two', 50.0], ['re_three', 10.0]], $this->givenBack());
    }

    public function testTheLatestDisputeIsTheOneNamed(): void
    {
        $dispute = fn(string $id, string $when): array => [
            'id' => $id, 'object' => 'dispute', 'amount' => 1000, 'status' => 'lost', 'reason' => 'fraudulent',
            'created' => strtotime($when), 'balance_transactions' => [['fee' => 0, 'net' => -1000]],
        ];
        $this->processor->disputes = [$dispute('dp_old', '-9 days'), $dispute('dp_new', '-1 day')];

        (new RefundService())->recordChargebacks($this->payment());

        $this->assertSame([['dp_new', 20.0]], $this->givenBack());
    }

    private function dashboardRefund(string $id, int $dollars, string $when): void
    {
        $this->processor->refunds[$id] = [
            'id' => $id, 'object' => 'refund', 'created' => strtotime($when), 'amount' => $dollars * 100,
            'status' => 'succeeded', 'charge' => 'ch_paid',
            'balance_transaction' => ['id' => 'txn_' . $id, 'object' => 'balance_transaction', 'fee' => 0],
        ];
    }

    private function cancel(string $refund): void
    {
        $this->post('/admin/season/memberships/cancel/' . self::MEMBERSHIP, [
            'refund_amount' => $refund, 'notes' => '', 'refund_form_token' => 'the-page-they-had-open',
        ]);
    }

    private function payment(): Payment
    {
        return TableRegistry::getTableLocator()->get('Payments')->get(self::PAYMENT);
    }

    private function membership(): object
    {
        return TableRegistry::getTableLocator()->get('SeasonMemberships')->get(self::MEMBERSHIP);
    }

    private function emailed(): string
    {
        $messages = TestEmailTransport::getMessages();
        $this->assertCount(1, $messages);

        return $messages[0]->getBodyHtml();
    }

    /** @return list<array{string, float}> */
    private function givenBack(): array
    {
        return TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['refunded_payment_id' => self::PAYMENT])
            ->orderBy(['created' => 'ASC', 'amount' => 'ASC'])->all()
            ->map(fn(Payment $p): array => [$p->provider_transaction_id, (float)$p->amount])->toList();
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->delete('payment_items', ['foreign_key' => self::MEMBERSHIP]);
        $c->delete('payments', ['user_id' => self::MEMBER]);
        $c->delete('season_memberships', ['id' => self::MEMBERSHIP]);
        $c->delete('season_membership_packages', ['id' => self::ID]);
        $c->delete('seasons', ['id' => self::ID]);
        $c->delete('payment_types', ['id' => self::ID]);
        $c->delete('payment_refund_reasons', ['id IN' => [self::ID, self::ID + 1, self::ID + 2]]);
        // The same email twice in ten minutes is taken for a repeat.
        $c->delete('email_logs', ['email_template_id' => self::ID]);
        $c->delete('email_triggers', ['id' => self::ID]);
        $c->delete('email_templates', ['id' => self::ID]);
        $c->delete('content_translations', ['model' => 'EmailTemplates', 'foreign_key' => self::ID]);
        $c->delete('users', ['id IN' => [self::ADMIN, self::MEMBER]]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
