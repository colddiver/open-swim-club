<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * What the registrar's membership screens check before they write: whose rebate it is, which season a
 * package is sold in, that a registration or a payment is made once, and that closed books are closed.
 */
class MembershipChecksTest extends AppTestCase
{
    use IntegrationTestTrait;
    use SeasonChecksFixtureTrait;

    private const URL = '/admin/season/memberships/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSeasons();
        ConnectionManager::get('test')->insert('payment_types', ['id' => 99, 'code' => 'cash', 'is_system_type' => 1]);
        $this->as(self::EXEC);
    }

    protected function tearDown(): void
    {
        $this->wipeSeasons();
        parent::tearDown();
    }

    /** It took the rebate off one membership and worked out the other's price. */
    #[WithoutErrorHandler]
    public function testARebateIsRemovedFromItsOwnMembershipOnly(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('season_membership_rebates', [
            'id' => 99410, 'season_membership_id' => self::M_PAST, 'season_rebate_type_id' => 99401, 'amount' => 10,
        ]);

        $this->post(self::URL . 'delete-rebate/' . self::M_NOW . '/99410');
        $this->assertResponseCode(404);
        $this->assertSame(1, (int)$this->value('SELECT COUNT(*) FROM season_membership_rebates WHERE id = 99410'));

        $this->as(self::EXEC);
        $this->post(self::URL . 'delete-rebate/' . self::M_NOW . '/' . self::NOW);
        $this->assertSame('300.00', $this->value("SELECT total_cost FROM season_memberships WHERE id = '" . self::M_NOW . "'"));
    }

    #[WithoutErrorHandler]
    public function testClosedBooksKeepTheirRebatesAndPrices(): void
    {
        $this->post(self::URL . 'delete-rebate/' . self::M_PAST . '/' . self::PAST);
        $this->assertSame(1, (int)$this->value('SELECT COUNT(*) FROM season_membership_rebates WHERE id = ' . self::PAST));

        $this->as(self::EXEC);
        $this->post(self::URL . 'edit/' . self::M_PAST, ['total_cost' => '10.00']);
        $this->assertSame('250.00', $this->value("SELECT total_cost FROM season_memberships WHERE id = '" . self::M_PAST . "'"));
        $this->assertFlashMessageContains('accounts are closed');
    }

    /** What is not money may still be put right. */
    #[WithoutErrorHandler]
    public function testClosedBooksDoNotStopAWaiver(): void
    {
        $this->post(self::URL . 'edit/' . self::M_PAST, ['is_waiver_accepted' => '1', 'total_cost' => '250']);
        $this->assertSame(1, (int)$this->value("SELECT is_waiver_accepted FROM season_memberships WHERE id = '" . self::M_PAST . "'"));
    }

    #[WithoutErrorHandler]
    public function testAnotherSeasonsPackageIsRefused(): void
    {
        $this->post(self::URL . 'edit/' . self::M_NOW, ['season_membership_package_id' => self::PAST]);
        $this->assertSame(self::NOW, (int)$this->value("SELECT season_membership_package_id FROM season_memberships WHERE id = '" . self::M_NOW . "'"));
    }

    /** The list stopped at 200, by name: past that the membership's own package was missing, and saving emptied it. */
    #[WithoutErrorHandler]
    public function testEveryPackageIsOffered(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        for ($id = 98001; $id <= 98201; $id++) {
            $c->insert('season_membership_packages', [
                'id' => $id, 'season_id' => self::PAST, 'fee' => 1,
                'available_start_date' => '2020-01-01', 'available_end_date' => '2020-02-01',
            ]);
        }
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
        $this->get(self::URL . 'edit/' . self::M_NOW);
        $c->execute('DELETE FROM season_membership_packages WHERE id BETWEEN 98001 AND 98201');

        $this->assertResponseRegExp('/<option value="' . self::NOW . '"[^>]*selected/');
        $this->assertResponseContains('<option value="98201"');
    }

    /** The box said "registered" and filed nothing; the registration is recorded where it is filed. */
    #[WithoutErrorHandler]
    public function testTheFormsDoNotSayAnybodyIsRegistered(): void
    {
        $this->post(self::URL . 'edit/' . self::M_NOW, ['is_registered_with_governing_body' => '1']);
        $this->assertSame(0, (int)$this->value("SELECT is_registered_with_governing_body FROM season_memberships WHERE id = '" . self::M_NOW . "'"));
        foreach (['edit/' . self::M_NOW, 'add'] as $page) {
            $this->as(self::EXEC);
            $this->get(self::URL . $page);
            $this->assertResponseOk();
            $this->assertResponseNotContains('name="is_registered_with_governing_body"');
        }
    }

    #[WithoutErrorHandler]
    public function testARegistrationIsMadeOnce(): void
    {
        $new = [
            'member_mode' => 'existing', 'user_id' => self::STRANGER, 'season_id' => self::NOW,
            'season_membership_package_id' => self::NOW,
        ];
        foreach ([1, 2] as $press) {
            $this->as(self::EXEC);
            $this->post(self::URL . 'add', $new);
        }
        $this->assertSame(1, (int)$this->value("SELECT COUNT(*) FROM season_memberships WHERE user_id = '" . self::STRANGER . "'"));
        $this->assertFlashMessageContains('already registered');
    }

    /**
     * @param array<string, mixed> $wrong
     */
    #[DataProvider('wrongRegistrations')]
    #[WithoutErrorHandler]
    public function testARegistrationThatDoesNotHoldTogetherIsRefused(array $wrong): void
    {
        $this->post(self::URL . 'add', $wrong + [
            'member_mode' => 'existing', 'user_id' => self::STRANGER, 'season_id' => self::NOW,
            'season_membership_package_id' => self::NOW,
        ]);
        $this->assertSame(0, (int)$this->value("SELECT COUNT(*) FROM season_memberships WHERE user_id = '" . self::STRANGER . "'"));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function wrongRegistrations(): array
    {
        return [
            'another season’s package' => [['season_membership_package_id' => self::PAST]],
            'a card payment typed in' => [['payment_received' => '1', 'payment_method' => 'stripe', 'payment_amount' => '300']],
            'nobody' => [['user_id' => '9cb95400-0000-4000-8000-0000000000ff']],
        ];
    }

    #[WithoutErrorHandler]
    public function testAPaymentPressedTwiceIsOnePayment(): void
    {
        $this->get(self::URL . 'view/' . self::M_NOW);
        $this->assertSame(1, preg_match('/name="entry_id"[^>]*value="([0-9a-f-]{36})"/', (string)$this->_response->getBody(), $m));
        foreach ([1, 2] as $press) {
            $this->as(self::EXEC);
            $this->post(self::URL . 'record-payment/' . self::M_NOW, ['method' => 'cash', 'amount' => '100', 'entry_id' => $m[1]]);
        }
        $this->assertSame('1|100.00', $this->value("SELECT CONCAT(COUNT(*), '|', SUM(amount)) FROM payments WHERE user_id = '" . self::MEMBER . "'"));

        // The same amount again, on purpose, from a page loaded again.
        $this->as(self::EXEC);
        $this->post(self::URL . 'record-payment/' . self::M_NOW, [
            'method' => 'cash', 'amount' => '100', 'entry_id' => '9cb95400-0000-4000-8000-0000000000b1',
        ]);
        $this->assertSame(2, (int)$this->value("SELECT COUNT(*) FROM payments WHERE user_id = '" . self::MEMBER . "'"));
    }
}
