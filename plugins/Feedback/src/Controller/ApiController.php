<?php
declare(strict_types=1);

namespace Feedback\Controller;

use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\Http\Response;
use Cake\ORM\Locator\LocatorAwareTrait;
use Feedback\Model\Entity\FeedbackApiToken;
use Feedback\Model\Entity\FeedbackReport;
use Feedback\Service\Access;
use Feedback\Service\AgentBrief;
use Feedback\Service\ApiAuth;
use Feedback\Service\ApiScopes;
use Feedback\Service\MsgidResolver;
use Feedback\Service\Roles;
use Feedback\Service\Scrubber;
use Feedback\Service\Triage;
use Feedback\Service\TriageOutcome;
use Throwable;

/**
 * What a build or a deployment talks to.
 *
 * ## Why this extends Cake's controller and not the host's
 *
 * Every other controller in this plugin extends `FeedbackAppController`, which reaches into the
 * host for the theme, the form templates and the page chrome — a deliberate, single point of
 * coupling. None of that means anything here: there is no page, no language switch and no
 * breadcrumb, and inheriting the host's `initialize()` would run WetKit's view setup and language
 * detection for a request that renders JSON. So this one is plain, and the plugin's API has no
 * coupling to its host at all.
 *
 * ## Closing the loop
 *
 * The endpoint that matters is `released`. A fix lands, the deployment runs, and the report moves
 * to `released` with a note naming the version — which is the moment `Notifier::statusChanged()`
 * fires and the person who reported it hears back. That last step is the one that gets skipped
 * when it is somebody's job to remember, and it is why the rest of this exists.
 *
 * ## Idempotent on purpose
 *
 * Asking for a state the report is already in answers 200, not an error. A pipeline step that runs
 * twice — a retry, a re-run of a failed deploy job — has not done anything wrong, and a red build
 * for succeeding twice teaches people to ignore the red.
 */
class ApiController extends Controller
{
    use LocatorAwareTrait;

    /** Minutes `activity` looks back over when the caller does not say. */
    private const ACTIVITY_WINDOW = 10;

    /**
     * No components, no view, no chrome.
     */
    public function initialize(): void
    {
        parent::initialize();

        // Every action answers JSON by hand. `JsonView` through the view builder would replace the
        // builder's class for the whole request, which has cost this application a 500 before —
        // see TriageController::json().
        $this->request->allowMethod(['get', 'post']);
    }

    /**
     * GET /feedback/api/reports/{ref}
     */
    public function view(string $ref): Response
    {
        $token = $this->authorise(ApiScopes::REPORTS_READ, $error);
        if ($token === null) {
            return $error;
        }

        $report = $this->report($ref);
        if ($report === null) {
            return $this->fail(404, 'no_such_report', __d('feedback', 'No report with that reference.'));
        }

        return $this->ok(['report' => $this->describe($report)]);
    }

    /**
     * GET /feedback/api/reports/{ref}/brief
     *
     * The same brief the triage screen prints, for a caller that is going to fix the thing rather
     * than merely file it somewhere. `view` answers the fields a pipeline routes on; this answers
     * the context an agent needs to start work — the four form answers, the route, the failure the
     * application recorded and where to start looking.
     *
     * Same scope as `view`, deliberately. It is the same audience and the same act — reading a
     * report — and a scope per payload shape would mean every token that can read a report also
     * has to be granted the right to read it properly.
     */
    public function brief(string $ref): Response
    {
        $token = $this->authorise(ApiScopes::REPORTS_READ, $error);
        if ($token === null) {
            return $error;
        }

        // With the occurrences' roles, and nothing else of them, so the brief tallies who hit it
        // exactly as the triage screen's copy does.
        $report = $this->report($ref, withOccurrenceRoles: true);
        if ($report === null) {
            return $this->fail(404, 'no_such_report', __d('feedback', 'No report with that reference.'));
        }

        return $this->ok(['brief' => $this->briefPayload($report)]);
    }

    /**
     * POST /feedback/api/reports/{ref}/status
     *
     * The general move. `note` is the sentence a closing status is refused without. `decline_reason`
     * says which kind of no a decline is: optional, one of `FeedbackReportsTable::DECLINE_REASONS`,
     * and kept for `declined` only.
     */
    public function status(string $ref): Response
    {
        $token = $this->authorise(ApiScopes::REPORTS_STATUS, $error);
        if ($token === null) {
            return $error;
        }

        $report = $this->report($ref);
        if ($report === null) {
            return $this->fail(404, 'no_such_report', __d('feedback', 'No report with that reference.'));
        }

        $changes = ['status' => (string)$this->body('status')];
        $reason = (string)$this->body('decline_reason');
        if ($reason !== '') {
            $changes['decline_reason'] = $reason;
        }

        return $this->applyAndAnswer($report, $token, $changes);
    }

