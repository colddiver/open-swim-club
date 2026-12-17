<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Model\Entity\Payment;
use App\Service\CoachPayableService;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\FakeStripeTrait;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventInterface;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use RuntimeException;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\InvalidRequestException;

/**
 * Paying a coach (BUG-16): what is being paid is written down before the money leaves, so
 * that whatever goes wrong after that, no practice is paid for twice.
 */
class CoachPayoutsTest extends AppTestCase
{
    use FakeStripeTrait;
    use IntegrationTestTrait;

    private const ID = 98971;
    private const ADMIN = '9cb71000-0000-4000-8000-000000000001';
    private const COACH_USER = '9cb71000-0000-4000-8000-000000000002';

    private string $coach;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->startFakeStripe();
        $this->enableCsrfToken();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        foreach (['stripe', 'cheque'] as $i => $code) {
            $c->insert('payment_types', ['id' => self::ID + $i, 'code' => $code, 'is_system_type' => 1]);
        }
        $c->insert('club_expense_types', ['id' => self::ID, 'code' => 'coaching']);
        $c->insert('seasons', [
            'id' => self::ID, 'start_date' => date('Y-m-d', strtotime('-1 month')),
            'end_date' => date('Y-m-d', strtotime('+6 months')),
        ]);
        $c->insert('places', ['id' => self::ID]);
        foreach ([self::ADMIN => 'Addie', self::COACH_USER => 'Coco'] as $id => $name) {
            $c->insert('users', [
                'id' => $id, 'username' => 'cp-' . $name, 'email' => strtolower("cp-$name@example.test"),
                'password' => 'x', 'role' => 'user', 'is_superuser' => (int)($id === self::ADMIN), 'active' => 1,
                'first_name' => $name, 'last_name' => 'Payout',
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
                'provider_payout_account_id' => $id === self::COACH_USER ? 'acct_coco' : null,
                'provider_payout_onboarding_complete' => (int)($id === self::COACH_USER),
            ]);
        }
        $c->insert('club_coaches', [
            'user_id' => self::COACH_USER, 'season_id' => self::ID, 'fee' => 40, 'fee_type' => 'practice',
        ]);
        $this->coach = (string)TableRegistry::getTableLocator()->get('ClubCoaches')->find()
            ->where(['user_id' => self::COACH_USER])->firstOrFail()->id;
        foreach ([0, 1] as $i) {
            $c->insert('season_practices', [
                'id' => self::ID + $i, 'season_id' => self::ID, 'place_id' => self::ID,
                'date' => date('Y-m-d', strtotime('-' . (3 + $i) . ' days')),
                'start_time' => '18:00:00', 'end_time' => '19:00:00', 'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
            ]);
            $c->insert('club_coaches_season_practices', [
                'club_coach_id' => $this->coach, 'season_practice_id' => self::ID + $i, 'is_paid' => 0,
            ]);
        }
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    protected function tearDown(): void
    {
        $this->stopFakeStripe();
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testWhatIsBeingPaidIsWrittenDownBeforeTheMoneyLeaves(): void
    {
        $owedMeanwhile = null;
        $this->processor->onTransfer = function () use (&$owedMeanwhile): void {
            $owedMeanwhile = $this->owed();
        };

        $this->pay();

        $this->assertSame(0, $owedMeanwhile, 'somebody else pressing Pay now finds nothing to pay');
        $payment = $this->payouts()[0];
        $this->assertRedirect('/admin/payment/staff-payouts/view/' . $payment->id);
        $this->assertSame(['succeeded', 'tr_fake1'], [$payment->status, $payment->provider_transfer_id]);
        $this->assertSame(80.0, (float)$payment->amount);
        $this->assertCount(2, $payment->payment_items);
        $this->assertSame(80.0, $this->expensed());
    }

    /** The books could not be written: nothing may have left. */
    #[WithoutErrorHandler]
    public function testNothingIsSentThatCannotBeRecorded(): void
    {
        $expenses = TableRegistry::getTableLocator()->get('ClubExpenses');
        $refuse = function (EventInterface $event): void {
            throw new RuntimeException('no');
        };
        $expenses->getEventManager()->on('Model.beforeSave', $refuse);
        try {
            $this->pay();
        } finally {
            $expenses->getEventManager()->off('Model.beforeSave', $refuse);
        }

        $this->assertSame([], $this->processor->transfers);
        $this->assertSame([], $this->payouts());
        $this->assertSame(2, $this->owed());
    }

    /** The money left and the answer never came: pressing again must not send it again. */
    #[WithoutErrorHandler]
    public function testALostAnswerIsNotPaidASecondTime(): void
    {
        $this->processor->onTransfer = fn() => throw new ApiConnectionException('Connection timed out');
        $practices = $this->assignments();

        $this->pay($practices);
        $this->assertSame(0, $this->owed());
        $this->pay($practices);

        $this->assertCount(1, $this->processor->transfers);
        $payment = $this->payouts()[0];
        $this->assertSame('pending', $payment->status);

        $this->get('/admin/payment/staff-payouts/view/' . $payment->id);
        $this->assertResponseContains('staff-payouts/finish/' . $payment->id);
        $this->post('/admin/payment/staff-payouts/finish/' . $payment->id);

        $this->assertCount(1, $this->processor->transfers);
        $payments = $this->payouts();
        $this->assertCount(1, $payments);
        $this->assertSame(['succeeded', 'tr_fake1'], [$payments[0]->status, $payments[0]->provider_transfer_id]);
    }

    /** It never got there: finishing it sends it, under the name it had. */
    #[WithoutErrorHandler]
    public function testFinishingSendsWhatWasNeverSent(): void
    {
        $this->processor->onTransfer = fn() => throw new ApiConnectionException('Connection refused');
        $this->pay();
        $keys = array_keys($this->processor->transfers);
        $this->processor->transfers = [];

        $this->post('/admin/payment/staff-payouts/finish/' . $this->payouts()[0]->id);

        $this->assertSame($keys, array_keys($this->processor->transfers));
        $this->assertSame('succeeded', $this->payouts()[0]->status);
    }

    #[WithoutErrorHandler]
    public function testARefusedTransferLeavesThePracticesToPay(): void
    {
        $this->processor->onTransfer = fn() => throw InvalidRequestException::factory('Insufficient funds', 400);

        $this->pay();

        $this->assertSame(2, $this->owed());
        $this->assertSame([], $this->payouts());
        $this->assertSame(0.0, $this->expensed());
    }

    #[WithoutErrorHandler]
    public function testAPracticeNamedTwiceIsPaidOnce(): void
    {
        [$first] = $this->assignments();

        $this->pay([$first, $first], 'cheque');

        $this->assertSame(40.0, (float)$this->payouts()[0]->amount);
        $this->assertSame(1, $this->owed());
        $this->assertSame([], $this->processor->transfers, 'a cheque moves no money here');
    }

    /** @param list<string>|null $practices */
    private function pay(?array $practices = null, string $method = 'stripe_connect'): void
    {
        $practices ??= $this->assignments();
        $this->post('/admin/payment/staff-payouts/pay/' . $this->coach, [
            'assignment_ids' => $practices, 'fees' => array_fill_keys($practices, '40.00'),
            'club_expense_type_id' => self::ID, 'payment_method' => $method,
        ]);
    }

    /** @return list<string> */
    private function assignments(): array
    {
        return TableRegistry::getTableLocator()->get('ClubCoachesSeasonPractices')->find()
            ->where(['club_coach_id' => $this->coach])->all()
            ->map(fn($a): string => (string)$a->id)->toList();
    }

    private function owed(): int
    {
        return (new CoachPayableService())->query($this->coach)->all()->count();
    }

    /** @return list<\App\Model\Entity\Payment> */
    private function payouts(): array
    {
        return TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['user_id' => self::COACH_USER])->contain(['PaymentItems'])->all()
            ->map(fn(Payment $p): Payment => $p)->toList();
    }

    private function expensed(): float
    {
        return (float)TableRegistry::getTableLocator()->get('ClubExpenses')->find()
            ->where(['ClubExpenses.model' => 'Seasons', 'ClubExpenses.foreign_key' => (string)self::ID])->all()->sumOf('amount');
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $payments = TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['user_id' => self::COACH_USER])->all()->extract('id')->toList();
        foreach ($payments as $id) {
            $c->delete('payment_items', ['payment_id' => $id]);
        }
        $c->delete('payments', ['user_id' => self::COACH_USER]);
        $c->delete('club_expenses', ['model' => 'Seasons', 'foreign_key' => (string)self::ID]);
        foreach ([self::ID, self::ID + 1] as $id) {
            $c->delete('club_coaches_season_practices', ['season_practice_id' => $id]);
            $c->delete('season_practices', ['id' => $id]);
            $c->delete('payment_types', ['id' => $id]);
        }
        $c->delete('club_coaches', ['user_id' => self::COACH_USER]);
        $c->delete('places', ['id' => self::ID]);
        $c->delete('seasons', ['id' => self::ID]);
        $c->delete('club_expense_types', ['id' => self::ID]);
        $c->delete('users', ['id IN' => [self::ADMIN, self::COACH_USER]]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
