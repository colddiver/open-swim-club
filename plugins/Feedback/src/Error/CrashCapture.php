<?php
declare(strict_types=1);

namespace Feedback\Error;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Database\Query\SelectQuery;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventInterface;
use Cake\Http\ServerRequest;
use Cake\I18n\DateTime;
use Feedback\Model\Entity\FeedbackReport;
use Feedback\Service\Access;
use Feedback\Service\AutoReportRules;
use Feedback\Service\Classifier;
use Feedback\Service\Fingerprint;
use Feedback\Service\Notifier;
use Feedback\Service\PageContext;
use Feedback\Service\ReportAnnouncer;
use Feedback\Service\Roles;
use Feedback\Service\Scrubber;
use Throwable;

/**
 * Files a report when the application fails, so a failure nobody bothers to report is still known.
 *
 * ## How it is reached
 *
 * `Cake\Error\ExceptionTrap::handleException()` dispatches `Exception.beforeRender` before
 * rendering anything, and `EventManager::listeners()` merges the global manager's listeners into
 * any non-global manager's. So a listener registered on the global manager in the plugin's
 * bootstrap sees every unhandled exception — no middleware change and no custom renderer.
 *
 * ## Everything here can fail and nothing here may throw
 *
 * This runs on a request that is **already failing**. An exception raised while handling an
 * exception produces a white screen, which is strictly worse than the error page the user was
 * about to get. So the whole body is wrapped, and giving up silently is a valid outcome at every
 * step.
 *
 * Three hazards, each invisible when it happens:
 *
 * 1. **The connection may be inside a doomed transaction.** If the exception escaped mid-save, the
 *    default connection still holds an open transaction that is about to be discarded — a report
 *    written into it is written and then rolled away. Hence `Feedback.captureConnection`, and hence
 *    the fallback to a log file when no separate connection is configured and one is open.
 * 2. **The database may be what broke.** On any write failure the report is appended to
 *    `logs/feedback-capture.log` for `bin/cake feedback ingest` to replay. An outage is exactly
 *    when the record matters most.
 * 3. **The table may not exist yet** — code deployed, migration not run. Same catch, same fallback.
 */
class CrashCapture
{
    /** Where the report id is stashed so the error page can mention it. */
    public const REQUEST_ATTRIBUTE = 'feedbackReportId';

    /** How much of an unrouted path a headline will carry. See self::normalisePath(). */
    private const PATH_HEADLINE_MAX = 60;

    /**
     * `Plugin/Prefix/Controller::action` — what a route looks like when it named something real.
     *
     * A host whose routes end in `fallbacks()` — which is most of them, and this one — resolves
     * `/{controller}/{action}/*` for any two segments at all, so "a route matched" is not on its
     * own a statement that anything exists. `/a<script>alert(1)</script>/b` parses happily as the
     * controller `A<script>alert(1)<` and the action `script>`. Class-name tokens are the shape a
     * real answer has; anything else came from the address bar and is treated as no route.
     */
    private const ROUTE_SHAPE = '#^(?:[A-Za-z0-9]+/){0,2}[A-Za-z0-9]+::[A-Za-z0-9]+$#';

    private static ?int $lastReportId = null;

    /**
     * @var array<string, true> Observations already counted in this request.
     */
    private static array $observedThisRequest = [];

    /** Registered on the global event manager by FeedbackPlugin::bootstrap(). */
    public static function handle(EventInterface $event): void
    {
        try {
            $exception = $event->getData('exception');
            $request = $event->getData('request');
            if (!$exception instanceof Throwable) {
                return;
            }

            $verdict = Classifier::classify($exception, $request instanceof ServerRequest ? $request : null);
            if ($verdict === null) {
                return;
            }

            self::$lastReportId = self::record(
                $verdict['class'],
                $verdict['status'],
                $exception,
                $request instanceof ServerRequest ? $request : null,
            );
        } catch (Throwable) {
            // Deliberately silent. There is nowhere useful to complain to from inside the handler
            // that runs when things have already gone wrong.
        }
    }

    /** The report filed for the current request, for the error page to mention. */
    public static function lastReportId(): ?int
    {
        return self::$lastReportId;
    }

    /** Reset between requests in a long-running process, and between tests. */
    public static function reset(): void
    {
        self::$lastReportId = null;
        self::$observedThisRequest = [];
    }

