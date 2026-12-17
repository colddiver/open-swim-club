<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\StripeFeeReconciliationService;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\FakeStripeTrait;
use Cake\Datasource\ConnectionManager;

/**
 * What each card payment cost, asked a few at a time: a pass goes on from where the last one stopped.
 */
class StripeFeeReconciliationTest extends AppTestCase
{
    use FakeStripeTrait;

    private const PREFIX = '9cb97050-0000-4000-8000-00000000000';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->startFakeStripe();
        // The two oldest are unknown to the provider, and the last two were taken in the same second.
        foreach ([1 => 'pi_gone1', 2 => 'pi_gone2', 3 => 'ch_three', 4 => 'ch_four'] as $n => $reference) {
            ConnectionManager::get('test')->insert('payments', [
                'id' => self::PREFIX . $n, 'direction' => 'inbound', 'payment_type_id' => 1, 'amount' => '10.00',
                'provider' => 'stripe', 'provider_transaction_id' => $reference, 'status' => 'succeeded',
                'created' => '2019-01-0' . min($n, 3) . ' 10:00:00',
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->stopFakeStripe();
        $this->wipe();
        parent::tearDown();
    }

    public function testTheNextPassGoesOnPastWhatTheProviderDoesNotKnow(): void
    {
        $service = new StripeFeeReconciliationService();

        $first = $service->run(false, false, 2);
        $this->assertSame([2, 2, 0], [$first['checked'], $first['unknown'], $first['costed']]);
        $this->assertSame(self::PREFIX . '2', $first['next']);

        $second = $service->run(false, false, 1, $first['next']);
        $this->assertSame(['ch_three'], array_column($second['rows'], 'reference'));

        $third = $service->run(false, false, 1, $second['next']);
        $this->assertSame(['ch_four'], array_column($third['rows'], 'reference'), 'taken in the same second');
        $this->assertNull($third['next']);

        $this->assertSame([null, null, '0.59', '0.59'], $this->fees());
    }

    public function testLookingAgainAtEveryPaymentGoesOnToo(): void
    {
        $service = new StripeFeeReconciliationService();
        $seen = [];
        $after = null;
        for ($i = 0; $i === 0 || ($after !== null && $i < 10); $i++) {
            $pass = $service->run(true, true, 3, $after);
            $seen = [...$seen, ...array_column($pass['rows'], 'reference')];
            $after = $pass['next'];
        }

        $this->assertSame(['pi_gone1', 'pi_gone2', 'ch_three', 'ch_four'], $seen);
        $this->assertSame([null, null, null, null], $this->fees(), 'only looked at');
    }

    public function testAPageStopsWhenItHasTakenLongEnough(): void
    {
        $pass = (new StripeFeeReconciliationService())->run(true, true, 25, null, 0);

        $this->assertSame(1, $pass['checked']);
        $this->assertSame(self::PREFIX . '1', $pass['next']);
        $this->assertSame(4, $pass['remaining']);
    }

    /** @return list<string|null> */
    private function fees(): array
    {
        return array_column(ConnectionManager::get('test')->execute(
            "SELECT fee FROM payments WHERE id LIKE '9cb97050-%' ORDER BY id",
        )->fetchAll('assoc'), 'fee');
    }

    private function wipe(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM payments WHERE id LIKE '9cb97050-%'");
    }
}
