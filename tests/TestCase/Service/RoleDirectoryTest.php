<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\RoleDirectory;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\QueryLogTrait;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;

/**
 * The roles screens and the User entity must agree about who holds what.
 *
 * RoleDirectory answers for everybody at once and User::_getIsCoach() answers for one person, so
 * the rules are written twice. Two copies of a rule is how a screen comes to say somebody is a
 * coach while the site refuses them the coaching pages -- which is the same shape of fault as the
 * one that stopped a club executive taking attendance for a week. This is what keeps them level.
 */
class RoleDirectoryTest extends AppTestCase
{
    use QueryLogTrait;

    private const SEASON = 9101;
    private const COACH = 'dddddddd-0000-4000-8000-00000000000c';
    private const EXEC = 'dddddddd-0000-4000-8000-00000000000e';
    private const MEMBER = 'dddddddd-0000-4000-8000-00000000000m';
    private const NOBODY = 'dddddddd-0000-4000-8000-00000000000n';

    private RoleDirectory $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = new RoleDirectory();
        $this->wipe();

        $conn = ConnectionManager::get('test');
        // A season that is running today, which is what findCurrentSeason() looks for.
        $conn->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => Date::now()->subDays(30)->format('Y-m-d'),
            'end_date' => Date::now()->addDays(30)->format('Y-m-d'),
            'is_closed_for_registration' => 1,
        ]);

        $people = [
            self::COACH => 'Coach',
            self::EXEC => 'Exec',
            self::MEMBER => 'Member',
            self::NOBODY => 'Nobody',
        ];
        foreach ($people as $id => $name) {
            $conn->insert('users', [
                'id' => $id, 'username' => strtolower($name) . '-rd',
                'email' => strtolower($name) . '@example.test', 'password' => 'x',
                'role' => 'user', 'is_superuser' => 0, 'active' => 1,
                'first_name' => $name, 'last_name' => 'Person',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }

        $conn->insert('club_coaches', [
            'user_id' => self::COACH, 'season_id' => self::SEASON, 'fee_type' => 'hourly',
        ]);
        $conn->insert('club_executive_roles', ['id' => 9101]);
        $conn->insert('club_executives', [
            'user_id' => self::EXEC, 'season_id' => self::SEASON,
            'club_executive_role_id' => 9101,
        ]);
        $conn->insert('season_memberships', [
            'id' => 'eeeeeeee-0000-4000-8000-00000000000a',
            'user_id' => self::MEMBER, 'season_id' => self::SEASON, 'is_cancelled' => 0,
            'is_paid' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testItAgreesWithTheUserEntityAboutEveryRole(): void
    {
        $users = TableRegistry::getTableLocator()->get('Users');

        foreach ([self::COACH, self::EXEC, self::MEMBER, self::NOBODY] as $id) {
            $user = $users->get($id);
            $held = array_column($this->directory->forUser($user), 'key');

            $this->assertSame(
                $user->is_coach,
                in_array('coach', $held, true),
                sprintf('RoleDirectory and User::_getIsCoach() disagree about %s.', $user->first_name),
            );
            $this->assertSame(
                $user->is_executive,
                in_array('executive', $held, true),
                sprintf('RoleDirectory and User::_getIsExecutive() disagree about %s.', $user->first_name),
            );
            $this->assertSame(
                $user->is_valid_member,
                in_array('member', $held, true),
                sprintf('RoleDirectory and User::_getIsValidMember() disagree about %s.', $user->first_name),
            );
        }
    }

    public function testACancelledRegistrationIsNotAMembership(): void
    {
        ConnectionManager::get('test')->update(
            'season_memberships',
            ['is_cancelled' => 1],
            ['user_id' => self::MEMBER],
        );

        $holders = array_column($this->directory->holders('member'), 'id');
        $this->assertNotContains(self::MEMBER, $holders);
    }

    public function testEveryRoleSaysWhereItComesFromAndHowToChangeIt(): void
    {
        // The whole point of the screen. A role with no answer to either is worse than absent,
        // because somebody will go looking for a switch that does not exist.
        foreach ($this->directory->roles() as $role) {
            $this->assertNotEmpty($role['from'], $role['key'] . ' does not say where it comes from');
            $this->assertNotEmpty($role['change'], $role['key'] . ' does not say how to change it');
            $this->assertNotEmpty($role['grants'], $role['key'] . ' does not say what it allows');
        }
    }

    /** One person's profile read every member, coach and executive there is. */
    public function testOnePersonsRolesReadNobodyElse(): void
    {
        $user = TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER);

        $queries = $this->queriesDuring(fn() => $this->directory->forUser($user));

        foreach (['users', 'club_coaches', 'club_executives', 'season_memberships'] as $table) {
            foreach ((array)preg_grep('/^SELECT 1 /', $this->readsOf($table, $queries), PREG_GREP_INVERT) as $query) {
                $this->assertStringContainsString(self::MEMBER, $query);
            }
        }
        $this->assertSame(['member'], array_column($this->directory->forUser($user), 'key'));
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = "'" . implode("','", [self::COACH, self::EXEC, self::MEMBER, self::NOBODY]) . "'";
        $conn->execute('DELETE FROM club_coaches WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM club_executives WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM club_executive_roles WHERE id = 9101');
        $conn->execute('DELETE FROM season_memberships WHERE season_id = ' . self::SEASON);
        $conn->execute("DELETE FROM users WHERE id IN ($ids)");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
    }
}
