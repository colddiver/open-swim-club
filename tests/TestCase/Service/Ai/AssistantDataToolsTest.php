<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai;

use App\Application;
use App\Service\Ai\Assistant\AssistantContext;
use App\Service\Ai\Assistant\Data\PaymentProblems;
use App\Service\Ai\Assistant\Data\PracticeAttendance;
use App\Service\Ai\Assistant\Data\SeasonFinances;
use App\Service\Ai\Assistant\Data\SeasonPackages;
use App\Service\Ai\Assistant\Data\Seasons;
use App\Service\Ai\Assistant\Data\StalledRegistrations;
use App\Service\Ai\Assistant\ScreenAccess;
use App\Service\SeasonFinanceService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;

/**
 * The assistant's club-data tools (Docs/ai-assistance.md, 9, 6b): each answers only someone who
 * could open the screen it mirrors, as that screen would, and names members only when the club
 * allows it.
 */
class AssistantDataToolsTest extends AppTestCase
{
    private const SUPER = '9a1b0000-0000-4000-8000-000000000001';
    private const ADMIN = '9a1b0000-0000-4000-8000-000000000002';
    private const COACH = '9a1b0000-0000-4000-8000-000000000003';
    private const MEMBER = '9a1b0000-0000-4000-8000-000000000004';
    private const STALLED = '9a1b0000-0000-4000-8000-000000000005';
    private const SEASON = 96351;
    private const PRACTICE = 96352;
    private const REPORT = 96353;

