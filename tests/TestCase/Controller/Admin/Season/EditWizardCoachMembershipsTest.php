<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Saving the season's edit wizard keeps the coaches' swimmer memberships.
 *
 * The wizard never loaded which membership a coach holds, so its coaches step opened on "None" for
 * everybody, and Update took that for a choice: it deleted every coach's membership of the season
 * with its attendance, whatever the executive had come to change.
 */
class EditWizardCoachMembershipsTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    private const BLOCK = 98101;
    private const DEAR = 98102;
    private const ADMIN = '9c981000-0000-4000-8000-000000000001';
    private const COACH = '9c981000-0000-4000-8000-000000000002';
    private const MEMBERSHIP = '9c981000-0000-4000-8000-000000000003';
    private const PAYMENT = '9c981000-0000-4000-8000-000000000004';
    private const WIZARD = '/admin/season/seasons/edit-wizard/' . self::BLOCK . '/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        foreach ([self::ADMIN => 'season-wizard-admin', self::COACH => 'season-wizard-coach'] as $id => $name) {
            $c->insert('users', [
                'id' => $id, 'username' => $name, 'email' => $name . '@example.test', 'password' => 'x',
                'role' => 'user', 'is_superuser' => (int)($id === self::ADMIN), 'active' => 1,
                'first_name' => 'Sam', 'last_name' => 'Tester', 'date_of_birth' => '1990-01-01',
                'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $start = date('Y-m-d', strtotime('-1 month'));
        $end = date('Y-m-d', strtotime('+6 months'));
        $c->insert('seasons', ['id' => self::BLOCK, 'start_date' => $start, 'end_date' => $end]);
        $this->called('Seasons', self::BLOCK, 'Season 98101');
        foreach ([self::BLOCK => 50, self::DEAR => 90] as $id => $fee) {
            $c->insert('season_membership_packages', [
                'id' => $id, 'season_id' => self::BLOCK, 'fee' => $fee, 'is_coach_package' => 1,
                'available_start_date' => $start, 'available_end_date' => $end,
            ]);
            $this->called('SeasonMembershipPackages', $id, 'Coach package ' . $id);
        }
        $c->insert('club_coaches', ['id' => self::BLOCK, 'user_id' => self::COACH, 'season_id' => self::BLOCK, 'fee' => 20]);
        // 30 where the package says 50: a fee somebody agreed with this coach.
        $c->insert('season_memberships', [
            'id' => self::MEMBERSHIP, 'user_id' => self::COACH, 'season_id' => self::BLOCK,
            'season_membership_package_id' => self::BLOCK, 'is_coach_membership' => 1, 'total_cost' => 30,
            'is_paid' => 1, 'is_complete' => 1, 'is_cancelled' => 0,
        ]);
        $c->insert('season_practices', [
            'id' => self::BLOCK, 'season_id' => self::BLOCK, 'date' => $start,
            'start_time' => '18:00:00', 'end_time' => '19:00:00',
        ]);
        $c->insert('season_practices_season_memberships', [
            'id' => self::BLOCK, 'season_practice_id' => self::BLOCK, 'season_membership_id' => self::MEMBERSHIP,
        ]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->enableCsrfToken();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /** BUG-03: opened and updated, nothing changed, the coaches step never visited. */
    #[WithoutErrorHandler]
    public function testAnUpdateThatChangesNothingKeepsTheMembershipAndItsAttendance(): void
    {
        $this->open(1);

        $this->update();

        $this->assertNotNull($this->membership());
        $this->assertSame(1, $this->attendance());
        $this->assertSame(30.0, (float)$this->membership()->get('total_cost'), 'the fee agreed with the coach');
        $this->assertFalse($this->membership()->get('is_cancelled'));
        $this->assertMailCount(0);
    }

    #[WithoutErrorHandler]
    public function testTheCoachesStepShowsTheMembershipTheCoachHolds(): void
    {
        $this->open(6);

        $index = $this->packageIndex(self::BLOCK);
        $this->assertMatchesRegularExpression('/<option value="' . $index . '" selected>/', (string)$this->_response->getBody());
    }

    #[WithoutErrorHandler]
    public function testADifferentPackageIsSavedOnTheSameMembership(): void
    {
        $this->open(6);
        $this->coachStep(['coach_package_id' => (string)$this->packageIndex(self::DEAR)]);

        $this->update();

        $this->assertSame(self::DEAR, $this->membership()?->get('season_membership_package_id'));
        $this->assertSame(90.0, (float)$this->membership()->get('total_cost'));
        $this->assertSame(1, $this->attendance());
    }

    /** "None" was chosen, but the coach has swum on it. */
    #[WithoutErrorHandler]
    public function testAMembershipWithAttendanceIsCancelledNotDeleted(): void
    {
        $this->open(6);
        $this->coachStep(['coach_package_id' => '']);

        $this->update();

        $this->assertTrue($this->membership()?->get('is_cancelled'));
        $this->assertNotNull($this->membership()->get('cancelled_at'));
        $this->assertSame(1, $this->attendance());
    }

    #[WithoutErrorHandler]
    public function testAMembershipWithAPaymentIsCancelledNotDeletedWhenTheCoachIsRemoved(): void
    {
        $c = ConnectionManager::get('test');
        $c->delete('season_practices_season_memberships', ['season_membership_id' => self::MEMBERSHIP]);
        $c->insert('payment_types', ['id' => self::BLOCK, 'code' => 'cash', 'is_system_type' => 0]);
        $c->insert('payments', [
            'id' => self::PAYMENT, 'payment_type_id' => self::BLOCK, 'user_id' => self::COACH,
            'direction' => 'inbound', 'amount' => 30, 'status' => 'succeeded',
        ]);
        $c->insert('payment_items', [
            'payment_id' => self::PAYMENT, 'model' => 'SeasonMemberships', 'foreign_key' => self::MEMBERSHIP, 'amount' => 30,
        ]);
        $this->open(6);
        $this->post(self::WIZARD . '6', ['_wizard_action' => 'next', 'executives' => [], 'coaches' => []]);
        $this->keepSession();

        $this->update();

        $this->assertTrue($this->membership()?->get('is_cancelled'));
    }

    #[WithoutErrorHandler]
    public function testAMembershipNobodyUsedIsStillRemoved(): void
    {
        ConnectionManager::get('test')->delete(
            'season_practices_season_memberships',
            ['season_membership_id' => self::MEMBERSHIP],
        );
        $this->open(6);
        $this->coachStep(['coach_package_id' => '']);

        $this->update();

        $this->assertNull($this->membership());
    }

    /** One the coaches step could not show was not deselected there. */
    #[WithoutErrorHandler]
    public function testAMembershipTheWizardCannotShowIsLeftAlone(): void
    {
        ConnectionManager::get('test')->update(
            'season_memberships',
            ['season_membership_package_id' => null],
            ['id' => self::MEMBERSHIP],
        );
        $this->open(6);
        $this->coachStep(['coach_package_id' => '']);

        $this->update();

        $this->assertFalse($this->membership()?->get('is_cancelled'));
        $this->assertSame(1, $this->attendance());
    }

    #[WithoutErrorHandler]
    public function testChoosingAPackageAgainBringsBackACancelledMembership(): void
    {
        ConnectionManager::get('test')->update(
            'season_memberships',
            ['is_cancelled' => 1, 'cancelled_at' => '2026-11-01 12:00:00'],
            ['id' => self::MEMBERSHIP],
        );
        $this->open(6);
        $this->assertDoesNotMatchRegularExpression(
            '/<option value="' . $this->packageIndex(self::BLOCK) . '" selected>/',
            (string)$this->_response->getBody(),
        );
        $this->coachStep(['coach_package_id' => (string)$this->packageIndex(self::BLOCK)]);

        $this->update();

        $this->assertFalse($this->membership()?->get('is_cancelled'));
        $this->assertNull($this->membership()->get('cancelled_at'));
    }

    /** A season started from this one offers its coaches, and gives none of them a membership. */
    #[WithoutErrorHandler]
    public function testASeasonStartedFromThisOneDoesNotCarryTheMemberships(): void
    {
        $this->post('/admin/season/seasons/start', [
            'mode' => 'template', 'template_season_id' => self::BLOCK,
            'start_date' => date('Y-m-d', strtotime('+1 year')), 'end_date' => date('Y-m-d', strtotime('+18 months')),
        ]);

        $coaches = (array)($_SESSION['SeasonWizard']['step6']['coaches'] ?? []);
        $this->assertCount(1, $coaches);
        $this->assertSame('', (string)($coaches[0]['coach_package_id'] ?? ''));
    }

    /** One row each, however often the step lists them: a second coach is a second payout. */
    #[WithoutErrorHandler]
    public function testSomebodyListedTwiceCoachesOnce(): void
    {
        $this->open(6);
        $row = ['user_id' => self::ADMIN, 'fee' => '20', 'fee_type' => 'hourly'];
        $role = ['user_id' => self::ADMIN, 'club_role_id' => (string)self::BLOCK];
        ConnectionManager::get('test')->insert('club_executive_roles', ['id' => self::BLOCK]);
        $this->post(self::WIZARD . '6', [
            '_wizard_action' => 'next', 'executives' => [$role, $role], 'coaches' => [$row, $row],
        ]);
        $this->keepSession();

        $this->update();

        $c = ConnectionManager::get('test');
        $rows = fn(string $table): int => (int)$c
            ->execute("SELECT COUNT(*) FROM $table WHERE season_id = ? AND user_id = ?", [self::BLOCK, self::ADMIN])
            ->fetchColumn(0);
        $found = [$rows('club_coaches'), $rows('club_executives')];
        $c->execute('DELETE FROM club_executives WHERE season_id = ' . self::BLOCK);
        $c->execute('DELETE FROM club_executive_roles WHERE id = ' . self::BLOCK);
        $this->assertSame([1, 1], $found);
    }

    /** The other door to a later end: SeasonsController::edit() is in ClosedBooksTest. */
    #[WithoutErrorHandler]
    public function testALaterEndDoesNotReopenClosedAccounts(): void
    {
        $c = ConnectionManager::get('test');
        $end = date('Y-m-d', strtotime('-200 days'));
        $c->execute('UPDATE seasons SET start_date = ?, end_date = ? WHERE id = ?', [
            date('Y-m-d', strtotime('-400 days')), $end, self::BLOCK,
        ]);
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('club_executives', [
            'season_id' => self::BLOCK, 'user_id' => self::COACH, 'club_executive_role_id' => self::BLOCK,
        ]);
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::COACH)]);
        $this->open(1);
        $key = 'SeasonWizardEdit_' . self::BLOCK;
        $wizard = (array)$_SESSION[$key];
        $wizard['step1']['end_date'] = date('Y-m-d', strtotime('+30 days'));
        $this->session([$key => $wizard]);

        $this->post(self::WIZARD . '8', ['_wizard_action' => 'update']);

        $c->execute('DELETE FROM club_executives WHERE season_id = ' . self::BLOCK);
        $this->assertRedirectContains('/edit-wizard/' . self::BLOCK . '/1');
        $this->assertSame(
            $end,
            $c->execute('SELECT end_date FROM seasons WHERE id = ?', [self::BLOCK])->fetchColumn(0),
        );
    }

    private function open(int $step): void
    {
        $this->get(self::WIZARD . $step);
        $this->assertResponseOk();
        $this->keepSession();
    }

    /**
     * @param array<string, string> $coach
     */
    private function coachStep(array $coach): void
    {
        $this->post(self::WIZARD . '6', [
            '_wizard_action' => 'next', 'executives' => [],
            'coaches' => [$coach + ['user_id' => self::COACH, 'fee' => '20', 'fee_type' => 'hourly']],
        ]);
        $this->keepSession();
    }

    private function update(): void
    {
        $this->post(self::WIZARD . '8', ['_wizard_action' => 'update']);
        $this->assertFlashMessage('The season has been updated successfully.');
    }

    private function packageIndex(int $packageId): int
    {
        foreach ((array)($_SESSION['SeasonWizardEdit_' . self::BLOCK]['step4']['packages'] ?? []) as $i => $package) {
            if ((int)$package['id'] === $packageId) {
                return (int)$i;
            }
        }
        $this->fail('package ' . $packageId . ' is not in the wizard');
    }

    private function keepSession(): void
    {
        $this->session((array)($_SESSION ?? []));
    }

    private function membership(): ?EntityInterface
    {
        return TableRegistry::getTableLocator()->get('SeasonMemberships')->find()
            ->where(['SeasonMemberships.id' => self::MEMBERSHIP])->first();
    }

    private function attendance(): int
    {
        return TableRegistry::getTableLocator()->get('SeasonPracticesSeasonMemberships')->find()
            ->where(['season_membership_id' => self::MEMBERSHIP])->count();
    }

    private function called(string $model, int $id, string $name): void
    {
        ConnectionManager::get('test')->insert('content_translations', [
            'model' => $model, 'foreign_key' => $id, 'field' => 'name', 'locale' => 'en', 'content' => $name,
        ]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->delete('payment_items', ['payment_id' => self::PAYMENT]);
        $c->delete('payments', ['id' => self::PAYMENT]);
        $c->delete('payment_types', ['id' => self::BLOCK]);
        $c->delete('season_practices_season_memberships', ['season_practice_id' => self::BLOCK]);
        $c->delete('season_practices', ['season_id' => self::BLOCK]);
        $c->delete('season_memberships', ['season_id' => self::BLOCK]);
        $c->delete('club_coaches', ['season_id' => self::BLOCK]);
        $c->delete('season_membership_packages', ['season_id' => self::BLOCK]);
        $c->deleteQuery('content_translations')->where([
            'model IN' => ['Seasons', 'SeasonMembershipPackages'], 'foreign_key IN' => [self::BLOCK, self::DEAR],
        ])->execute();
        $c->delete('seasons', ['id' => self::BLOCK]);
        $c->deleteQuery('users')->where(['id IN' => [self::ADMIN, self::COACH]])->execute();
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
