<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The club's own registration with the governing body. FB-0027.
 *
 * A club registers itself once a year before it may file anybody, and the date is what books the
 * annual club fee. It lives on the **year**, not the season, which is what made it impossible to
 * find: it was on a settings screen three menus away from the registrar's own tab.
 */
class ClubRegistrationTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 9501;
    private const GOV_BODY = 9501;
    private const GOV_YEAR = 9501;
    private const ADMIN = '9b511000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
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
        $conn->insert('users', [
            'id' => self::ADMIN, 'username' => 'club-reg-admin',
            'email' => 'club-reg@example.test', 'password' => 'x', 'role' => 'user',
            'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Reg', 'last_name' => 'Admin',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);

        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheRegistrarsOwnTabAsksForItWhenItIsMissing(): void
    {
        $this->get('/admin/season/season-manager/governing-body/' . self::SEASON);

        $this->assertResponseOk();
        // Not on a settings screen three menus away: above the people it blocks.
        $this->assertResponseContains('The club itself is not registered');
        $this->assertResponseContains('Mark the club registered');
    }

    #[WithoutErrorHandler]
    public function testRecordingItStoresTheDateAndTheNumber(): void
    {
        $this->post('/admin/season/season-manager/mark-club-registration/' . self::SEASON, [
            'registered' => 1,
            'registered_on' => '2026-08-15',
            'number' => 'SNB-CLUB-7',
        ]);

        $year = $this->year();
        $this->assertSame('2026-08-15', $year['club_registered_on']);
        $this->assertSame('SNB-CLUB-7', $year['club_registration_number']);
    }

    #[WithoutErrorHandler]
    public function testTheNumberIsOptionalAndTheDateDefaultsToToday(): void
    {
        $this->post('/admin/season/season-manager/mark-club-registration/' . self::SEASON, [
            'registered' => 1,
            'registered_on' => '',
            'number' => '',
        ]);

        $year = $this->year();
        // Somebody recording it today should not have to type today's date.
        $this->assertSame(date('Y-m-d'), $year['club_registered_on']);
        $this->assertNull($year['club_registration_number']);
    }

    #[WithoutErrorHandler]
    public function testUndoingItPutsTheFeeBackInTheProjection(): void
    {
        ConnectionManager::get('test')->execute(
            'UPDATE club_governing_body_years SET club_registered_on = ?, club_registration_number = ? WHERE id = ?',
            ['2026-08-15', 'SNB-CLUB-7', self::GOV_YEAR],
        );

        $this->post('/admin/season/season-manager/mark-club-registration/' . self::SEASON, [
            'registered' => 0,
        ]);

        // The date is the trigger: a blank one is what SeasonFinanceService reads as "still owed".
        $year = $this->year();
        $this->assertNull($year['club_registered_on']);
        $this->assertNull($year['club_registration_number']);
    }

    #[WithoutErrorHandler]
    public function testASeasonOutsideEveryYearIsRefusedRatherThanGuessedAt(): void
    {
        ConnectionManager::get('test')->execute(
            'UPDATE seasons SET club_governing_body_year_id = NULL, start_date = ?, end_date = ? WHERE id = ?',
            ['2019-01-01', '2019-06-30', self::SEASON],
        );
        ConnectionManager::get('test')->execute(
            'UPDATE club_governing_body_years SET start_date = ?, end_date = ? WHERE id = ?',
            ['2026-09-01', '2027-08-31', self::GOV_YEAR],
        );

        $this->post('/admin/season/season-manager/mark-club-registration/' . self::SEASON, [
            'registered' => 1,
        ]);

        $this->assertNull($this->year()['club_registered_on']);
        $this->assertFlashElement('flash/error');
    }

    /** @return array<string, mixed> */
    private function year(): array
    {
        return ConnectionManager::get('test')->execute(
            'SELECT club_registered_on, club_registration_number FROM club_governing_body_years WHERE id = ?',
            [self::GOV_YEAR],
        )->fetch('assoc');
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM club_governing_body_years WHERE id = ' . self::GOV_YEAR);
        $conn->execute('DELETE FROM club_governing_bodies WHERE id = ' . self::GOV_BODY);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
