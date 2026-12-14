<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Controller\MeetsController;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Http\ServerRequest;
use ReflectionMethod;

/**
 * A member registering here for a meet somebody else hosts pays the club's charge, as a swimmer the
 * club enters does: the charge mostly covers what the card processor keeps, and it was left out of
 * the member wizard, so the club paid the card fee on every member who registered themselves.
 */
class MeetWizardClubChargeTest extends AppTestCase
{
    private const AWAY = 97811;
    private const HOME = 97812;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        foreach ([self::AWAY => 1, self::HOME => 0] as $id => $external) {
            $c->insert('meets', [
                'id' => $id, 'is_externally_hosted' => $external, 'has_club_registration' => 1,
                'is_published' => 1, 'age_rule' => 'age_on_dec31',
                'club_charge_percent' => 3, 'club_charge_fixed' => 0.3,
            ]);
            $c->insert('meet_fees', ['meet_id' => $id, 'fee_type' => 'base', 'amount' => 10]);
            $c->insert('meet_fees', ['meet_id' => $id, 'fee_type' => 'per_event', 'amount' => 5]);
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testTheChargeIsAddedForAMeetSomebodyElseHosts(): void
    {
        $wizard = ['step3' => ['session_event_ids' => [1, 2], 'combo_ids' => []]];

        // Host's fees 10 + 2 × 5 = 20; the charge is 3% of that plus 0.30.
        $this->assertSame(20.9, $this->call('_computeTotal', self::AWAY, $wizard));
        $lines = $this->call('_buildFeeBreakdown', self::AWAY, $wizard);
        $this->assertSame(['label' => 'Club charge', 'amount' => 0.9], end($lines));
    }

    public function testAMeetTheClubHostsHasNoCharge(): void
    {
        $wizard = ['step3' => ['session_event_ids' => [1, 2], 'combo_ids' => []]];

        $this->assertSame(20.0, $this->call('_computeTotal', self::HOME, $wizard));
        $this->assertNotContains('Club charge', array_column($this->call('_buildFeeBreakdown', self::HOME, $wizard), 'label'));
    }

    private function call(string $method, int $meetId, array $wizard): mixed
    {
        $controller = new MeetsController(new ServerRequest());

        return (new ReflectionMethod($controller, $method))->invoke($controller, $meetId, $wizard);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->deleteQuery('meet_fees')->where(['meet_id IN' => [self::AWAY, self::HOME]])->execute();
        $c->deleteQuery('meets')->where(['id IN' => [self::AWAY, self::HOME]])->execute();
    }
}
