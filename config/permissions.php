<?php

use App\Auth\Staff;

/**
 * CakeDC/Auth RBAC permission rules.
 *
 * Evaluation order: first matching rule wins.
 * Each rule must include 'controller' and 'action'.
 * Callables receive ($user, $role, $request) — $user is the User entity with virtual properties.
 *
 * Who is who:
 * - Superuser: is_superuser on the account (or role 'superuser', which CakeDC's add-superuser
 *   command writes). CakeDC's SuperuserPolicy lets them past every rule below.
 * - Everyone else has role 'user'. What more they may do follows from club data, through User
 *   entity virtual properties: is_executive, is_coach, is_valid_member. There is no admin role:
 *   it duplicated the executives' access, and unlike theirs it never ended.
 */

// ── Shared callables ─────────────────────────────────────────────────────────

// Who somebody is, is App\Auth\Staff's to say. Superuser only gates the destructive actions (temporary
// safeguard until proper cascading + data protections are in place).
$isSuperuser = fn($user) => Staff::isSuperuser($user);

// A coach for the current season, or a superuser.
$isCoachOrSuperuser = fn($user) => $isSuperuser($user)
    || (is_object($user) && $user->is_coach);

// Anyone in a leadership role: a coach or an executive, or a superuser.
$isLeader = fn($user) => Staff::leads($user);

// An elected executive of the club's most recent committee, or a superuser. Club business —
// registrations, rebates, seasons — is run by the committee, so the admin area is theirs.
//
// For which seasons somebody counts as one is App\Auth\ClubRoles. Between seasons the last committee
// keeps the admin panel: that is precisely when they need it, to build the next one.
$isExecutive = fn($user) => Staff::is($user);

// The AI assistant: superusers, coaches and the club's executives, and nobody else. Mirrored by
// App\Service\Ai\Assistant\Assistant::mayUse() for the header button.
$mayUseAssistant = $isLeader;

// Request targets the Admin prefix or any of its sub-prefixes (Admin/Club, Admin/Season, …).
$isAdminPrefix = fn($user, $role, $request) => str_starts_with(
    (string)($request->getAttribute('params')['prefix'] ?? ''), 'Admin'
);

