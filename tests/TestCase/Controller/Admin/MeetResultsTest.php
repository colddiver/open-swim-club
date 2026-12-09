<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\SwimResultsFixtureTrait;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * A meet's own pages: the results on its view, and who is coming by age group and gender on its
 * manage screen.
 */
class MeetResultsTest extends AppTestCase
{
    use IntegrationTestTrait;
    use SwimResultsFixtureTrait;

    private const ADMIN = '8b872000-0000-4000-8000-000000000009';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSwimResults();
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'meet_results_test'");
        $conn->insert('site_settings', ['setting_key' => 'meet_results_test', 'setting_value' => '1']);
        $conn->insert('users', [
            'id' => self::ADMIN, 'username' => 'sr-admin', 'email' => 'sr-admin@example.invalid',
            'password' => 'x', 'role' => 'superuser', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Results', 'last_name' => 'Admin',
            'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    protected function tearDown(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'meet_results_test'");
        $this->wipeSwimResults();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheResultsAreGroupedByEventInTheSportsOrder(): void
    {
        $this->get('/admin/meet/meets/view/' . self::AUTUMN);
        $this->assertResponseOk();

        $events = $this->viewVariable('resultsByEvent');
        $this->assertSame(['25|FR|', '50|FR|', '50|BK|', '200|IM|'], array_keys($events));
        $this->assertSame(50, $events['50|FR|']['distance']);
        $this->assertSame('Freestyle', $events['50|FR|']['stroke']);
        $this->assertNull($events['50|FR|']['sub_name']);

        // Fastest first; the relay leg is in the same event; the disqualified swim is not.
        $rows = array_map(fn(array $e) => [
            'user_id' => $e['user_id'],
            'time' => (int)$e['time'],
            'place' => $e['place'] === null ? null : (int)$e['place'],
            'club_code' => $e['club_code'],
            'is_personal_best' => (bool)$e['is_personal_best'],
            'is_own_club' => $e['is_own_club'],
        ], $events['50|FR|']['entries']);
        $this->assertSame([
            ['user_id' => self::ALEX, 'time' => 2800, 'place' => null, 'club_code' => 'RBS', 'is_personal_best' => false, 'is_own_club' => true],
            ['user_id' => self::BLAIR, 'time' => 2990, 'place' => 1, 'club_code' => 'OTH', 'is_personal_best' => false, 'is_own_club' => false],
            ['user_id' => self::ALEX, 'time' => 3050, 'place' => 2, 'club_code' => 'RBS', 'is_personal_best' => true, 'is_own_club' => true],
        ], $rows);
        $this->assertSame('Alex', $events['50|FR|']['entries'][0]['first_name']);
        $this->assertSame('Arsenault', $events['50|FR|']['entries'][0]['last_name']);

        $this->assertSame([self::ALEX => 'Alex Arsenault', self::BLAIR => 'Blair Boudreau'], $this->viewVariable('resultSwimmers'));
        $this->assertResponseContains('Blair Boudreau');
        $this->assertResponseContains('OTH');
    }

    #[WithoutErrorHandler]
    public function testAVariationIsAnEventOfItsOwn(): void
    {
        $this->get('/admin/meet/meets/view/' . self::SPRING);
        $this->assertResponseOk();

        $events = $this->viewVariable('resultsByEvent');
        $this->assertSame(['50|FR|', '50|BK|', '100|FR|Timed final'], array_keys($events));
        $this->assertSame('Timed final', $events['100|FR|Timed final']['sub_name']);
        $this->assertSame([0, 3100], array_map(fn($e) => (int)$e['time'], $events['50|FR|']['entries']));
    }

    #[WithoutErrorHandler]
    public function testTheResultsPageInFrench(): void
    {
        $this->session(['App.lang' => 'fr']);
        $this->get('/admin/meet/meets/view/' . self::AUTUMN);
        $this->assertResponseOk();

        $this->assertSame('Libre', $this->viewVariable('resultsByEvent')['50|FR|']['stroke']);
        $this->assertResponseContains('50m Libre');
    }

    #[WithoutErrorHandler]
    public function testManageCountsSwimmersByAgeGroupAndGender(): void
    {
        $year = (int)date('Y');
        $conn = ConnectionManager::get('test');
        $swimmers = [
            // Age on 31 December this year => gender
            ['01', $year - 36 . '-01-01', self::MALE],
            ['02', $year - 14 . '-06-01', self::MALE],
            // Fourteen on the last day of the year, not before.
            ['03', $year - 14 . '-12-31', self::FEMALE],
            ['04', $year - 18 . '-12-31', self::FEMALE],
            // No date of birth, and too young for any group: in neither.
            ['05', null, self::MALE],
            ['06', $year - 6 . '-01-01', self::MALE],
        ];
        foreach ($swimmers as [$n, $dob, $gender]) {
            $conn->insert('meet_swimmers', [
                'id' => '8b872000-0000-4000-8000-0000000001' . $n, 'meet_id' => self::AUTUMN,
                'first_name' => 'Swimmer', 'last_name' => $n, 'date_of_birth' => $dob, 'swim_gender_id' => $gender,
            ]);
        }

        // The meet manager is for a meet the club hosts; one another club hosts is run from its page.
        $conn->updateQuery('meets')->set(['is_externally_hosted' => 0])->where(['id' => self::AUTUMN])->execute();
        $this->get('/admin/meet/meets/manage/' . self::AUTUMN);
        $this->assertResponseOk();

        $this->assertSame(
            ['11-17' => [self::MALE => 1, self::FEMALE => 1], '18-120' => [self::MALE => 1, self::FEMALE => 1]],
            $this->viewVariable('ageGenderStats'),
        );
        $this->assertSame([self::MALE => 2, self::FEMALE => 2], $this->viewVariable('genderTotals'));
        $this->assertResponseContains('11-17');
    }
}
