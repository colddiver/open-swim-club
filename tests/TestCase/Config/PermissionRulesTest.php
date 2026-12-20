<?php
declare(strict_types=1);

namespace App\Test\TestCase\Config;

use App\Auth\Staff;
use App\Controller\MeetsController;
use App\Controller\PagesController;
use App\Controller\UsersController;
use App\Model\Entity\User;
use App\Test\TestCase\AppTestCase;
use Cake\Http\ServerRequest;
use CakeDC\Auth\Rbac\Rbac;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;

/**
 * `config/permissions.php` must not be stricter than the screen it serves.
 *
 * There are two answers in this application to "who may do this": the static rules here, and the
 * access services the controllers and templates actually render from. When the static rules are
 * the *looser* of the two nothing bad happens -- the controller checks again. When they are the
 * stricter one, the result is close to undiagnosable:
 *
 *   - the page renders the button, because the service says the user is allowed;
 *   - the endpoint refuses with a **302 to /**, not a 403 and not an exception, so nothing
 *     reaches error.log and there is nothing to find;
 *   - `fetch` follows the redirect, `JSON.parse` gets the home page, and the panel reports
 *     whatever status the *redirect target* returned.
 *
 * A club executive spent a week unable to take attendance that way, and three fixes to the
 * endpoints never ran, because none of them was ever reached.
 */
class PermissionRulesTest extends AppTestCase
{
    /** Everything the attendance panel offers, all refused together when the rule is wrong. */
    private const ATTENDANCE_ACTIONS = [
        'toggleAttendance', 'addGuest', 'removeAttendee', 'moveAttendee',
    ];

