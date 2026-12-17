<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Middleware\RoleImpersonationMiddleware;
use App\Model\Entity\User;
use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Event\Event;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\ORM\Entity;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use Cake\TestSuite\IntegrationTestTrait;
use Feedback\Error\CrashCapture;
use Feedback\Service\AgentBrief;
use Feedback\Service\Roles;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use RuntimeException;

/**
 * A report records what its reporter was — the host's roles, at that moment — and so does every
 * occurrence of an automatic one, so a refused action says who was refused.
 *
 * The plugin knows nothing of roles: `Feedback.userRoles` answers, and the plugin only normalises
 * and stores the labels. The last tests are about Open Swim Club's answer in config/feedback.php, whose
 * season-derived roles (coach, executive, member, swimmer) are the reason roles are recorded at
 * the time rather than looked up in triage.
 */
class FeedbackReporterRolesTest extends AppTestCase
{
    use IntegrationTestTrait;

    /** A block of its own, per the suite's convention. */
    private const ADMIN = '9bd70000-0000-4000-8000-000000000001';
    private const SWIMMER = '9bd70000-0000-4000-8000-000000000002';
    private const COACH = '9bd70000-0000-4000-8000-000000000003';
    private const SEASON = 977100;
    private const TITLE = 'Reporter roles test';

    private mixed $hostRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hostRoles = Configure::read('Feedback.userRoles');
        // Written, not rolled back -- see FeedbackCaptureTest for why the connection is named.
        Configure::write('Feedback.captureConnection', 'test');
        Configure::write('Feedback.capture', ['crash' => true, 'blocked_action' => true, 'broken_link' => false]);
        Configure::write('Feedback.autoReportsPerUserPerHour', 0);
        $this->wipe();
        CrashCapture::reset();

