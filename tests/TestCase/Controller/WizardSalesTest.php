<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Table\StoreOrderStatusesTable;
use App\Service\WizardStore;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\FakeStripeTrait;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The registration wizards sell what they offer, and nothing else.
 *
 * A form posts ids, and an id is anybody's to write. Any variant was priced and sold: one the club
 * had stopped selling, one for coaches, one from another season, more than there were. So was a
 * package that was not on sale, and a season could be paid for without accepting its waiver.
 */
class WizardSalesTest extends AppTestCase
{
    use EmailTrait;
    use FakeStripeTrait;
    use IntegrationTestTrait;

    /** On sale in the season and at the meet, $20, three on the shelf. */
    private const SOLD = 98941;
    private const STOPPED = 98942;
    private const ELSEWHERE = 98943;
    private const COACHES = 98944;
    /** In the group order, with a second size that is not. */
    private const GROUP = 98945;
    private const GROUP_OTHER_SIZE = 98946;
    private const MEMBERS = 98947;

    private const ID = 98941;
    private const LATER = 98942;
    private const USER = '9ca10000-0000-4000-8000-000000000001';
    private const MEMBERSHIP = '9ca10000-0000-4000-8000-000000000002';
    private const SEASON_ORDER = '9ca10000-0000-4000-8000-000000000003';
    private const MEET_ORDER = '9ca10000-0000-4000-8000-000000000004';
    private const SWIMMER = '9ca10000-0000-4000-8000-000000000005';
    private const REGISTRATION = '9ca10000-0000-4000-8000-000000000006';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->startFakeStripe();
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('payment_types', ['id' => self::ID, 'code' => 'stripe', 'is_system_type' => 1]);
        foreach (['pending', 'paid'] as $i => $code) {
            $c->insert('store_order_statuses', ['id' => self::ID + $i, 'code' => $code]);
        }
        // The real one remembers each code's id for the life of the process.
        TableRegistry::getTableLocator()->set('StoreOrderStatuses', new class ([
            'alias' => 'StoreOrderStatuses', 'table' => 'store_order_statuses', 'connection' => $c,
        ]) extends StoreOrderStatusesTable {
            public function idForCode(string $code): ?int
            {
                return $this->find()->where(['StoreOrderStatuses.code' => $code])->first()?->id;
            }
        });
        $c->insert('club_liability_waivers', ['id' => self::ID]);
        $c->insert('seasons', [
            'id' => self::ID, 'start_date' => date('Y-m-d', strtotime('-1 month')),
            'end_date' => date('Y-m-d', strtotime('+6 months')), 'is_closed_for_registration' => 0,
        ]);
        $c->insert('meets', [
            'id' => self::ID, 'is_externally_hosted' => 0, 'has_club_registration' => 0,
            'is_published' => 1, 'age_rule' => 'age_on_dec31',
        ]);
        $c->insert('meet_fees', ['meet_id' => self::ID, 'fee_type' => 'base', 'amount' => 10]);

        $products = [self::SOLD, self::STOPPED, self::ELSEWHERE, self::COACHES, self::GROUP, self::MEMBERS];
        foreach ($products as $id) {
            $c->insert('store_products', [
                'id' => $id, 'base_price' => 20, 'is_active' => 1, 'is_discontinued' => (int)($id === self::STOPPED),
            ]);
            $c->insert('store_product_variants', ['id' => $id, 'store_product_id' => $id, 'quantity' => 3]);
            if ($id !== self::ELSEWHERE && $id !== self::GROUP) {
                $c->insert('store_products_seasons', ['season_id' => self::ID, 'store_product_id' => $id]);
                $c->insert('store_products_meets', ['meet_id' => self::ID, 'store_product_id' => $id]);
            }
        }
        $c->insert('store_product_variants', [
            'id' => self::GROUP_OTHER_SIZE, 'store_product_id' => self::GROUP, 'quantity' => 0,
        ]);
        $c->insert('store_product_entitlements', ['store_product_id' => self::COACHES, 'audience' => 'coach']);
        $c->insert('store_product_entitlements', ['store_product_id' => self::MEMBERS, 'audience' => 'member']);
        foreach ([self::SEASON_ORDER => 'season_id', self::MEET_ORDER => 'meet_id'] as $id => $owner) {
            $c->insert('store_group_orders', [
                'id' => $id, $owner => self::ID, 'deadline' => date('Y-m-d H:i:s', strtotime('+10 days')),
                'store_order_status_id' => self::ID,
            ]);
            $c->insert('store_group_order_items', [
                'store_group_order_id' => $id, 'store_product_variant_id' => self::GROUP,
            ]);
        }

