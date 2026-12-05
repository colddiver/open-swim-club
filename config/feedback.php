<?php
/**
 * Feedback plugin — everything it needs to know about this application.
 *
 * The plugin is written to lift into any CakePHP application and so never references `App\`:
 * every host-specific answer arrives through `Configure`. This file is the whole of that
 * answer for Open Swim Club. See `plugins/Feedback/README.md` for what each key means.
 *
 * Required from `config/bootstrap.php`, after `ConnectionManager::setConfig()` — the capture
 * connection below is cloned from `default`, which does not exist before that line.
 */

use App\Middleware\RoleImpersonationMiddleware;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;

Configure::write('Feedback', [
    /*
     * Which build of this application a report came from.
     *
     * The plugin falls back to reading `.git/HEAD`, which is right in development and useless in
     * production: the repository is deliberately kept out of the container image, so every report
     * raised by the club recorded no version at all. Working out afterwards which release a crash
     * came from meant reading the SQL in the exception and matching it against the history of an
     * entity's mass-assignment list. Once was enough.
     *
     * `APP_VERSION` is set on the image at build time from the same string the image is tagged
     * with, so the version in a report and the version you would roll back to are the same words.
     * Left unset -- a developer's checkout -- the plugin's own fallback still answers.
     */
    'appVersion' => env('APP_VERSION') ?: null,

    /*
     * What this application calls itself in the team chat.
     *
     * One bot posts into one chat for every application that carries this plugin, so the app has
     * to name itself: it opens every message and, as `#openswimclub`, is what Telegram's own
     * hashtag search filters the one thread by. Letters and digits only, or the hashtag breaks.
     *
     * `FEEDBACK_APP_NAME` overrides it for a deployment whose chat, or whose triage tooling, already
     * knows the site by another name -- a site that ran before the product was named keeps its own.
     */
    'appName' => (string)(env('FEEDBACK_APP_NAME') ?: 'openswimclub'),

    /*
     * Where a new report is announced, and with what.
     *
     * All of it from the environment and none of it from `site_settings`: a bot token is
     * deploy-time infrastructure nobody edits from a screen, so it belongs beside SECURITY_SALT and
     * DB_PASS rather than in the encrypted table the admin screens manage. Absent — a developer's
     * checkout, or a deployment that has not been given a bot — `enabled` is false and reports are
     * stamped as notified without anything being sent.
     *
     * `TELEGRAM_MESSAGE_THREAD_ID` is the topic of a forum-mode supergroup, for a chat that gives
     * each application its own; optional, and the hashtag does the job without it.
     *
     * `APP_FULL_BASE_URL` builds the link back into this application. The console command has no
     * request to derive one from, and even inline the link has to survive being read tomorrow.
     */
    'telegram' => [
        'enabled' => (bool)env('TELEGRAM_BOT_TOKEN'),
        'botToken' => env('TELEGRAM_BOT_TOKEN'),
        'chatId' => env('TELEGRAM_CHAT_ID'),
        'threadId' => env('TELEGRAM_MESSAGE_THREAD_ID') ?: null,
        'baseUrl' => env('APP_FULL_BASE_URL') ?: null,
    ],

    /*
     * Who may triage — change a status, reply to a reporter, withhold a report from the board.
     *
     * The same people who may reach `/admin`, and deliberately so: this mirrors
     * `$isAdminOrExecutive` in config/permissions.php, which is the rule that actually guards
     * the admin prefix. Club business is run by the committee, so an elected executive triages
     * feedback for the same reason they build a season.
     *
     * Both this and the permission rule are checked — see TriageController::beforeFilter() —
     * so the two drifting apart denies rather than opens.
     */
    'canTriage' => function (mixed $identity): bool {
        if ($identity === null) {
            return false;
        }

        return (bool)$identity->get('is_superuser')
            || in_array($identity->get('role'), ['admin', 'superuser'], true)
            || (bool)$identity->get('is_executive');
    },

    /*
     * Who the rate limit leaves alone.
     *
     * Wider than `canTriage`, on purpose: a coach going through the site after a practice files
     * five or six things in a row, and a limit meant to catch a stuck script has no business
     * stopping them. Everybody with a club role is exempt; an ordinary member is not, because
     * that is the account an automated flood would come from.
     */
    'isTrusted' => function (mixed $identity): bool {
        if ($identity === null) {
            return false;
        }

        return (bool)$identity->get('is_superuser')
            || in_array($identity->get('role'), ['admin', 'superuser'], true)
            || (bool)$identity->get('is_executive')
            || (bool)$identity->get('is_coach');
    },

    /*
     * What a reporter was, recorded on the report and on every occurrence of an automatic one —
     * so a refused action says *who* was refused, which is most of telling a permission bug from
     * the rules working.
     *
     * The labels are the ones config/permissions.php decides on, and nothing else:
     *
     * - the `role` column as it stands (`user`, `admin`, `superuser`), and `superuser` for the
     *   `is_superuser` flag, which SuperuserPolicy honours whatever the column says;
     * - `executive`, `coach` and `member` — the entity's season-derived `is_executive`,
     *   `is_coach` and `is_valid_member`, which is why they are recorded at the time rather than
     *   looked up in triage: next season the same person may be none of them;
     * - `swimmer` — a membership that is not a coach's, in the current season or the one open for
     *   registration. No rule reads it, but "a swimmer was refused" is the question a member's
     *   report usually turns on, and a coach holds a membership too;
     * - `impersonated` — a superuser trying the site as somebody else (debug only, through
     *   RoleImpersonationMiddleware). The identity already carries the impersonated roles; this
     *   says the report is not from a real coach.
     *
     * Each lookup is its own try: a role that cannot be worked out is left off rather than costing
     * the others, and the plugin records nothing at all if this throws.
     */
    'userRoles' => function (mixed $identity): array {
        $roles = [];
        $ask = function (callable $question) {
            try {
                return $question();
            } catch (Throwable) {
                return null;
            }
        };

        $role = $ask(fn() => $identity->get('role'));
        if (is_string($role) && $role !== '') {
            $roles[] = $role;
        }
        if ($ask(fn() => (bool)$identity->get('is_superuser'))) {
            $roles[] = 'superuser';
        }
        foreach (['is_executive' => 'executive', 'is_coach' => 'coach', 'is_valid_member' => 'member'] as $field => $label) {
            if ($ask(fn() => (bool)$identity->get($field))) {
                $roles[] = $label;
            }
        }

        $isSwimmer = $ask(function () use ($identity): bool {
            $userId = $identity->get('id');
            if ($userId === null || $userId === '') {
                return false;
            }
            $seasons = TableRegistry::getTableLocator()->get('Seasons');
            $seasonIds = array_values(array_filter([
                $seasons->find('currentSeason')->first()?->id,
                $seasons->find('currentRegistrationSeason')->first()?->id,
            ]));
            if (!$seasonIds) {
                return false;
            }

            return TableRegistry::getTableLocator()->get('SeasonMemberships')->find()
                ->where([
                    'SeasonMemberships.season_id IN' => $seasonIds,
                    'SeasonMemberships.user_id' => $userId,
                    'SeasonMemberships.is_cancelled' => false,
                    // NULL on legacy rows, which were all swimmers' memberships.
                    'OR' => [
                        'SeasonMemberships.is_coach_membership' => false,
                        'SeasonMemberships.is_coach_membership IS' => null,
                    ],
                ])
                ->count() > 0;
        });
        if ($isSwimmer) {
            $roles[] = 'swimmer';
        }

        $impersonating = $ask(fn() => Configure::read('debug')
            && !empty(Router::getRequest()?->getSession()->read(RoleImpersonationMiddleware::SESSION_KEY)));
        if ($impersonating) {
            $roles[] = 'impersonated';
        }

        return $roles;
    },

    /*
     * What to call a reporter in triage. `feedback_reports.user_id` is a soft reference with no
     * foreign key — the plugin has no idea what a user is here — so the host names them.
     */
    'userName' => function (string $id): ?string {
        try {
            $user = TableRegistry::getTableLocator()->get('Users')
                ->find()
                ->select(['first_name', 'last_name', 'email'])
                ->where(['id' => $id])
                ->disableHydration()
                ->first();
        } catch (Throwable) {
            return null;
        }

        if ($user === null) {
            return null;
        }

        $name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));

        return $name !== '' ? $name : ($user['email'] ?? null);
    },

    /*
     * The reporter's record, for a question asked about a report rather than about the person
     * reading it: the machine API reports whether whoever filed a report could have triaged it
     * themselves, which is how a pipeline tells a member's bug report from a committee member's
     * own note to the queue.
     *
     * Only what `Feedback.canTriage` above needs is selected, and `is_executive` is deliberately
     * not in that list: it is a virtual property on the entity, computed from `ClubExecutives`
     * against the current season, and naming it in `select()` is an unknown-column error. It needs
     * the id, which is selected, and computes itself when the callable asks for it.
     *
     * Nothing else is loaded. The API answers a boolean and never the reporter, and not fetching
     * the name or the address is the cheapest way to keep that true whatever the plugin later does
     * with what it is handed.
     */
    'userIdentity' => function (string $id): ?EntityInterface {
        try {
            /** @var \Cake\Datasource\EntityInterface|null $user */
            $user = TableRegistry::getTableLocator()->get('Users')
                ->find()
                ->select(['id', 'is_superuser', 'role'])
                ->where(['id' => $id])
                ->first();
        } catch (Throwable) {
            return null;
        }

        return $user;
    },

    /*
     * How many signed-in people have done something in the last `$minutes`, for
     * `GET /feedback/api/activity` -- which a deployment asks before it restarts the application
     * under them.
     *
     * `last_active_at` is written by App\Middleware\ActivityStampMiddleware, at most once a minute
     * per account, so the count is good to the minute and that is all a deployment needs. A count
     * is all that leaves here: no ids, no names, nothing a token in a CI variable could use.
     *
     * No try/catch, unlike the callables above: a count that fails must say so, and the API turns
     * a throw into a 500 rather than a zero that reads as "nobody is here, go ahead".
     */
    'activeUsers' => function (int $minutes): int {
        return TableRegistry::getTableLocator()->get('Users')
            ->find()
            ->where(
                ['last_active_at >=' => DateTime::now()->subMinutes($minutes)],
                ['last_active_at' => 'datetimeutc'],
            )
            ->count();
    },

    /*
     * Screenshots, outside webroot — the store refuses a path under it outright. A screenshot is
     * a picture of whatever the reporter had on screen, and a file under webroot is served
     * without ever reaching the application. They are handed out by Reports::screenshot(), which
     * applies the same access rule as the report they belong to.
     *
     * Gitignored, and created by the deployment rather than by the app: `healthy()` reports the
     * store as unusable when the directory is missing or unwritable, and the form then simply
     * does not offer the field.
     */
    'screenshotPath' => ROOT . DS . 'feedback_uploads' . DS,

    /*
     * A second connection for crash writes, cloned from `default` rather than declared in
     * app_local.php so no deployment has to add credentials twice.
     *
     * The point of it: when an exception escapes mid-save the default connection still holds a
     * transaction that is about to be rolled back, and a report written into it would be written
     * and then silently discarded. Connections are lazy, so this one is only ever opened when
     * something has actually crashed.
     */
    'captureConnection' => 'feedback_capture',

    /*
     * Where MsgidResolver looks to turn a reported phrase back into a msgid, so "the French on
     * this button is wrong" arrives with the catalogue entry to edit. It also sweeps
     * `plugins/*​/resources/locales/`, which is where this plugin keeps its own.
     */
    'catalogues' => [ROOT . DS . 'resources' . DS . 'locales'],

    /*
     * A dropdown past fifty options files a *Long list* report, the first time a signed-in reader
     * is shown it. Which lists grow that long depends on how much the club holds, not on how the
     * form was written — the swimmer and member pickers are the likely ones — so the plugin reads
     * each page as it is served and lets the lists name themselves. Declining a report says the
     * list is fine and silences it. 0 switches the check off.
     */
    'inspect' => ['longList' => 50],
]);

if (ConnectionManager::getConfig('feedback_capture') === null) {
    $default = ConnectionManager::getConfig('default');
    if (is_array($default)) {
        ConnectionManager::setConfig('feedback_capture', $default);
    } else {
        // No default to clone (CLI before configuration, or a test harness). The capture falls
        // back to logs/feedback-capture.log, which `bin/cake feedback ingest` replays.
        Configure::write('Feedback.captureConnection', null);
    }
}
