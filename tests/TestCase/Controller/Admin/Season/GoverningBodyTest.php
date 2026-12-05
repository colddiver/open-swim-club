<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The registrar's screen for filing swimmers with the governing body.
 *
 * Two things are worth holding still. A swimmer appears once the club has been **paid in full** --
 * registering somebody commits the club to a fee whether or not it ever collects theirs, so a
 * part-paid registration is not ready. And marking somebody records who did it and when, because
 * the question a month later is "did anyone actually file her?".
 */
class GoverningBodyTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 9301;
    private const GOV_BODY = 9301;
    private const GOV_YEAR = 9301;
    private const REGISTRAR = '9b301000-0000-4000-8000-000000000001';
    private const PAID = '9b301000-0000-4000-8000-000000000002';
    private const PART_PAID = '9b301000-0000-4000-8000-000000000003';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('payment_types', ['id' => 91, 'code' => 'gb-test', 'is_system_type' => 1]);
        $conn->insert('club_governing_bodies', ['id' => self::GOV_BODY]);
        $conn->insert('club_governing_body_years', [
            'id' => self::GOV_YEAR,
            'club_governing_body_id' => self::GOV_BODY,
            'year_label' => '2026-27',
            'start_date' => '2026-09-01',
            'end_date' => '2027-08-31',
        ]);
        $conn->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => '2026-09-01',
            'end_date' => '2026-12-15',
            'club_governing_body_year_id' => self::GOV_YEAR,
        ]);

        $people = [
            self::REGISTRAR => 'Reggie',
            self::PAID => 'Paid',
            self::PART_PAID => 'Partpaid',
        ];
        foreach ($people as $id => $first) {
            $conn->insert('users', [
                'id' => $id, 'username' => strtolower($first) . '-gb',
                'email' => strtolower($first) . '@example.test',
                'password' => 'x', 'role' => 'user',
                'is_superuser' => $id === self::REGISTRAR ? 1 : 0, 'active' => 1,
                'first_name' => $first, 'last_name' => 'Swimmer',
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }

        $this->membership(
            self::PAID,
            '9b301000-0000-4000-8000-0000000000a2',
            '9b301000-0000-4000-8000-0000000000b2',
            100.00,
            100.00,
        );
        $this->membership(
            self::PART_PAID,
            '9b301000-0000-4000-8000-0000000000a3',
            '9b301000-0000-4000-8000-0000000000b3',
            100.00,
            40.00,
        );

        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::REGISTRAR)]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testOnlyTheFullyPaidSwimmerIsReadyToRegister(): void
    {
        $this->get('/admin/season/season-manager/governing-body/' . self::SEASON);

        $this->assertResponseOk();
        $this->assertResponseContains('Paid Swimmer');
        $this->assertResponseContains('Partpaid Swimmer');
        $this->assertSame(
            1,
            substr_count((string)$this->_response->getBody(), 'Mark registered'),
            'A part-paid swimmer must not be offered for registration: filing them commits the '
            . 'club to a fee it has not collected.',
        );
    }

    #[WithoutErrorHandler]
    public function testMarkingSomebodyRecordsTheNumberTheDateAndWhoDidIt(): void
    {
        $this->post('/admin/season/season-manager/mark-governing-body-registration/' . self::SEASON, [
            'reg' => [self::PAID => ['registered' => 1, 'number' => 'SNB-4242']],
            'back' => '/admin/season/season-manager/governing-body/' . self::SEASON,
        ]);

        $this->assertRedirect('/admin/season/season-manager/governing-body/' . self::SEASON);

        $row = TableRegistry::getTableLocator()->get('ClubGoverningBodyRegistrations')->find()
            ->where(['user_id' => self::PAID])->first();

        $this->assertNotNull($row, 'Nothing was recorded.');
        $this->assertSame('SNB-4242', $row->registration_number);
        $this->assertNotEmpty($row->registered_on);
        $this->assertSame(self::REGISTRAR, $row->created_by, 'Who filed them is the point.');
    }

    #[WithoutErrorHandler]
    public function testItWillNotBeSentToAnotherSite(): void
    {
        $this->post('/admin/season/season-manager/mark-governing-body-registration/' . self::SEASON, [
            'reg' => [self::PAID => ['registered' => 1]],
            'back' => 'https://example.invalid/phish',
        ]);

        // `back` arrives from a form and names where the browser goes next, so an off-site value
        // is refused rather than followed.
        $this->assertRedirectNotContains('example.invalid');
    }

    /**
     * FB-0049: the number often arrives after the filing, so a registered card takes it in place,
     * and saves without touching who filed them or when.
     */
    #[WithoutErrorHandler]
    public function testANumberCanBeAddedToSomebodyAlreadyRegistered(): void
    {
        $regs = TableRegistry::getTableLocator()->get('ClubGoverningBodyRegistrations');
        $regs->saveOrFail($regs->newEntity([
            'user_id' => self::PAID,
            'club_governing_body_year_id' => self::GOV_YEAR,
            'registered_on' => '2026-09-10',
        ]));

        $this->get('/admin/season/season-manager/governing-body/' . self::SEASON);
        $this->assertResponseOk();
        $this->assertResponseContains('gb-number-' . self::PAID);

        $this->configRequest(['headers' => ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']]);
        $this->post('/admin/season/season-manager/set-governing-body-number/' . self::SEASON, [
            'user_id' => self::PAID,
            'number' => '  SNB-7777 ',
        ]);

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true);
        $this->assertTrue($body['ok']);
        $this->assertSame('SNB-7777', $body['number']);

        $row = $regs->find()->where(['user_id' => self::PAID])->firstOrFail();
        $this->assertSame('SNB-7777', $row->registration_number);
        $this->assertSame('2026-09-10', $row->registered_on->format('Y-m-d'), 'The filing date stays.');
    }

    #[WithoutErrorHandler]
    public function testANumberDoesNotRegisterSomebody(): void
    {
        $this->configRequest(['headers' => ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']]);
        $this->post('/admin/season/season-manager/set-governing-body-number/' . self::SEASON, [
            'user_id' => self::PAID,
            'number' => 'SNB-1',
        ]);

        $body = json_decode((string)$this->_response->getBody(), true);
        $this->assertFalse($body['ok']);
        $this->assertSame(
            0,
            TableRegistry::getTableLocator()->get('ClubGoverningBodyRegistrations')->find()
                ->where(['user_id' => self::PAID])->count(),
            'Filing somebody is what marking is for; a number alone must not do it.',
        );
    }

    #[WithoutErrorHandler]
    public function testWithoutJavaScriptTheNumberPostsAndComesBack(): void
    {
        $regs = TableRegistry::getTableLocator()->get('ClubGoverningBodyRegistrations');
        $regs->saveOrFail($regs->newEntity([
            'user_id' => self::PAID,
            'club_governing_body_year_id' => self::GOV_YEAR,
            'registered_on' => '2026-09-10',
            'registration_number' => 'OLD',
        ]));

        $back = '/admin/season/season-manager/governing-body/' . self::SEASON;
        $this->post('/admin/season/season-manager/set-governing-body-number/' . self::SEASON, [
            'user_id' => self::PAID,
            'number' => '',
            'back' => $back,
        ]);

        $this->assertRedirect($back);
        $this->assertNull($regs->find()->where(['user_id' => self::PAID])->firstOrFail()->registration_number);
    }

    private function membership(
        string $userId,
        string $membershipId,
        string $paymentId,
        float $cost,
        float $paid,
    ): void {
        $conn = ConnectionManager::get('test');
        $conn->insert('season_memberships', [
            'id' => $membershipId, 'user_id' => $userId, 'season_id' => self::SEASON,
            'total_cost' => $cost, 'is_cancelled' => 0, 'is_paid' => $paid >= $cost ? 1 : 0,
        ]);
        if ($paid <= 0) {
            return;
        }
        $conn->insert('payments', [
            'id' => $paymentId, 'payment_type_id' => 91, 'user_id' => $userId,
            'direction' => 'inbound', 'amount' => $paid, 'fee' => 0,
            'provider' => 'test', 'provider_transaction_id' => 'test', 'status' => 'succeeded',
            'created' => '2026-09-05 12:00:00',
        ]);
        $conn->insert('payment_items', [
            'payment_id' => $paymentId, 'model' => 'SeasonMemberships',
            'foreign_key' => $membershipId, 'amount' => $paid,
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = "'" . implode("','", [self::REGISTRAR, self::PAID, self::PART_PAID]) . "'";
        $conn->execute('DELETE FROM payment_items');
        $conn->execute('DELETE FROM payment_types WHERE id = 91');
        $conn->execute("DELETE FROM payments WHERE user_id IN ($ids)");
        $conn->execute('DELETE FROM season_memberships WHERE season_id = ' . self::SEASON);
        $conn->execute(
            'DELETE FROM club_governing_body_registrations WHERE club_governing_body_year_id = '
            . self::GOV_YEAR,
        );
        $conn->execute("DELETE FROM users WHERE id IN ($ids)");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM club_governing_body_years WHERE id = ' . self::GOV_YEAR);
        $conn->execute('DELETE FROM club_governing_bodies WHERE id = ' . self::GOV_BODY);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
