<?php
declare(strict_types=1);

namespace Feedback\Controller;

use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Response;
use Feedback\Model\Table\FeedbackReportsTable;
use Feedback\Service\Access;
use Feedback\Service\AgentBrief;
use Feedback\Service\MsgidResolver;
use Feedback\Service\Triage;
use Feedback\Service\TriageOutcome;
use Throwable;

/**
 * Triage: reading what came in, and answering it.
 *
 * ## Why this is not an `Admin`-prefixed controller
 *
 * It was, briefly. Two things went wrong with it, and both are structural rather than incidental.
 *
 * A prefixed page changes how every *relative* URL on it is built, because CakePHP inherits the
 * current prefix into any URL array that does not say otherwise — so every piece of host chrome
 * that does not pin `prefix => false` brings the page down with a MissingRouteException. And in a
 * host that ends its `/admin` scope with `fallbacks()`, as Open Swim Club does, `/admin/feedback` matches
 * that fallback as `Admin::feedback` and never reaches this plugin at all.
 *
 * Gating on the controller name costs exactly one permission rule, the same as the prefix did, and
 * removes both problems. The plugin owns one contiguous URL space, `/feedback`, and the admin menu
 * links to it.
 *
 * Two things here are deliberate rather than incidental.
 *
 * **The list does not open on the newest report.** It opens on new work, most-affected first,
 * because the thing forty people hit this morning matters more than the most recent single-user
 * suggestion — and a queue sorted by arrival time trains people to work the top of it.
 *
 * **Every change writes an event.** A status that moved with no record of who moved it or why is
 * an argument waiting to happen, and `declined` without a reason is the specific case a reporter
 * will ask about.
 */