    /**
     * POST /feedback/api/reports/{ref}/released
     *
     * The loop-closer, and a separate endpoint rather than a `status=released` special case so the
     * deployment reads as what it is. `version` is folded into the note because "fixed in 1.4.2" is
     * the sentence the reporter wants and there is nowhere better to put it.
     */
    public function released(string $ref): Response
    {
        $token = $this->authorise(ApiScopes::REPORTS_STATUS, $error);
        if ($token === null) {
            return $error;
        }

        $report = $this->report($ref);
        if ($report === null) {
            return $this->fail(404, 'no_such_report', __d('feedback', 'No report with that reference.'));
        }

        $note = trim((string)$this->body('note'));

        // The version is recorded as itself and phrased when the history is read, in the reader's
        // language. Written into the note here it was always English: this call has no reader.
        $changes = ['status' => 'released', 'release_version' => trim((string)$this->body('version'))];
        $resolution = trim((string)$this->body('resolution'));
        if ($resolution !== '' && $token->allows(ApiScopes::REPORTS_RESOLUTION)) {
            $changes['resolution'] = $resolution;
        }

        // The note rides on the release; it does not manufacture one. Without this, a retried
        // deployment job finds the report already released, makes no status change, and the
        // note falls through to Triage's "a note on its own is a reply to the reporter" rule —
        // so every re-run posts another identical "Fixed in 1.4.2" and emails the reporter
        // again. Idempotence has to hold for what the call *says*, not only for what it sets.
        if ($report->status === 'released') {
            $note = '';
        }

        // Released is the one status a reporter is unambiguously waiting for, so the note goes to
        // them whatever `internal` says.
        return $this->applyAndAnswer($report, $token, $changes, $note, false);
    }

    /**
     * POST /feedback/api/reports/{ref}/note
     */
    public function note(string $ref): Response
    {
        $token = $this->authorise(ApiScopes::REPORTS_NOTE, $error);
        if ($token === null) {
            return $error;
        }

        $report = $this->report($ref);
        if ($report === null) {
            return $this->fail(404, 'no_such_report', __d('feedback', 'No report with that reference.'));
        }

        $note = trim((string)$this->body('note'));
        if ($note === '') {
            return $this->fail(400, 'empty_note', __d('feedback', 'A note needs something in it.'));
        }

        return $this->applyAndAnswer($report, $token, [], $note, (bool)$this->body('internal'));
    }

