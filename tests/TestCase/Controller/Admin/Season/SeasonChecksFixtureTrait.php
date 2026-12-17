<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;

/**
 * Two seasons, one running and one whose books closed long ago, with a member and a coach in the
 * first and an executive who runs them both.
 */
trait SeasonChecksFixtureTrait
{
    protected const NOW = 99401;
    protected const PAST = 99402;
    protected const EXEC = '9cb95400-0000-4000-8000-000000000001';
    protected const MEMBER = '9cb95400-0000-4000-8000-000000000002';
    protected const COACH = '9cb95400-0000-4000-8000-000000000003';
    protected const STRANGER = '9cb95400-0000-4000-8000-000000000004';
    protected const SUPER = '9cb95400-0000-4000-8000-000000000005';
    protected const M_NOW = '9cb95400-0000-4000-8000-0000000000a1';
    protected const M_PAST = '9cb95400-0000-4000-8000-0000000000a2';
    protected const GB_YEAR = 99401;

    protected function seedSeasons(): void
    {
        $this->wipeSeasons();
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $today = Date::now();
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('club_governing_bodies', ['id' => self::GB_YEAR]);
        $c->insert('club_governing_body_years', [
            'id' => self::GB_YEAR, 'club_governing_body_id' => self::GB_YEAR, 'year_label' => 'Now',
            'start_date' => $today->subDays(90)->format('Y-m-d'), 'end_date' => $today->addDays(200)->format('Y-m-d'),
        ]);
        foreach ([self::NOW => [-60, 120, self::GB_YEAR], self::PAST => [-900, -600, null]] as $id => [$from, $to, $year]) {
            $c->insert('seasons', [
                'id' => $id, 'start_date' => $today->addDays($from)->format('Y-m-d'),
                'end_date' => $today->addDays($to)->format('Y-m-d'), 'club_governing_body_year_id' => $year,
            ]);
            $c->insert('season_membership_packages', [
                'id' => $id, 'season_id' => $id, 'fee' => 300,
                'available_start_date' => $today->addDays($from)->format('Y-m-d'),
                'available_end_date' => $today->addDays($to)->format('Y-m-d'),
            ]);
        }
        $people = [
            self::EXEC => 'Exec', self::MEMBER => 'Member', self::COACH => 'Coach',
            self::STRANGER => 'Stranger', self::SUPER => 'Super',
        ];
        foreach ($people as $id => $name) {
            $c->insert('users', [
                'id' => $id, 'username' => 'sc-' . strtolower($name), 'email' => 'sc-' . strtolower($name) . '@example.test',
                'password' => 'x', 'role' => 'user', 'is_superuser' => $id === self::SUPER ? 1 : 0, 'active' => 1,
                'first_name' => $name, 'last_name' => 'Tester', 'date_of_birth' => '1990-01-01',
                'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('club_executive_roles', ['id' => 99401]);
        $c->insert('club_executives', ['season_id' => self::NOW, 'user_id' => self::EXEC, 'club_executive_role_id' => 99401]);
        foreach ([self::M_NOW => self::NOW, self::M_PAST => self::PAST] as $id => $season) {
            $c->insert('season_memberships', [
                'id' => $id, 'user_id' => self::MEMBER, 'season_id' => $season,
                'season_membership_package_id' => $season, 'total_cost' => 250, 'is_cancelled' => 0, 'is_paid' => 0,
            ]);
            $c->insert('season_membership_rebates', [
                'id' => $season, 'season_membership_id' => $id, 'season_rebate_type_id' => 99401, 'amount' => 50,
            ]);
        }
        $c->insert('season_rebate_types', ['id' => 99401, 'code' => 'sc-rebate', 'is_percentage' => 0, 'amount' => 50]);
        $c->insert('club_coaches', ['id' => 99401, 'user_id' => self::COACH, 'season_id' => self::NOW, 'fee' => 0]);
        $c->insert('club_coaches', ['id' => 99402, 'user_id' => self::COACH, 'season_id' => self::PAST, 'fee' => 0]);
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
    }

    protected function wipeSeasons(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $like = '9cb95400-%';
        $byPerson = [
            'season_memberships', 'club_coaches', 'club_executives', 'club_executive_requests', 'club_committee_members', 'payments', 'audit_logs',
            'club_governing_body_registrations',
        ];
        foreach ($byPerson as $table) {
            $c->execute("DELETE FROM $table WHERE user_id LIKE '$like'");
        }
        $c->execute("DELETE FROM users WHERE id LIKE '$like'");
        $byId = [
            'seasons', 'season_membership_packages', 'season_membership_rebates', 'season_rebate_types',
            'club_executive_roles', 'club_governing_bodies', 'club_governing_body_years', 'club_committees',
            'club_expense_types', 'club_revenue_types', 'club_fee_types',
        ];
        foreach ($byId as $table) {
            $c->execute("DELETE FROM $table WHERE id BETWEEN 99401 AND 99499");
        }
        $c->execute('DELETE FROM season_membership_rebates WHERE season_membership_id LIKE \'' . $like . '\'');
        $c->execute("DELETE FROM payment_items WHERE foreign_key LIKE '$like'");
        $c->execute('DELETE FROM season_practices WHERE season_id BETWEEN 99401 AND 99499');
        $c->execute('DELETE FROM club_coaches_season_practices WHERE club_coach_id BETWEEN 99401 AND 99499');
        $c->execute("DELETE FROM club_expenses WHERE foreign_key IN ('99401', '99402')");
        $c->execute("DELETE FROM club_revenues WHERE foreign_key IN ('99401', '99402')");
        $c->execute('DELETE FROM club_fee_schedules WHERE club_governing_body_year_id = ' . self::GB_YEAR);
        $c->execute('DELETE FROM payment_types WHERE id = 99');
        $c->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
    }

    protected function as(string $userId): void
    {
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get($userId),
            'stepUpAt' => time(),
        ]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    /** One value from one row. */
    protected function value(string $sql): mixed
    {
        return ConnectionManager::get('test')->execute($sql)->fetch()[0] ?? null;
    }
}
