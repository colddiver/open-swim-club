<?php
declare(strict_types=1);

namespace Feedback\Controller;

use Cake\Controller\Exception\FormProtectionException;
use Cake\Core\Configure;
use Cake\Database\Exception\DatabaseException;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\InvalidCsrfTokenException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Exception\UnauthorizedException;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Feedback\Service\AboutLink;
use Feedback\Service\Access;
use Feedback\Service\BrowserLog;
use Feedback\Service\Notifier;
use Feedback\Service\PageContext;
use Feedback\Service\ReportAnnouncer;
use Feedback\Service\Roles;
use Feedback\Service\ScreenshotStore;
use Feedback\Service\Scrubber;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;
use Throwable;

/**
 * Reporting a problem, and reading what you have reported.
 *
 * The triage side lives in {@see \Feedback\Controller\TriageController}. This one is for everybody.
 */
class ReportsController extends FeedbackAppController
{
    /**
     * Which extra fields each kind asks for.
     *
     * The list is here rather than in the template because it is also what `add()` accepts: a field
     * a kind does not ask for is a field it cannot be posted, which keeps a `bug`'s `suggested_text`
     * from arriving full of something nobody will ever read.
     *
     * @var array<string, list<string>>
     */
    public const KIND_FIELDS = [
        'bug' => ['expected', 'steps'],
        'translation' => ['current_text', 'suggested_text'],
        'enhancement' => ['benefit'],
        'feature' => ['benefit'],
    ];

    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);

        // Reporting is for signed-in people. The plugin has no anonymous path — see the README's
        // "What is deliberately not here" — so an unauthenticated request is a routing accident,
        // not a use case.
        if (!$this->request->getAttribute('identity')) {
            throw new ForbiddenException(__d('feedback', 'You must be signed in to report a problem.'));
        }

        $this->set('canTriage', Access::canTriage($this->request->getAttribute('identity')));
    }

    /**
     * "What would you like to do?" — the four kinds, in plain language.
     *
     * A page of its own rather than a radio group above one form, so each kind gets a form that
     * asks only its own questions. A bug and a feature request have almost nothing in common to ask.
     */
    public function choose(): void
    {
        $this->set('context', PageContext::fromTrigger($this->request));
        $this->set('mineCount', $this->fetchTable('Feedback.FeedbackReports')->find()
            ->where(['user_id' => Access::userId($this->request->getAttribute('identity'))])
            ->count());

        $this->set('title', __d('feedback', 'Report a problem or suggest an improvement'));
    }

    /**
     * The form for one kind, and the save.
     */
    public function add(string $kind): ?Response
    {
        if (!isset(self::KIND_FIELDS[$kind])) {
            throw new NotFoundException();
        }

        $reports = $this->fetchTable('Feedback.FeedbackReports');
        $context = PageContext::fromTrigger($this->request);
        $report = $reports->newEmptyEntity();

        if ($this->request->is('post')) {
            if (!$this->withinRateLimit()) {
                $this->Flash->error(__d(
                    'feedback',
                    'You have filed a lot of reports in the last hour. Please wait a little before '
                        . 'filing another — this limit exists to catch a stuck script, not to stop you.',
                ));
            } else {
                $report = $this->buildFromRequest($kind, $context);

                if ($reports->save($report)) {
                    $this->attachScreenshots((int)$report->id);
                    $this->linkToAutomaticReport($report);

                    // The last of the four Notifier call sites. Still a no-op — there is no mailer
                    // — but the moment is here, and a call site is the part that is easy to lose.
                    Notifier::reportCreated($report);

                    /*
                     * And the chat hears about it now rather than on somebody's next run.
                     *
                     * After the save and after the screenshots, so the message describes the report
                     * as it will be read. It cannot fail this request: every outcome inside is a
                     * bool, the timeout is four seconds, and a send that did not happen leaves
                     * `notified_at` unset for `bin/cake feedback notify` to pick up later.
                     */
                    ReportAnnouncer::announce($report);

                    // The reference number is the one thing they may need later, so it gets a page
                    // rather than a flash message on the way somewhere else.
                    return $this->redirect(['action' => 'view', $report->id, '?' => ['new' => 1]]);
                }

                $this->Flash->error(__d('feedback', 'The report could not be saved — see the notes below.'));
            }
        }

        $this->set(compact('report', 'kind', 'context'));
        $this->set('screenshots', ScreenshotStore::enabled() && ScreenshotStore::healthy());
        $this->set('captureKey', BrowserLog::captureKey($this->request));
        $this->set('examples', $this->examplesFor($kind));
        $this->set('title', $this->titleFor($kind));
        $this->crumbs([['title' => $this->titleFor($kind)]]);

        // Explicit: the declared `?Response` makes falling off the end a TypeError under PHP 8,
        // which renders as a 500 on the GET that should simply show the form.
        return null;
    }

    /**
     * Deliberately fail, so the capture can be exercised against a real request.
     *
     * Behind `Feedback.selfTest`, which is off unless a host turns it on — this is a route that
     * exists to break, and one reachable in production would be a gift to somebody bored. It is
     * here rather than in a test because the thing being verified is the *middleware path*: the
     * trap, the event, the connection state. A unit test would prove the listener works when
     * called directly, which was never the part in doubt.
     */
    public function selfTest(string $mode = 'crash'): void
    {
        if (!Configure::read('Feedback.selfTest')) {
            throw new NotFoundException();
        }

        match ($mode) {
            'crash' => throw new RuntimeException('Feedback self-test: a deliberate failure.'),
            'db' => throw new DatabaseException(
                'Feedback self-test: Unknown column \'nope\' in \'field list\'',
            ),
            'csrf' => throw new InvalidCsrfTokenException(),
            'formprotection' => throw new FormProtectionException(),
            'notfound' => throw new NotFoundException(),
            'forbidden' => throw new ForbiddenException(),
            'unauthorized' => throw new UnauthorizedException(),
            default => throw new NotFoundException(),
        };
    }

    /** Everything one person has filed. */
    public function mine(): void
    {
        $userId = Access::userId($this->request->getAttribute('identity'));

        $this->paginate = ['limit' => 25];
        $reports = $this->paginate(
            $this->fetchTable('Feedback.FeedbackReports')->find('mine', userId: (string)$userId),
        );

        $this->set(compact('reports'));
        $this->set('title', __d('feedback', 'My reports'));
        $this->crumbs([['title' => __d('feedback', 'My reports')]]);
    }

    /**
     * What everyone has reported.
     *
     * Open to every signed-in user, and **anonymised**: the reporter is never named, including on
     * your own rows — the badge tells *you* which are yours without telling anybody else.
     *
     * Titles and status only. The narrative stays with the reporter and triage, because people
     * write things in a free-text box they would not post on a noticeboard — a client's name, a
     * colleague's mistake — and a board that published every summary would either leak that or
     * teach people to stop writing it. Both are worse than a list of titles.
     *
     * The point of publishing it at all is to answer "is this already known", which is the question
     * that decides whether somebody bothers reporting the next thing.
     */
    public function board(): void
    {
        $this->paginate = ['limit' => 30];
        $reports = $this->paginate($this->fetchTable('Feedback.FeedbackReports')->find('board'));

        $this->set('reports', $reports);
        $this->set('myId', Access::userId($this->request->getAttribute('identity')));
        $this->set('title', __d('feedback', 'What everyone has reported'));
        $this->crumbs([['title' => __d('feedback', 'What everyone has reported')]]);
    }

    /**
     * One report.
     *
     * The reporter and triagers see everything; nobody else sees this page at all — the public
     * summary lives on the board, which shows titles and status and no narrative.
     */
    public function view(int $id): void
    {
        $report = $this->fetchTable('Feedback.FeedbackReports')->get($id, contain: [
            'FeedbackReportEvents' => ['sort' => ['FeedbackReportEvents.created' => 'ASC']],
            'FeedbackScreenshots',
        ]);

        $identity = $this->request->getAttribute('identity');
        if (!Access::canReadFully($identity, $report)) {
            // Not found rather than forbidden: whether report 412 exists is not something a
            // stranger needs confirmed.
            throw new NotFoundException();
        }

        $canTriage = Access::canTriage($identity);
        $events = array_values(array_filter(
            $report->feedback_report_events ?? [],
            fn($e): bool => $canTriage || (bool)$e->is_visible_to_reporter,
        ));

        $this->set(compact('report', 'events'));
        $this->set('justFiled', (bool)$this->request->getQuery('new'));
        $this->set('title', $report->reference . ' — ' . $report->display_title);
        $this->crumbs([
            ['title' => __d('feedback', 'My reports'), 'url' => ['action' => 'mine']],
            ['title' => $report->reference],
        ]);
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    /**
     * Assemble the entity from the posted form plus everything the browser told us for free.
     *
     * Context is taken from the **query string**, never from the form: a posted `page_route` would
     * be a field the reporter could set, and the whole value of these is that they are observed
     * rather than claimed.
     */
    private function buildFromRequest(string $kind, array $context): EntityInterface
    {
        $reports = $this->fetchTable('Feedback.FeedbackReports');
        $identity = $this->request->getAttribute('identity');

        $fields = array_merge(['title', 'summary'], self::KIND_FIELDS[$kind]);
        $data = [];
        foreach ($fields as $field) {
            $value = trim((string)$this->request->getData($field, ''));
            $data[$field] = $value === '' ? null : $value;
        }

        // "Is this about the page you came from?" — asked because a general suggestion tagged to
        // whatever screen someone happened to be on sends the developer to the wrong file.
        $relevant = $this->request->getData('url_is_relevant') !== '0';

        $report = $reports->newEntity($data + [
            'kind' => $kind,
            'status' => 'new',
            'url_is_relevant' => $relevant,
        ]);

        // The URL is stored even when it is not relevant, flagged rather than discarded: it is weak
        // evidence, and where somebody was when they thought of something is occasionally the clue.
        $report->page_url = $context['page_url'];
        $report->page_route = $relevant ? $context['page_route'] : null;
        $report->page_title = $relevant ? $context['page_title'] : null;
        $report->referer = Scrubber::url($this->request->getHeaderLine('Referer'));

        foreach (PageContext::client($this->request) as $key => $value) {
            $report->set($key, $value);
        }

        // What the page's console and requests showed, when the reporter left it ticked. Posted
        // rather than observed, so BrowserLog takes nothing from it but its shape. Set directly:
        // the column is not in the entity's whitelist, so a raw post cannot reach it.
        if ($this->request->getData('include_browser_log') === '1') {
            $report->set('browser_log', BrowserLog::fromPost($this->request->getData('browser_log')));
        }

        $report->user_id = Access::userId($identity);
        // What the host says they were at this moment -- see Service\Roles. Set directly, like
        // browser_log: it is not in the entity's whitelist, so a posted value cannot reach it.
        $report->set('reporter_roles', Roles::of($identity));
        // Objects rather than formatted strings, so the column type stores UTC -- see
        // config/bootstrap.php for why these columns are singled out.
        $report->first_seen_at = new \Cake\I18n\DateTime();
        $report->last_seen_at = new \Cake\I18n\DateTime();

        return $report;
    }

    /**
     * Store whatever images came with the form.
     *
     * Pasted images arrive as data URLs in a hidden field, uploads as files; both end up as raw
     * bytes and go through the same door. A screenshot that cannot be stored is **not** allowed to
     * fail the report — the words are the valuable part, and losing them because an image was
     * malformed would be the wrong trade.
     */
    private function attachScreenshots(int $reportId): void
    {
        if (!ScreenshotStore::enabled()) {
            return;
        }

        $table = $this->fetchTable('Feedback.FeedbackScreenshots');
        $userId = Access::userId($this->request->getAttribute('identity'));
        $stored = 0;
        $failed = 0;

        foreach ($this->collectImages() as [$bytes, $method]) {
            if ($stored >= 6) {
                break;
            }
            try {
                $meta = ScreenshotStore::put($bytes, $method);
                $table->saveOrFail($table->newEntity($meta + [
                    'report_id' => $reportId,
                    'capture_method' => $method,
                    'created_by' => $userId,
                ]));
                $stored++;
            } catch (Throwable) {
                $failed++;
            }
        }

        if ($failed > 0) {
            $this->Flash->error(__dn(
                'feedback',
                'Your report was saved, but one image could not be attached.',
                'Your report was saved, but {0} images could not be attached.',
                $failed,
                $failed,
            ));
        }
    }

    /**
     * Raw image bytes from the form, however they were provided.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function collectImages(): array
    {
        $images = [];

        foreach ((array)$this->request->getData('pasted') as $dataUrl) {
            if (!is_string($dataUrl) || !preg_match('~^data:image/[a-z]+;base64,~i', $dataUrl)) {
                continue;
            }
            $decoded = base64_decode(substr($dataUrl, strpos($dataUrl, ',') + 1), true);
            if ($decoded !== false && $decoded !== '') {
                $images[] = [$decoded, 'paste'];
            }
        }

        foreach ((array)$this->request->getData('screenshots') as $upload) {
            if (!$upload instanceof UploadedFileInterface) {
                continue;
            }
            if ($upload->getError() !== UPLOAD_ERR_OK) {
                continue;
            }
            $images[] = [(string)$upload->getStream(), 'upload'];
        }

        return $images;
    }

    /**
     * Serve a stored screenshot.
     *
     * Through the application rather than off disk, so access follows the same rule as the report
     * it belongs to. This is the whole reason the files live outside webroot.
     */
    public function screenshot(int $id): Response
    {
        $shot = $this->fetchTable('Feedback.FeedbackScreenshots')->get($id, contain: ['FeedbackReports']);

        if (!Access::canReadFully($this->request->getAttribute('identity'), $shot->feedback_report)) {
            throw new NotFoundException();
        }

        $bytes = ScreenshotStore::get((string)$shot->filename);
        if ($bytes === null) {
            throw new NotFoundException();
        }

        return $this->response
            ->withType((string)$shot->mime_type)
            ->withStringBody($bytes);
    }

    /**
     * Tie a report to the automatic one it is answering.
     *
     * The error page invites the person who hit a failure to say what they were trying to do, and
     * carries `?about=` so their answer can find its way back. Both rows are kept: the automatic one
     * holds the exception and the occurrence count, this one holds the only account of what somebody
     * was doing — and an event on the automatic report points at it, so triage opening either finds
     * the other.
     */
    private function linkToAutomaticReport(EntityInterface $report): void
    {
        $about = AboutLink::read(
            $this->request->getQuery('about'),
            Access::userId($this->request->getAttribute('identity')),
        );
        if ($about === null) {
            return;
        }

        $reports = $this->fetchTable('Feedback.FeedbackReports');
        $auto = $reports->find()
            ->where(['id' => $about, 'source' => 'auto'])
            ->first();
        if ($auto === null) {
            return;
        }

        $report->set('duplicate_of_id', $auto->id);
        $reports->save($report);

        $events = $this->fetchTable('Feedback.FeedbackReportEvents');
        $events->save($events->newEntity([
            'report_id' => $auto->id,
            'event_type' => 'note',
            'note' => __d(
                'feedback',
                'Somebody who hit this described what they were doing — see {0}.',
                $report->get('reference'),
            ),
            'created_by' => Access::userId($this->request->getAttribute('identity')),
        ]));
    }

    /**
     * Bounds a stuck script rather than policing anybody, so the window is generous, the message
     * says as much, and the people who run the club are outside it altogether.
     */
    private function withinRateLimit(): bool
    {
        $max = (int)Configure::read('Feedback.submissionsPerHour', 10);
        if ($max <= 0) {
            return true;
        }

        $identity = $this->request->getAttribute('identity');
        if (Access::isTrusted($identity)) {
            return true;
        }

        $userId = Access::userId($identity);
        if ($userId === null) {
            return true;
        }

        $recent = $this->fetchTable('Feedback.FeedbackReports')->find()
            ->where([
                'user_id' => $userId,
                'source' => 'user',
                // A DateTime, so it binds as the UTC `created` is stored in. A date() string is club
                // time and went through untouched, which made "an hour" four or five.
                'created >=' => DateTime::now()->subHours(1),
            ])
            ->count();

        return $recent < $max;
    }

    private function titleFor(string $kind): string
    {
        return match ($kind) {
            'bug' => __d('feedback', 'Something is broken'),
            'translation' => __d('feedback', 'The wording is wrong'),
            'enhancement' => __d('feedback', 'Something could work better'),
            default => __d('feedback', 'Something is missing'),
        };
    }

    /**
     * The worked before/after shown beside the fields.
     *
     * Generic on purpose — they demonstrate the *shape* of a useful report using only ideas every
     * application has: a page, a field, a value, a button, a list. A host with strong domain
     * vocabulary can replace them wholesale through `Feedback.examples`.
     *
     * @return array{bad: string, good: string, why: string}
     */
    private function examplesFor(string $kind): array
    {
        $configured = Configure::read('Feedback.examples');
        if (is_array($configured) && isset($configured[$kind])) {
            return $configured[$kind];
        }

        return match ($kind) {
            'bug' => [
                'bad' => __d('feedback', 'The dates are wrong.'),
                'good' => __d(
                    'feedback',
                    'On the page I was on, I changed the completion date field to a later date and '
                        . 'pressed Save. The page reloaded and the summary at the top still showed the '
                        . 'old date. I expected the summary to show what I had just saved.',
                ),
                'why' => __d(
                    'feedback',
                    'The second one names the field, what was entered, what was pressed, what appeared, '
                        . 'and what was expected instead. That is enough to reproduce it without asking '
                        . 'you anything.',
                ),
            ],
            'translation' => [
                'bad' => __d('feedback', 'Bad French on this screen.'),
                'good' => __d(
                    'feedback',
                    'The button reads « Soumettre » but it saves a draft rather than submitting. It '
                        . 'should read « Enregistrer le brouillon ».',
                ),
                'why' => __d(
                    'feedback',
                    'Quote the exact wording as it appears. One phrase we can search for is worth more '
                        . 'than a description of where it is.',
                ),
            ],
            'enhancement' => [
                'bad' => __d('feedback', 'This screen is annoying.'),
                'good' => __d(
                    'feedback',
                    'To find one record I have to open each of the four tabs in turn, because I do not '
                        . 'know which one it is in. About ten times a day. A search box that looked '
                        . 'across all four would save the guessing.',
                ),
                'why' => __d(
                    'feedback',
                    'Say what you are doing, how often, and what is slow about it. The frequency is what '
                        . 'decides whether it is worth building.',
                ),
            ],
            default => [
                'bad' => __d('feedback', 'We need reporting.'),
                'good' => __d(
                    'feedback',
                    'Every month I copy figures from three screens into a spreadsheet to send my '
                        . 'manager. If the app could produce that summary itself I would stop '
                        . 'maintaining the spreadsheet.',
                ),
                'why' => __d(
                    'feedback',
                    'Describe the outcome you need and how you manage without it. The workaround usually '
                        . 'shows the simplest thing that would help.',
                ),
            ],
        };
    }
}
