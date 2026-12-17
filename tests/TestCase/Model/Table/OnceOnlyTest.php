<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Test\TestCase\AppTestCase;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Two requests in the same instant (BUG-104, EFF-04, EFF-22): both find nothing and both insert. The
 * second used to become a second row, so a swimmer was present twice and an address had two accounts.
 *
 * The other request is played by a listener that inserts its row between the check and the save,
 * on a connection of its own, as it would have.
 */
class OnceOnlyTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;
    use IntegrationTestTrait;

    private const ID = 98992;
    private const ADMIN = '9cb92000-0000-4000-8000-000000000001';
    private const OTHER = '9cb92000-0000-4000-8000-000000000002';
    private const MEMBERSHIP = '9cb92000-0000-4000-8000-000000000003';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('seasons', [
            'id' => self::ID, 'start_date' => date('Y-m-d', strtotime('-1 month')),
            'end_date' => date('Y-m-d', strtotime('+6 months')),
        ]);
        $c->insert('places', ['id' => self::ID]);
        $c->insert('season_practices', [
            'id' => self::ID, 'season_id' => self::ID, 'place_id' => self::ID,
            // Yesterday, so that its attendance is open whatever the hour.
            'date' => date('Y-m-d', strtotime('-1 day')),
            'start_time' => '18:00:00', 'end_time' => '19:00:00', 'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);
        $this->insertUser(self::ADMIN, 'onceadmin', 'once.admin@example.test');
        $c->insert('season_memberships', [
            'id' => self::MEMBERSHIP, 'user_id' => self::ADMIN, 'season_id' => self::ID, 'is_complete' => 1,
            'is_admin_created' => 0, 'wizard_step' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTwoCoachesMarkingOneSwimmerPresentMarkThemOnce(): void
    {
        $attendance = TableRegistry::getTableLocator()->get('SeasonPracticesSeasonMemberships');
        $who = ['season_practice_id' => self::ID, 'season_membership_id' => self::MEMBERSHIP];
        $this->meanwhile($attendance, fn(Connection $c) => $c
            ->insert('season_practices_season_memberships', $who + ['lane' => null]));
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->enableCsrfToken();

        $this->post('/season-practices/toggle-attendance/' . self::ID, [
            'season_membership_id' => self::MEMBERSHIP, 'lane' => '',
        ]);

        $this->assertResponseOk();
        $this->assertSame(1, $attendance->find()->where($who)->count());
    }

    #[WithoutErrorHandler]
    public function testACoachAssignedTwiceInOneMomentIsAssignedOnce(): void
    {
        ConnectionManager::get('test')->insert('club_coaches', [
            'id' => self::ID, 'user_id' => self::ADMIN, 'season_id' => self::ID,
        ]);
        $assignments = TableRegistry::getTableLocator()->get('ClubCoachesSeasonPractices');
        $who = ['club_coach_id' => self::ID, 'season_practice_id' => self::ID];
        $this->meanwhile($assignments, fn(Connection $c) => $c->insert('club_coaches_season_practices', $who));
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->enableCsrfToken();

        $this->post('/admin/season/season-manager/assign-coach/' . self::ID, [
            'practice_id' => self::ID, 'coach_id' => self::ID,
        ]);

        $this->assertRedirect();
        $this->assertSame([], (array)$this->_requestSession->read('Flash.flash'));
        $this->assertSame(1, $assignments->find()->where($who)->count());
    }

    public function testTwoAccountsCannotTakeOneAddress(): void
    {
        $users = TableRegistry::getTableLocator()->get('Users');
        $this->meanwhile($users, fn(Connection $c) => $this->insertUser(self::OTHER, 'somebody', 'taken@example.test', $c));

        $late = $this->account('late', 'taken@example.test');

        $this->assertFalse($users->save($late));
        $this->assertNotEmpty($late->getError('email'));
        $this->assertSame(1, $users->find()->where(['email' => 'taken@example.test'])->count());
    }

    public function testNorOneUsername(): void
    {
        $users = TableRegistry::getTableLocator()->get('Users');
        $this->meanwhile($users, fn(Connection $c) => $this->insertUser(self::OTHER, 'taken', 'first@example.test', $c));

        $late = $this->account('taken', 'second@example.test');

        $this->assertFalse($users->save($late));
        $this->assertNotEmpty($late->getError('username'));
    }

    /** A site that had an address twice keeps running, and gets the key once that is sorted out. */
    public function testAKeyThatCouldNotBeUniqueBecomesSo(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('ALTER TABLE users DROP INDEX idx_email, ADD INDEX idx_email (email)');
        $this->insertUser(self::OTHER, 'again', 'once.admin@example.test');

        $this->exec('unique_keys');
        $this->assertExitError();
        $this->assertOutputContains('once.admin@example.test');

        $c->delete('users', ['id' => self::OTHER]);
        $this->exec('unique_keys');
        $this->assertExitSuccess();
        $this->assertOutputContains('users (email): now unique.');

        $this->exec('unique_keys');
        $this->assertOutputContains('users (email): unique.');
    }

    /** Run something once, after the checks and before the row goes in. */
    private function meanwhile(Table $table, callable $other): void
    {
        $listener = function (EventInterface $event) use ($table, $other, &$listener): void {
            $table->getEventManager()->off('Model.beforeSave', $listener);
            $config = ConnectionManager::getConfig('test');
            unset($config['url'], $config['name']);
            $elsewhere = new Connection($config);
            $other($elsewhere);
            $elsewhere->getDriver()->disconnect();
        };
        $table->getEventManager()->on('Model.beforeSave', ['priority' => 99], $listener);
    }

    private function account(string $username, string $email): EntityInterface
    {
        $user = TableRegistry::getTableLocator()->get('Users')->newEmptyEntity();
        $user->patch(['username' => $username, 'email' => $email], ['guard' => false]);
        $user->patch(['active' => false, 'first_name' => 'Late', 'last_name' => 'Comer'], ['guard' => false]);

        return $user->setHidden([])->set('password', 'x', ['setter' => false]);
    }

    private function insertUser(string $id, string $username, string $email, ?Connection $on = null): void
    {
        ($on ?? ConnectionManager::get('test'))->insert('users', [
            'id' => $id, 'username' => $username, 'email' => $email,
            'password' => 'x', 'role' => 'user', 'is_superuser' => (int)($id === self::ADMIN), 'active' => 1,
            'first_name' => 'Once', 'last_name' => 'Only',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->delete('season_practices_season_memberships', ['season_practice_id' => self::ID]);
        $c->delete('club_coaches_season_practices', ['season_practice_id' => self::ID]);
        $c->delete('club_coaches', ['season_id' => self::ID]);
        $c->delete('season_memberships', ['season_id' => self::ID]);
        $c->delete('season_practices', ['id' => self::ID]);
        $c->delete('places', ['id' => self::ID]);
        $c->delete('seasons', ['id' => self::ID]);
        $c->delete('users', ['id IN' => [self::ADMIN, self::OTHER]]);
        $c->delete('users', ['email IN' => ['taken@example.test', 'first@example.test', 'second@example.test']]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
