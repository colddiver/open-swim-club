<?php
/**
 * CakeDC/Auth RBAC permission rules.
 *
 * Evaluation order: first matching rule wins.
 * Each rule must include 'controller' and 'action'.
 * Callables receive ($user, $role, $request) — $user is the User entity with virtual properties.
 *
 * Roles in the users.role column: 'superuser', 'admin', 'user' (default).
 * Dynamic roles via User entity virtual properties: is_coach, is_executive, is_valid_member.
 */

// ── Shared callables ─────────────────────────────────────────────────────────

// Any admin-level role (role column).
$isAdmin = fn($user, $role) => in_array($role, ['admin', 'superuser'], true);

// Superuser only — gates destructive delete actions (temporary safeguard until
// proper cascading + data protections are in place).
$isSuperuser = fn($user, $role) => $role === 'superuser'
    || (is_object($user) && !empty($user->is_superuser));

// Any user who is a coach for the current season OR is an admin.
$isCoachOrAdmin = fn($user, $role) => in_array($role, ['admin', 'superuser'], true)
    || (is_object($user) && $user->is_coach);

// Any user in a leadership role (admin, coach, or executive).
$isLeaderOrAdmin = fn($user, $role) => in_array($role, ['admin', 'superuser'], true)
    || (is_object($user) && ($user->is_coach || $user->is_executive));

// An admin, or an elected executive of the club's most recent committee. Club
// business — registrations, rebates, seasons — is run by the committee, not by
// whoever happens to hold the admin role, so the admin area is open to them.
//
// is_executive is scoped to the current season, the season open for registration,
// and the latest season anyone was an executive for (see User::_getIsExecutive).
// That last one is deliberate: without it the committee would lose the admin
// panel the morning after a season ended, which is precisely when they need it
// to build the next one. Past committees do not keep access — the moment the new
// season's executives are entered, the previous ones fall out.
$isAdminOrExecutive = fn($user, $role) => in_array($role, ['admin', 'superuser'], true)
    || (is_object($user) && !empty($user->is_executive));

// The AI assistant: superusers, coaches and the club's executives, and nobody else. Not the
// admin role on its own: the owner decided who may use it, and the role alone is not on the
// list. Mirrored by App\Service\Ai\Assistant\Assistant::mayUse() for the header button.
$mayUseAssistant = fn($user, $role) => $role === 'superuser'
    || (is_object($user) && (!empty($user->is_superuser) || $user->is_coach || $user->is_executive));

// Request targets the Admin prefix or any of its sub-prefixes (Admin/Club, Admin/Season, …).
$isAdminPrefix = fn($user, $role, $request) => str_starts_with(
    (string)($request->getAttribute('params')['prefix'] ?? ''), 'Admin'
);

