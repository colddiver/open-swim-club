<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Swimmers the club has filed with the governing body and not been paid by.
 *
 * The screen tries to stop this happening: somebody who has not paid in full is held in "Not paid
 * yet" and never offered for registration, because filing them commits the club to a fee whether
 * or not it ever collects theirs. It happens anyway, by every route except the one the screen
 * controls -- a payment refunded or charged back after the filing, a package changed to a dearer
 * one, a bulk marking, a season imported. Those people used to sit in "Swimmers registered"
 * looking exactly like the ones who had paid, and what the club was out of pocket was a number
 * nobody could see. Reported as FB-0037.
 */
class GoverningBodyOwingTabTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 9351;
    private const GOV_BODY = 9351;
    private const GOV_YEAR = 9351;
    private const PAYMENT_TYPE = 93;

    private const REGISTRAR = '9b351000-0000-4000-8000-000000000001';
    /** Filed, and paid in full: the ordinary case. */
    private const SETTLED = '9b351000-0000-4000-8000-000000000002';
    /** Filed, and then refunded most of it back: the case this tab is for. */
    private const OWING = '9b351000-0000-4000-8000-000000000003';
    /** Part-paid and not filed, which belongs where it always did. */
    private const HELD_BACK = '9b351000-0000-4000-8000-000000000004';

    private const MEMBERSHIP = [
        self::SETTLED => '9b351000-0000-4000-8000-0000000000a2',
        self::OWING => '9b351000-0000-4000-8000-0000000000a3',
        self::HELD_BACK => '9b351000-0000-4000-8000-0000000000a4',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('payment_types', ['id' => self::PAYMENT_TYPE, 'code' => 'gb-owing', 'is_system_type' => 1]);
        $conn->insert('club_governing_bodies', ['id' => self::GOV_BODY]);
        // A governing body's name is translated rather than columned, so it is written here. The
        // overview card has to print it, and the reporter asked for it by name.
        $conn->insert('content_translations', [
            'locale' => 'en', 'model' => 'ClubGoverningBodies', 'foreign_key' => self::GOV_BODY,
            'field' => 'name', 'content' => 'Swimming New Brunswick',
        ]);
        $conn->insert('club_governing_body_years', [
            'id' => self::GOV_YEAR, 'club_governing_body_id' => self::GOV_BODY,
            'year_label' => '2026-27', 'start_date' => '2026-09-01', 'end_date' => '2027-08-31',
        ]);
        $conn->insert('seasons', [
            'id' => self::SEASON, 'start_date' => '2026-09-01', 'end_date' => '2026-12-15',
            'club_governing_body_year_id' => self::GOV_YEAR,
        ]);

        $people = [
            self::REGISTRAR => 'Reggie',
            self::SETTLED => 'Settled',
            self::OWING => 'Owing',
            self::HELD_BACK => 'Heldback',
        ];
        foreach ($people as $id => $first) {
            $conn->insert('users', [
                'id' => $id, 'username' => strtolower($first) . '-owing',
                'email' => strtolower($first) . '-owing@example.test',
                'password' => 'x', 'role' => 'user',
                'is_superuser' => $id === self::REGISTRAR ? 1 : 0, 'active' => 1,
                'first_name' => $first, 'last_name' => 'Swimmer',
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }

        $this->membership(self::SETTLED, 100.00, 100.00);
        $this->membership(self::OWING, 100.00, 25.00);
        $this->membership(self::HELD_BACK, 100.00, 40.00);

        // Both of the first two were filed. Whether the money stayed is the difference.
        $this->fileWithGoverningBody(self::SETTLED);
        $this->fileWithGoverningBody(self::OWING);

        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::REGISTRAR)]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /**
     * The tab is there, and it holds the one person it is about.
     */
    #[WithoutErrorHandler]
    public function testTheTabNamesWhoWasFiledAndHasNotPaid(): void
    {
        $this->get('/admin/season/season-manager/governing-body/' . self::SEASON);

        $this->assertResponseOk();
        $this->assertResponseContains('Registered, not paid', 'the tab belongs on this screen');

        $pane = $this->pane('pane-owing');
        $this->assertStringContainsString('Owing Swimmer', $pane);
        $this->assertStringNotContainsString(
            'Settled Swimmer',
            $pane,
            'somebody who paid what they owed is not on a list of people who have not',
        );
        $this->assertStringNotContainsString(
            'Heldback Swimmer',
            $pane,
            'somebody the club has not filed costs it nothing yet; they stay in "Not paid yet"',
        );
    }

    /**
     * What the club is out of pocket, which is the number the tab exists to show.
     */
    #[WithoutErrorHandler]
    public function testTheShortfallIsShownAndTotalled(): void
    {
        $this->get('/admin/season/season-manager/governing-body/' . self::SEASON);

        $this->assertResponseOk();
        $pane = $this->pane('pane-owing');
        // Owed 100, paid 25. Both sides of the sum are on the row, and the total under it.
        $this->assertSame(2, substr_count($pane, '75.00'), 'the shortfall, on the row and in the total');
        $this->assertStringContainsString('25.00', $pane, 'and what they did pay');
        $this->assertStringContainsString(
            '/admin/season/memberships/view/' . self::MEMBERSHIP[self::OWING],
            $pane,
            'the name goes to the membership, because the point of the tab is to act on it',
        );
    }

    /**
     * The registered tab still counts everybody who was filed.
     *
     * The new tab is a view over that list rather than a slice taken out of it: its count is what
     * the club has filed and will be invoiced for, and somebody falling behind on their payments
     * does not un-file them.
     */
    #[WithoutErrorHandler]
    public function testSomebodyOwingIsStillCountedAsRegistered(): void
    {
        $this->get('/admin/season/season-manager/governing-body/' . self::SEASON);

        $this->assertResponseOk();
        $done = $this->pane('pane-swimmers-done');
        $this->assertStringContainsString('Owing Swimmer', $done);
        $this->assertStringContainsString('Settled Swimmer', $done);
    }

    /**
     * Nothing owing, no tab: a screen that reports a problem nobody has is a screen people stop
     * reading.
     */
    #[WithoutErrorHandler]
    public function testWithNobodyOwingThereIsNoTab(): void
    {
        ConnectionManager::get('test')->execute(
            "DELETE FROM club_governing_body_registrations WHERE user_id = '" . self::OWING . "'",
        );

        $this->get('/admin/season/season-manager/governing-body/' . self::SEASON);

        $this->assertResponseOk();
        $this->assertResponseNotContains('Registered, not paid');
        $this->assertResponseNotContains('pane-owing');
    }

    // ── The other half of FB-0037: the card on the overview ──────────────────

    /**
     * The overview says it, without anybody having to go and look.
     *
     * "In the season overview, we need a new card that informs users that some swimmers were
     * registered on the governing body (use the governing body name) before we received payment.
     * In the governing body pages, we need a new tab to display all swimmers that are in this
     * situation." The tab above answers the second sentence. Nobody opens the registrar's screen
     * to find out whether there is a problem on it, so the first sentence is the one that makes
     * the problem visible at all, and it was not built.
     */
    #[WithoutErrorHandler]
    public function testTheOverviewCarriesACardAboutIt(): void
    {
        $this->get('/admin/season/season-manager/manage/' . self::SEASON);

        $this->assertResponseOk();
        $this->assertResponseContains('Registered with Swimming New Brunswick before payment arrived');
        $this->assertResponseContains('Owing Swimmer', 'and says who');
        $this->assertResponseContains('$75.00', 'and what the club is down');
    }

    /**
     * Named, rather than "the governing body".
     *
     * A club deals with more than one body over its life, and it is not what the invoice will say.
     */
    #[WithoutErrorHandler]
    public function testTheCardNamesTheBodyTheSwimmerWasFiledWith(): void
    {
        $this->get('/admin/season/season-manager/manage/' . self::SEASON);

        $this->assertResponseOk();
        // The title and the sentence under it, both by name. Counting occurrences would also pick
        // up the navigation badge, which names the body on every tab of this screen.
        $this->assertResponseContains('Registered with Swimming New Brunswick before payment arrived');
        $this->assertResponseContains('have been filed with Swimming New Brunswick and still owe');
        $this->assertResponseNotContains('Registered with the governing body before payment arrived');
    }

    /**
     * "Make sure the warnings go away when payment is received."
     *
     * Every figure on the card is read at request time -- what is owed, less what succeeded -- so
     * there is no flag to clear and nothing to go stale. Pinned anyway, because the reporter asked
     * for it in those words and a cached count is exactly the sort of thing somebody adds later.
     */
    #[WithoutErrorHandler]
    public function testTheCardGoesAwayWhenTheMoneyArrives(): void
    {
        $this->get('/admin/season/season-manager/manage/' . self::SEASON);
        $this->assertResponseContains('Registered with Swimming New Brunswick before payment arrived');

        $this->settleTheRest(self::OWING, 75.00);

        $this->get('/admin/season/season-manager/manage/' . self::SEASON);
        $this->assertResponseOk();
        $this->assertResponseNotContains('before payment arrived');
    }

    /**
     * Somebody the club has not filed does not raise it.
     *
     * They owe money too, and the registrations list says so in its own way. What this card is
     * about is the club being committed to a fee for somebody who has not paid, and an unfiled
     * swimmer costs it nothing yet.
     */
    #[WithoutErrorHandler]
    public function testAnUnfiledDebtorDoesNotRaiseTheCard(): void
    {
        ConnectionManager::get('test')->execute(
            "DELETE FROM club_governing_body_registrations WHERE user_id = '" . self::OWING . "'",
        );

        $this->get('/admin/season/season-manager/manage/' . self::SEASON);

        $this->assertResponseOk();
        // Heldback Swimmer is part-paid and unfiled, and is the only debtor left.
        $this->assertResponseNotContains('before payment arrived');
    }

    /** The rest of what somebody owes, arriving after the filing. */
    private function settleTheRest(string $userId, float $amount): void
    {
        $conn = ConnectionManager::get('test');
        $membershipId = self::MEMBERSHIP[$userId];
        $paymentId = str_replace('-0000000000a', '-0000000000c', $membershipId);
        $conn->insert('payments', [
            'id' => $paymentId, 'payment_type_id' => self::PAYMENT_TYPE, 'user_id' => $userId,
            'direction' => 'inbound', 'amount' => $amount, 'fee' => 0,
            'provider' => 'test', 'provider_transaction_id' => 'settle-' . $userId,
            'status' => 'succeeded', 'created' => '2026-09-20 12:00:00',
        ]);
        $conn->insert('payment_items', [
            'payment_id' => $paymentId, 'model' => 'SeasonMemberships',
            'foreign_key' => $membershipId, 'amount' => $amount,
        ]);
    }

    /** The markup of one tab pane, so "who is on this list" can be asked of the right list. */
    private function pane(string $id): string
    {
        $body = (string)$this->_getBodyAsString();
        $start = strpos($body, 'id="' . $id . '"');
        $this->assertNotFalse($start, "the {$id} pane should be on the page");
        $end = strpos($body, 'tab-pane', $start);

        return substr($body, $start, ($end === false ? strlen($body) : $end) - $start);
    }

    private function membership(string $userId, float $cost, float $paid): void
    {
        $conn = ConnectionManager::get('test');
        $membershipId = self::MEMBERSHIP[$userId];
        $conn->insert('season_memberships', [
            'id' => $membershipId, 'user_id' => $userId, 'season_id' => self::SEASON,
            'total_cost' => $cost, 'is_cancelled' => 0, 'is_paid' => $paid >= $cost ? 1 : 0,
        ]);
        if ($paid <= 0) {
            return;
        }
        $paymentId = str_replace('-0000000000a', '-0000000000b', $membershipId);
        $conn->insert('payments', [
            'id' => $paymentId, 'payment_type_id' => self::PAYMENT_TYPE, 'user_id' => $userId,
            'direction' => 'inbound', 'amount' => $paid, 'fee' => 0,
            'provider' => 'test', 'provider_transaction_id' => 'test-' . $userId,
            'status' => 'succeeded', 'created' => '2026-09-05 12:00:00',
        ]);
        $conn->insert('payment_items', [
            'payment_id' => $paymentId, 'model' => 'SeasonMemberships',
            'foreign_key' => $membershipId, 'amount' => $paid,
        ]);
    }

    private function fileWithGoverningBody(string $userId): void
    {
        ConnectionManager::get('test')->insert('club_governing_body_registrations', [
            'user_id' => $userId,
            'club_governing_body_year_id' => self::GOV_YEAR,
            'registered_on' => '2026-09-06',
            'created' => '2026-09-06 12:00:00',
            'created_by' => self::REGISTRAR,
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = "'" . implode("','", [
            self::REGISTRAR, self::SETTLED, self::OWING, self::HELD_BACK,
        ]) . "'";
        $conn->execute("DELETE FROM payment_items WHERE payment_id LIKE '9b351000-%'");
        $conn->execute("DELETE FROM payments WHERE user_id IN ($ids)");
        $conn->execute('DELETE FROM payment_types WHERE id = ' . self::PAYMENT_TYPE);
        $conn->execute('DELETE FROM season_memberships WHERE season_id = ' . self::SEASON);
        $conn->execute(
            'DELETE FROM club_governing_body_registrations WHERE club_governing_body_year_id = '
            . self::GOV_YEAR,
        );
        $conn->execute("DELETE FROM users WHERE id IN ($ids)");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM club_governing_body_years WHERE id = ' . self::GOV_YEAR);
        $conn->execute("DELETE FROM content_translations WHERE model = 'ClubGoverningBodies' AND foreign_key = "
            . self::GOV_BODY);
        $conn->execute('DELETE FROM club_governing_bodies WHERE id = ' . self::GOV_BODY);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