// What deletes: the actions whose name says so, and three that do not.
$isDestructive = function ($user, $role, $request): bool {
    $action = strtolower((string)($request->getAttribute('params')['action'] ?? ''));

    return str_starts_with($action, 'delete') || in_array($action, ['merge', 'prunesignups', 'orphans'], true);
};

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
                'resendTokenValidation', 'requestLoginLink',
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
            'action'     => ['display', 'clubRecords', 'coaches', 'submitContact'],
            'bypassAuth' => true,
        ],
        // Stop the newsletters: from a link in an email, whose reader may have no account.
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'EmailPreferences',
            'action'     => ['index'],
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
                'register', 'requestAccess',
                'paymentIntent', 'paymentReturn', 'registerComplete',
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
            'action'     => ['pay', 'entries', 'intent', 'done'],
            'bypassAuth' => true,
        ],

        // What a browser says the security policy would have refused, sent by itself.
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'CspReports',
            'action'     => ['add'],
            'bypassAuth' => true,
        ],

        // ── Stripe payment webhooks & return ──────────────────────────────────
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'Payments',
            'action'     => ['webhook', 'webhookSandbox'],
            'bypassAuth' => true,
        ],

        // ═════════════════════════════════════════════════════════════════════
        // Authenticated users (role = 'user' or higher, any logged-in user)
        // ═════════════════════════════════════════════════════════════════════

        // The assistant (Docs/ai-assistance.md, section 9): superusers, coaches and executives
        // ($mayUseAssistant). Not under the Admin prefix: coaches use it, and everyone that prefix
        // admits must use two-factor (App\Auth\Staff). Each tool also checks the rule of the screen
        // it reads, so a coach sees a coach's share.
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'AiAssistant',
            'action'     => '*',
            'role'       => '*',
            'allowed'    => $mayUseAssistant,
        ],

        // The rich editor's image upload, for whoever has the editor: executives on the site's
        // pages, coaches on a workout (the description swimmers read). Outside the Admin prefix for
        // the same reason. The action's own checks still apply (allowed types; an SVG only from a
        // superuser), and the media library itself stays in the admin area.
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'MediaUploads',
            'action'     => 'add',
            'role'       => $isLeader,
            'allowed'    => true,
        ],

        // User profile & account management
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'Users',
            'action'     => [
                'profile', 'profileSection', 'updateAccount', 'cancelEmailChange', 'completeProfile',
                'swimmerSearch', 'updateServiceLink', 'removeServiceLink', 'fetchServiceTimes',
                'twoFactorSetup', 'resetOneTimePasswordAuthenticator', 'stepUp',
            ],
            'role'    => '*',
            'allowed' => true,
        ],

        // Setting up being paid, for whoever is signed in: it is only ever about themselves, and the
        // page itself says no to somebody who has never coached.
        [
            'prefix'     => false,
            'plugin'     => false,
            'controller' => 'PayoutSetup',
            'action'     => ['index'],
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
            'role'       => $isExecutive,
            'allowed'    => true,
        ],
        // Issuing a credential that can close somebody's report is at least as consequential as
        // closing one by hand, so it is the same audience as triage rather than a wider one.
        [
            'prefix'     => false,
            'plugin'     => 'Feedback',
            'controller' => 'ApiTokens',
            'action'     => '*',
            'role'       => $isExecutive,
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
            'role'       => $isCoachOrSuperuser,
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
            'role'    => $isLeader,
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
        //    deleteTimeEntry, presentSwimmers): leaders only, which the controller says in words; a
        //    refusal here would be a redirect to the home page -- see attendance above.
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
            'role'       => $isExecutive,
            'allowed'    => true,
        ],
        [
            'prefix'     => 'Admin/Club',
            'plugin'     => false,
            'controller' => 'Events',
            'action'     => ['delete'],
            'role'       => $isExecutive,
            'allowed'    => true,
        ],
        [
            'prefix'     => 'Admin/Meet',
            'plugin'     => false,
            'controller' => 'Meets',
            'action'     => ['delete'],
            'role'       => $isExecutive,
            'allowed'    => true,
        ],

        // Who the executives are decides who can open the admin area: an executive asks, and a superuser
        // decides (App\Service\ExecutiveChanges). Every screen that changes them asks by itself.
        [
            'prefix'     => 'Admin/Club',
            'plugin'     => false,
            'controller' => 'ExecutiveRequests',
            'action'     => ['approve', 'refuse'],
            'role'       => '*',
            'allowed'    => $isSuperuser,
        ],

        // The deletes that are the committee's: running a season means taking a coach, a committee
        // member, a news item or a rebate off again. `deleteExecutive` only asks, as above.
        [
            'prefix'     => 'Admin/Season',
            'plugin'     => false,
            'controller' => 'SeasonManager',
            'action'     => ['deleteCoach', 'deleteCommitteeMember', 'deleteNews', 'deleteExecutive'],
            'role'       => $isExecutive,
            'allowed'    => true,
        ],
        [
            'prefix'     => 'Admin/Season',
            'plugin'     => false,
            'controller' => 'Memberships',
            'action'     => ['deleteRebate'],
            'role'       => $isExecutive,
            'allowed'    => true,
        ],
        [
            'prefix'     => 'Admin/Meet',
            'plugin'     => false,
            'controller' => 'Meets',
            'action'     => ['deleteRelayTeam'],
            'role'       => $isExecutive,
            'allowed'    => true,
        ],

        // ═════════════════════════════════════════════════════════════════════
        // Destructive actions — SUPERUSERS ONLY (temporary safeguard until proper
        // cascading + data protections exist). Matches any admin action whose name
        // starts with `delete` (only the exact name was matched once, and
        // deletePayment, deleteToken and deleteMedia went by), and the account
        // `merge`, `pruneSignups` and `orphans`, which permanently delete users or
        // their data. It must come BEFORE the admin allow rule below: whoever is not
        // a superuser is denied here (first match wins) instead of falling through
        // and being allowed. What executives may delete is named above.
        // ═════════════════════════════════════════════════════════════════════
        [
            'prefix'     => $isAdminPrefix,
            'controller' => '*',
            'action'     => $isDestructive,
            'role'       => '*',
            'allowed'    => $isSuperuser,
        ],

        // ═════════════════════════════════════════════════════════════════════
        // Admin prefix — all sub-prefixes (Admin, Admin/Club, Admin/Season, …)
        // ═════════════════════════════════════════════════════════════════════
        [
            'prefix'     => $isAdminPrefix,
            'controller' => '*',
            'action'     => '*',
            'role'       => $isExecutive,
            'allowed'    => true,
        ],

    ],
];