    /**
     * Recording times, each decided by PracticeAccess with a time window no static rule can hold:
     * the stopwatch and the swimmer search behind its save form (leaders *and registered members*,
     * during the practice), and entering, correcting and deleting times (leaders only).
     */
    private const STOPWATCH_ACTIONS = [
        'saveTimeEntry', 'memberSearch',
        'saveTimeEntries', 'updateTimeEntry', 'deleteTimeEntry', 'presentSwimmers',
    ];

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool, 3: bool}>
     */
    public static function peopleProvider(): array
    {
        //        role,        coach, executive, member
        return [
            'a superuser'          => ['superuser', false, false, false],
            // An account still carrying the retired admin role gets nothing from it.
            'a retired admin'      => ['admin',     false, false, false],
            'a coach'              => ['user',      true,  false, false],
            'an executive'         => ['user',      false, true,  false],
            'a coach and executive' => ['user',     true,  true,  false],
            'a registered member'  => ['user',      false, false, true],
            'a signed-in outsider' => ['user',      false, false, false],
        ];
    }

    /**
     * Attendance is open to exactly the people PracticeAccess calls leaders.
     *
     * `$isLeader` is reproduced here from SeasonPracticesController::_practiceAccess(), which is
     * the definition the page renders from. If that definition changes, this has to change with
     * it -- which is the point.
     */
    #[DataProvider('peopleProvider')]
    public function testAttendanceIsOpenToLeadersAndNobodyElse(
        string $role,
        bool $isCoach,
        bool $isExecutive,
        bool $isMember,
    ): void {
        $user = $this->user($role, $isCoach, $isExecutive, $isMember);
        $isLeader = $role === 'superuser' || $isCoach || $isExecutive;

        foreach (self::ATTENDANCE_ACTIONS as $action) {
            $this->assertSame(
                $isLeader,
                $this->allows('SeasonPractices', $action, $user),
                sprintf(
                    'SeasonPractices::%s should%s be allowed for this person, because '
                    . 'PracticeAccess::canManageAttendance() %s them a leader and the practice '
                    . 'page renders the Attendance button from that.',
                    $action,
                    $isLeader ? '' : ' not',
                    $isLeader ? 'calls' : 'does not call',
                ),
            );
        }
    }

    /**
     * The stopwatch reaches the controller for anyone signed in.
     *
     * canUseStopwatch() allows leaders and registered members, and it also enforces a time window
     * that no static rule here can express -- so _denyStopwatch() is the real check and this one
     * only has to let people through to it.
     */
    #[DataProvider('peopleProvider')]
    public function testTheStopwatchReachesItsOwnCheck(
        string $role,
        bool $isCoach,
        bool $isExecutive,
        bool $isMember,
    ): void {
        $user = $this->user($role, $isCoach, $isExecutive, $isMember);

        foreach (self::STOPWATCH_ACTIONS as $action) {
            $this->assertTrue(
                $this->allows('SeasonPractices', $action, $user),
                sprintf(
                    'SeasonPractices::%s must reach _denyStopwatch(), which is the only thing '
                    . 'that knows whether the practice is happening right now.',
                    $action,
                ),
            );
        }
    }

    /** Reading a practice reaches anyone signed in — the attendance panel loads for every member. */
    public function testReadingAPracticeReachesEveryMember(): void
    {
        $outsider = $this->user('user', false, false, false);
        foreach (['view', 'attendanceData', 'practiceTimesData'] as $action) {
            $this->assertTrue($this->allows('SeasonPractices', $action, $outsider));
        }
    }

    /**
     * What the file opens to anonymous visitors is exactly this, and nothing else.
     *
     * The drift runs both ways. The refusal above is the rule being stricter than the screen; on
     * 2026-09-14 it was found looser: the practice roster -- every member at every practice, with
     * a lane and a photograph, minors included -- answered anyone who asked, because a
     * `bypassAuth` written when the schedule was meant to be public outlived the decision. The
     * list is spelled out here so that opening a door is a change somebody has to make twice, in
     * two files, and say why in both.
     *
     * PublicPagesTest dispatches the pages behind these rules and pins what each one answers.
     */
    public function testTheDoorsOpenToAnonymousVisitorsAreExactlyThese(): void
    {
        $config = require CONFIG . 'permissions.php';

        $public = [];
        foreach ($config['CakeDC/Auth.permissions'] as $rule) {
            if (empty($rule['bypassAuth'])) {
                continue;
            }
            $plugin = !empty($rule['plugin']) ? $rule['plugin'] : 'App';
            $prefix = !empty($rule['prefix']) ? $rule['prefix'] . '/' : '';
            $public[$plugin . '/' . $prefix . $rule['controller']] = (array)$rule['action'];
        }
        ksort($public);

        $this->assertSame([
            'App/ClubEvents' => ['index', 'view'],
            'App/ClubNewsArticles' => ['index', 'view'],
            'App/ClubWorkouts' => ['index', 'view'],
            'App/Content' => ['view'],
            'App/CspReports' => ['add'],
            // To stop the newsletters; whoever follows the link in one may have no account.
            'App/EmailPreferences' => ['index'],
            // The wizard and the magic links; the payment steps check their own session state.
            // Members-only photos are controller-enforced; only the public coach photo truly
            // opens to a signed-out visitor. See MediaController and audit finding F3.
            'App/Media' => ['member', 'coach', 'content', 'clubAsset'],
            // Paying for an entry the club made, by the emailed link: the secret in it is the
            // permission, to pay that registration's own amount and, where the club lets swimmers,
            // correct its events until it is paid.
            'App/MeetPayments' => ['pay', 'entries', 'intent', 'done'],
            'App/Meets' => [
                'index', 'view', 'results', 'register', 'requestAccess',
                'paymentIntent', 'paymentReturn', 'registerComplete', 'volunteer', 'volunteerRequestAccess', 'participate',
            ],
            'App/Pages' => ['display', 'clubRecords', 'coaches', 'submitContact'],
            // Stripe calls the webhook.
            // The processor's, signed: the sandbox's for test meets is a second address.
            'App/Payments' => ['webhook', 'webhookSandbox'],
            // Public so a newcomer can start; the controller asks for the sign-in itself.
            'App/SeasonRegistrations' => ['*'],
            'App/Setup' => ['*'],
            'App/Store' => ['*'],
            'App/StoreGroupOrders' => ['*'],
            'App/Users' => [
                'login', 'logout', 'register', 'validateEmail', 'keepalive', 'confirmEmailChange',
                'changePassword', 'resetPassword', 'requestResetPassword',
                'resendTokenValidation', 'requestLoginLink',
                'singleTokenLogin', 'verify', 'socialLogin', 'socialEmail',
                'linkSocial', 'webauthn2fa', 'webauthn2faRegister',
                'webauthn2faRegisterOptions', 'webauthn2faAuthenticate',
                'webauthn2faAuthenticateOptions',
            ],
            'CakeDC/Users/SocialAccounts' => ['validateAccount', 'resendValidation'],
            // Never loaded in production (config/plugins.php).
            'DebugKit/*' => ['*'],
            // The machine API, and the one door here that is not open because what is behind
            // it is harmless. It is open because a build script cannot fill in a login form:
            // without the bypass it would be redirected to one and read the 302 as success.
            // The rule buys a caller nothing on its own — Feedback\Service\ApiAuth answers 401
            // unless a bearer token in feedback_api_tokens says otherwise, and PublicPagesTest
            // dispatches it to prove that.
            'Feedback/Api' => ['*'],
        ], $public, 'A bypassAuth rule was added, removed or widened. If that is meant, say so here too.');
    }

    /** A name left in a public rule after its action is gone would open whatever next takes that name. */
    public function testEveryPublicActionExists(): void
    {
        $controllers = [
            'Users' => UsersController::class, 'Pages' => PagesController::class, 'Meets' => MeetsController::class,
        ];
        $missing = [];
        foreach (require CONFIG . 'permissions.php' as $rules) {
            foreach ($rules as $rule) {
                $class = $controllers[is_string($rule['controller'] ?? null) ? $rule['controller'] : ''] ?? null;
                if ($class === null || empty($rule['bypassAuth']) || !empty($rule['prefix']) || $rule['action'] === '*') {
                    continue;
                }
                foreach ((array)$rule['action'] as $action) {
                    if (!method_exists($class, $action)) {
                        $missing[] = $rule['controller'] . '::' . $action;
                    }
                }
            }
        }

        $this->assertSame([], $missing);
    }

    // ── helpers ───────────────────────────────────────────────────────────────

    private function user(string $role, bool $isCoach, bool $isExecutive, bool $isMember): User
    {
        $user = new User(['id' => 'test-user', 'email' => 'someone@example.test']);
        // The same entry point role impersonation uses, so the flags are seeded rather than
        // counted out of the database.
        $user->applyRoleOverrides([
            'role' => $role,
            'is_coach' => $isCoach,
            'is_executive' => $isExecutive,
            'is_valid_member' => $isMember,
        ]);

        return $user;
    }

    /**
     * Whoever can reach the admin area must use two-factor: TwoFactorRequirement requires it of
     * exactly the people App\Auth\Staff names, so Staff has to name exactly the people
     * permissions.php lets into /admin. A new way into the admin area that Staff does not know
     * about would let somebody in on a password alone; this fails first.
     */
    #[DataProvider('peopleProvider')]
    public function testTwoFactorIsRequiredOfEveryoneTheAdminAreaAdmits(
        string $role,
        bool $isCoach,
        bool $isExecutive,
        bool $isMember,
    ): void {
        $user = $this->user($role, $isCoach, $isExecutive, $isMember);
        foreach (['Admin' => 'Settings', 'Admin/Season' => 'Seasons', 'Admin/Meet' => 'Meets'] as $prefix => $controller) {
            $this->assertSame(
                Staff::is($user),
                $this->allows($controller, 'index', $user, $prefix),
                sprintf(
                    '%s/%s::index is %s to this person, but App\Auth\Staff says they %s staff, so '
                    . 'two-factor is %s of them. Whoever reaches the admin area must use two-factor.',
                    $prefix,
                    $controller,
                    $this->allows($controller, 'index', $user, $prefix) ? 'open' : 'closed',
                    Staff::is($user) ? 'are' : 'are not',
                    Staff::is($user) ? 'required' : 'not required',
                ),
            );
        }
    }

    /**
     * The same of every rule that names an admin prefix, whatever it opens. Two of them let coaches
     * in for a single action each, and the three screens above did not show it.
     */
    #[DataProvider('peopleProvider')]
    public function testNoAdminRuleAdmitsAnybodyWhoIsNotStaff(
        string $role,
        bool $isCoach,
        bool $isExecutive,
        bool $isMember,
    ): void {
        $user = $this->user($role, $isCoach, $isExecutive, $isMember);
        if (Staff::is($user)) {
            $this->expectNotToPerformAssertions();

            return;
        }
        $config = require CONFIG . 'permissions.php';
        foreach ($config['CakeDC/Auth.permissions'] as $rule) {
            $prefix = $rule['prefix'] ?? false;
            if (is_string($prefix) && !str_starts_with($prefix, 'Admin')) {
                continue;
            }
            if ($prefix === false || $prefix === null) {
                continue;
            }
            foreach ((array)$rule['controller'] as $controller) {
                // How a superuser who is signed in as somebody else gets back. They passed their own
                // code, and the controller checks who they really are.
                if ($controller === 'Impersonate') {
                    continue;
                }
                foreach (is_callable($rule['action']) ? ['delete'] : (array)$rule['action'] as $action) {
                    $controller = $controller === '*' ? 'Settings' : $controller;
                    $action = $action === '*' ? 'index' : $action;
                    $this->assertFalse(
                        $this->allows($controller, $action, $user, is_string($prefix) ? $prefix : 'Admin'),
                        sprintf('%s::%s opens the admin area to somebody who is not asked for a code.', $controller, $action),
                    );
                }
            }
        }
    }

    /**
     * Every action of every admin controller, read from the code, so a new one is covered as it is added:
     * closed to whoever is not staff, and a delete closed to an executive unless it is one of the
     * committee's own.
     */
    public function testEveryAdminActionIsClosedToOthersAndEveryDeleteToExecutives(): void
    {
        $others = [
            'a coach' => $this->user('user', true, false, false),
            'a member' => $this->user('user', false, false, true),
        ];
        $executive = $this->user('user', false, true, false);
        $theirs = [];
        $walked = 0;
        foreach ($this->adminActions() as [$prefix, $controller, $action]) {
            $walked++;
            foreach ($others as $who => $user) {
                $open = $controller !== 'Impersonate' && $this->allows($controller, $action, $user, $prefix);
                $this->assertFalse($open, "$prefix/$controller::$action is open to $who.");
            }
            if (str_starts_with($action, 'delete') && $this->allows($controller, $action, $executive, $prefix)) {
                $theirs[] = "$controller::$action";
            }
        }
        sort($theirs);

        $this->assertGreaterThan(300, $walked);
        // The plain deletes keep a past or used record from an executive themselves (ScheduleDeleteGuard).
        $this->assertSame([
            'Events::delete', 'Meets::delete', 'Meets::deleteRelayTeam', 'Memberships::deleteRebate',
            'Practices::delete', 'SeasonManager::deleteCoach',
            'SeasonManager::deleteCommitteeMember', 'SeasonManager::deleteExecutive', 'SeasonManager::deleteNews',
        ], $theirs);
    }

    /** Asking is an executive's; deciding is not. */
    public function testOnlyASuperuserDecidesWhoTheExecutivesAre(): void
    {
        $executive = $this->user('user', false, true, false);
        $superuser = $this->user('superuser', false, false, false);
        foreach (['index' => true, 'withdraw' => true, 'approve' => false, 'refuse' => false] as $action => $open) {
            $this->assertSame($open, $this->allows('ExecutiveRequests', $action, $executive, 'Admin/Club'), $action);
            $this->assertTrue($this->allows('ExecutiveRequests', $action, $superuser, 'Admin/Club'), $action);
        }
    }

    /**
     * @return list<array{string, string, string}> Prefix, controller and action.
     */
    private function adminActions(): array
    {
        $actions = [];
        $root = APP . 'Controller' . DS . 'Admin';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if (!str_ends_with((string)$file, 'Controller.php')) {
                continue;
            }
            $path = str_replace([APP . 'Controller' . DS, '.php', DS], ['', '', '/'], (string)$file);
            /** @var class-string $class */
            $class = 'App\\Controller\\' . str_replace('/', '\\', $path);
            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $own = $method->getDeclaringClass()->getName() === $class && !$method->isStatic();
                if ($own && !in_array($method->getName(), ['initialize', 'beforeFilter', 'beforeRender'], true)) {
                    $name = substr(basename($path), 0, -strlen('Controller'));
                    $actions[] = [dirname($path), $name, $method->getName()];
                }
            }
        }

        return $actions;
    }

    /** The real rules, matched by the real matcher. */
    private function allows(string $controller, string $action, User $user, string|false $prefix = false): bool
    {
        $config = require CONFIG . 'permissions.php';
        $rbac = new Rbac(['permissions' => $config['CakeDC/Auth.permissions'], 'log' => false]);

        $request = (new ServerRequest(['url' => '/']))->withAttribute('params', [
            'prefix' => $prefix,
            'plugin' => null,
            'controller' => $controller,
            'action' => $action,
        ]);

        return $rbac->checkPermissions($user, $request);
    }
}