        $c->insert('users', [
            'id' => self::USER, 'username' => 'wizard-sales', 'email' => 'wizard-sales@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Wanda', 'last_name' => 'Sales',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('season_memberships', [
            'id' => self::MEMBERSHIP, 'user_id' => self::USER, 'season_id' => self::ID, 'total_cost' => 100,
            'is_paid' => 0, 'is_complete' => 0, 'is_cancelled' => 0, 'created' => '2026-01-01 00:00:00',
        ]);
        $c->insert('meet_swimmers', [
            'id' => self::SWIMMER, 'meet_id' => self::ID, 'user_id' => self::USER,
            'first_name' => 'Wanda', 'last_name' => 'Sales', 'email' => 'wizard-sales@example.test',
        ]);
        $c->insert('meet_swimmer_registrations', [
            'id' => self::REGISTRATION, 'meet_swimmer_id' => self::SWIMMER, 'registration_status' => 'draft',
        ]);
    }

    protected function tearDown(): void
    {
        $this->stopFakeStripe();
        $this->wipe();
        parent::tearDown();
    }

    // ── SEC-23, BUG-14: merchandise ───────────────────────────────────────────

    /**
     * @return array<string, array{0: array<string, mixed>, 1: int}> what is posted, what it comes to in dollars
     */
    public static function selections(): array
    {
        $regular = fn(int $id, int $qty = 1) => ['store_regular' => [$id => [$id => $qty]]];

        return [
            'on sale' => [$regular(self::SOLD, 2), 40],
            'no longer sold' => [$regular(self::STOPPED), 0],
            'another season or meet' => [$regular(self::ELSEWHERE), 0],
            'for coaches only' => [$regular(self::COACHES), 0],
            'more than there are' => [$regular(self::SOLD, 9), 60],
            'the same thing twice over' => [
                ['store_regular' => [self::SOLD => [self::SOLD => 3], self::STOPPED => [self::SOLD => 3]]], 60,
            ],
            'in the group order' => [['store_group' => [self::GROUP => [self::GROUP => 5]]], 100],
            'a size the group order has not' => [['store_group' => [self::GROUP => [self::GROUP_OTHER_SIZE => 1]]], 0],
            'a group price for something else' => [['store_group' => [self::STOPPED => [self::STOPPED => 1]]], 0],
        ];
    }

    /**
     * @param array<string, mixed> $chosen
     */
    #[WithoutErrorHandler]
    #[DataProvider('selections')]
    public function testASeasonRegistrationSellsWhatItOffers(array $chosen, int $dollars): void
    {
        $this->inSeason();
        $this->post('/seasons/register/' . self::ID . '/3', $chosen + ['_wizard_action' => 'next']);
        $this->keepSession();

        $this->assertSame(100 + $dollars, $this->asked('/seasons/payment-intent/' . self::ID));
    }

    /**
     * @param array<string, mixed> $chosen
     */
    #[WithoutErrorHandler]
    #[DataProvider('selections')]
    public function testAMeetEntrySellsWhatItOffers(array $chosen, int $dollars): void
    {
        $this->inMeet();
        $this->post('/meets/register/' . self::ID . '/4', $chosen + ['_wizard_action' => 'next']);
        $this->keepSession();

        $this->assertSame(10 + $dollars, $this->asked('/meets/payment-intent/' . self::ID));
    }

    /** The club sells nothing at another club's meet, whatever was attached to it before. */
    #[WithoutErrorHandler]
    public function testAMeetAnotherClubHostsSellsNothing(): void
    {
        $this->assertTrue(WizardStore::forMeet(self::ID, null, null)->isOpen());

        ConnectionManager::get('test')->update(
            'meets',
            ['is_externally_hosted' => 1, 'has_club_registration' => 1],
            ['id' => self::ID],
        );

        $store = WizardStore::forMeet(self::ID, null, null);
        $this->assertFalse($store->isOpen());
        $this->assertNull($store->groupOrder());
        $chosen = [self::SOLD => [self::SOLD => 1]];
        $group = [self::GROUP => [self::GROUP => 1]];
        $sold = $store->check($chosen, $group);
        $this->assertSame([[], []], [$sold['regular'], $sold['group']]);
    }

    /** Somebody joining is about to be a member; somebody entering a meet may not be one. */
    #[WithoutErrorHandler]
    public function testWhatIsForMembersIsSoldToSomebodyJoining(): void
    {
        $chosen = ['store_regular' => [self::MEMBERS => [self::MEMBERS => 1]], '_wizard_action' => 'next'];
        $this->inSeason();
        $this->get('/seasons/register/' . self::ID . '/3');
        $this->assertResponseContains('store_regular[' . self::MEMBERS . ']');
        $this->assertResponseNotContains('store_regular[' . self::COACHES . ']');
        $this->post('/seasons/register/' . self::ID . '/3', $chosen);
        $this->keepSession();
        $this->assertSame(120, $this->asked('/seasons/payment-intent/' . self::ID));

        $this->inMeet();
        $this->get('/meets/register/' . self::ID . '/4');
        $this->assertResponseContains('store_regular[' . self::SOLD . ']');
        $this->assertResponseNotContains('store_regular[' . self::MEMBERS . ']');
        $this->assertResponseNotContains('store_regular[' . self::STOPPED . ']');
        $this->assertResponseNotContains('[' . self::GROUP_OTHER_SIZE . ']');
        $this->post('/meets/register/' . self::ID . '/4', $chosen);
        $this->keepSession();
        $this->assertSame(10, $this->asked('/meets/payment-intent/' . self::ID));
    }

    /** The card form goes where it is told: a registration with nothing left to pay is finished, not charged. */
    #[WithoutErrorHandler]
    public function testARegistrationWithNothingToPayIsSentToItsEnd(): void
    {
        $this->inSeason();
        ConnectionManager::get('test')->update('season_memberships', ['total_cost' => 0], ['id' => self::MEMBERSHIP]);

        $this->post('/seasons/payment-intent/' . self::ID);

        $this->assertResponseOk();
        $answer = json_decode((string)$this->_response->getBody(), true);
        $this->assertNull($answer['error']);
        $this->assertNull($answer['client_secret']);
        $this->assertStringContainsString('/seasons/payment-return/' . self::ID . '?', $answer['complete_url'] ?? '');
        $this->assertSame([], $this->processor->created);
    }

    /** Chosen while it was there, and gone by the time of paying: said before any money moves. */
    #[WithoutErrorHandler]
    #[TestWith(['season', 100])]
    #[TestWith(['meet', 10])]
    public function testWhatIsGoneByPaymentIsTakenOffAndSaid(string $wizard, int $left): void
    {
        $chosen = ['store_regular' => [self::SOLD => [self::SOLD => 2]], 'store_group' => [self::GROUP => [self::GROUP => 1]]];
        $wizard === 'season' ? $this->inSeason(['step4' => $chosen]) : $this->inMeet(['step_store' => $chosen]);
        $c = ConnectionManager::get('test');
        $c->update('store_product_variants', ['quantity' => 0], ['id' => self::SOLD]);
        $c->update('store_group_orders', ['deadline' => date('Y-m-d H:i:s', strtotime('-1 day'))], [
            'id' => $wizard === 'season' ? self::SEASON_ORDER : self::MEET_ORDER,
        ]);
        $url = ($wizard === 'season' ? '/seasons' : '/meets') . '/payment-intent/' . self::ID;

        $this->post($url);
        $answer = json_decode((string)$this->_response->getBody(), true);
        $this->assertNull($answer['client_secret'] ?? null, 'nothing is charged for it');
        $this->assertStringContainsString('no longer available', (string)$answer['error']);
        $this->assertSame([], $this->processor->created);
        $this->keepSession();

        $this->assertSame($left, $this->asked($url));
    }

    /** What they asked for before choosing to pay by cheque is kept for them, and is theirs to pay by card. */
    #[WithoutErrorHandler]
    public function testTheirOwnWaitingOrderIsNotCountedAgainstThem(): void
    {
        $chosen = ['store_regular' => [self::SOLD => [self::SOLD => 3]], 'store_group' => [self::GROUP => [self::GROUP => 1]]];
        $this->inSeason(['step4' => $chosen]);
        $this->post('/seasons/register/' . self::ID . '/4', ['_wizard_action' => 'pay_offline']);
        $this->keepSession();
        $orders = TableRegistry::getTableLocator()->get('StoreOrders');
        $this->assertSame(1, $orders->find()->where(['season_membership_id' => self::MEMBERSHIP])->count());
        // And the group order closes while the cheque is in the post.
        ConnectionManager::get('test')->update('store_group_orders', [
            'deadline' => date('Y-m-d H:i:s', strtotime('-1 day')),
        ], ['id' => self::SEASON_ORDER]);

        $this->assertSame(180, $this->asked('/seasons/payment-intent/' . self::ID));
        $this->payIntent('pi_fake1');
        $this->get('/seasons/payment-return/' . self::ID . '?payment_intent=pi_fake1&redirect_status=succeeded');

        $item = TableRegistry::getTableLocator()->get('StoreGroupOrderUserItems')->find()
            ->where(['user_id' => self::USER])->firstOrFail();
        $this->assertTrue((bool)$item->is_paid);
        $this->assertEqualsWithDelta(20.0, (float)$item->get('unit_price'), 0.001, 'what it was sold for');
    }

    /** Paid for before the deadline, coming back after it: what was charged is what is recorded. */
    #[WithoutErrorHandler]
    public function testAGroupOrderClosingWhileTheyPayStillCounts(): void
    {
        $this->inSeason(['step4' => ['store_group' => [self::GROUP => [self::GROUP => 2]]]]);
        $this->assertSame(140, $this->asked('/seasons/payment-intent/' . self::ID));
        ConnectionManager::get('test')->update('store_group_orders', [
            'deadline' => date('Y-m-d H:i:s', strtotime('-1 minute')),
        ], ['id' => self::SEASON_ORDER]);
        $this->payIntent('pi_fake1');

        $this->get('/seasons/payment-return/' . self::ID . '?payment_intent=pi_fake1&redirect_status=succeeded');

        $this->assertSame(2, (int)TableRegistry::getTableLocator()->get('StoreGroupOrderUserItems')->find()
            ->where(['user_id' => self::USER, 'is_paid' => true])->firstOrFail()->quantity);
    }

    // ── BUG-24: packages ──────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testOnlyAPackageOnSaleCanBeChosen(): void
    {
        $this->packages();
        $this->inSeason();
        $this->post('/seasons/register/' . self::ID . '/2', [
            'season_membership_package_id' => self::LATER, '_wizard_action' => 'next',
        ]);
        $this->assertRedirectContains('/seasons/register/' . self::ID . '/2');
        $this->assertEqualsWithDelta(100.0, $this->membership()->total_cost, 0.001, 'not the cheaper one');

        $this->inSeason();
        $this->post('/seasons/register/' . self::ID . '/2', [
            'season_membership_package_id' => self::ID, 'practice_group' => [self::ID => self::ID, self::LATER => self::LATER],
            '_wizard_action' => 'next',
        ]);
        $this->assertRedirectContains('/seasons/register/' . self::ID . '/3');
        $this->assertEqualsWithDelta(250.0, $this->membership()->total_cost, 0.001);
        $this->assertSame(self::ID, $this->membership()->club_practice_group_id);
    }

    #[WithoutErrorHandler]
    public function testOnlyAPracticeGroupOfThePackageCanBeChosen(): void
    {
        $this->packages();
        $this->inSeason();
        $this->post('/seasons/register/' . self::ID . '/2', [
            'season_membership_package_id' => self::ID, 'practice_group' => [self::ID => self::LATER], '_wizard_action' => 'next',
        ]);

        $this->assertRedirectContains('/seasons/register/' . self::ID . '/2');
        $this->assertNull($this->membership()->club_practice_group_id);
    }

    // ── BUG-23: the waiver ────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testAWaiverNotAcceptedIsNotPaidPast(): void
    {
        ConnectionManager::get('test')->update('seasons', ['club_liability_waiver_id' => self::ID], ['id' => self::ID]);
        $waiver = '/seasons/register/' . self::ID . '/3';
        foreach ([null, 'next', 'pay_offline'] as $action) {
            $this->inSeason();
            $action === null
                ? $this->get('/seasons/register/' . self::ID . '/5')
                : $this->post('/seasons/register/' . self::ID . '/5', ['_wizard_action' => $action]);
            $this->assertRedirectContains($waiver);
        }
        $this->inSeason();
        $this->post('/seasons/payment-intent/' . self::ID);
        $this->assertSame([], $this->processor->created);
        $this->assertStringContainsString('waiver', (string)$this->_response->getBody());
        $this->assertNull($this->membership()->offline_payment_requested_at);

        ConnectionManager::get('test')->update('season_memberships', ['total_cost' => 0], ['id' => self::MEMBERSHIP]);
        $this->inSeason();
        $this->post('/seasons/payment-intent/' . self::ID);
        $this->assertFalse((bool)$this->membership()->is_complete, 'nor is a free one finished');

        $this->inSeason();
        $this->post($waiver, ['waiver_accepted' => '1', '_wizard_action' => 'next']);
        $this->keepSession();
        $this->get('/seasons/register/' . self::ID . '/5');
        $this->assertResponseOk();
    }

    /**
     * @param array<string, mixed> $more
     */
    private function inSeason(array $more = []): void
    {
        $this->_session = [];
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::USER),
            'SeasonReg_' . self::ID => $more + ['membership_id' => self::MEMBERSHIP],
        ]);
    }

    /**
     * @param array<string, mixed> $more
     */
    private function inMeet(array $more = []): void
    {
        $this->_session = [];
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::USER),
            'MeetReg_' . self::ID => $more + [
                'email' => 'wizard-sales@example.test', 'registration_id' => self::REGISTRATION,
                'swimmer_id' => self::SWIMMER,
            ],
        ]);
    }

    private function keepSession(): void
    {
        $this->session((array)($_SESSION ?? []));
    }

    /** What the card processor is asked for, in dollars. */
    private function asked(string $url): int
    {
        $this->post($url);
        $this->assertResponseOk();
        $answer = json_decode((string)$this->_response->getBody(), true);
        $this->assertNull($answer['error']);
        $this->keepSession();

        return intdiv($this->processor->intents[$answer['payment_intent_id']]['amount'], 100);
    }

    /** One on sale with a practice group, and a cheaper one whose sale is over with another group. */
    private function packages(): void
    {
        $c = ConnectionManager::get('test');
        foreach ([self::ID => ['+1 month', 250], self::LATER => ['-1 day', 5]] as $id => [$until, $fee]) {
            $c->insert('season_membership_packages', [
                'id' => $id, 'season_id' => self::ID, 'fee' => $fee, 'is_coach_package' => 0,
                'available_start_date' => date('Y-m-d', strtotime('-2 months')),
                'available_end_date' => date('Y-m-d', strtotime($until)),
            ]);
            $c->insert('club_practice_groups', ['id' => $id]);
            TableRegistry::getTableLocator()->get('SeasonMembershipPackages')->getAssociation('ClubPracticeGroups')
                ->link(
                    TableRegistry::getTableLocator()->get('SeasonMembershipPackages')->get($id),
                    [TableRegistry::getTableLocator()->get('ClubPracticeGroups')->get($id)],
                );
        }
    }

    private function membership(): object
    {
        return TableRegistry::getTableLocator()->get('SeasonMemberships')->get(self::MEMBERSHIP);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $locator = TableRegistry::getTableLocator();
        $payments = $locator->get('Payments')->find()->where(['user_id' => self::USER])->all()->extract('id')->toList();
        $orders = $locator->get('StoreOrders')->find()->where(['OR' => [
            'user_id' => self::USER, 'season_membership_id' => self::MEMBERSHIP,
        ]])->all()->extract('id')->toList();
        foreach (['payment_items' => ['payment_id', $payments], 'store_order_items' => ['store_order_id', $orders]] as $t => [$k, $ids]) {
            if ($ids !== []) {
                $c->deleteQuery($t)->where([$k . ' IN' => $ids])->execute();
            }
        }
        $c->delete('payments', ['user_id' => self::USER]);
        $c->delete('store_orders', ['user_id' => self::USER]);
        foreach ([self::SEASON_ORDER, self::MEET_ORDER] as $id) {
            $c->delete('store_group_order_user_items', ['store_group_order_id' => $id]);
            $c->delete('store_group_order_items', ['store_group_order_id' => $id]);
            $c->delete('store_group_orders', ['id' => $id]);
        }
        $c->delete('meet_swimmer_registrations', ['id' => self::REGISTRATION]);
        $c->delete('meet_swimmers', ['id' => self::SWIMMER]);
        $c->delete('meet_fees', ['meet_id' => self::ID]);
        $c->delete('season_memberships', ['id' => self::MEMBERSHIP]);
        $c->delete('store_products_seasons', ['season_id' => self::ID]);
        $c->delete('store_products_meets', ['meet_id' => self::ID]);
        foreach (range(self::SOLD, self::MEMBERS) as $id) {
            $c->delete('store_product_entitlements', ['store_product_id' => $id]);
            $c->delete('store_product_variants', ['id' => $id]);
            $c->delete('store_products', ['id' => $id]);
        }
        foreach ([self::ID, self::LATER] as $id) {
            $packages = $locator->get('SeasonMembershipPackages');
            $join = $packages->getAssociation('ClubPracticeGroups')->junction()->getTable();
            $c->delete($join, ['season_membership_package_id' => $id]);
            $c->delete('season_membership_packages', ['id' => $id]);
            $c->delete('club_practice_groups', ['id' => $id]);
        }
        foreach ([self::ID, self::ID + 1] as $id) {
            $c->delete('store_order_statuses', ['id' => $id]);
        }
        $c->delete('meets', ['id' => self::ID]);
        $c->delete('seasons', ['id' => self::ID]);
        $c->delete('club_liability_waivers', ['id' => self::ID]);
        $c->delete('payment_types', ['id' => self::ID]);
        $c->delete('users', ['id' => self::USER]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