class TriageController extends FeedbackAppController
{
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);

        // Checked here as well as in config/permissions.php. The permission rule stops the URL
        // being routed; this stops the controller doing anything if the host ever wires the two
        // differently, which is the kind of drift nobody notices until it matters.
        if (!Access::canTriage($this->request->getAttribute('identity'))) {
            throw new ForbiddenException(__d('feedback', 'You do not have access to feedback triage.'));
        }

        // Triage is an administration screen and is reached from the administration sidebar, so it
        // wears the administration layout. The host picks a layout from the route prefix and these
        // routes have none — see FeedbackAppController for the whole of that reasoning.
        $this->viewBuilder()->setLayout('settings');

        $this->set('canTriage', true);
    }

    /**
     * Mark several reports released, which is what a deployment does to a pile of them at once.
     *
     * Releasing is the one status change that happens to a *set*. The others are judgements about
     * one report -- this is a duplicate, that is not reproducible -- and are made while reading it.
     * "Released" is made about a version: a deploy goes out and everything that was fixed in it is
     * released, all at the same moment, and opening fifteen reports to say so one at a time is
     * work the deploy already did.
     *
     * Safe to do in bulk precisely because it asks for nothing. A decline, a duplicate or a
     * cannot-reproduce is refused by {@see self::answer()} without a sentence explaining it, since
     * the reporter will read that sentence; released explains itself. A note may still be attached
     * and goes to everybody in the set -- the version number usually.
     *
     * Each report gets its own event and its own notification, because the history is per report
     * and "who released this" must answer the same way whether it was released alone or with
     * fourteen others.
     */
    public function release(): Response
    {
        $this->request->allowMethod('post');

        $back = ['action' => 'index', '?' => array_filter([
            'q' => (string)$this->request->getData('q'),
            'kind' => (string)$this->request->getData('kind'),
            'status' => (string)$this->request->getData('status'),
            // The quick filters too, or releasing from "Crashes" landed on the whole queue.
            'auto_class' => (string)$this->request->getData('auto_class'),
            'priority' => (string)$this->request->getData('priority'),
            'show' => (string)$this->request->getData('show'),
        ])];

        $ids = array_values(array_unique(array_filter(
            array_map('intval', (array)$this->request->getData('ids')),
        )));
        if (!$ids) {
            $this->Flash->error(__d('feedback', 'Tick the reports that went out.'));

            return $this->redirect($back);
        }

        $reports = $this->fetchTable('Feedback.FeedbackReports');
        $actor = Access::userId($this->request->getAttribute('identity'));
        $note = trim((string)$this->request->getData('note'));
        $internal = $this->request->getData('internal') !== null;
        $triage = new Triage();

        $released = 0;
        $already = 0;
        /** @var \Feedback\Model\Entity\FeedbackReport $report */
        foreach ($reports->find()->where(['FeedbackReports.id IN' => $ids])->all() as $report) {
            // One call per report, deliberately. The history is per report, so "who released
            // this" has to answer the same way whether it went out alone or with fourteen
            // others — and the service is what guarantees a bulk release and a single one
            // leave the same trail behind.
            $outcome = $triage->apply($report, ['status' => 'released'], $note, $internal, $actor);

            if ($outcome->ok()) {
                $released++;
            } elseif ($outcome->code === TriageOutcome::UNCHANGED) {
                $already++;
            }
        }

        if ($released > 0) {
            $this->Flash->success(__dn(
                'feedback',
                'One report is now released.',
                '{0} reports are now released.',
                $released,
                $released,
            ));
        }
        if ($already > 0) {
            $this->Flash->error(__dn(
                'feedback',
                'One was already released and was left alone.',
                '{0} were already released and were left alone.',
                $already,
                $already,
            ));
        }
        if ($released === 0 && $already === 0) {
            $this->Flash->error(__d('feedback', 'Nothing changed.'));
        }

        return $this->redirect($back);
    }

    /**
     * The queue.
     */
    public function index(): void
    {
        $reports = $this->fetchTable('Feedback.FeedbackReports');
        $query = $reports->find();

        $filters = [
            'status' => (string)$this->request->getQuery('status', ''),
            'kind' => (string)$this->request->getQuery('kind', ''),
            'auto_class' => (string)$this->request->getQuery('auto_class', ''),
            'priority' => (string)$this->request->getQuery('priority', ''),
        ];
        foreach ($filters as $field => $value) {
            if ($value !== '') {
                $query->where(['FeedbackReports.' . $field => $value]);
            }
        }

        $q = trim((string)$this->request->getQuery('q', ''));
        if ($q !== '') {
            // The reference is what people quote — "have a look at FB-412" — so a bare number or a
            // full reference both find it, alongside the free-text search.
            $conditions = [
                'FeedbackReports.title LIKE' => '%' . $q . '%',
                'FeedbackReports.summary LIKE' => '%' . $q . '%',
                'FeedbackReports.page_url LIKE' => '%' . $q . '%',
                'FeedbackReports.page_route LIKE' => '%' . $q . '%',
            ];
            if (preg_match('/^(?:FB-)?0*(\d+)$/i', $q, $m)) {
                $conditions['FeedbackReports.id'] = (int)$m[1];
            }
            $query->where(['OR' => $conditions]);
        }

        // "Open" is the default view: a triage screen whose first screenful is last year's closed
        // reports is a screen nobody opens twice.
        if ($this->request->getQuery('show') !== 'all' && $filters['status'] === '') {
            $query->where(['FeedbackReports.status NOT IN' => FeedbackReportsTable::CLOSED_STATUSES]);
        }

        $new = $query->expr()
            ->case()
            ->when(['FeedbackReports.status' => 'new'])
            ->then(0)
            ->else(1);

        $query->orderByAsc($new)
            ->orderByDesc('FeedbackReports.affected_users')
            ->orderByDesc('FeedbackReports.created');

        $this->paginate = ['limit' => 40];
        $this->set('reports', $this->paginate($query));
        $this->set('filters', $filters + ['q' => $q, 'show' => (string)$this->request->getQuery('show', '')]);
        $this->set('counts', $this->queueCounts());
        $this->set('title', __d('feedback', 'Feedback & bug reports'));
        $this->crumbs([['title' => __d('feedback', 'Triage')]]);
    }

    /**
     * One report, with everything known about it and the controls to answer it.
     */
    public function view(int $id): ?Response
    {
        $report = $this->fetchTable('Feedback.FeedbackReports')->get($id, contain: [
            'FeedbackReportEvents' => ['sort' => ['FeedbackReportEvents.created' => 'ASC']],
            'FeedbackReportOccurrences' => ['sort' => ['FeedbackReportOccurrences.occurred_at' => 'DESC']],
            'FeedbackScreenshots',
            'DuplicateOf',
        ]);

        // A reported phrase can often be resolved straight back to the translation key it came
        // from, which turns "the French is wrong here" into a file and a one-line change.
        $msgidHits = MsgidResolver::forReport($report);

        $brief = AgentBrief::render($report, MsgidResolver::hint($msgidHits));

        // `?format=md` hands back the same brief as plain text, so a batch of reports can be piped
        // to an agent without anybody scraping HTML out of this page.
        if ($this->request->getQuery('format') === 'md') {
            return $this->response
                ->withType('text/plain')
                ->withStringBody($brief);
        }

        $this->set(compact('report', 'brief', 'msgidHits'));
        $this->set('reporter', $this->reporterName($report->user_id));
        $this->set('title', $report->reference . ' — ' . $report->display_title);
        // Feedback › Triage › FB-0019 — the way back to the queue, at the top of the page where
        // people look for it rather than at the bottom of a long one.
        $this->crumbs([$this->triageCrumb(), ['title' => $report->reference]]);

        return null;
    }

    /**
     * Apply a triage decision — the one action behind every control in the side panel.
     *
     * One action for every change rather than one per verb: they all end in the same place — write
     * the field, write the event — and splitting them would mean four routes that must agree about
     * what an event looks like.
     */
    public function answer(int $id): Response
    {
        $this->request->allowMethod('post');

        $reports = $this->fetchTable('Feedback.FeedbackReports');
        /** @var \Feedback\Model\Entity\FeedbackReport $report */
        $report = $reports->get($id);

        $outcome = (new Triage())->apply(
            $report,
            [
                'status' => (string)$this->request->getData('status', ''),
                'priority' => (string)$this->request->getData('priority', ''),
                'decline_reason' => (string)$this->request->getData('decline_reason', ''),
                'public_title' => (string)$this->request->getData('public_title', ''),
                'is_public' => $this->request->getData('is_public') !== null,
            ],
            (string)$this->request->getData('note', ''),
            $this->request->getData('internal') !== null,
            Access::userId($this->request->getAttribute('identity')),
        );

        if ($outcome->ok()) {
            $this->Flash->success(__d('feedback', 'Saved.'));
        } else {
            $this->Flash->error((string)$outcome->message);
        }

        return $this->redirect(['action' => 'view', $id]);
    }
    /** @return array<string, int> */
    private function queueCounts(): array
    {
        $reports = $this->fetchTable('Feedback.FeedbackReports');

        return [
            'new' => $reports->find()->where(['status' => 'new'])->count(),
            'open' => $reports->find()
                ->where(['status NOT IN' => FeedbackReportsTable::CLOSED_STATUSES])
                ->count(),
            'crashes' => $reports->find()
                ->where([
                    'auto_class' => 'crash',
                    'status NOT IN' => FeedbackReportsTable::CLOSED_STATUSES,
                ])
                ->count(),
            // Fixed, and waiting on a deploy to say so. The set a release closes out, which is why
            // it is one press from the board rather than a search somebody has to remember.
            'resolved' => $reports->find()->where(['status' => 'resolved'])->count(),
        ];
    }

    /**
     * Something to call the reporter in triage.
     *
     * The plugin does not know what a user is here — not the table, not whether people have a first
     * and last name or a single display string. `user_id` is a soft reference with no foreign key
     * precisely so the host can store whatever it stores.
     *
     * So the host names them:
     *
     *     Configure::write('Feedback.userName', fn(string $id): ?string => …);
     *
     * Without one the id is shown. Unhelpful, but honest, and it does not require guessing at
     * columns that may not exist — which is what this used to do, reaching straight into a `Users`
     * table for `first_name`, `last_name` and `username`.
     */
    private function reporterName(?string $userId): ?string
    {
        if ($userId === null || $userId === '') {
            return null;
        }

        $resolver = Configure::read('Feedback.userName');
        if (is_callable($resolver)) {
            try {
                $name = $resolver($userId);
                if (is_string($name) && trim($name) !== '') {
                    return $name;
                }
            } catch (Throwable) {
                // A host resolver that throws must not take the triage page down with it.
            }
        }

        return $userId;
    }
}
