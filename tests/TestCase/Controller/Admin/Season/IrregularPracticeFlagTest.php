<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The irregular-schedule flag on the season manager's practices tab.
 *
 * A practice moved off the weekly pattern carries `is_not_regular_datetime`, and every screen that
 * lists practices says so -- the club's practice list, the coaching screen, a member's own list,
 * the home page. The season manager's tab, which is the screen where a registrar moves a practice
 * in the first place, showed nothing at all: the box was ticked on the edit form and the row came
 * back looking like every other row. Reported as FB-0035.
 */
class IrregularPracticeFlagTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 9541;
    private const PLACE = 9541;
    private const ADMIN = '9b541000-0000-4000-8000-000000000001';

    private const REGULAR = 9541;
    private const MOVED = 9542;
    private const MOVED_AND_CANCELLED = 9543;

    /** What the badge reads, and a string already carried by the French catalogue. */
    private const BADGE = 'Irregular schedule';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $today = Date::now();

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => $today->subDays(30)->format('Y-m-d'),
            'end_date' => $today->addDays(30)->format('Y-m-d'),
        ]);

        // SeasonPractices belongsTo Places with an INNER join: a practice without a place never
        // reaches the screen, fixture or not.
        $conn->insert('places', [
            'id' => self::PLACE,
            'is_used_for_season_practices' => 1,
            'is_used_for_club_events' => 0,
        ]);

        $conn->insert('users', [
            'id' => self::ADMIN, 'username' => 'irregular-admin',
            'email' => 'irregular-admin@example.test', 'password' => 'x', 'role' => 'user',
            'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Irregular', 'last_name' => 'Admin',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);

        // Three practices a week apart, so each one keeps its own weekday and the grouped view
        // gives each a slot of its own to be found in.
        $this->practice(self::REGULAR, $today->addDays(2), irregular: false, cancelled: false);
        $this->practice(self::MOVED, $today->addDays(3), irregular: true, cancelled: false);
        $this->practice(self::MOVED_AND_CANCELLED, $today->addDays(4), irregular: true, cancelled: true);

        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /**
     * Both views of the same rows carry the flag: the flat one a registrar prunes the season in,
     * and the weekday one they assign coaches in.
     *
     * @param string $query The view to ask for.
     */
    #[DataProvider('bothViews')]
    #[WithoutErrorHandler]
    public function testAMovedPracticeIsFlagged(string $query): void
    {
        $this->get('/admin/season/season-manager/practices/' . self::SEASON . $query);

        $this->assertResponseOk();
        $this->assertResponseContains(self::BADGE, 'the moved practice should say so');
        $this->assertSame(
            1,
            substr_count((string)$this->_response->getBody(), self::BADGE),
            'exactly the one practice that was moved is flagged',
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function bothViews(): array
    {
        return [
            'chronological' => [''],
            'by day of week' => ['?view=grouped'],
        ];
    }

    /**
     * A practice that is not being held at all is not interesting for the hour it is not being
     * held at, so cancelled wins and only one badge shows.
     */
    #[WithoutErrorHandler]
    public function testACancelledPracticeIsNotAlsoFlaggedAsIrregular(): void
    {
        $this->get('/admin/season/season-manager/practices/' . self::SEASON);

        $this->assertResponseOk();
        $this->assertResponseContains('Cancelled', 'the cancelled practice should still say so');
        // Two practices carry is_not_regular_datetime; the cancelled one is not to be flagged.
        $this->assertSame(
            1,
            substr_count((string)$this->_response->getBody(), self::BADGE),
            'a cancelled practice is not flagged as irregular as well',
        );
    }

    private function practice(int $id, Date $date, bool $irregular, bool $cancelled): void
    {
        ConnectionManager::get('test')->insert('season_practices', [
            'id' => $id, 'season_id' => self::SEASON, 'place_id' => self::PLACE,
            'date' => $date->format('Y-m-d'),
            'start_time' => '18:00:00', 'end_time' => '19:00:00',
            'is_cancelled' => $cancelled ? 1 : 0,
            'is_not_regular_datetime' => $irregular ? 1 : 0,
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM season_practices WHERE season_id = ' . self::SEASON);
        $conn->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM places WHERE id = ' . self::PLACE);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