        $conn = ConnectionManager::get('test');
        // Any row at all: an empty site_settings sends every page to the setup wizard.
        $conn->insert('site_settings', ['setting_key' => 'fb_roles_test', 'setting_value' => '1']);
        foreach ([self::ADMIN => 'user', self::SWIMMER => 'user', self::COACH => 'user'] as $id => $role) {
            $conn->insert('users', [
                'id' => $id, 'username' => 'fb-roles-' . substr($id, -1), 'email' => 'fb-roles-' . substr($id, -1) . '@example.invalid',
                'password' => 'x', 'role' => $role, 'is_superuser' => 0, 'active' => 1,
                'first_name' => 'Roles', 'last_name' => 'Test', 'date_of_birth' => '1990-01-01',
                'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        // Triage is the committee's.
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        CrashCapture::reset();
        Configure::write('Feedback.userRoles', $this->hostRoles);
        Configure::delete('Feedback.captureConnection');
        Configure::delete('Feedback.autoReportsPerUserPerHour');
        parent::tearDown();
    }

    // ── What a label may be ───────────────────────────────────────────────────

    public function testLabelsAreNormalisedAndAnythingElseDropped(): void
    {
        $this->assertSame(
            'coach,member,season:2026',
            Roles::encode([' Coach ', 'member', 'coach', 42, null, 'Jane Doe', '<b>', '', 'season:2026']),
            'lower-cased, trimmed, deduplicated, in order; a name or markup is not a label',
        );
        $this->assertNull(Roles::encode([]));
        $this->assertNull(Roles::encode(['not a label']));
        $this->assertNull(Roles::encode([str_repeat('x', Roles::LABEL_MAX + 1)]));

        $many = array_map(fn(int $i): string => 'r' . $i, range(1, 20));
        $this->assertCount(Roles::COUNT_MAX, explode(',', (string)Roles::encode($many)));
    }

    public function testAStoredValueReadsBackAsAList(): void
    {
        $this->assertSame(['coach', 'member'], Roles::decode('coach,member'));
        $this->assertSame([], Roles::decode(null));
        $this->assertSame(['member'], Roles::decode('member,<script>'), 'what a file says is checked again');
    }

    public function testNothingIsRecordedWithoutAnAnswer(): void
    {
        Configure::delete('Feedback.userRoles');
        $this->assertNull(Roles::of(new Entity(['id' => 'x'])), 'no host callable');

        Configure::write('Feedback.userRoles', fn() => ['coach']);
        $this->assertNull(Roles::of(null), 'nobody signed in');

        Configure::write('Feedback.userRoles', fn() => throw new RuntimeException('database gone'));
        $this->assertNull(Roles::of(new Entity(['id' => 'x'])), 'a host lookup that throws');

        Configure::write('Feedback.userRoles', fn() => 'coach');
        $this->assertNull(Roles::of(new Entity(['id' => 'x'])), 'not a list');
    }

    // ── Automatic reports ─────────────────────────────────────────────────────

    /** The report and each occurrence carry the roles of the person it happened to. */
    public function testARefusalRecordsWhoWasRefused(): void
    {
        Configure::write('Feedback.userRoles', fn($identity): array => $identity->get('roles'));

        CrashCapture::handle($this->refusal('member-1', ['user', 'member']));
        CrashCapture::reset();
        CrashCapture::handle($this->refusal('coach-1', ['user', 'coach', 'member']));

        $conn = ConnectionManager::get('test');
        $report = $conn->execute('SELECT id, reporter_roles FROM feedback_reports ORDER BY id DESC LIMIT 1')->fetch('assoc');
        $this->assertSame('user,member', $report['reporter_roles'], 'the first person to hit it');

        $occurrences = $conn->execute(
            'SELECT user_id, user_roles FROM feedback_report_occurrences WHERE report_id = ? ORDER BY id',
            [$report['id']],
        )->fetchAll('assoc');
        $this->assertSame(
            [['user_id' => 'member-1', 'user_roles' => 'user,member'], ['user_id' => 'coach-1', 'user_roles' => 'user,coach,member']],
            $occurrences,
        );
    }

    /** The host's lookup failing is not a reason to lose the report. */
    public function testAThrowingLookupStillFilesTheReport(): void
    {
        Configure::write('Feedback.userRoles', fn() => throw new RuntimeException('database gone'));

        CrashCapture::handle($this->refusal('member-1', []));

        $row = ConnectionManager::get('test')
            ->execute('SELECT reporter_roles FROM feedback_reports ORDER BY id DESC LIMIT 1')->fetch('assoc');
        $this->assertNotFalse($row, 'filed');
        $this->assertNull($row['reporter_roles']);
    }

    /** The brief names the roles, and tallies them across occurrences — never the people. */
    public function testTheBriefTalliesRolesAcrossOccurrences(): void
    {
        Configure::write('Feedback.userRoles', fn($identity): array => $identity->get('roles'));
        foreach (['m1' => ['member'], 'm2' => ['member'], 'c1' => ['coach', 'member']] as $user => $roles) {
            CrashCapture::reset();
            CrashCapture::handle($this->refusal($user, $roles));
        }

        $id = (int)ConnectionManager::get('test')
            ->execute('SELECT id FROM feedback_reports ORDER BY id DESC LIMIT 1')->fetch('assoc')['id'];
        $report = TableRegistry::getTableLocator()->get('Feedback.FeedbackReports')
            ->get($id, contain: ['FeedbackReportOccurrences']);
        $brief = AgentBrief::render($report);

        $this->assertStringContainsString('**Roles of whoever hit it first:** `member`', $brief);
        $this->assertStringContainsString("**Roles across occurrences**\n- `member` × 2\n- `coach`, `member` × 1", $brief);
        $this->assertStringNotContainsString('m1', $brief);
    }

    // ── A report somebody writes ──────────────────────────────────────────────

    /** The form records the host's answer, and a posted value cannot stand in for it. */
    #[WithoutErrorHandler]
    public function testTheFormRecordsTheHostsAnswerNotThePosted(): void
    {
        $this->signIn(self::ADMIN);
        $this->enableCsrfToken();
        $this->post('/feedback/new/bug', [
            'title' => self::TITLE,
            'summary' => 'The season screen refused me.',
            'reporter_roles' => 'superuser',
        ]);
        $this->assertRedirect();

        $row = ConnectionManager::get('test')->execute(
            'SELECT id, reporter_roles FROM feedback_reports WHERE title = ?',
            [self::TITLE],
        )->fetch('assoc');
        $this->assertSame('user,executive', $row['reporter_roles']);

        $this->signIn(self::ADMIN);
        $this->get('/feedback/triage/view/' . $row['id']);
        $this->assertResponseOk();
        $this->assertResponseContains('<span class="badge fw-normal text-bg-light border">executive</span>');

        $this->signIn(self::ADMIN);
        $this->get('/feedback/triage/view/' . $row['id'] . '?format=md');
        $this->assertResponseContains("**Reporter's roles:** `user`, `executive`");
    }

    // ── Open Swim Club's answer ─────────────────────────────────────────────────────────

    /** A swimmer's membership makes a member and a swimmer; a coach's makes a member and a coach. */
    public function testTheHostNamesSeasonRoles(): void
    {
        $this->seedSeason();
        $resolve = Configure::read('Feedback.userRoles');

        $this->assertSame(['user', 'member', 'swimmer'], $resolve($this->user(self::SWIMMER)));
        $this->assertSame(['user', 'coach', 'member'], $resolve($this->user(self::COACH)), 'a coach membership is not a swimmer');
        $this->assertSame(['user', 'executive'], $resolve($this->user(self::ADMIN)));
    }

    /** Between seasons nobody holds a season role, and nothing fails for it. */
    public function testWithNoSeasonOnlyTheAssignedRoleRemains(): void
    {
        $resolve = Configure::read('Feedback.userRoles');

        $this->assertSame(['user'], $resolve($this->user(self::SWIMMER)));
    }

    /** A superuser trying the site as a coach is recorded as the coach they are playing, and says so. */
    public function testImpersonationIsRecordedAsSuch(): void
    {
        $resolve = Configure::read('Feedback.userRoles');
        $user = $this->user(self::ADMIN);
        $user->applyRoleOverrides(['role' => 'user', 'is_coach' => true, 'is_executive' => false]);

        $request = new ServerRequest(['url' => '/', 'session' => new Session()]);
        $request->getSession()->write(
            RoleImpersonationMiddleware::SESSION_KEY,
            ['role' => 'user', 'is_coach' => true, 'is_executive' => false],
        );
        $debug = Configure::read('debug');
        Configure::write('debug', true);
        Router::setRequest($request);
        try {
            $roles = $resolve($user);
        } finally {
            Router::setRequest(new ServerRequest());
            Configure::write('debug', $debug);
        }

        $this->assertSame(['user', 'coach', 'impersonated'], $roles);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * @param list<string> $roles
     */
    private function refusal(string $userId, array $roles): Event
    {
        $request = (new ServerRequest(['url' => '/admin/season/seasons/edit/1']))
            ->withAttribute('identity', new Entity(['id' => $userId, 'roles' => $roles]));

        return new Event('Exception.beforeRender', null, [
            'exception' => new ForbiddenException(),
            'request' => $request,
        ]);
    }

    private function user(string $id): User
    {
        /** @var \App\Model\Entity\User */
        return TableRegistry::getTableLocator()->get('Users')->get($id);
    }

    private function signIn(string $id): void
    {
        $this->session(['Auth' => $this->user($id)]);
    }

    private function seedSeason(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => date('Y-m-d', strtotime('-1 month')),
            'end_date' => date('Y-m-d', strtotime('+6 months')),
        ]);
        $conn->insert('club_coaches', ['user_id' => self::COACH, 'season_id' => self::SEASON, 'fee_type' => 'none']);
        foreach ([self::SWIMMER => 0, self::COACH => 1] as $user => $coach) {
            $conn->insert('season_memberships', [
                'id' => '9bd71000-0000-4000-8000-00000000000' . substr($user, -1),
                'user_id' => $user, 'season_id' => self::SEASON, 'is_admin_created' => 1,
                'wizard_step' => 0, 'is_paid' => 1, 'is_cancelled' => 0, 'is_coach_membership' => $coach,
                'created' => '2026-01-01 00:00:00',
            ]);
        }
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM feedback_report_events');
        $conn->execute('DELETE FROM feedback_report_occurrences');
        $conn->execute('DELETE FROM feedback_reports');
        $conn->execute("DELETE FROM season_memberships WHERE id LIKE '9bd71000-%'");
        $conn->execute('DELETE FROM club_coaches WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'fb_roles_test'");
        $conn->execute("DELETE FROM users WHERE id LIKE '9bd70000-%'");
    }
}
