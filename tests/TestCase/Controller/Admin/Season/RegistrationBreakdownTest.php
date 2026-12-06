<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The registrations tab's breakdowns by package, age group and practice group.
 *
 * Each is counted by id and printed by name, and two ids can print the same name: an age group
 * whose label was never entered prints "Unknown", and a club can call two groups the same thing.
 * The counts were assigned to the name rather than added to it, so the last group silently
 * replaced the others: the reference club, whose five age groups had no labels, read "Unknown 6"
 * under a total of 22.
 */
class RegistrationBreakdownTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 9631;
    private const PACKAGE = 9631;
    private const AGE_GROUPS = [9631, 9632];
    private const PRACTICE_GROUPS = [9631, 9632];
    private const ADMIN = '9b631000-0000-4000-8000-000000000001';
    private const SWIMMERS = [
        '9b631000-0000-4000-8000-000000000002',
        '9b631000-0000-4000-8000-000000000003',
        '9b631000-0000-4000-8000-000000000004',
    ];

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
        $conn->insert('season_membership_packages', [
            'id' => self::PACKAGE, 'season_id' => self::SEASON,
            'available_start_date' => $today->subDays(30)->format('Y-m-d'),
            'available_end_date' => $today->addDays(30)->format('Y-m-d'),
        ]);
        $this->translate('SeasonMembershipPackages', self::PACKAGE, 'name', 'Full season');

        // Two age groups with no label: both print "Unknown".
        $conn->insert('swim_age_groups', ['id' => self::AGE_GROUPS[0], 'min_age' => 8, 'max_age' => 10]);
        $conn->insert('swim_age_groups', ['id' => self::AGE_GROUPS[1], 'min_age' => 11, 'max_age' => 12]);
        // Two practice groups under one name.
        foreach (self::PRACTICE_GROUPS as $id) {
            $conn->insert('club_practice_groups', ['id' => $id]);
            $this->translate('ClubPracticeGroups', $id, 'name', 'Dolphins');
        }

        foreach ([self::ADMIN, ...self::SWIMMERS] as $i => $id) {
            $conn->insert('users', [
                'id' => $id, 'username' => 'breakdown-' . $i,
                'email' => 'breakdown-' . $i . '@example.test', 'password' => 'x', 'role' => 'user',
                'is_superuser' => $i === 0 ? 1 : 0, 'active' => 1,
                'first_name' => 'Swimmer', 'last_name' => 'No' . $i,
                'date_of_birth' => '2015-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        // One swimmer in the first of each pair, two in the second.
        foreach (self::SWIMMERS as $i => $userId) {
            $conn->insert('season_memberships', [
                'id' => 'rb-' . $i, 'user_id' => $userId, 'season_id' => self::SEASON,
                'season_membership_package_id' => self::PACKAGE,
                'swim_age_group_id' => self::AGE_GROUPS[$i === 0 ? 0 : 1],
                'club_practice_group_id' => self::PRACTICE_GROUPS[$i === 0 ? 0 : 1],
                'total_cost' => 100, 'is_cancelled' => 0, 'is_paid' => 1,
            ]);
        }

        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testGroupsThatPrintTheSameNameAreAddedTogether(): void
    {
        $this->get('/admin/season/season-manager/registrations/' . self::SEASON);

        $this->assertResponseOk();
        $this->assertSame(['Full season' => 3], $this->viewVariable('byPackage'));
        $this->assertSame(['Unknown' => 3], $this->viewVariable('byAgeGroup'));
        $this->assertSame(['Dolphins' => 3], $this->viewVariable('byPracticeGroup'));
    }

    private function translate(string $model, int $id, string $field, string $content): void
    {
        ConnectionManager::get('test')->insert('content_translations', [
            'locale' => 'en', 'model' => $model, 'foreign_key' => $id, 'field' => $field, 'content' => $content,
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $users = "'" . implode("','", [self::ADMIN, ...self::SWIMMERS]) . "'";
        $conn->execute('DELETE FROM season_memberships WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM season_membership_packages WHERE id = ' . self::PACKAGE);
        $conn->execute('DELETE FROM swim_age_groups WHERE id IN (' . implode(',', self::AGE_GROUPS) . ')');
        $conn->execute('DELETE FROM club_practice_groups WHERE id IN (' . implode(',', self::PRACTICE_GROUPS) . ')');
        $conn->execute(
            "DELETE FROM content_translations WHERE (model = 'SeasonMembershipPackages' AND foreign_key = "
            . self::PACKAGE . ") OR (model = 'ClubPracticeGroups' AND foreign_key IN ("
            . implode(',', self::PRACTICE_GROUPS) . '))',
        );
        $conn->execute('DELETE FROM users WHERE id IN (' . $users . ')');
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