    /**
     * Files a report about something the application did that nobody had to fail at to notice:
     * the page worked, but not as it should.
     *
     * Same machinery as a crash — one report per thing, an occurrence per sighting, a regression
     * when a resolved one comes back, the per-account cap on new reports — and the same promise:
     * nothing here throws, and giving up is fine. Only a signed-in reader is counted; an anonymous
     * page is not anybody’s experience of the application. Nothing goes to the replay log either:
     * the next reader will see the same page.
     *
     * @param string $class One of the observation classes, e.g. `Classifier::LONG_LIST`.
     * @param \Cake\Http\ServerRequest $request The request that saw it.
     * @param string $subject What on the page it is about (a field name). With the route, the
     *   identity of the report.
     * @param string $title The report's title.
     * @param string $summary The one paragraph a person reads first.
     * @return int|null The report id, or null when nothing was filed.
     */
    public static function observe(
        string $class,
        ServerRequest $request,
        string $subject,
        string $title,
        string $summary,
    ): ?int {
        try {
            if (!in_array($class, AutoReportRules::OBSERVATIONS, true) || !Classifier::enabled($class)) {
                return null;
            }
            $identity = $request->getAttribute('identity');
            $userId = Access::userId($identity);
            if ($userId === null) {
                return null;
            }

            $path = $request->getUri()->getPath();
            $route = PageContext::route($path);
            $fingerprint = sha1(implode('|', [$class, $route ?? Fingerprint::normalise($path), $subject]));

            $seen = $fingerprint . '_' . $userId;
            if (isset(self::$observedThisRequest[$seen]) || self::seenRecently($seen)) {
                return null;
            }
            self::$observedThisRequest[$seen] = true;
            // Asked only once the sighting is going to be counted: the host's answer is a role
            // lookup, and the line above is what keeps this to once an hour per reader.
            $roles = Roles::of($identity);

            // UTC, for the reason given in record().
            $now = (new DateTime())->setTimezone('UTC')->format('Y-m-d H:i:s');
            $row = [
                'kind' => 'enhancement',
                'source' => 'auto',
                'auto_class' => $class,
                'http_status' => null,
                'status' => 'new',
                'title' => mb_substr($title, 0, 200),
                'summary' => $summary,
                'is_public' => 1,
                'url_is_relevant' => 1,
                'page_url' => Scrubber::url($request->getRequestTarget()),
                'page_route' => $route,
                'referer' => Scrubber::url($request->getHeaderLine('Referer')),
                'locale' => PageContext::locale(),
                'user_id' => $userId,
                'reporter_roles' => $roles,
                'user_agent' => mb_substr($request->getHeaderLine('User-Agent'), 0, 400) ?: null,
                'app_version' => PageContext::appVersion(),
                'fingerprint' => $fingerprint,
                'occurrence_count' => 1,
                'affected_users' => 1,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
                'created' => $now,
                'modified' => $now,
            ];
            $occurrence = [
                'user_id' => $userId,
                'user_roles' => $roles,
                'page_url' => $row['page_url'],
                'request_method' => $request->getMethod(),
                'referer' => $row['referer'],
                'occurred_at' => $now,
                'created' => $now,
            ];

            $connection = self::connection();
            if ($connection === null) {
                return null;
            }
            $id = self::write($connection, $row, $occurrence, $class, $identity);
            self::rememberSeen($seen);

            return $id;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Files a report the host application wrote itself, about something it noticed with nobody
     * watching -- a provider's webhook, a scheduled job.
     *
     * Reached through {@see \Feedback\Service\SystemReport::file()}, which is what a host calls.
     * The same machinery and the same promise as the other two: one report per fingerprint, an
     * occurrence per sighting, a regression when a closed one comes back, nothing thrown.
     *
     * What differs is who is on the other end, which is nobody:
     *
     * - **No reporter.** `user_id` stays empty even when the request has an identity, so the report
     *   never shows on anybody's *What you have reported* -- the member whose payment it concerns
     *   did not report it, and the summary is written for whoever triages.
     * - **Never public.** These name amounts and provider references. Triage can publish one; it
     *   is not filed that way.
     * - **The subject is the identity.** The route says nothing about a webhook (it is always the
     *   same one), so the host names what the report is about, and that alone is fingerprinted.
     * - **A ceiling of its own.** There is no account to count against, so new reports are bounded
     *   per hour by `Feedback.systemReportsPerHour`.
     * - **The capture log is the fallback**, as for a crash: what the host saw happened once and
     *   will not be seen again on the next page view.
     *
     * @param string $class One of `Classifier::SYSTEM`.
     * @param string $subject What the report is about -- with the class, its identity.
     * @param string $title The report's title.
     * @param string $summary The one paragraph a person reads first.
     * @param \Throwable|null $exception What was thrown, when something was.
     * @param \Cake\Http\ServerRequest|null $request The request it happened on, if any.
     * @return int|null The report id, or null when nothing was filed.
     */
    public static function system(
        string $class,
        string $subject,
        string $title,
        string $summary,
        ?Throwable $exception = null,
        ?ServerRequest $request = null,
    ): ?int {
        try {
            if (!in_array($class, Classifier::SYSTEM, true) || !Classifier::enabled($class)) {
                return null;
            }

            // UTC, for the reason given in record().
            $now = (new DateTime())->setTimezone('UTC')->format('Y-m-d H:i:s');
            $pageUrl = $request !== null ? Scrubber::url($request->getRequestTarget()) : null;
            $row = [
                'kind' => 'bug',
                'source' => 'auto',
                'auto_class' => $class,
                'http_status' => null,
                'status' => 'new',
                'title' => mb_substr($title, 0, 200),
                'summary' => $summary,
                'is_public' => 0,
                'url_is_relevant' => 0,
                'page_url' => $pageUrl,
                'page_route' => $request !== null ? PageContext::route($request->getUri()->getPath()) : null,
                'referer' => null,
                'locale' => PageContext::locale(),
                'user_id' => null,
                'user_agent' => $request !== null
                    ? mb_substr($request->getHeaderLine('User-Agent'), 0, 400) ?: null
                    : null,
                'app_version' => PageContext::appVersion(),
                'fingerprint' => sha1(implode('|', [$class, $subject])),
                'occurrence_count' => 1,
                'affected_users' => 1,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
                'created' => $now,
                'modified' => $now,
            ];
            if ($exception !== null) {
                $appRoot = defined('ROOT') ? ROOT : dirname(__DIR__, 4);
                $row += [
                    'exception_class' => mb_substr($exception::class, 0, 255),
                    'exception_message' => Scrubber::text($exception->getMessage(), 2000),
                    'exception_file' => mb_substr(Fingerprint::relative($exception->getFile(), $appRoot), 0, 500),
                    'exception_line' => $exception->getLine(),
                    'stack_trace' => Scrubber::text(Fingerprint::trimTrace($exception, $appRoot)),
                ];
            }
            $occurrence = [
                'user_id' => null,
                'page_url' => $pageUrl,
                'request_method' => $request?->getMethod(),
                'referer' => null,
                'occurred_at' => $now,
                'created' => $now,
            ];

            $connection = self::connection();
            if ($connection === null) {
                self::toLog($row, $occurrence);

                return null;
            }
            try {
                return self::write($connection, $row, $occurrence, $class, null);
            } catch (Throwable) {
                self::toLog($row, $occurrence);

                return null;
            }
        } catch (Throwable) {
            return null;
        }
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    private static function record(
        string $class,
        int $status,
        Throwable $exception,
        ?ServerRequest $request,
    ): ?int {
        $appRoot = defined('ROOT') ? ROOT : dirname(__DIR__, 4);
        $fingerprint = Fingerprint::of($class, $exception, $request, $appRoot);
        $identity = $request !== null ? $request->getAttribute('identity') : null;
        $userId = Access::userId($identity);
        /*
         * What the person was, as the host sees it, at the moment it happened to them -- for a
         * refused action that is most of the diagnosis. Asked once and written twice, like the
         * route below. The host's lookup may be what is broken; Roles::of() then answers null and
         * the report is filed without it.
         */
        $roles = Roles::of($identity);
        /*
         * A UTC string, converted here rather than left to the driver.
         *
         * These rows go in through a raw insertQuery() with no column types, so a DateTime object
         * is bound as whatever __toString() gives -- and Cake\I18n\DateTime's __toString() is
         * *locale* formatted. MariaDB was handed '9/12/26, 4:27 PM' and refused the row, every
         * report fell through to feedback-capture.log, and because that fallback is exactly what
         * it is for, nothing anywhere said so. 1,656 reports went to a file nobody reads.
         *
         * The original concern behind passing an object was right: these columns are read back as
         * UTC and shown in the club's timezone, so a string in PHP's default timezone would be
         * three hours out from the `created` beside it. Converting explicitly settles both.
         */
        $now = (new DateTime())->setTimezone('UTC')->format('Y-m-d H:i:s');

        /*
         * The matched route, resolved once and used twice.
         *
         * It is a column, and it is also the headline: see self::where() for why the title may not
         * be built out of the path the browser asked for.
         */
        $route = $request !== null ? PageContext::route($request->getUri()->getPath()) : null;

        $row = [
            'kind' => 'bug',
            'source' => 'auto',
            'auto_class' => $class,
            'http_status' => $status,
            'status' => 'new',
            'title' => self::title($class, $exception, $request, $route),
            'summary' => self::summary($class, $exception, $request),
            'is_public' => 1,
            'url_is_relevant' => 1,
            'page_url' => $request !== null ? Scrubber::url($request->getRequestTarget()) : null,
            'page_route' => $route,
            'referer' => $request !== null ? Scrubber::url($request->getHeaderLine('Referer')) : null,
            'locale' => PageContext::locale(),
            'user_id' => $userId,
            'reporter_roles' => $roles,
            'user_agent' => $request !== null
                ? mb_substr($request->getHeaderLine('User-Agent'), 0, 400) ?: null
                : null,
            'app_version' => PageContext::appVersion(),
            'fingerprint' => $fingerprint,
            'exception_class' => mb_substr($exception::class, 0, 255),
            'exception_message' => Scrubber::text($exception->getMessage(), 2000),
            'exception_file' => mb_substr(Fingerprint::relative($exception->getFile(), $appRoot), 0, 500),
            'exception_line' => $exception->getLine(),
            'stack_trace' => Scrubber::text(Fingerprint::trimTrace($exception, $appRoot)),
            'occurrence_count' => 1,
            'affected_users' => 1,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'created' => $now,
            'modified' => $now,
        ];

        $occurrence = [
            'user_id' => $userId,
            'user_roles' => $roles,
            'page_url' => $row['page_url'],
            'request_method' => $request !== null ? $request->getMethod() : null,
            'referer' => $row['referer'],
            'occurred_at' => $now,
            'created' => $now,
        ];

        $connection = self::connection();
        if ($connection === null) {
            self::toLog($row, $occurrence);

            return null;
        }

        try {
            return self::write($connection, $row, $occurrence, $class, $identity);
        } catch (Throwable) {
            self::toLog($row, $occurrence);

            return null;
        }
    }

    /**
     * A connection it is safe to write on, or null to use the log instead.
     *
     * When the host has configured a separate connection it is always safe — that is what it is
     * for. Otherwise the default one is used **only** if it is not mid-transaction, because a write
     * enlisted in a transaction that is about to be discarded looks exactly like a write that
     * happened and is not.
     */
    private static function connection(): ?Connection
    {
        $name = Configure::read('Feedback.captureConnection');

        try {
            if (is_string($name) && $name !== '') {
                $connection = ConnectionManager::get($name);

                return $connection instanceof Connection ? $connection : null;
            }

            $default = ConnectionManager::get('default');
            if (!$default instanceof Connection || $default->inTransaction()) {
                return null;
            }

            return $default;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Insert or fold into an existing report.
     *
     * A resolved or released report with this fingerprint gets a **new** report rather than another
     * occurrence, linked to the old one: a fix that came undone is the most interesting thing that
     * could have happened here, and folding it into a closed row would hide it.
     *
     * ## Why this, and every query below it, is on the connection rather than a Table
     *
     * It runs inside exception handling, on a request that is already failing. Fetching
     * `FeedbackReportsTable` would describe the schema, and building and saving through it would
     * dispatch the host's global `Model.*` listeners -- in Open Swim Club the audit trail that attaches
     * AuditStash to every table, and the per-column datetime types; elsewhere whatever a host hangs
     * there, WhoDidIt-style -- any of which can throw, or recurse back into this handler, when the
     * thing that broke is the database or the ORM. Nothing on these two tables needs what the Table
     * layer adds: `created`/`modified` are set below, and an automatic report has no author for an
     * audit trail to name. (`feedback ingest`, a CLI replay, has none of these reasons and goes
     * through the Tables; the rules both follow are in AutoReportRules.)
     *
     * The price is that nothing supplies column types, so every write states them, from
     * AutoReportRules::REPORT_COLUMNS and ::OCCURRENCE_COLUMNS. An untyped bind is how a `DateTime`
     * once went in as its locale-formatted `__toString()`, MariaDB refused it, and 1,656 reports
     * fell through to the capture log. Times are passed as UTC strings built here, under the
     * `datetime` type, which hands a string through unchanged.
     */
    private static function write(
        Connection $connection,
        array $row,
        array $occurrence,
        string $class,
        mixed $identity,
    ): ?int {
        $existing = $connection->selectQuery()
            ->select(['id', 'status', 'occurrence_count', 'affected_users'])
            ->from('feedback_reports')
            ->where(['fingerprint' => $row['fingerprint'], 'source' => 'auto'])
            ->orderBy(['id' => 'DESC'])
            ->limit(1)
            ->execute()
            ->fetch('assoc');

        // The rules are shared with `feedback ingest`; only the I/O here is this class's own.
        $decision = AutoReportRules::decide($existing !== false ? (string)$existing['status'] : null, $class);
        if ($decision === AutoReportRules::SILENCED) {
            return (int)$existing['id'];
        }
        $regression = $decision === AutoReportRules::REGRESSION;

        if ($decision === AutoReportRules::FOLD) {
            $reportId = (int)$existing['id'];

            if (!self::withinOccurrenceRateLimit($connection, $reportId, $occurrence['user_id'])) {
                return $reportId;
            }

            $seenBefore = $connection->selectQuery()
                ->select(fn(SelectQuery $q) => ['n' => $q->func()->count('*')])
                ->from('feedback_report_occurrences')
                ->where(['report_id' => $reportId, 'user_id IS' => $occurrence['user_id']])
                ->execute()
                ->fetch('assoc');

            $connection->updateQuery()
                ->update('feedback_reports')
                ->set([
                    'occurrence_count' => (int)$existing['occurrence_count'] + 1,
                    'affected_users' => AutoReportRules::affectedUsers(
                        (int)$existing['affected_users'],
                        (int)($seenBefore['n'] ?? 0) > 0,
                    ),
                    'last_seen_at' => $occurrence['occurred_at'],
                    'modified' => $occurrence['occurred_at'],
                ], AutoReportRules::REPORT_COLUMNS)
                ->where(['id' => $reportId], ['id' => 'integer'])
                ->execute();

            self::insertOccurrence($connection, $reportId, $occurrence);

            return $reportId;
        }

        if (!self::withinUserCap($connection, $row['user_id'], $identity)) {
            return null;
        }

        if ($class === Classifier::BROKEN_LINK && !self::withinBrokenLinkCap($connection)) {
            return null;
        }

        // Only reached for a new report: an identical crash has been folded into its report above,
        // so this counts distinct anonymous faults, not repeats.
        if ($class === Classifier::CRASH && $row['user_id'] === null && !self::withinAnonymousCrashCap($connection)) {
            return null;
        }

        if (in_array($class, Classifier::SYSTEM, true) && !self::withinSystemCap($connection)) {
            return null;
        }

        if ($regression) {
            $row['duplicate_of_id'] = (int)$existing['id'];
            $row['title'] = AutoReportRules::regressionTitle($row['title']);
        }

        $connection->insertQuery()
            ->insert(array_keys($row), array_intersect_key(AutoReportRules::REPORT_COLUMNS, $row))
            ->into('feedback_reports')
            ->values($row)
            ->execute();
        $reportId = (int)$connection->getDriver()->lastInsertId();
        if ($reportId <= 0) {
            return null;
        }

        /*
         * The row, as an entity, for whoever is about to be told about it.
         *
         * A `FeedbackReport` rather than a plain `Entity`: `reference` — the FB-0412 people quote
         * to each other — is a virtual property of that class, and a message announcing a report
         * without one names nothing.
         */
        $report = new FeedbackReport($row + ['id' => $reportId]);

        // A fix that came undone is the one thing here worth interrupting somebody for. The
        // notifier does nothing until a mailer exists; the call site is what matters now.
        if ($regression) {
            Notifier::regressionDetected($report, (int)$existing['id']);
        }

        self::insertOccurrence($connection, $reportId, $occurrence);

        /*
         * Announce it, on this connection and at this moment.
         *
         * This is a network call from inside exception handling, which is as unpromising as it
         * sounds — so it is the announcer's whole job to make it harmless: it throws nothing,
         * waits four seconds at the outside, and a failure leaves the row for
         * `bin/cake feedback notify` exactly as though nothing had been tried. The connection is
         * passed because it is the only one known to be safe to write on here; see the class
         * docblock's first hazard.
         */
        ReportAnnouncer::announce($report, $connection);

        return $reportId;
    }

    /** Whether this reader was counted against this observation within the hour. */
    private static function seenRecently(string $key): bool
    {
        $cache = Configure::read('Feedback.observationCache');
        if (!is_string($cache) || $cache === '') {
            return false;
        }
        try {
            return Cache::read('feedback_seen_' . $key, $cache) !== null;
        } catch (Throwable) {
            return false;
        }
    }

    private static function rememberSeen(string $key): void
    {
        $cache = Configure::read('Feedback.observationCache');
        if (!is_string($cache) || $cache === '') {
            return;
        }
        try {
            Cache::write('feedback_seen_' . $key, time(), $cache);
        } catch (Throwable) {
            // A reader counted twice in an hour is a cost, not a fault.
        }
    }

    private static function insertOccurrence(Connection $connection, int $reportId, array $occurrence): void
    {
        $occurrence['report_id'] = $reportId;
        // On the connection, with its types stated: see self::write().
        $connection->insertQuery()
            ->insert(array_keys($occurrence), array_intersect_key(AutoReportRules::OCCURRENCE_COLUMNS, $occurrence))
            ->into('feedback_report_occurrences')
            ->values($occurrence)
            ->execute();
    }

    /**
     * One occurrence per report per user per minute.
     *
     * A request that retries on failure must not write ten thousand rows, and the hundredth
     * occurrence in a minute tells nobody anything the first did not.
     */
    private static function withinOccurrenceRateLimit(Connection $connection, int $reportId, ?string $userId): bool
    {
        $recent = $connection->selectQuery()
            ->select(fn(SelectQuery $q) => ['n' => $q->func()->count('*')])
            ->from('feedback_report_occurrences')
            ->where([
                'report_id' => $reportId,
                'user_id IS' => $userId,
                'occurred_at >=' => self::utcAgo(AutoReportRules::OCCURRENCE_WINDOW),
            ], ['report_id' => 'integer', 'occurred_at' => 'datetime'])
            ->execute()
            ->fetch('assoc');

        return (int)($recent['n'] ?? 0) === 0;
    }

    /**
     * A ceiling on *distinct* broken-link reports per hour.
     *
     * The last resort under the scope setting and the path denylist. If it trips, one report saying
     * so is more useful than four thousand saying the same thing.
     */
    private static function withinBrokenLinkCap(Connection $connection): bool
    {
        $cap = (int)Configure::read('Feedback.brokenLinkCap', 50);
        if ($cap <= 0) {
            return true;
        }

        $recent = $connection->selectQuery()
            ->select(fn(SelectQuery $q) => ['n' => $q->func()->count('*')])
            ->from('feedback_reports')
            ->where([
                'auto_class' => Classifier::BROKEN_LINK,
                'created >=' => self::utcAgo('-1 hour'),
            ], ['created' => 'datetime'])
            ->execute()
            ->fetch('assoc');

        return (int)($recent['n'] ?? 0) < $cap;
    }

    /**
     * A ceiling on *new* auto reports attributable to one account per hour.
     *
     * The broken-link cap above is global, and deduplication is per fingerprint — so neither
     * bounds one signed-in person. Fifty distinct paths are fifty distinct fingerprints and fifty
     * distinct reports, and varying a path costs whoever is doing it nothing. This is the bound on
     * what one account can put on the board.
     *
     * Three things it deliberately does not do:
     *
     * - **It does not touch an occurrence.** Folding into an existing report is the dedupe working,
     *   and it is already bounded per report per user per minute. What is capped here is opening a
     *   *new* row.
     * - **It leaves trusted people alone**, the same as the submission limit and for the same
     *   reason: somebody walking the site looking for what is broken is the use this lane exists
     *   for, and throttling them is the limit working against its own purpose.
     * - **It ignores anonymous requests.** There is no account to attribute them to, and a single
     *   null bucket would mean the sixth logged-out visitor to hit a real crash goes unrecorded.
     *   Those are bounded by the capture scope, the path denylist, the broken-link cap and
     *   withinAnonymousCrashCap().
     */
    private static function withinUserCap(Connection $connection, ?string $userId, mixed $identity): bool
    {
        $cap = (int)Configure::read('Feedback.autoReportsPerUserPerHour', 5);
        if ($cap <= 0 || $userId === null) {
            return true;
        }

        // Asked only once the cap could actually bite: the host's callable is a role lookup, and
        // this runs on a request that is already failing.
        if (Access::isTrusted($identity)) {
            return true;
        }

        $recent = $connection->selectQuery()
            ->select(fn(SelectQuery $q) => ['n' => $q->func()->count('*')])
            ->from('feedback_reports')
            ->where([
                'source' => 'auto',
                'user_id' => $userId,
                'created >=' => self::utcAgo('-1 hour'),
            ], ['created' => 'datetime'])
            ->execute()
            ->fetch('assoc');

        return (int)($recent['n'] ?? 0) < $cap;
    }

    /**
     * A ceiling on distinct crash reports an hour from callers with no session (default 20).
     *
     * A crash is captured for anybody on purpose: a stranger who trips a 500 has found a real fault,
     * and the person who could have reported it is not there. But that lets a caller with no account
     * write rows, and only identical crashes fold together, so each distinct anonymous fault is a
     * new report. Signed-in crashes are bounded per account by withinUserCap() instead.
     */
    private static function withinAnonymousCrashCap(Connection $connection): bool
    {
        $cap = (int)Configure::read('Feedback.anonymousCrashesPerHour', 20);
        if ($cap <= 0) {
            return true;
        }

        $recent = $connection->selectQuery()
            ->select(fn(SelectQuery $q) => ['n' => $q->func()->count('*')])
            ->from('feedback_reports')
            ->where([
                'source' => 'auto',
                'auto_class' => Classifier::CRASH,
                'user_id IS' => null,
                'created >=' => self::utcAgo('-1 hour'),
            ], ['created' => 'datetime'])
            ->execute()
            ->fetch('assoc');

        return (int)($recent['n'] ?? 0) < $cap;
    }

    /**
     * A ceiling on new reports the host files through system() an hour (default 20).
     *
     * The host decides what is worth filing, and the subjects it names are its own provider's
     * references, so in practice the fingerprint bounds these. But a host bug that names a fresh
     * subject every time -- a timestamp, a request id -- would open a report per call, and nothing
     * else stands in the way: there is no account to count against.
     */
    private static function withinSystemCap(Connection $connection): bool
    {
        $cap = (int)Configure::read('Feedback.systemReportsPerHour', 20);
        if ($cap <= 0) {
            return true;
        }

        $recent = $connection->selectQuery()
            ->select(fn(SelectQuery $q) => ['n' => $q->func()->count('*')])
            ->from('feedback_reports')
            ->where([
                'source' => 'auto',
                'auto_class IN' => Classifier::SYSTEM,
                'created >=' => self::utcAgo('-1 hour'),
            ], ['created' => 'datetime'])
            ->execute()
            ->fetch('assoc');

        return (int)($recent['n'] ?? 0) < $cap;
    }

    /**
     * The start of a window ending now, as the UTC string the columns it is compared with hold.
     *
     * `occurred_at` and `created` are written as UTC (see record()). PHP's default timezone is the
     * club's, so `date('Y-m-d H:i:s', strtotime('-1 minute'))` -- what the two older limits used --
     * was a club-time string compared with UTC values: in Halifax every window reached three or
     * four hours back, and a repeat occurrence half an hour later went uncounted.
     */
    private static function utcAgo(string $offset): string
    {
        return (new DateTime($offset))->setTimezone('UTC')->format('Y-m-d H:i:s');
    }

    /**
     * The fallback when the database cannot be written to — including when the database is the
     * thing that broke, which is exactly when the record matters most.
     */
    private static function toLog(array $row, array $occurrence): void
    {
        try {
            $path = (defined('LOGS') ? LOGS : sys_get_temp_dir() . DIRECTORY_SEPARATOR) . 'feedback-capture.log';
            $line = json_encode(
                ['report' => $row, 'occurrence' => $occurrence],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
            );
            if ($line !== false) {
                file_put_contents($path, $line . "\n", FILE_APPEND | LOCK_EX);
            }
        } catch (Throwable) {
            // Nothing left to try.
        }
    }

    private static function title(
        string $class,
        Throwable $exception,
        ?ServerRequest $request,
        ?string $route,
    ): string {
        $where = self::where($request, $route);

        $title = match ($class) {
            Classifier::CRASH => sprintf('%s in %s', self::shortClass($exception), $where ?: 'the application'),
            Classifier::BLOCKED => sprintf('Action refused at %s', $where ?: 'the application'),
            default => sprintf('Dead link to %s', $where ?: 'an unknown page'),
        };

        return mb_substr($title, 0, 200);
    }

    /**
     * The one sentence a person reads first.
     *
     * Written in plain language rather than as a dump: the exception is on the record already, and
     * whoever opens this in triage wants to know what happened before they want the class name.
     */
    private static function summary(string $class, Throwable $exception, ?ServerRequest $request): string
    {
        $where = $request !== null ? $request->getUri()->getPath() : __d('feedback', 'an unknown page');
        $referer = $request !== null ? (string)parse_url($request->getHeaderLine('Referer'), PHP_URL_PATH) : '';

        return match ($class) {
            Classifier::CRASH => __d(
                'feedback',
                'The application stopped with an error on {0}. This report was recorded '
                    . 'automatically; nobody has said yet what they were trying to do.',
                $where,
            ),
            Classifier::BLOCKED => __d(
                'feedback',
                'Somebody was refused an action on {0}. Either they were offered something they '
                    . 'cannot use, or a protection misfired — a session left open in another tab '
                    . 'is the usual cause.',
                $where,
            ),
            default => $referer !== ''
                ? __d('feedback', 'A link on {0} points to {1}, which does not exist.', $referer, $where)
                : __d('feedback', 'Somebody reached {0}, which does not exist.', $where),
        };
    }

    /**
     * What to name in a headline, which is not the same question as what to store.
     *
     * The path arrives from the browser and is therefore somebody's text. Spelled into a title it
     * becomes a sentence on the triage board with the application's own voice behind it —
     * `Dead link to /Your account is suspended, call 555-0100` reads as something Open Swim Club is saying.
     * The raw path is kept, in `page_url`, where it is evidence rather than prose.
     *
     * So the route answers whenever a real-looking one matched: it names a controller and an action,
     * and it is what somebody greps for. A request that routed nowhere — or that only routed
     * because of `fallbacks()`, see self::ROUTE_SHAPE — has nothing but its path, and that is
     * normalised instead.
     *
     * `page_route` still stores whatever parsed, shape or no shape. There it is evidence too.
     */
    private static function where(?ServerRequest $request, ?string $route): string
    {
        if ($route !== null && preg_match(self::ROUTE_SHAPE, $route) === 1) {
            return $route;
        }

        return $request !== null ? self::normalisePath($request->getUri()->getPath()) : '';
    }

    /**
     * A path reduced to the shape of a path.
     *
     * Digits collapse because they are ids rather than vocabulary — `/meets/4172/results` and
     * `/meets/9/results` are one screen and should read as one headline. Everything outside a
     * conservative path alphabet becomes a single dash: spaces, quotes, punctuation and non-ASCII
     * are all how prose gets into a URL. What is left is capped short, because length is the other
     * half of writing a sentence in a title.
     *
     * Percent-escapes go first, before the digits. `getUri()->getPath()` hands them back encoded,
     * and collapsing digits on `Call%20555` reads the `20` of the escape as an id and leaves
     * `Call%{n}{n}` — the escape has to stop being one before anything else looks at the string.
     */
    private static function normalisePath(string $path): string
    {
        $path = (string)parse_url($path, PHP_URL_PATH);
        if ($path === '') {
            return '';
        }

        $path = (string)preg_replace('/%[0-9A-Fa-f]{2}/', '-', $path);
        $path = (string)preg_replace('/\d+/', '{n}', $path);
        $path = (string)preg_replace('#[^A-Za-z0-9/{}._-]+#', '-', $path);
        $path = (string)preg_replace('#-{2,}#', '-', $path);
        $path = (string)preg_replace('#/{2,}#', '/', $path);
        $path = rtrim($path, '/-');
        if ($path === '') {
            return '/';
        }

        return mb_strlen($path) <= self::PATH_HEADLINE_MAX
            ? $path
            : rtrim(mb_substr($path, 0, self::PATH_HEADLINE_MAX), '/-') . '…';
    }

    private static function shortClass(Throwable $exception): string
    {
        $parts = explode('\\', $exception::class);

        return (string)end($parts);
    }
}