    protected function setUp(): void
    {
        parent::setUp();
        // The tools name their screens by route, and the routes need the plugins: what an
        // integration test's request would load.
        $app = new Application(CONFIG);
        $app->bootstrap();
        $app->pluginBootstrap();
        $routes = Router::createRouteBuilder('/');
        $app->routes($routes);
        $app->pluginRoutes($routes);
        $this->wipe();
        $c = ConnectionManager::get('test');
        $people = [
            self::SUPER => ['dt-super', 'superuser', 1],
            self::ADMIN => ['dt-admin', 'user', 0],
            self::COACH => ['dt-coach', 'user', 0],
            self::MEMBER => ['dt-member', 'user', 0],
        ];
        foreach ($people as $id => [$name, $role, $super]) {
            $c->insert('users', [
                'id' => $id, 'username' => $name, 'email' => $name . '@example.test', 'password' => 'x',
                'role' => $role, 'is_superuser' => $super, 'active' => 1, 'first_name' => 'Dt', 'last_name' => $name,
                'info_confirmed_at' => '2026-01-01 00:00:00', 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        // Signed in, never finished the profile: two days old.
        $c->insert('users', [
            'id' => self::STALLED, 'username' => 'dt-stalled', 'email' => 'dt-stalled@example.test', 'password' => 'x',
            'role' => 'user', 'is_superuser' => 0, 'active' => 1, 'first_name' => 'Stella', 'last_name' => 'Stalled',
            'additional_data' => '{"needs_profile": true}',
            'created' => gmdate('Y-m-d H:i:s', strtotime('-2 days')), 'modified' => gmdate('Y-m-d H:i:s', strtotime('-2 days')),
        ]);
        $c->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d', strtotime('+300 days')),
        ]);
        $c->insert('club_coaches', ['user_id' => self::COACH, 'season_id' => self::SEASON]);
        $c->insert('season_practices', [
            'id' => self::PRACTICE, 'season_id' => self::SEASON, 'date' => date('Y-m-d', strtotime('-3 days')),
            'start_time' => '18:00:00', 'end_time' => '19:15:00', 'is_cancelled' => 0,
        ]);
        $c->insert('season_practice_guests', ['season_practice_id' => self::PRACTICE, 'name' => 'A guest']);
        // In the admin area without being a superuser: a committee member.
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testTheScreensRuleDecides(): void
    {
        $finances = ['prefix' => 'Admin/Season', 'controller' => 'SeasonManager', 'action' => 'finances', self::SEASON];
        $coaching = ['controller' => 'Coaching', 'action' => 'index'];

        $this->assertTrue(ScreenAccess::allows($this->user(self::SUPER), $finances));
        $this->assertTrue(ScreenAccess::allows($this->user(self::ADMIN), $finances), 'a committee seat opens the admin panel');
        $this->assertFalse(ScreenAccess::allows($this->user(self::COACH), $finances));
        $this->assertTrue(ScreenAccess::allows($this->user(self::COACH), $coaching));
        $this->assertFalse(ScreenAccess::allows($this->user(self::MEMBER), $coaching));
        $this->assertFalse(ScreenAccess::allows(null, $coaching));
    }

    public function testACoachIsToldNoWhereTheirScreensSayNo(): void
    {
        $coach = $this->context(self::COACH);
        foreach ([new Seasons(), new SeasonPackages(), new SeasonFinances(), new StalledRegistrations(), new PaymentProblems()] as $tool) {
            $this->assertStringStartsWith('Refused', $tool->run([], $coach), $tool->name());
        }

        // The coaching dashboard is theirs: the practice, with its guest, and nobody named.
        $found = json_decode((new PracticeAttendance())->run([], $coach), true);
        $practice = array_values(array_filter($found['practices'], fn($p) => $p['date'] === date('Y-m-d', strtotime('-3 days'))));
        $this->assertSame(1, $practice[0]['guests']);
        $this->assertSame('/coaching', $found['screen']);
        $this->assertStringNotContainsString('A guest', json_encode($found));
    }

    public function testSeasonFinancesAreTheTabsFigures(): void
    {
        $found = json_decode((new SeasonFinances())->run(['season_id' => self::SEASON], $this->context(self::SUPER)), true);
        $tab = (new SeasonFinanceService())->summary(self::SEASON);

        $this->assertEquals($tab['surplusActual'], $found['surplus']['actual'], 'JSON keeps no float type');
        $this->assertEquals($tab['revenueProjected'], $found['revenue']['projected']);
        $this->assertSame('/admin/season/season-manager/finances/' . self::SEASON, $found['screen']);
        $this->assertSame(
            'There is no such season. Use list_seasons.',
            (new SeasonFinances())->run(['season_id' => 99999999], $this->context(self::SUPER)),
        );
    }

    public function testSeasonPackagesAreWhatASwimmerCanBuyAndWhen(): void
    {
        $c = ConnectionManager::get('test');
        $packages = TableRegistry::getTableLocator()->get('SeasonMembershipPackages');
        $sold = [
            'season_id' => self::SEASON,
            'available_start_date' => date('Y-m-d', strtotime('-30 days')),
            'available_end_date' => date('Y-m-d', strtotime('+30 days')),
        ];
        $packages->saveOrFail($packages->newEntity($sold + [
            'fee' => '260.00', 'is_for_new_swimmers' => true, 'weekly_practice_limit' => 2,
            '_translations' => [
                'en' => ['name' => 'Otters', 'description' => '<p>Two a week.</p><p>All levels.</p>'],
                'fr' => ['name' => 'Loutres'],
            ],
        ]));
        $packages->saveOrFail($packages->newEntity($sold + [
            'fee' => '0.00', 'is_coach_package' => true, '_translations' => ['en' => ['name' => 'Coaches only']],
        ]));
        // The same slot a week later, one that was cancelled, and one at another time for once.
        $slot = ['season_id' => self::SEASON, 'start_time' => '18:00:00', 'end_time' => '19:15:00'];
        $c->insert('season_practices', $slot + ['date' => date('Y-m-d', strtotime('+4 days')), 'is_cancelled' => 0]);
        $c->insert('season_practices', $slot + ['date' => date('Y-m-d', strtotime('+11 days')), 'is_cancelled' => 1]);
        $c->insert('season_practices', $slot + [
            'date' => date('Y-m-d', strtotime('+5 days')), 'is_cancelled' => 0, 'is_not_regular_datetime' => 1,
        ]);

        $found = json_decode((new SeasonPackages())->run(['season_id' => self::SEASON], $this->context(self::ADMIN)), true);

        $this->assertCount(1, $found['packages'], 'a coach’s package is not for sale to swimmers');
        $package = $found['packages'][0];
        $this->assertSame(['en' => 'Otters', 'fr' => 'Loutres'], $package['name']);
        $this->assertSame(['en' => 'Two a week. All levels.'], $package['description']);
        $this->assertEquals(260, $package['price']);
        $this->assertStringStartsWith('new swimmers', $package['for']);
        $this->assertTrue($package['on_sale_today']);
        $this->assertEquals(2, $package['practices_a_week']);
        $this->assertSame('unlimited', $package['practices_in_total']);
        $this->assertSame(date('Y-m-d', strtotime('+300 days')), $package['covers_until'], 'the whole season');

        $this->assertCount(1, $found['weekly_schedule']);
        $this->assertSame(date('l', strtotime('-3 days')), $found['weekly_schedule'][0]['day']);
        $this->assertSame('18:00', $found['weekly_schedule'][0]['start']);
        $this->assertSame(2, $found['weekly_schedule'][0]['practices']);
        $this->assertSame('/admin/season/season-manager/packages/' . self::SEASON, $found['screen']);
    }

    public function testMembersAreNamedOnlyWhenTheClubAllowsIt(): void
    {
        $tool = new StalledRegistrations();
        $found = json_decode($tool->run([], $this->context(self::SUPER)), true);
        $this->assertGreaterThanOrEqual(1, $found['count']);
        $this->assertArrayNotHasKey('names', $found);
        $this->assertStringStartsWith('Off', $found['member_data']);

        ConnectionManager::get('test')->insert('site_settings', ['setting_key' => 'ai_send_member_data', 'setting_value' => '1']);
        $found = json_decode($tool->run([], $this->context(self::SUPER)), true);
        $this->assertContains('Stella Stalled', $found['names']);
        $this->assertArrayNotHasKey('member_data', $found);
    }

    public function testPaymentProblemsAreTheOpenPaymentReports(): void
    {
        $c = ConnectionManager::get('test');
        foreach (['new' => self::REPORT, 'released' => self::REPORT + 1] as $status => $id) {
            $c->insert('feedback_reports', [
                'id' => $id, 'kind' => 'bug', 'source' => 'auto', 'auto_class' => 'payment', 'status' => $status,
                'title' => 'Charge with no payment here: ch_' . $id, 'occurrence_count' => 2,
                'last_seen_at' => gmdate('Y-m-d H:i:s'), 'created' => gmdate('Y-m-d H:i:s'), 'modified' => gmdate('Y-m-d H:i:s'),
            ]);
        }

        $found = json_decode((new PaymentProblems())->run([], $this->context(self::SUPER)), true);
        $titles = array_column($found['reports'], 'title');
        $this->assertContains('Charge with no payment here: ch_' . self::REPORT, $titles);
        $this->assertNotContains('Charge with no payment here: ch_' . (self::REPORT + 1), $titles, 'a released one is closed');
        $this->assertSame('/feedback/triage/view/' . self::REPORT, $found['reports'][array_search('Charge with no payment here: ch_' . self::REPORT, $titles, true)]['url']);
    }

    private function user(string $id): mixed
    {
        return TableRegistry::getTableLocator()->get('Users')->get($id);
    }

    private function context(string $id): AssistantContext
    {
        return new AssistantContext($this->user($id), $id, 'en');
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->deleteQuery('feedback_reports')->where(['id IN' => [self::REPORT, self::REPORT + 1]])->execute();
        $c->deleteQuery('season_practice_guests')->where(['season_practice_id' => self::PRACTICE])->execute();
        $c->deleteQuery('season_practices')->where(['season_id' => self::SEASON])->execute();
        $packages = TableRegistry::getTableLocator()->get('SeasonMembershipPackages');
        foreach ($packages->find()->where(['SeasonMembershipPackages.season_id' => self::SEASON])->all() as $package) {
            $packages->deleteOrFail($package);
        }
        $c->deleteQuery('club_coaches')->where(['season_id' => self::SEASON])->execute();
        $c->deleteQuery('seasons')->where(['id' => self::SEASON])->execute();
        $c->deleteQuery('site_settings')->where(['setting_key' => 'ai_send_member_data'])->execute();
        $c->deleteQuery('users')->where(['id IN' => [self::SUPER, self::ADMIN, self::COACH, self::MEMBER, self::STALLED]])->execute();
    }
}