return [
    'CakeDC/Auth.permissions' => [

        // ── CakeDC/Users — public auth actions ───────────────────────────────
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'Users',
            'action'     => [
                'login', 'logout', 'register', 'validateEmail', 'keepalive', 'confirmEmailChange',
                'changePassword', 'resetPassword', 'requestResetPassword',
                'resendTokenValidation', 'requestLoginLink', 'sendLoginLink',
                'singleTokenLogin', 'verify', 'socialLogin', 'socialEmail',
                'linkSocial', 'webauthn2fa', 'webauthn2faRegister',
                'webauthn2faRegisterOptions', 'webauthn2faAuthenticate',
                'webauthn2faAuthenticateOptions',
            ],
            'bypassAuth' => true,
        ],

        // ── CakeDC/Users — SocialAccounts ────────────────────────────────────
        [
            'prefix'     => false,
            'plugin'     => 'CakeDC/Users',
            'controller' => 'SocialAccounts',
            'action'     => ['validateAccount', 'resendValidation'],
            'bypassAuth' => true,
        ],

        // ── DebugKit (development only) ───────────────────────────────────────
        [
            'plugin'     => 'DebugKit',
            'controller' => '*',
            'action'     => '*',
            'bypassAuth' => true,
        ],

        // ── First-run setup wizard ────────────────────────────────────────────
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'Setup',
            'action'     => '*',
            'bypassAuth' => true,
        ],

        // ── Public site pages ─────────────────────────────────────────────────
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'Pages',
            'action'     => ['display', 'clubRecords', 'coaches', 'contact', 'submitContact'],
            'bypassAuth' => true,
        ],
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'Content',
            'action'     => ['view'],
            'bypassAuth' => true,
        ],

        // ── Public club content ───────────────────────────────────────────────
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'ClubNewsArticles',
            'action'     => ['index', 'view'],
            'bypassAuth' => true,
        ],
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'ClubEvents',
            'action'     => ['index', 'view'],
            'bypassAuth' => true,
        ],
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'ClubWorkouts',
            'action'     => ['index', 'view'],
            'bypassAuth' => true,
        ],

        // ── Uploaded files behind a sign-in (audit finding F3) ────────────────
        // MediaController is the authority: every action calls _requireIdentity(), which answers a
        // signed-out visitor with a flat 404 -- the right reply for an <img>, which would only
        // render an HTML login page as a broken image if it were redirected. So the static layer
        // steps aside (bypassAuth) and lets the controller decide, rather than splitting the
        // members-only check across two files that have to agree. The coach photo is the one
        // action that serves a signed-out visitor at all, and only ever for an actual coach.
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'Media',
            'action'     => ['member', 'coach', 'content', 'clubAsset'],
            'bypassAuth' => true,
        ],

        // ── Season practices — members only ───────────────────────────────────
        // These were public. The roster JSON named every member at every practice, with a lane
        // and a link to their photograph, to anyone who asked -- a named person's weekly
        // whereabouts, minors included. The page hid the panel from a browser and from nobody
        // else. Nothing on the public site links here; the schedule reaches members by newsletter.
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'SeasonPractices',
            'action'     => ['index', 'view', 'attendanceData', 'practiceTimesData'],
            'role'       => '*',
            'allowed'    => true,
        ],

        // ── Season registration wizard — fully public ─────────────────────────
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'SeasonRegistrations',
            'action'     => '*',
            'bypassAuth' => true,
        ],

        // ── Public storefront + group-order wizard (login enforced in-controller) ──
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'Store',
            'action'     => '*',
            'bypassAuth' => true,
        ],
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'StoreGroupOrders',
            'action'     => '*',
            'bypassAuth' => true,
        ],

        // ── Meet registration wizard & public meet pages ──────────────────────
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'Meets',
            'action'     => [
                'index', 'view', 'results',
                'register', 'requestAccess', 'saveForLater',
                'paymentIntent', 'paymentReturn', 'registerComplete',
                'alreadyRegistered', 'resendConfirmation',
                'volunteer', 'volunteerRequestAccess',
                'participate',
            ],
            'bypassAuth' => true,
        ],

        // ── Paying for a club's meet entry through its emailed link (no sign-in) ──
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'MeetPayments',
            'action'     => ['pay', 'intent', 'done'],
            'bypassAuth' => true,
        ],

        // ── Stripe payment webhooks & return ──────────────────────────────────
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'Payments',
            'action'     => ['webhook', 'return'],
            'bypassAuth' => true,
        ],

        // ═════════════════════════════════════════════════════════════════════
        // Authenticated users (role = 'user' or higher, any logged-in user)
        // ═════════════════════════════════════════════════════════════════════

        // User profile & account management
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'Users',
            'action'     => [
                'profile', 'profileSection', 'updateAccount', 'completeProfile',
                'swimmerSearch', 'updateServiceLink', 'removeServiceLink', 'fetchServiceTimes',
                'twoFactorSetup', 'resetOneTimePasswordAuthenticator', 'stepUp',
            ],
            'role'    => '*',
            'allowed' => true,
        ],

        // Address autocomplete, for any signed-in user.
        //
        // No rule matched this controller before, so it was denied to everyone
        // except superusers (who bypass RBAC) -- which means the address field on
        // complete-profile and update-account silently did nothing for ordinary
        // members, and their location_id stayed null.
        //
        // Signed-in only, deliberately: these actions proxy a metered third-party
        // geocoding API on the club's key, and registration was moved to two steps
        // precisely so the field never appears on a public page.
        [
            'prefix'     => false,
            'plugin'     => 'HereGeocoding',
            'controller' => 'Locations',
            'action'     => ['autocomplete', 'save', 'saveManual'],
            'role'    => '*',
            'allowed' => true,
        ],

        // Season landing page + per-season detail for any logged-in user
        // (controller enforces that the user has a membership for the season being viewed)
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'Seasons',
            'action'     => ['index', 'view'],
            'role'    => '*',
            'allowed' => true,
        ],

        // Season membership — paying own membership
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'SeasonMemberships',
            'action'     => ['pay'],
            'role'    => '*',
            'allowed' => true,
        ],

        // Club event participation (RSVP, carpooling)
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'ClubEvents',
            'action'     => ['participate'],
            'role'    => '*',
            'allowed' => true,
        ],

        // ── Help ──────────────────────────────────────────────────────────────
        //
        // Any signed-in user may reach the manual; which topics they actually see is decided per
        // topic by its audience, in HelpTopics::mayRead(). A rule here could not make that
        // distinction — a coach and an executive hit the same two actions — so this rule opens the
        // door and the service decides which rooms.
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'Help',
            'action'     => ['index', 'view'],
            'role'       => '*',
            'allowed'    => true,
        ],

        // ── Feedback plugin ───────────────────────────────────────────────────
        //
        // Reporting needs a session and nothing more: anyone signed in may file a report, read
        // their own, and read the anonymised board. There is no anonymous path — the plugin's
        // own beforeFilter refuses one too.
        //
        // Triage is the committee's, matching Feedback.canTriage in config/feedback.php and the
        // admin-prefix rule at the foot of this file. It is listed here rather than being caught
        // by that rule because the plugin does not live under /admin: its routes would collide
        // with this application's own /admin fallback, so it owns /feedback instead and the
        // admin menu simply links to it.
        [
            'prefix'     => false,
            'plugin'     => 'Feedback',
            'controller' => 'Triage',
            'action'     => '*',
            'role'       => $isAdminOrExecutive,
            'allowed'    => true,
        ],
        // Issuing a credential that can close somebody's report is at least as consequential as
        // closing one by hand, so it is the same audience as triage rather than a wider one.
        [
            'prefix'     => false,
            'plugin'     => 'Feedback',
            'controller' => 'ApiTokens',
            'action'     => '*',
            'role'       => $isAdminOrExecutive,
            'allowed'    => true,
        ],
        // The machine API. No session: it authenticates with a bearer token it checks itself,
        // against `feedback_api_tokens`, and answers 401 rather than redirecting to a login form a
        // build script cannot fill in. Bypassing the session gate is what lets it answer at all;
        // Feedback\Service\ApiAuth is the lock.
        [
            'prefix'     => false,
            'plugin'     => 'Feedback',
            'controller' => 'Api',
            'action'     => '*',
            'bypassAuth' => true,
        ],
        [
            'prefix'     => false,
            'plugin'     => 'Feedback',
            'controller' => 'Reports',
            'action'     => '*',
            'role'       => '*',
            'allowed'    => true,
        ],

        // ── Coaching dashboard ────────────────────────────────────────────────
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'Coaching',
            'action'     => '*',
            'role'       => $isCoachOrAdmin,
            'allowed'    => true,
        ],

        // ═════════════════════════════════════════════════════════════════════
        // Coach-level: attendance recording & time entry
        // ═════════════════════════════════════════════════════════════════════
        // Taking attendance: whoever PracticeAccess::canManageAttendance() calls a leader.
        //
        // This said coach-or-admin, while the controller, the service and the page itself all
        // count an executive as a leader. So an executive who is not also a coach was shown the
        // Attendance button, opened a panel that loaded perfectly -- attendanceData is public --
        // and then had every single action refused. The refusal is a redirect, not an error, so
        // it never reached the log: the search just returned the home page instead of JSON and
        // the panel said "Search failed". A club executive spent a week unable to take
        // attendance, and three fixes to these endpoints all missed it, because none of them was
        // ever reached.
        //
        // The controller checks again through _denyAttendance(); this only has to stop being
        // stricter than the screen it serves.
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'SeasonPractices',
            'action'     => [
                'toggleAttendance', 'addGuest', 'removeAttendee', 'moveAttendee',
            ],
            'role'    => $isLeaderOrAdmin,
            'allowed' => true,
        ],

        // Recording times. Left open to any signed-in user on purpose -- PracticeAccess, through
        // the controller, is the real check for each, and it also enforces the time windows,
        // which a static rule here cannot:
        //
        //  - the stopwatch (saveTimeEntry) and the swimmer search behind its save form
        //    (memberSearch): leaders *and registered members*, during the practice. Both were once
        //    gated on coach-or-admin here, and each time a member could open the stopwatch and
        //    never save a time;
        //  - entering, correcting and deleting times (saveTimeEntries, updateTimeEntry,
        //    deleteTimeEntry, presentSwimmers): leaders only. Not $isLeaderOrAdmin, because that
        //    reads this season's coaches and PracticeAccess any season's, and a rule here stricter
        //    than the page is a button that redirects to the home page -- see attendance above.
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'SeasonPractices',
            'action'     => [
                'saveTimeEntry', 'memberSearch',
                'saveTimeEntries', 'updateTimeEntry', 'deleteTimeEntry', 'presentSwimmers',
            ],
            'role'    => '*',
            'allowed' => true,
        ],

        /*
         * Photographs attached to anything -- in practice, a coach and a whiteboard.
         *
         * Left open to any signed-in user on purpose, the way the stopwatch is: which models
         * accept photographs and who may touch each owner is decided by PhotoOwners, which this
         * static rule cannot express and which the controller consults on every action. Keeping
         * the rule no stricter than the screen is the lesson of the attendance endpoints -- see
         * the note above them.
         */
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'ContentPhotos',
            'action'     => ['upload', 'delete', 'reorder'],
            'role'    => '*',
            'allowed' => true,
        ],

        // Impersonate controller must remain reachable even while impersonating a lower role.
        // The controller's own beforeFilter verifies the real superuser via a session flag.
        [
            'prefix'     => 'Admin',
            'controller' => 'Impersonate',
            'action'     => '*',
            'role'       => '*',
            'allowed'    => true,
        ],

        // Pruning the schedule — executives included.
        //
        // The season and meet wizards generate schedules from rules that cannot
        // know about the Christmas break, a pool closure or a meet that never got
        // off the ground. Tidying that up is committee work, so it must not need a
        // superuser. These sit above the destructive rule below because that rule
        // matches every admin `delete` and would otherwise deny them first.
        //
        // Reaching the action is not permission to delete anything. Each of these
        // controllers still refuses, for anyone who is not a superuser, a record
        // that is in the past or has people attached — see ScheduleDeleteGuard.
        // A coach assigned to a future practice is not a bar: they have not
        // coached it yet.
        [
            'prefix'     => 'Admin/Season',
            'plugin'     => false,
            'controller' => 'Practices',
            'action'     => ['delete'],
            'role'       => $isAdminOrExecutive,
            'allowed'    => true,
        ],
        [
            'prefix'     => 'Admin/Club',
            'plugin'     => false,
            'controller' => 'Events',
            'action'     => ['delete'],
            'role'       => $isAdminOrExecutive,
            'allowed'    => true,
        ],
        [
            'prefix'     => 'Admin/Meet',
            'plugin'     => false,
            'controller' => 'Meets',
            'action'     => ['delete'],
            'role'       => $isAdminOrExecutive,
            'allowed'    => true,
        ],

        // The assistant (Docs/ai-assistance.md, section 9): superusers, coaches and executives
        // ($mayUseAssistant). Before the admin rule below, which would let the admin role in, and
        // coaches are not in the admin panel. Each tool also checks the rule of the screen it
        // reads, so a coach sees a coach's share.
        [
            'prefix'     => 'Admin',
            'controller' => 'AiAssistant',
            'action'     => '*',
            'role'       => '*',
            'allowed'    => $mayUseAssistant,
        ],

        // ═════════════════════════════════════════════════════════════════════
        // Destructive actions — SUPERUSERS ONLY (temporary safeguard until proper
        // cascading + data protections exist). Matches any admin `delete` (and the
        // account `merge`, `pruneSignups` and `orphans`, which permanently delete users
        // or their data) for any role, and must come BEFORE the admin allow rule
        // below: a non-superuser is denied here
        // (first match wins) instead of falling through and being allowed.
        // ═════════════════════════════════════════════════════════════════════
        [
            'prefix'     => $isAdminPrefix,
            'controller' => '*',
            'action'     => ['delete', 'merge', 'pruneSignups', 'orphans'],
            'role'       => '*',
            'allowed'    => $isSuperuser,
        ],

        // The rich editor's image upload (Admin/Settings::uploadMedia, routed as
        // /admin/media/upload) for coaches as well: the editor is on the coach's
        // workout page (the description swimmers read), and a picture pasted or dropped
        // into it is uploaded here. Only this action: the rest of the media library, and
        // every other setting, stays with admins and executives below. The action's own
        // checks still apply (allowed types; an SVG only from a superuser).
        [
            'prefix'     => 'Admin',
            'controller' => 'Settings',
            'action'     => 'uploadMedia',
            'role'       => $isCoachOrAdmin,
            'allowed'    => true,
        ],

        // ═════════════════════════════════════════════════════════════════════
        // Admin prefix — all sub-prefixes (Admin, Admin/Club, Admin/Season, …)
        // ═════════════════════════════════════════════════════════════════════
        [
            'prefix'     => $isAdminPrefix,
            'controller' => '*',
            'action'     => '*',
            'role'       => $isAdminOrExecutive,
            'allowed'    => true,
        ],

    ],
];