    /**
     * GET /feedback/api/activity
     *
     * How many signed-in people have done something in the last `minutes` (default 10, 1 to 60),
     * so a deployment can hold off while somebody is mid-registration.
     *
     * A count and nothing else. The plugin does not know what a user is: the host answers through
     * `Feedback.activeUsers`, a callable taking the window in minutes and returning an int, and a
     * host that has not wired one gets 404 `not_configured` rather than a zero that reads as "go".
     * For the same reason a callable that throws is a 500, never a zero.
     *
     * The window stops at 60 because that is as far as a signed-in session lasts idle in Open Swim Club;
     * past it the count would include people who are no longer signed in.
     */
    public function activity(): Response
    {
        $token = $this->authorise(ApiScopes::ACTIVITY_READ, $error);
        if ($token === null) {
            return $error;
        }

        $counter = Configure::read('Feedback.activeUsers');
        if (!is_callable($counter)) {
            return $this->fail(
                404,
                'not_configured',
                __d('feedback', 'This application does not report activity.'),
            );
        }

        $minutes = (int)($this->request->getQuery('minutes') ?? self::ACTIVITY_WINDOW);
        $minutes = max(1, min(60, $minutes));

        try {
            $count = (int)$counter($minutes);
        } catch (Throwable $e) {
            Log::error('Feedback API could not count active users: ' . $e->getMessage(), ['exception' => $e]);

            return $this->fail(500, 'count_failed', __d('feedback', 'The activity count could not be taken.'));
        }

        return $this->ok(['activity' => [
            'window_minutes' => $minutes,
            'authenticated' => max(0, $count),
            'as_of' => DateTime::now('UTC')->format('Y-m-d\TH:i:s\Z'),
        ]]);
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    /**
     * Run the change and turn the outcome into a response.
     *
     * @param array<string, mixed> $changes
     */
    private function applyAndAnswer(
        FeedbackReport $report,
        FeedbackApiToken $token,
        array $changes,
        ?string $note = null,
        ?bool $internal = null,
    ): Response {
        $note ??= trim((string)$this->body('note'));
        $internal ??= (bool)$this->body('internal');

        // The trail says which machine did it. `created_by` is a soft reference to whatever the
        // host calls a user, so a token name in it is honest rather than a broken join.
        $actor = 'token:' . $token->name;

        $outcome = (new Triage())->apply($report, $changes, $note, $internal, $actor);

        if ($outcome->code === TriageOutcome::UNKNOWN_STATUS) {
            return $this->fail(400, 'unknown_status', (string)$outcome->message);
        }
        if ($outcome->code === TriageOutcome::UNKNOWN_DECLINE_REASON) {
            return $this->fail(422, 'unknown_decline_reason', (string)$outcome->message);
        }
        if ($outcome->code === TriageOutcome::NEEDS_REASON) {
            return $this->fail(422, 'needs_reason', (string)$outcome->message);
        }
        if ($outcome->code === TriageOutcome::SAVE_FAILED) {
            return $this->fail(500, 'save_failed', (string)$outcome->message);
        }

        // UNCHANGED answers 200 alongside APPLIED — see the class note on idempotence. `changed`
        // tells a caller that cares which of the two it was.
        return $this->ok([
            'changed' => $outcome->ok(),
            'events' => $outcome->events,
            'report' => $this->describe($this->report((string)$report->id) ?? $report),
        ]);
    }

    /**
     * Any address under /feedback/api/ that no endpoint answers.
     *
     * Answered before any token is looked at: the address is wrong whoever is asking, and that is
     * all the caller needs to hear. The method is named because a GET on a POST route lands here.
     */
    public function notFound(): Response
    {
        return $this->fail(
            404,
            'not_found',
            __d('feedback', 'No API endpoint answers {0} {1}.', $this->request->getMethod(), $this->request->getPath()),
        );
    }

    /**
     * The token behind this request, or null with `$error` set to the response to return.
     */
    private function authorise(string $scope, ?Response &$error): ?FeedbackApiToken
    {
        $error = null;
        $token = ApiAuth::token($this->request, $failure);

        if ($token === null) {
            $error = $this->fail(
                401,
                (string)$failure,
                $failure === ApiAuth::NO_TOKEN
                    ? __d('feedback', 'This needs an Authorization: Bearer header.')
                    : __d('feedback', 'That token is not one this application will accept.'),
            );

            return null;
        }

        if (!$token->allows($scope)) {
            $error = $this->fail(
                403,
                'out_of_scope',
                __d('feedback', 'That token does not carry {0}.', $scope),
            );

            return null;
        }

        return $token;
    }

    /**
     * Find a report by `FB-0412` or by `412`.
     *
     * The reference is what `AgentBrief` prints and what a person quotes, so it is what a commit
     * message or a branch name will carry — and it is only a formatting of the id.
     */
    private function report(string $ref, bool $withOccurrenceRoles = false): ?FeedbackReport
    {
        $ref = trim($ref);
        if (preg_match('/^(?:FB-)?0*(\d+)$/i', $ref, $m) !== 1) {
            return null;
        }

        $query = $this->fetchTable('Feedback.FeedbackReports')
            ->find()
            ->where(['FeedbackReports.id' => (int)$m[1]]);
        if ($withOccurrenceRoles) {
            // Only the roles: an occurrence also carries a user id and a URL, and neither leaves.
            $query->contain('FeedbackReportOccurrences', fn($q) => $q->select([
                'FeedbackReportOccurrences.id',
                'FeedbackReportOccurrences.report_id',
                'FeedbackReportOccurrences.user_roles',
            ]));
        }

        /** @var \Feedback\Model\Entity\FeedbackReport|null $report */
        $report = $query->first();

        return $report;
    }

    /**
     * What a caller is told about a report.
     *
     * Deliberately not the whole row. No screenshots and no reporter identity — a credential that
     * lives in a CI variable should not be able to read those, and leaving them out here means no
     * scope can ever be misread as granting them.
     *
     * No stack trace either, but for a different reason and only here: this payload is what a
     * pipeline routes on, and the failure belongs in the document written for somebody about to fix
     * it. That is {@see brief()}, which the same scope reaches.
     *
     * ## Provenance, without a name
     *
     * `source`, `auto_class` and `reporter_can_triage` say where a report came from, which is what
     * a pipeline needs to decide how to treat it: a crash the application filed about itself is
     * not the same thing as a member typing out what went wrong, and neither is a committee
     * member's own note to the queue.
     *
     * The last of those is a boolean *derived* from the reporter, not a fact *about* them. It says
     * whether whoever filed this could have triaged it themselves; it does not say who they are,
     * and there is still no name, no id and no address anywhere in this payload. Resolving the
     * reporter is the host's job — see `Access::canTriageUserId()` — so this stays a question the
     * plugin can ask without knowing what a user is.
     *
     * `reporter_roles` is the other half of that: the labels the host's `Feedback.userRoles` gave
     * when the report was filed (`["coach", "member"]`), recorded then rather than resolved now,
     * and empty when nothing was recorded. Labels describe a kind of person, not a person.
     *
     * @return array<string, mixed>
     */
    private function describe(FeedbackReport $report): array
    {
        return [
            'reference' => $report->reference,
            'id' => (int)$report->id,
            'kind' => $report->kind,
            'source' => $report->source,
            // Only meaningful for a report that filed itself. A stray class on a person's report
            // is a data error, and answering it would invite a caller to switch on it.
            'auto_class' => $report->isAutomatic() ? $report->auto_class : null,
            'reporter_can_triage' => Access::canTriageUserId($report->user_id),
            // What the host said they were when it was filed — labels, not a name. See Roles.
            'reporter_roles' => Roles::decode($report->reporter_roles),
            'status' => $report->status,
            'priority' => $report->priority,
            // Written by people, who put addresses in them.
            'title' => Scrubber::addresses($report->title),
            'decline_reason' => Scrubber::addresses($report->decline_reason),
            'resolution' => Scrubber::addresses($report->resolution),
            'is_closed' => (bool)$report->is_closed,
            'page_route' => $report->page_route,
            'created' => $report->created?->jsonSerialize(),
        ];
    }

    /**
     * The brief, as a caller reads it.
     *
     * ## Why the Markdown and not a field per section
     *
     * The brief is one document, and its shape is an argument: the trust notice, then what a
     * stranger typed, then what the application observed, in that order. Handing back the parts and
     * letting a caller reassemble them is handing back the argument's pieces and hoping — and the
     * first caller to concatenate them in its own order loses the one property {@see AgentBrief}
     * exists to hold. `trust_notice` is repeated as a field only so a caller can find the sentence
     * without parsing for it; it is already in `markdown`, verbatim and in place.
     *
     * `likely_files` is the exception, because it is the one part of the brief a machine acts on
     * rather than reads: it is a list of paths, and a caller that opens them should not have to
     * scrape them back out of a Markdown list.
     *
     * ## What is not in here
     *
     * No screenshots — {@see ApiScopes} says why no scope reaches them — and no reporter. The
     * brief has never named one: it carries what somebody typed, never who typed it.
     *
     * Addresses are taken out on the way past. Unlike `describe()`, whose every field is one this
     * plugin chose, most of this is free prose, and an address arrives in free prose without anyone
     * deciding to put it there — a reporter leaving theirs for a reply, an exception message naming
     * the account that broke. The triage screen still shows what was typed; a token in a CI
     * variable does not need it to fix the bug. See {@see Scrubber::addresses()}.
     *
     * @return array<string, mixed>
     */
    private function briefPayload(FeedbackReport $report): array
    {
        $likely = [];
        foreach (AgentBrief::likelyFiles($report) as $path => $why) {
            $likely[] = ['path' => (string)Scrubber::addresses($path), 'why' => $why];
        }

        return [
            'reference' => $report->reference,
            'id' => (int)$report->id,
            'format' => 'markdown',
            'trust_notice' => AgentBrief::TRUST_NOTICE,
            'markdown' => (string)Scrubber::addresses(
                AgentBrief::render($report, MsgidResolver::hint(MsgidResolver::forReport($report))),
            ),
            'likely_files' => $likely,
        ];
    }

    /** A field from a JSON body or a form post, whichever arrived. */
    private function body(string $key): mixed
    {
        return $this->request->getData($key);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function ok(array $payload): Response
    {
        return $this->json(200, ['ok' => true] + $payload);
    }

    private function fail(int $status, string $code, string $message): Response
    {
        return $this->json($status, ['ok' => false, 'error' => $code, 'message' => $message]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function json(int $status, array $payload): Response
    {
        return $this->response
            ->withStatus($status)
            ->withType('application/json')
            ->withStringBody((string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
