<?php
declare(strict_types=1);

namespace App\Controller\Admin\Season;

use App\Auth\Staff;
use App\Controller\AppController;
use App\Model\Entity\Season;
use App\Model\Table\SeasonPracticesTable;
use App\Model\Table\SeasonsTable;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiSettings;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\Assistant\Drafts;
use App\Service\Ai\Assistant\Prepare\SeasonFromDescription;
use App\Service\Ai\DocumentInput;
use App\Service\Ai\Task\PoolScheduleExtraction;
use App\Service\Ai\Task\SeasonDescription;
use App\Service\Cms\VisualBlocks;
use App\Service\Email\EmailDispatcher;
use App\Service\ExecutiveChanges;
use App\Service\RequestThrottle;
use App\Service\Season\PracticeSchedule;
use App\Service\Season\SeasonDocument;
use App\Service\Season\SeasonEvents;
use App\Service\Season\SeasonWizardLoader;
use App\Service\Season\SeasonWizardRefused;
use App\Service\Season\SeasonWizardSaver;
use App\Service\Season\SeasonWizardValidator;
use Cake\Core\Configure;
use Cake\Database\Exception\QueryException;
use Cake\Database\Expression\IdentifierExpression;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;
use Cake\I18n\DateTime as CakeDateTime;
use Cake\Log\Log;
use Cake\ORM\Exception\PersistenceFailedException;
use DateTime;
use DateTimeImmutable;
use RuntimeException;
use Throwable;

/**
 * Seasons Controller
 *
 * @property \App\Model\Table\SeasonsTable $Seasons
 */
class SeasonsController extends AppController
{
    /**
     * Tables this controller reaches for, held as properties so its actions can read
     * `$this->Thing` rather than fetching one each time.
     *
     * Declared rather than conjured: PHP 8.2 deprecates creating a property that was never
     * declared, and in debug mode CakePHP renders each deprecation into the page before any header
     * is sent -- which then makes every redirect from the controller fail with "headers already
     * sent". The assignments themselves are unchanged.
     */
    protected SeasonsTable $Seasons;

    public function initialize(): void
    {
        parent::initialize();
        $this->Seasons = $this->fetchTable('Seasons');
    }

    /** Build a URL that stays in the admin or public context. */

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        // Counts as correlated subqueries rather than contain() or a virtual property:
        // one query for the page instead of two more per row, and it survives pagination.
        //
        // Cancelled rows are left out of both. A cancelled practice did not run and a
        // cancelled membership is not a member, so counting them would overstate a season.
        $practices = $this->fetchTable('SeasonPractices')->find();
        $practices
            ->select(['count' => $practices->func()->count('*')])
            ->where([
                'SeasonPractices.season_id' => new IdentifierExpression('Seasons.id'),
                'SeasonPractices.is_cancelled' => false,
            ]);

        $members = $this->fetchTable('SeasonMemberships')->find();
        $members
            ->select(['count' => $members->func()->count('*')])
            ->where([
                'SeasonMemberships.season_id' => new IdentifierExpression('Seasons.id'),
                'SeasonMemberships.is_cancelled' => false,
            ]);

        // selectAlso, not select: naming fields explicitly replaces the default selection,
        // and TranslateBehavior's own additions go with it -- which blanked every season
        // name while still returning a 200.
        $query = $this->Seasons->find()
            ->selectAlso(['practice_count' => $practices, 'membership_count' => $members])
            ->orderBy(['Seasons.start_date' => 'DESC']);

        $seasons = $this->paginate($query);

        $this->set(compact('seasons'));
    }

    /** Redirect to the Season Manager dashboard. */
    public function manage(int $id): \Cake\Http\Response
    {
        return $this->redirect([
            'prefix'     => 'Admin/Season',
            'controller' => 'SeasonManager',
            'action'     => 'manage',
            $id,
        ]);
    }

    /**
     * View method
     *
     * @param string|null $id Season id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $season = $this->Seasons->get($id, contain: [
                'ClubFeeSchedules', 'ClubFeeSchedules.ClubFeeTypes',
                'ClubExecutives', 'ClubExecutives.Users', 'ClubExecutives.ClubExecutiveRoles',
                'ClubCoaches', 'ClubCoaches.Users',
                'ClubEvents', 'ClubEvents.ClubEventTypes',
                'SeasonMembershipPackages',
                'SeasonMemberships' => function ($q) {
                    return $q->contain([
                        'Users',
                        'SwimAgeGroups' => fn($sq) => $sq->find('translations'),
                    ]);
                },
                'SeasonPractices', 'SeasonPractices.Places',
            ]);

        $this->set('season', $season);
        $this->set('seasonWidget', $this->_seasonWidget((int)$season->id));
    }

    /**
     * Create a season jumbotron widget directly from the season view (one click).
     * No-op if the season already has a widget.
     */
    public function createWidget(int $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $season = $this->Seasons->find('translations')->where(['Seasons.id' => $id])->firstOrFail();

        if ($this->_seasonWidget($id)) {
            $this->Flash->info(__('This season already has a widget.'));

            return $this->redirect(['action' => 'view', $id]);
        }

        // Provide a step-1-style name source so the shared creator can name the widget.
        $trans = $season->get('_translations') ?? [];
        $s1 = ['_translations' => []];
        foreach (\Cake\Core\Configure::read('App.configuredLocales', ['en']) as $rl) {
            $s1['_translations'][$rl] = ['name' => $trans[$rl]->name ?? $season->name ?? ''];
        }

        $this->_createSeasonJumbotronWidget($season, ['widget_is_active' => true], $s1);
        $this->Flash->success(__('Season jumbotron widget created and published.'));

        return $this->redirect(['action' => 'view', $id]);
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null Redirects on successful add, renders view otherwise.
     */
    /**
     * Liability-waiver picker options, newest first.
     *
     * Waivers are versioned history: each row is the text members actually accepted
     * when they registered, so the label leads with the creation date and flags the
     * newest one. New seasons should take the latest; a past season must keep the
     * version its members signed.
     *
     * @return array<int, string>
     */
    protected function liabilityWaiverOptions(): array
    {
        $waivers = $this->fetchTable('ClubLiabilityWaivers')
            ->find()
            ->orderBy(['ClubLiabilityWaivers.id' => 'DESC'])
            ->all()
            ->toList();

        $options = [];
        foreach ($waivers as $i => $waiver) {
            $date = $waiver->created?->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE]) ?? __('date unknown');
            $options[$waiver->id] = $i === 0
                ? __('Waiver #{0} — {1} (latest)', $waiver->id, $date)
                : __('Waiver #{0} — {1}', $waiver->id, $date);
        }

        return $options;
    }

    public function add()
    {
        $season = $this->Seasons->newEmptyEntity();
        if ($this->request->is('post')) {
            $season = $this->Seasons->patchEntity($season, $this->request->getData());

            if ($this->Seasons->save($season)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because errors were found.'));
        }
        $this->set('liabilityWaivers', $this->liabilityWaiverOptions());
        $this->set(compact('season'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Season id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $season = $this->Seasons->find('translations')->where(['Seasons.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $season = $this->Seasons->patchEntity($season, $this->request->getData());

            if ($this->_reopensAccounts($season)) {
                return $this->redirect(['action' => 'edit', $id]);
            }
            if ($this->Seasons->save($season)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because errors were found.'));
        }
        $this->set('liabilityWaivers', $this->liabilityWaiverOptions());
        $this->set(compact('season'));
    }

    /** Whether an edit would reopen closed accounts by moving the season's end; said, when it would. */
    private function _reopensAccounts(EntityInterface $season): bool
    {
        $mayReopen = Staff::isSuperuser($this->request->getAttribute('identity'));
        if ($mayReopen || !$this->Seasons->datesReopenAccounts($season)) {
            return false;
        }
        $this->Flash->error(__(
            'This season’s accounts are closed, and the new end date would open them again. Ask an administrator.',
        ));

        return true;
    }

    /**
     * Delete method
     *
     * @param string|null $id Season id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $season = $this->Seasons->get($id);
        if ($this->Seasons->delete($season)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $why = (string)($season->getError('id')['holdsNothing'] ?? '');
            $this->Flash->error(trim(__('This season was not deleted.') . ' ' . $why));
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Wizard entry screen — choose to start blank or clone an existing season
     * as a template (all steps pre-filled, absolute dates shifted to the new
     * season's range). On submit, seeds the SeasonWizard session and redirects
     * into step 1, where every field can still be reviewed and edited.
     *
     * @return \Cake\Http\Response|null
     */
    public function start(): \Cake\Http\Response|null
    {
        $session = $this->request->getSession();

        if ($this->request->is(['post', 'put'])) {
            $data = $this->request->getData();
            $mode = $data['mode'] ?? 'blank';

            if ($mode === 'template') {
                $templateId = (int)($data['template_season_id'] ?? 0);
                $newStart   = (string)($data['start_date'] ?? '');
                $newEnd     = (string)($data['end_date'] ?? '');

                if (!$templateId || !$newStart || !$newEnd) {
                    $this->Flash->error(
                        __('Please choose a template season and enter the new season start and end dates.'),
                    );
                } elseif ($newEnd < $newStart) {
                    $this->Flash->error(__('The end date must be on or after the start date.'));
                } else {
                    $wizard = $this->_loadSeasonAsTemplate($templateId, $newStart, $newEnd);
                    $session->delete('SeasonWizardDescribed');
                    $session->delete('SeasonWizardSchedule');
                    $description = trim((string)($data['description'] ?? ''));
                    if ($description !== '' && $this->describes()) {
                        return $this->draftFromDescription($wizard, $description, $templateId);
                    }
                    $session->write('SeasonWizard', $wizard);
                    $this->Flash->success(
                        __('Season pre-filled from the selected template. Review each step before creating.'),
                    );

                    return $this->redirect('/admin/season/seasons/wizard/1');
                }
            } else {
                // Start blank — clear any half-finished wizard state.
                $session->delete('SeasonWizard');
                $session->delete('SeasonWizardDescribed');
                $session->delete('SeasonWizardSchedule');

                return $this->redirect('/admin/season/seasons/wizard/1');
            }
        }

        $seasons = $this->fetchTable('Seasons')
            ->find('translations')
            ->orderBy(['Seasons.start_date' => 'DESC', 'Seasons.id' => 'DESC'])
            ->all()
            ->combine('id', fn($s) => $s->name . ' (' . ($s->start_date?->format('Y-m-d') ?? '?') . ')')
            ->toArray();

        // Prepared by the assistant (prepare_season): the page filled in, for the person to check.
        $prepared = [];
        $ref = (string)$this->request->getQuery(Drafts::PARAM);
        if ($ref !== '') {
            $userId = (string)$this->request->getAttribute('identity')?->get('id');
            $input = (new Drafts())->find($userId, $ref, 'prepare_season');
            $prefill = $input !== null ? SeasonFromDescription::prefill($input) : null;
            if (!is_array($prefill)) {
                $this->Flash->warning(__('The assistant’s draft could not be found. Ask for it again.'));
            } else {
                $prepared = $prefill;
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                $this->Flash->info(__('Filled in by the assistant. Check the template, the dates and the description, then continue: each change is shown before the wizard opens.'));
            }
        }

        $this->set(compact('seasons', 'prepared'));
        $this->set('describes', $this->describes());
        $this->set('title', __('New Season'));

        return null;
    }

    /**
     * What a description changed in the template, step by step, before the wizard opens
     * (Docs/ai-assistance.md, section 7.1). Discard puts the template back as it was.
     */
    public function described(): ?Response
    {
        $session = $this->request->getSession();
        $described = $session->read('SeasonWizardDescribed');
        if (!is_array($described)) {
            return $this->redirect('/admin/season/seasons/start');
        }
        if ($this->request->is('post')) {
            if ($this->request->getData('discard')) {
                $session->write('SeasonWizard', $described['template']);
                $session->delete('SeasonWizardDescribed');
                $this->Flash->success(
                    __('The description’s changes were discarded; the wizard holds the template as it was.'),
                );
            }

            return $this->redirect('/admin/season/seasons/wizard/1');
        }
        $this->set('described', $described);
        $this->set('title', __('New Season'));

        return null;
    }

    /**
     * Read a pool's lane-rental schedule into proposed step 3 practices (Docs/ai-assistance.md,
     * section 7.2): pasted text, or a PDF, Word or text file. The proposals are kept for step 3 to
     * show, and nothing changes until the person adds them.
     */
    public function wizardReadSchedule(): Response
    {
        $this->request->allowMethod(['post']);
        if (!$this->describes()) {
            return $this->_json(['ai' => 'off']);
        }
        $identity = $this->request->getAttribute('identity');
        $userId = $identity !== null ? (string)$identity->get('id') : null;
        try {
            $text = DocumentInput::text($this->request, __('Paste the schedule’s text, or choose its file.'));
        } catch (RuntimeException $e) {
            return $this->_json(['ai' => 'unavailable', 'error' => $e->getMessage()]);
        }
        if (RequestThrottle::forAi()->hit($this->request, $userId)) {
            return $this->_json([
                'ai' => 'unavailable',
                'error' => __('Too many requests to the model in a short time. Wait a few minutes, then try again.'),
            ]);
        }
        $session = $this->request->getSession();
        $document = $this->seasonDocument((array)($session->read('SeasonWizard') ?? []));
        $catalogue = $document->catalogue();
        try {
            $reading = (new PoolScheduleExtraction(AiClient::fromSettings()))->read(
                $text,
                ['places' => $catalogue['places'], 'practice_groups' => $catalogue['practice_groups']],
                $userId,
            );
        } catch (AiUnavailableException) {
            return $this->_json([
                'ai' => 'unavailable',
                'error' => __('The model did not read the schedule. Enter the practices as usual, or try again later.'),
            ]);
        }
        $session->write('SeasonWizardSchedule', [
            'proposal' => $document->proposedSlots($reading['rows']),
            'notes' => $reading['notes'],
            'dropped' => $reading['dropped'],
        ]);

        return $this->_json(['ai' => 'ok', 'rows' => count($reading['rows'])]);
    }

    /**
     * Whether a model is connected to read a description of the season.
     */
    private function describes(): bool
    {
        return AiSettings::load()->isEnabled('extraction');
    }

    /**
     * Have the model change the template as the description says, resolve and check what it
     * returns, and show the changes. On failure the template is used as it is.
     *
     * @param array<string, mixed> $template
     */
    private function draftFromDescription(array $template, string $description, int $templateId): Response
    {
        $session = $this->request->getSession();
        $identity = $this->request->getAttribute('identity');
        $userId = $identity !== null ? (string)$identity->get('id') : null;
        $locales = (array)Configure::read('App.configuredLocales', ['en']);
        $document = $this->seasonDocument($template);
        $before = $document->read($template);
        $templateName = (string)$this->Seasons->get($templateId)->get('name');
        $session->write('SeasonWizard', $template);
        try {
            if (RequestThrottle::forAi()->hit($this->request, $userId)) {
                throw new AiUnavailableException(__('Too many requests to the model in a short time.'));
            }
            $draft = (new SeasonDescription(AiClient::fromSettings()))->draft(
                $before,
                $document->catalogue(),
                $description,
                ['start' => (string)$template['step1']['start_date'], 'end' => (string)$template['step1']['end_date'],
                    'template' => $templateName],
                $locales,
                $userId,
            );
        } catch (AiUnavailableException | AiRefusedException $e) {
            Log::warning('Season description not read: ' . AiClient::describe($e));
            $why = mb_substr((string)($e->getPrevious()?->getMessage() ?: $e->getMessage()), 0, 300);
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $this->Flash->warning(__('The model did not read the description, so the season is the template as it was. Make the changes in the wizard, or start again later.')
                . ' ' . __('It said: {0} (AI assistance › Run log has every call.)', $why));

            return $this->redirect('/admin/season/seasons/wizard/1');
        }

        $applied = $document->apply($draft['season'], $template);
        $wizard = $applied['wizard'];
        $session->write('SeasonWizard', $wizard);
        $session->write('SeasonWizardDescribed', [
            'description' => $description,
            'summary' => $document->changes($before, $document->read($wizard), $applied['refs']),
            'changes' => $draft['changes'],
            'not_done' => $draft['not_done'],
            'notes' => $applied['notes'],
            'errors' => (new SeasonWizardValidator())->errors($wizard),
            'template' => $template,
        ]);

        return $this->redirect('/admin/season/seasons/described');
    }

    /**
     * The club's names for a season document: practice groups, the places practices are held in,
     * the season's fee types, and the governing body's fees for the year the season starts in.
     *
     * @param array<string, mixed> $wizard
     */
    private function seasonDocument(array $wizard): SeasonDocument
    {
        $locales = (array)Configure::read('App.configuredLocales', ['en']);
        $names = function ($entity, string $field) use ($locales): array {
            $out = [];
            foreach ($locales as $locale) {
                $out[$locale] = (string)($entity->get('_translations')[$locale]?->get($field) ?? '');
            }
            if (implode('', $out) === '') {
                $out[$locales[0]] = (string)$entity->get($field);
            }

            return $out;
        };
        $groups = [];
        foreach ($this->fetchTable('ClubPracticeGroups')->find('translations')->all() as $g) {
            $groups[(int)$g->get('id')] = $names($g, 'name');
        }
        $places = [];
        $practicePlaces = $this->fetchTable('Places')->find('translations')
            ->where(['Places.is_used_for_season_practices' => true]);
        foreach ($practicePlaces->all() as $p) {
            $rate = $p->get('hourly_rental_rate');
            $capacity = $p->get('lane_capacity');
            $places[(int)$p->get('id')] = [
                'names' => $names($p, 'name'),
                'place_type_id' => $p->get('place_type_id') !== null ? (int)$p->get('place_type_id') : null,
                'rate' => $rate !== null ? (float)$rate : null,
                'lane_capacity' => $capacity !== null ? (int)$capacity : null,
            ];
        }
        $feeTypes = [];
        $seasonFeeTypes = $this->fetchTable('ClubFeeTypes')->find('translations')
            ->where(['ClubFeeTypes.is_governing_body_fee' => false]);
        foreach ($seasonFeeTypes->all() as $t) {
            $feeTypes[(int)$t->get('id')] = ['code' => (string)$t->get('code'), 'names' => $names($t, 'description')];
        }
        $inherited = $this->_inheritedGovBodyFees($wizard['step1']['start_date'] ?? null);
        $govFees = [];
        foreach ($inherited['feeTypes'] as $type) {
            $schedule = $inherited['feesByType'][$type->get('id')] ?? null;
            if ($schedule !== null) {
                $govFees[(int)$schedule->get('id')] = [
                    'names' => $names($type, 'description'),
                    'amount' => (float)$schedule->get('amount'),
                ];
            }
        }

        return new SeasonDocument($locales, $groups, $places, $feeTypes, $govFees);
    }

    /**
     * Clone an existing season's data into the wizard session structure, with
     * all absolute date fields shifted to the new season's range. Practices and
     * recurring events are schedule/recurrence templates that regenerate from
     * the new range at finalize, so only fee/package/deadline dates are shifted.
     *
     * @param int    $id       Template season id.
     * @param string $newStart New season start date (Y-m-d).
     * @param string $newEnd   New season end date (Y-m-d).
     * @return array Wizard data keyed step1..step7.
     */
    private function _loadSeasonAsTemplate(int $id, string $newStart, string $newEnd): array
    {
        $data     = (new SeasonWizardLoader())->load($id);
        $tplStart = $data['step1']['start_date'] ?? '';

        // New season dates replace the template's.
        $data['step1']['start_date'] = $newStart;
        $data['step1']['end_date']   = $newEnd;

        // Signed day delta between the template and new start dates.
        $deltaDays = 0;
        if ($tplStart !== '') {
            $deltaDays = (int)round(
                ((new DateTimeImmutable($newStart))->getTimestamp()
                    - (new DateTimeImmutable($tplStart))->getTimestamp()) / 86400,
            );
        }

        // The coaches are offered again, but not their swimmer memberships: each would be created, and
        // an invitation sent, when the new season is.
        unset($data['coach_memberships'], $data['loaded_lanes']);
        foreach (array_keys($data['step6']['coaches'] ?? []) as $i) {
            $data['step6']['coaches'][$i]['coach_package_id'] = '';
            $data['step6']['coaches'][$i]['coach_practice_group_id'] = '';
        }

        // Shift a Y-m-d date by the delta, clamped to the new season range.
        $shiftDate = function (string $date) use ($deltaDays, $newStart, $newEnd): string {
            if ($date === '') {
                return '';
            }
            $shifted = (new DateTimeImmutable($date))
                ->modify(sprintf('%+d days', $deltaDays))
                ->format('Y-m-d');
            if ($shifted < $newStart) {
                return $newStart;
            }
            if ($shifted > $newEnd) {
                return $newEnd;
            }

            return $shifted;
        };

        foreach ($data['step2']['fees'] ?? [] as $i => $fee) {
            foreach (['valid_from', 'valid_until', 'non_refundable_after'] as $f) {
                if (!empty($fee[$f])) {
                    $data['step2']['fees'][$i][$f] = $shiftDate((string)$fee[$f]);
                }
            }
        }

        foreach ($data['step4']['packages'] ?? [] as $i => $pkg) {
            // When it can be bought, and the stretch of season it covers.
            foreach (['available_start_date', 'available_end_date', 'validity_start_date', 'validity_end_date'] as $f) {
                if (!empty($pkg[$f])) {
                    $data['step4']['packages'][$i][$f] = $shiftDate((string)$pkg[$f]);
                }
            }
        }

        // Store group-order deadline is a datetime — shift the date, keep the time.
        if (!empty($data['step7']['deadline'])) {
            $dl = new \DateTimeImmutable((string)$data['step7']['deadline']);
            $data['step7']['deadline'] = $dl->modify(sprintf('%+d days', $deltaDays))->format('Y-m-d\TH:i');
        }

        return $data;
    }

    /**
     * Resolve the governing-body year covering a date and load its governing-body
     * fee schedules (with fee-type info). These are the registration fees a club
     * season inherits from the year instead of re-entering them per season.
     *
     * @return array{year: \Cake\Datasource\EntityInterface|null, feeTypes: list<\Cake\Datasource\EntityInterface>,
     *   feesByType: array<int, \Cake\Datasource\EntityInterface>, body: \Cake\Datasource\EntityInterface|null}
     */
    private function _inheritedGovBodyFees(?string $startDate): array
    {
        // The club's governing body (first/only) — used to name the "no year set up"
        // notice when no governing-body year covers the season's dates.
        $body  = $this->fetchTable('ClubGoverningBodies')->find()->orderBy(['ClubGoverningBodies.id' => 'ASC'])->first();
        $empty = ['year' => null, 'feeTypes' => [], 'feesByType' => [], 'body' => $body];
        if (!$startDate) {
            return $empty;
        }

        $year = $this->fetchTable('ClubGoverningBodyYears')->find()
            ->contain(['ClubGoverningBodies'])
            ->where(['ClubGoverningBodyYears.start_date <=' => $startDate, 'ClubGoverningBodyYears.end_date >=' => $startDate])
            ->orderBy(['ClubGoverningBodyYears.start_date' => 'DESC'])
            ->first();
        if (!$year) {
            return $empty;
        }

        // All governing-body fee types (so blank ones can still be set) + the
        // year's current amounts keyed by fee-type id.
        $feeTypes = $this->fetchTable('ClubFeeTypes')->find('translations')
            ->where(['ClubFeeTypes.is_governing_body_fee' => true])
            ->orderBy(['ClubFeeTypes.applies_to' => 'ASC', 'ClubFeeTypes.code' => 'ASC'])
            ->all()->toList();

        $feesByType = [];
        foreach (
            $this->fetchTable('ClubFeeSchedules')->find()
                ->where(['ClubFeeSchedules.club_governing_body_year_id' => $year->id])->all() as $fs
        ) {
            $feesByType[$fs->club_fee_type_id] = $fs;
        }

        return ['year' => $year, 'feeTypes' => $feeTypes, 'feesByType' => $feesByType, 'body' => $year->club_governing_body ?? $body];
    }

    /**
     * Season setup wizard — multi-step form.
     *
     * @param int $step Current wizard step (1–7).
     * @return \Cake\Http\Response|null
     */
    public function wizard(int $step = 1): ?Response
    {
        $session    = $this->request->getSession();
        $wizardData = $session->read('SeasonWizard') ?? [];
        $totalSteps = 8;

        $wizardBase = '/admin/season/seasons/wizard';

        if ($this->request->is(['post', 'put'])) {
            $postData = $this->request->getData();
            $action   = $postData['_wizard_action'] ?? 'next';
            unset($postData['_wizard_action']);

            $wizardData["step{$step}"] = $postData;
            $session->write('SeasonWizard', $wizardData);

            // The practices read from a pool's schedule (Docs/ai-assistance.md, section 7.2): added
            // to step 3 or put in its place, with what was typed on it kept; or put away. ai_stay
            // only keeps what was typed, while the proposals are shown.
            if ($step === 3 && in_array($action, ['ai_stay', 'ai_add', 'ai_replace', 'ai_dismiss'], true)) {
                if ($action === 'ai_stay') {
                    return $this->redirect($wizardBase . '/3');
                }
                $read = $session->read('SeasonWizardSchedule');
                if ($action !== 'ai_dismiss' && is_array($read)) {
                    $wizardData['step3']['days'] = SeasonDocument::withSlots(
                        (array)($wizardData['step3']['days'] ?? []),
                        $read['proposal']['days'],
                        $action === 'ai_replace',
                    );
                    $session->write('SeasonWizard', $wizardData);
                }
                $session->delete('SeasonWizardSchedule');

                return $this->redirect($wizardBase . '/3');
            }

            if ($action === 'back' && $step > 1) {
                return $this->redirect($wizardBase . '/' . ($step - 1));
            } elseif ($action === 'create') {
                return $this->_createSeason($wizardData);
            } else {
                // 'next' and 'skip' both advance to the next step
                return $this->redirect($wizardBase . '/' . min($step + 1, $totalSteps));
            }
        }

        // A model reads a pool's schedule into step 3 (not in the edit wizard).
        $this->set([
            'readsSchedule' => $this->describes(),
            'scheduleProposals' => $session->read('SeasonWizardSchedule'),
            // What the edit wizard says of the season there is.
            'practiceImpact' => [],
            'totalPracticeCount' => 0,
            'pastPracticeCount' => 0,
            'protectedByAssocCount' => 0,
            'eventGroups' => [],
            'eventImpact' => [],
        ] + $this->_wizardChoices($step, $wizardData, null)
            + compact('step', 'totalSteps', 'wizardData', 'wizardBase'));

        return null;
    }

    /**
     * What both wizards offer to choose from: places, people, roles, products, fees and groups.
     *
     * @param array<string, mixed> $wizardData
     * @param int|null $seasonId The season being edited; null for a new one.
     * @return array<string, mixed> View variables.
     */
    private function _wizardChoices(int $step, array $wizardData, ?int $seasonId): array
    {
        /** @var \App\Model\Table\UsersTable $users */
        $users = $this->fetchTable('Users');
        $named = fn(string $table): array => $this->fetchTable($table)
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->orderBy([$table . '_name_translation.content' => 'ASC'])
            ->toArray();
        $practiceGroups = $this->fetchTable('ClubPracticeGroups')
            ->find('translations')
            ->orderBy(['ClubPracticeGroups.sort_order' => 'ASC'])
            ->all()
            ->toArray();
        // Governing-body fees inherited from the year covering the season's start.
        $inherited = $this->_inheritedGovBodyFees($wizardData['step1']['start_date'] ?? null);

        return $this->_practicePlaces() + $this->_newPlaceChoices() + [
            'seasonId' => $seasonId,
            'clubEventPlaces' => $this->fetchTable('Places')
                ->find('translations')
                ->where(['Places.is_used_for_club_events' => true])
                ->orderBy(['Places_name_translation.content' => 'ASC'])
                ->all()
                ->combine('id', 'name')
                ->toArray(),
            'eventTypes' => $this->fetchTable('ClubEventTypes')
                ->find('translations')
                ->find('list', keyField: 'id', valueField: 'name')
                ->find('selectable')
                ->orderBy(['ClubEventTypes_name_translation.content' => 'ASC'])
                ->all(),
            'practiceCosts' => $this->_calculatePracticeCosts($wizardData),
            // The season before, to start a new one's dates and packages from.
            'previousSeason' => $seasonId !== null ? null : $this->fetchTable('Seasons')
                ->find('translations')
                ->contain(['SeasonMembershipPackages'])
                ->orderBy(['Seasons.id' => 'DESC'])
                ->first(),
            'clubRoles' => $named('ClubExecutiveRoles'),
            'coachRoles' => $named('ClubCoachRoles'),
            // Chosen in the sixth step and named in the last.
            'users' => in_array($step, [6, 8], true) ? $users->names(lastFirst: true) : [],
            'storeProducts' => $this->fetchTable('StoreProducts')
                ->find('translations')
                ->contain(['StoreProductVariants', 'StoreProductPhotos'])
                ->where(['StoreProducts.is_active' => true])
                ->orderBy(['StoreProducts.id' => 'ASC'])
                ->all(),
            'liabilityWaivers' => $this->liabilityWaiverOptions(),
            'feeTypes' => $this->fetchTable('ClubFeeTypes')
                ->find('translations')
                ->orderBy(['ClubFeeTypes.applies_to' => 'ASC', 'ClubFeeTypes.code' => 'ASC'])
                ->all()
                ->toArray(),
            'governingBodyYears' => $this->fetchTable('ClubGoverningBodyYears')
                ->find()
                ->contain(['ClubGoverningBodies'])
                ->orderBy(['ClubGoverningBodyYears.start_date' => 'DESC'])
                ->all()
                ->combine('id', fn($y): string => ($y->club_governing_body->name ?? '?') . ' — ' . $y->year_label)
                ->toArray(),
            'practiceGroups' => $practiceGroups,
            'coachPackages' => $this->_buildCoachPackagesForStep6($wizardData, $practiceGroups),
            // Last season's words for anyone who has coached before, so that a returning coach's
            // biography is offered rather than typed again.
            'previousCoachBios' => $this->_coachBiosByUser($seasonId),
            // Step 8 offers a widget only when the season has none.
            'existingSeasonWidget' => $seasonId === null ? null : $this->_seasonWidget($seasonId),
            'govBodyYear' => $inherited['year'],
            'govFeeTypes' => $inherited['feeTypes'],
            'govFeesByType' => $inherited['feesByType'],
            'govBody' => $inherited['body'],
        ];
    }

    /**
     * The places practices are held at: their names, altogether and by type, and each pool's lanes and
     * usual swimmers per lane, which fill in a slot when the pool is picked.
     *
     * @return array<string, array<int, mixed>> View variables.
     */
    private function _practicePlaces(): array
    {
        $found = ['places' => [], 'placesByType' => [], 'placeLanes' => [], 'placeLaneCapacity' => []];
        $places = $this->fetchTable('Places')
            ->find('translations')
            ->where(['Places.is_used_for_season_practices' => true])
            ->orderBy(['Places_name_translation.content' => 'ASC'])
            ->all();
        foreach ($places as $place) {
            $id = (int)$place->get('id');
            $usual = $place->get('lane_capacity');
            $found['places'][$id] = $place->get('name');
            $found['placesByType'][(int)$place->get('place_type_id')][$id] = $place->get('name');
            $found['placeLanes'][$id] = (int)$place->get('lanes');
            $found['placeLaneCapacity'][$id] = $usual === null ? null : (int)$usual;
        }

        return $found;
    }

    /**
     * What the "new place" dialog offers.
     *
     * @return array{swimCourses: array<int, string>, placeTypes: array<int, string>}
     */
    private function _newPlaceChoices(): array
    {
        $names = fn(string $table): array => $this->fetchTable($table)
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();

        return ['swimCourses' => $names('SwimCourses'), 'placeTypes' => $names('PlaceTypes')];
    }

    /**
     * Make the season the new-season wizard describes.
     *
     * @param array<string, mixed> $data The wizard's data, from the session.
     */
    private function _createSeason(array $data): Response
    {
        $season = $this->_saveWizard($this->Seasons->newEmptyEntity(), $data, '/admin/season/seasons/wizard');
        if ($season instanceof Response) {
            return $season;
        }
        $this->request->getSession()->delete('SeasonWizard');
        $this->Flash->success(__('The season has been created successfully with all practices and events.'));

        return $this->redirect(['action' => 'view', $season->id]);
    }

    /**
     * Save the edit wizard's answers over the season, unless it changed since the wizard was opened.
     *
     * @param array<string, mixed> $data The wizard's data, from the session.
     */
    private function _updateSeason(array $data, int $id): Response
    {
        $season = $this->_saveWizard(
            $this->Seasons->get($id, finder: 'translations'),
            $data,
            '/admin/season/seasons/edit-wizard/' . $id,
            function () use ($id, $data): void {
                $changed = $this->_overtaken($id, $data);
                if ($changed !== []) {
                    // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                    throw new SeasonWizardRefused(8, __('Nothing was saved: this season was changed elsewhere since you opened the wizard ({0}), and saving would undo that.', implode(', ', $changed)));
                }
            },
        );
        if ($season instanceof Response) {
            return $season;
        }
        $this->request->getSession()->delete("SeasonWizardEdit_{$id}");
        $this->Flash->success(__('The season has been updated successfully.'));

        return $this->redirect(['action' => 'view', $id]);
    }

    /**
     * Save a season from a wizard's answers: all of them, or none, and then back to the step it was.
     *
     * @param array<string, mixed> $data The wizard's data.
     * @param string $wizardBase Where the wizard's steps are.
     * @param callable|null $first What must hold before anything is written.
     * @return \App\Model\Entity\Season|\Cake\Http\Response The season, or where to go instead.
     */
    private function _saveWizard(
        Season $season,
        array $data,
        string $wizardBase,
        ?callable $first = null,
    ): Season|Response {
        $errors = (new SeasonWizardValidator())->errors($data);
        if ($errors !== []) {
            foreach ($errors as $message) {
                $this->Flash->error($message);
            }

            return $this->redirect($wizardBase . '/8');
        }
        $saver = new SeasonWizardSaver($data, $this->request->getAttribute('identity'));
        $saver->fill($season);
        if (!$season->isNew() && $this->_reopensAccounts($season)) {
            return $this->redirect($wizardBase . '/1');
        }
        $s8 = (array)($data['step8'] ?? []);
        try {
            $result = $saver->save(
                $season,
                $first,
                fn() => empty($s8['create_widget'])
                    ? null
                    : $this->_createSeasonJumbotronWidget($season, $s8, (array)($data['step1'] ?? [])),
            );
        } catch (SeasonWizardRefused $refused) {
            $this->Flash->error($refused->getMessage());

            return $this->redirect($wizardBase . '/' . $refused->step);
        }
        $this->_inviteCoaches($result['invited']);
        $asked = (new ExecutiveChanges($this->request->getAttribute('identity')))->announce($result['executives']);
        if ($asked > 0) {
            // phpcs:disable Generic.Files.LineLength.TooLong -- one translatable sentence, in two numbers
            $this->Flash->warning(__n(
                '{0} change to the executives waits for a superuser, who has been told. Everything else is saved.',
                '{0} changes to the executives wait for a superuser, who has been told. Everything else is saved.',
                $asked,
                $asked,
            ));
            // phpcs:enable
        }
        if ($result['cancelled'] > 0) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $this->Flash->warning(__('Coach memberships cancelled instead of deleted, because they have attendance or payments: {0}. Nothing was refunded.', $result['cancelled']));
        }

        return $season;
    }

    /**
     * Tell each coach the wizard gave a membership to. Once the season is saved, which an email that
     * cannot be sent must not undo.
     *
     * @param list<string> $membershipIds
     */
    private function _inviteCoaches(array $membershipIds): void
    {
        foreach ($membershipIds as $id) {
            try {
                $membership = $this->fetchTable('SeasonMemberships')->get($id);
                (new EmailDispatcher())->dispatch('coach_membership.invited', $membership);
            } catch (Throwable $e) {
                Log::error('[CoachMembership] invitation not sent: ' . $e->getMessage(), ['exception' => $e]);
            }
        }
    }

    /**
     * The steps of the edit wizard whose answers the season no longer has as they were loaded: what
     * somebody else saved since. Empty when nothing changed.
     *
     * @param array<string, mixed> $wizardData The wizard's data, with the `loaded` marks it was opened with.
     * @return list<string> Their names.
     */
    private function _overtaken(int $id, array $wizardData): array
    {
        $names = [
            'step1' => __('its name and dates'),
            'step2' => __('its fees'),
            'step4' => __('its packages'),
            'step6' => __('its executives and coaches'),
            'step7' => __('its store'),
        ];
        $loaded = (array)($wizardData['loaded'] ?? []);

        return array_values(array_intersect_key(
            $names,
            array_diff_assoc($this->_marks((new SeasonWizardLoader())->load($id)), $loaded),
        ));
    }

    /**
     * One mark for each step the wizard saves over what there is, to see later whether it changed.
     * Practices and events are not among them: saving those keeps what it did not make.
     *
     * @param array<string, mixed> $wizardData As it was loaded from the season.
     * @return array<string, string>
     */
    private function _marks(array $wizardData): array
    {
        $marks = [];
        foreach (['step1', 'step2', 'step4', 'step6', 'step7'] as $step) {
            $marks[$step] = md5((string)json_encode($wizardData[$step] ?? []));
        }

        return $marks;
    }

    /**
     * Build the coach packages array passed to the step 6 view.
     *
     * Reads step 4 wizard data and returns an array of coach packages with
     * their associated practice groups resolved from the $practiceGroups list.
     *
     * @param array $wizardData     Full session wizard data.
     * @param array $practiceGroups All practice group entities (from DB).
     * @return array [ ['id' => int_placeholder, 'name' => string, 'fee' => float|null, 'practice_groups' => [...]], ... ]
     */
    private function _buildCoachPackagesForStep6(array $wizardData, array $practiceGroups): array
    {
        $s4 = $wizardData['step4'] ?? [];
        $packages = $s4['packages'] ?? [];

        // Build a quick lookup: group id => {id, name, color}
        $pgLookup = [];
        foreach ($practiceGroups as $pg) {
            $pgLookup[$pg->id] = [
                'id'    => $pg->id,
                'name'  => $pg->name ?? '',
                'color' => $pg->color ?? '#aaa',
            ];
        }

        $coachPackages = [];
        foreach ($packages as $idx => $pkg) {
            if (empty($pkg['is_coach_package'])) {
                continue;
            }
            // Require at least one locale to have a name
            $hasName = false;
            foreach ($pkg['_translations'] ?? [] as $tData) {
                if (!empty($tData['name'])) { $hasName = true; break; }
            }
            if (!$hasName) {
                continue;
            }
            // Pick the first non-empty name across translations
            $name = '';
            foreach ($pkg['_translations'] ?? [] as $tData) {
                if (!empty($tData['name'])) { $name = $tData['name']; break; }
            }
            // Resolve practice groups
            $groups = [];
            foreach (array_filter((array)($pkg['practice_group_ids'] ?? [])) as $pgId) {
                if (isset($pgLookup[(int)$pgId])) {
                    $groups[] = $pgLookup[(int)$pgId];
                }
            }
            $coachPackages[] = [
                'id'              => $idx, // wizard session index — used as identifier until persisted
                'name'            => $name,
                'fee'             => isset($pkg['fee']) && $pkg['fee'] !== '' ? (float)$pkg['fee'] : null,
                'practice_groups' => $groups,
            ];
        }

        return $coachPackages;
    }

    /**
     * What the practices of step 3 would cost, by the rates typed on it.
     *
     * @param array<string, mixed> $wizardData Session wizard data.
     * @param array<string, true> $taken The practices there are already (PracticeSchedule::taken()).
     * @return array{facility: float, coaching: float, total: float, practices: int}
     */
    private function _calculatePracticeCosts(array $wizardData, array $taken = []): array
    {
        $from = $wizardData['step1']['start_date'] ?? null;
        $to = $wizardData['step1']['end_date'] ?? null;
        $facility = $coaching = 0.0;
        $count = 0;
        if (PracticeSchedule::isDay($from) && PracticeSchedule::isDay($to)) {
            $schedule = new PracticeSchedule((array)($wizardData['step3']['days'] ?? []));
            foreach ($schedule->practices($from, $to, $taken) as [, $slot]) {
                $hours = 1.0;
                if (($slot['cost_type'] ?? 'per_hour') !== 'unit') {
                    $hours = (strtotime((string)$slot['end_time']) - strtotime((string)$slot['start_time'])) / 3600;
                }
                if ($hours <= 0) {
                    continue;
                }
                $facility += (float)($slot['pool_rental_fee_per_hour'] ?? 0) * $hours;
                $coaching += (float)($slot['coaching_fee_per_hour'] ?? 0) * $hours;
                $count++;
            }
        }

        return [
            'facility' => round($facility, 2),
            'coaching' => round($coaching, 2),
            'total' => round($facility + $coaching, 2),
            'practices' => $count,
        ];
    }

    /**
     * The most recent biography each past coach has, keyed by user.
     *
     * Read from the latest season that user coached in which the text is not
     * empty, so a coach returning after a year out still gets their words back.
     * Feeds the wizard's "carry over" offer; the administrator can edit or clear
     * whatever it proposes before saving.
     *
     * @param int|null $excludeSeasonId Season being edited — its own rows are the
     *   current values, not history, and are loaded separately.
     * @return array<string, array<string, string>> user_id => [locale => biography]
     */
    private function _coachBiosByUser(?int $excludeSeasonId = null): array
    {
        $query = $this->fetchTable('ClubCoaches')->find('translations')
            ->contain(['Seasons'])
            ->orderBy(['Seasons.start_date' => 'ASC', 'ClubCoaches.id' => 'ASC']);

        if ($excludeSeasonId !== null) {
            $query->where(['ClubCoaches.season_id !=' => $excludeSeasonId]);
        }

        // Ascending, overwriting as it goes, so the newest non-empty text wins
        // per locale without a correlated subquery.
        $out = [];
        foreach ($query->all() as $coach) {
            $uid = (string)$coach->user_id;
            foreach ($coach->get('_translations') ?? [] as $locale => $fields) {
                $value = trim((string)($fields->biography ?? ''));
                if (trim(strip_tags($value)) === '') {
                    continue;
                }
                $out[$uid][$locale] = $value;
            }
        }

        return $out;
    }

    // ── Full edit wizard for an existing season ────────────────────────────────

    /**
     * Edit an existing season using the 8-step wizard.
     *
     * @param int $id   Season ID.
     * @param int $step Current wizard step (1–8).
     * @return \Cake\Http\Response|null
     */
    public function editWizard(int $id, int $step = 1): ?Response
    {
        $session    = $this->request->getSession();
        $sessionKey = "SeasonWizardEdit_{$id}";
        $wizardData = $session->read($sessionKey) ?? [];
        $totalSteps = 8;

        $wizardBase = '/admin/season/seasons/edit-wizard/' . $id;

        // Bump this version whenever SeasonWizardLoader changes structure so old
        // cached sessions are automatically discarded and reloaded from the DB.
        // v5: restore package fee_schedule_idxs + practice_group_ids and lane/limit fields.
        // v6: round-trip package id so saves are non-destructive (preserve member links).
        // v7: round-trip fee-schedule id too (non-destructive fee + executive saves).
        // v8: load each coach's swimmer membership.
        // v9: load the swimmers per lane, and remember the lanes as they were loaded.
        // v10: a practice that was moved is not a slot.
        // v11: mark what was loaded, to see whether the season changed since.
        $loaderVersion = 11;

        // Populate from DB on first visit, or if session is stale.
        // Never run stale checks on POST: the form was rendered from the current session, and
        // reloading from DB then immediately overwriting the reloaded step with form data would
        // corrupt the session (e.g. coaches disappear because old form had no coach rows).
        $isGet   = !$this->request->is(['post', 'put']);
        $isStale = $isGet && !empty($wizardData) && (
            !array_key_exists('start_date', $wizardData['step1'] ?? []) ||
            ($wizardData['_loaded_version'] ?? 0) < $loaderVersion
        );
        // Reload only when the session is MISSING data that the DB has — never when
        // the session is simply ahead of the DB. The wizard session is the
        // authoritative in-progress edit state: while editing, the user adds or
        // removes packages/practices that are not persisted until "Update", so the
        // session legitimately diverges from the DB. The previous package-count
        // check compared both ways and silently discarded those in-progress edits
        // (e.g. newly added swimmer packages vanished on the next navigation).
        // Only the one-directional "session never loaded practices" guard remains,
        // for sessions cached before the loader populated step 3.
        if ($isGet && !$isStale && !empty($wizardData) && empty($wizardData['step3']['days'])) {
            $dbPracticeCount = $this->fetchTable('SeasonPractices')->find()
                ->where(['season_id' => $id] + SeasonPracticesTable::onScheduleConditions())
                ->count();
            if ($dbPracticeCount > 0) {
                $isStale = true;
            }
        }
        // One that was only looked at is read again when the season changed; one that was typed on
        // says so instead (the `overtaken` view variable), and is not saved over the changes.
        if ($isGet && !$isStale && !empty($wizardData) && empty($wizardData['_typed'])) {
            $isStale = $this->_overtaken($id, $wizardData) !== [];
        }
        if (empty($wizardData) || $isStale) {
            $wizardData = (new SeasonWizardLoader())->load($id);
            $wizardData['_loaded_version'] = $loaderVersion;
            $wizardData['loaded'] = $this->_marks($wizardData);
            $session->write($sessionKey, $wizardData);
        }

        if ($this->request->is(['post', 'put'])) {
            $postData = $this->request->getData();
            $action   = $postData['_wizard_action'] ?? 'next';
            unset($postData['_wizard_action']);

            if ($action === 'cancel' || $action === 'reload') {
                $session->delete($sessionKey);

                return $this->redirect($action === 'reload' ? $wizardBase . '/1' : ['action' => 'view', $id]);
            }
            $wizardData['_typed'] = true;
            $wizardData["step{$step}"] = $postData;
            $session->write($sessionKey, $wizardData);

            if ($action === 'back' && $step > 1) {
                return $this->redirect($wizardBase . '/' . ($step - 1));
            } elseif ($action === 'update') {
                return $this->_updateSeason($wizardData, $id);
            } else {
                return $this->redirect($wizardBase . '/' . min($step + 1, $totalSteps));
            }
        }

        // What the season has already, and what the steps as answered would do to it.
        $practiceImpact = $this->_computePracticeImpact($id, $wizardData);
        $eventGroups = (new SeasonEvents())->series($id);

        $this->set([
            'editMode' => true,
            'overtaken' => $this->_overtaken($id, $wizardData),
            'practiceImpact' => $practiceImpact,
            'totalPracticeCount' => $practiceImpact['total_count'],
            'pastPracticeCount' => $practiceImpact['past_count'],
            'protectedByAssocCount' => $practiceImpact['protected_count'],
            'eventGroups' => $eventGroups,
            'eventImpact' => $this->_computeEventImpact($id, $wizardData, $eventGroups),
        ] + $this->_wizardChoices($step, $wizardData, $id) + compact('step', 'totalSteps', 'wizardData', 'wizardBase'));

        return $this->render('wizard');
    }

    /**
     * The season's practices, and what applying step 3 to them would do: how many would go, how many
     * are kept, and how many would be made.
     *
     * @param int $id Season ID.
     * @param array<string, mixed> $wizardData Current wizard session data.
     * @return array<string, mixed>
     */
    private function _computePracticeImpact(int $id, array $wizardData): array
    {
        $s3 = (array)($wizardData['step3'] ?? []);
        $s1 = (array)($wizardData['step1'] ?? []);
        $today = date('Y-m-d');
        $schedule = new PracticeSchedule((array)($s3['days'] ?? []));
        $dates = $this->fetchTable('SeasonPractices')->find()
            ->select(['SeasonPractices.id', 'SeasonPractices.date'])
            ->where(['SeasonPractices.season_id' => $id])
            ->all()
            ->combine('id', fn($practice): string => $practice->get('date')->format('Y-m-d'))
            ->toArray();
        $kept = array_intersect_key($dates, array_flip($schedule->irreplaceable(array_keys($dates))));
        $impact = [
            'total_count' => count($dates),
            'past_count' => count(array_filter($dates, fn(string $date): bool => $date < $today)),
            'protected_count' => count($kept),
            'regen_enabled' => false,
        ];
        $start = $s1['start_date'] ?? null;
        $end = $s1['end_date'] ?? null;
        $hasDates = PracticeSchedule::isDay($start) && PracticeSchedule::isDay($end);
        if (empty($s3['regenerate_practices']) || !$hasDates) {
            return $impact;
        }

        $choice = $s3['regenerate_from'] ?? 'today';
        $from = PracticeSchedule::startingFrom($choice, $s3['regenerate_from_custom'] ?? null, $start);
        $future = array_filter($dates, fn(string $date): bool => $date >= $from);
        $keptOnes = array_intersect_key($future, $kept);

        $labels = [
            1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'), 5 => __('Friday'),
            6 => __('Saturday'), 7 => __('Sunday'),
        ];
        $byDay = [];
        foreach ($schedule->practices($from, $end) as [$date, $slot]) {
            $weekday = (int)date('N', (int)strtotime($date));
            $byDay[$weekday]['dates'][$date] = true;
            $byDay[$weekday]['times'][$slot['start_time'] . '–' . $slot['end_time']] = true;
            $byDay[$weekday]['total'] = ($byDay[$weekday]['total'] ?? 0) + 1;
        }
        ksort($byDay);
        $newByDay = [];
        foreach ($byDay as $weekday => $made) {
            $newByDay[$weekday] = [
                'label' => $labels[$weekday],
                'occurrences' => count($made['dates']),
                'slot_count' => count($made['times']),
                'slot_times' => array_keys($made['times']),
                'total' => $made['total'],
            ];
        }

        return [
            'regen_enabled' => true,
            'from_date' => $from,
            'from_label' => $choice,
            'future_total' => count($future),
            'future_unprotected' => count($future) - count($keptOnes),
            'future_protected' => count($keptOnes),
            'new_total' => array_sum(array_column($newByDay, 'total')),
            'new_by_day' => $newByDay,
        ] + $impact;
    }

    /**
     * What redefining event series in step 5 would do: for each, how many events would go, how many
     * are kept, and how many would be made.
     *
     * @param int $id Season ID.
     * @param array<string, mixed> $wizardData Session wizard data.
     * @param list<array<string, mixed>> $eventGroups The season's series (SeasonEvents::series()).
     * @return array{any_regen_enabled: bool, total_future_unprotected: int, total_new: int,
     *   groups: array<string, array<string, mixed>>}
     */
    private function _computeEventImpact(int $id, array $wizardData, array $eventGroups): array
    {
        $events = new SeasonEvents();
        $season = $this->Seasons->get($id);
        $impact = ['any_regen_enabled' => false, 'total_future_unprotected' => 0, 'total_new' => 0, 'groups' => []];
        foreach ($eventGroups as $group) {
            $key = $group['key'];
            $rule = $wizardData['step5']['redefinitions'][$key] ?? [];
            $impact['groups'][$key] = ['regen_enabled' => false, 'key' => $key, 'name' => $group['name']];
            if (empty($rule['enabled'])) {
                continue;
            }
            $choice = $rule['from_label'] ?? 'today';
            $from = PracticeSchedule::startingFrom(
                $choice,
                $rule['from_date_custom'] ?? null,
                $season->start_date->format('Y-m-d'),
            );
            [$going, $kept] = $events->removable($group, $from);
            $new = count($events->dates($rule, $season, $from));

            $impact['any_regen_enabled'] = true;
            $impact['total_future_unprotected'] += count($going);
            $impact['total_new'] += $new;
            $impact['groups'][$key] = [
                'regen_enabled' => true,
                'key' => $key,
                'name' => $group['name'],
                'type_id' => $group['type_id'],
                'from_date' => $from,
                'from_label' => $choice,
                'future_total' => count($going) + $kept,
                'future_unprotected' => count($going),
                'future_protected' => $kept,
                'new_total' => $new,
            ];
        }

        return $impact;
    }

    /**
     * Create a jumbotron widget for a newly created season.
     *
     * @param \App\Model\Entity\Season $season
     * @param array                    $s8  Step-8 (review) wizard data.
     * @param array                    $s1  Step-1 wizard data (for fallback name).
     */
    private function _createSeasonJumbotronWidget(
        Season $season,
        array $s8,
        array $s1,
    ): void {
        $widgetsTable      = $this->fetchTable('CmsWidgets');

        // Never create a second widget for a season (belt-and-suspenders: callers
        // also check, but this guarantees no duplicates regardless of entry point).
        if ($widgetsTable->find()->where(['CmsWidgets.season_id' => $season->id])->count() > 0) {
            return;
        }

        $widgetName = trim($s8['widget_name'] ?? '');
        if ($widgetName === '') {
            foreach (\Cake\Core\Configure::read('App.configuredLocales', ['en']) as $rl) {
                if (!empty($s1['_translations'][$rl]['name'])) {
                    $widgetName = $s1['_translations'][$rl]['name'];
                    break;
                }
            }
        }

        $isActive  = !empty($s8['widget_is_active']);
        $maxOrder  = $widgetsTable->find()
            ->where(['is_active' => true])
            ->select(['sort_order'])
            ->orderBy(['sort_order' => 'DESC'])
            ->first()?->sort_order ?? 0;

        // Every word here is a placeholder, and none of it is written in any one language.
        // AppController resolves {{season.*}} from the season record at render time (name and
        // dates already localised) and {{season.registration.*}} from cms_tokens in the visitor's
        // language -- so the widget announces the season in French to a French reader without an
        // administrator editing it, and reads sensibly if they do, in the visual editor.
        $linked = fn(string $key): array => ['key' => $key, 'linked' => true];
        (new VisualBlocks())->createWidget('jumbotron', [
            'name'       => $widgetName,
            'is_active'  => $isActive,
            'sort_order' => $isActive ? (int)$maxOrder + 1 : 0,
            'season_id'  => $season->id,
        ], [
            'settings' => [
                'heading' => $linked('season.registration.headline'),
            ],
            'items' => [
                ['type' => 'detail', 'fields' => [
                    'label' => $linked('season.registration.starts'),
                    'value' => $linked('season.start_date'),
                ]],
                ['type' => 'detail', 'fields' => [
                    'label' => $linked('season.registration.ends'),
                    'value' => $linked('season.end_date'),
                ]],
                ['type' => 'button', 'fields' => [
                    'label' => $linked('season.registration.cta'),
                    'url'   => $linked('season.register_url'),
                    'style' => 'warning',
                    'icon'  => 'bi-pencil-square',
                ]],
            ],
        ], array_values((array)Configure::read('App.configuredLocales', ['en'])));
    }

    /**
     * Return the season's widget (jumbotron) if one exists, else null.
     * Used to avoid prompting to create a duplicate.
     */
    private function _seasonWidget(int $seasonId): ?\Cake\Datasource\EntityInterface
    {
        return $this->fetchTable('CmsWidgets')
            ->find()
            ->where(['CmsWidgets.season_id' => $seasonId])
            ->first();
    }

    // ── Mini-wizard: add practices to an existing season ──────────────────────

    /**
     * Two-step mini-wizard to add a practice schedule to an existing season.
     * Step 1: configure schedule (reuses step3 element).
     * Step 2: review and confirm.
     */
    /**
     * Where a multi-step wizard should exit to, remembered across its steps.
     *
     * A wizard is several requests, each redirecting to the next step, so a
     * ?redirect on the launching link would be lost after the first one. It is
     * recorded in the wizard's own session data on the way in and read again on
     * cancel and on completion. Local paths only -- it arrives in a query string.
     *
     * @param array<string, mixed> $savedData Wizard session data, updated in place.
     * @param array<string, mixed>|string $default
     * @return array<string, mixed>|string
     */
    private function _rememberWizardExit(array &$savedData, string $sessionKey, array|string $default): array|string
    {
        $asked = $this->_localPath($this->request->getQuery('redirect'));
        if ($asked !== null) {
            $savedData['exit_url'] = $asked;
            $this->request->getSession()->write($sessionKey, $savedData);
        }

        return $savedData['exit_url'] ?? $default;
    }

    /**
     * Two-step mini-wizard to add a practice schedule to an existing season.
     * Step 1: configure the schedule (reuses the step3 element).
     * Step 2: review and confirm.
     *
     * From today on: a past practice is attendance to take and, where the coaches are paid by the
     * practice, money owed. One the season has already, at that time and place, is not made twice.
     */
    public function addPractices(int $id, int $step = 1): ?Response
    {
        $season = $this->Seasons->get($id);
        $sessionKey = "SeasonPracticeWizard.{$id}";
        $session = $this->request->getSession();
        $savedData = $session->read($sessionKey) ?? [];
        $wizardBase = '/admin/season/seasons/add-practices/' . $id;
        $exit = $this->_rememberWizardExit($savedData, $sessionKey, ['action' => 'view', $id]);
        $from = PracticeSchedule::startingFrom('today', null, $season->start_date->format('Y-m-d'));
        $to = $season->end_date->format('Y-m-d');

        if ($this->request->is(['post', 'put'])) {
            $postData = $this->request->getData();
            $action = $postData['_wizard_action'] ?? 'next';
            unset($postData['_wizard_action']);

            if ($action === 'back') {
                if ($step <= 1) {
                    $session->delete($sessionKey);

                    return $this->redirect($exit);
                }

                return $this->redirect($wizardBase . '/' . ($step - 1));
            }

            if ($step === 1) {
                $savedData['step3'] = $postData;
                $session->write($sessionKey, $savedData);
            }

            if ($action !== 'create') {
                return $this->redirect($wizardBase . '/2');
            }

            $schedule = new PracticeSchedule((array)($savedData['step3']['days'] ?? []));
            $userId = $this->request->getAttribute('identity')?->get('id');
            $made = $this->_addToSeason(fn(): int => $schedule->add($id, $from, $to, $userId));
            if ($made === null) {
                return $this->redirect($wizardBase . '/1');
            }
            $session->delete($sessionKey);
            $this->Flash->success(__n('{0} practice added.', '{0} practices added.', $made, $made));

            return $this->redirect($exit);
        }

        $wizardData = $savedData;
        $wizardData['step1'] = ['start_date' => $from, 'end_date' => $to];
        $taken = (new PracticeSchedule([]))->taken($id, $from);
        $this->set($this->_practicePlaces() + $this->_newPlaceChoices() + [
            'practiceGroups' => $this->fetchTable('ClubPracticeGroups')
                ->find('translations')
                ->orderBy(['ClubPracticeGroups.sort_order' => 'ASC'])
                ->all()
                ->toArray(),
            'practiceCosts' => $this->_calculatePracticeCosts($wizardData, $taken),
        ] + compact('season', 'step', 'wizardData', 'wizardBase'));

        return null;
    }

    /**
     * Run what a mini-wizard adds to a season, in one transaction.
     *
     * @param callable $add Returns how many it made.
     * @return int|null How many, or null when one could not be saved, and so none was.
     */
    private function _addToSeason(callable $add): ?int
    {
        try {
            return $this->Seasons->getConnection()->transactional($add);
        } catch (PersistenceFailedException | QueryException $e) {
            Log::error('[SeasonWizard] nothing added: ' . $e->getMessage(), ['exception' => $e]);
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $this->Flash->error(__('Nothing was saved: something in this step could not be. Check it, and save again.'));

            return null;
        }
    }

    /**
     * Two-step mini-wizard to add recurring events to an existing season.
     * Step 1: configure events (reuses step5 element).
     * Step 2: review and confirm.
     */
    public function addEvents(int $id, int $step = 1): \Cake\Http\Response|null
    {
        $season     = $this->Seasons->get($id);
        $sessionKey = "SeasonEventWizard.{$id}";
        $session    = $this->request->getSession();
        $savedData  = $session->read($sessionKey) ?? [];
        $wizardBase = '/admin/season/seasons/add-events/' . $id;

        // Remembered in the wizard's own session data rather than carried in the
        // query string: this runs over several steps, each a fresh redirect, and
        // the caller should not have to thread ?redirect through all of them. The
        // season manager launches this and wants the finished wizard to come back
        // to the season, not to the seasons index.
        $exit = $this->_rememberWizardExit($savedData, $sessionKey, ['action' => 'view', $id]);

        if ($this->request->is(['post', 'put'])) {
            $postData = $this->request->getData();
            $action   = $postData['_wizard_action'] ?? 'next';
            unset($postData['_wizard_action']);

            if ($action === 'back') {
                if ($step <= 1) {
                    $session->delete($sessionKey);
                    return $this->redirect($exit);
                }
                return $this->redirect($wizardBase . '/' . ($step - 1));
            }

            if ($step === 1) {
                $savedData['step5'] = $postData;
                $session->write($sessionKey, $savedData);
            }

            if ($action === 'create') {
                $userId = $this->request->getAttribute('identity')?->get('id');
                $made = $this->_addToSeason(fn(): int => array_sum(array_map(
                    fn(array $rule): int => SeasonWizardSaver::isNamed($rule)
                        ? (new SeasonEvents())->add($rule, $season, $userId)
                        : 0,
                    (array)($savedData['step5']['events'] ?? []),
                )));
                if ($made === null) {
                    return $this->redirect($wizardBase . '/1');
                }
                $session->delete($sessionKey);
                $this->Flash->success(__n('{0} event added.', '{0} events added.', $made, $made));

                return $this->redirect($exit);
            }

            return $this->redirect($wizardBase . '/2');
        }

        $wizardData          = $savedData;
        $wizardData['step1'] = [
            'start_date' => $season->start_date->format('Y-m-d'),
            'end_date'   => $season->end_date->format('Y-m-d'),
        ];

        // Pre-populate with one blank event row so the user doesn't need to click "Add"
        if (empty($wizardData['step5']['events'])) {
            $wizardData['step5'] = ['events' => [[]]];
        }

        // Derive active practice days from existing practices for step5 context
        $practices = $this->fetchTable('SeasonPractices')
            ->find()
            ->where(['SeasonPractices.season_id' => $id])
            ->select(['date', 'start_time', 'end_time'])
            ->orderBy(['SeasonPractices.date' => 'ASC', 'SeasonPractices.start_time' => 'ASC'])
            ->all();

        $practiceDayMap = [];
        foreach ($practices as $p) {
            $dow = (int)(new DateTime($p->date->format('Y-m-d')))->format('N');
            if (!isset($practiceDayMap[$dow])) {
                $practiceDayMap[$dow] = ['enabled' => 1, 'slots' => []];
            }
            if (empty($practiceDayMap[$dow]['slots'])) {
                $practiceDayMap[$dow]['slots'][] = [
                    'start_time' => $p->start_time->format('H:i'),
                    'end_time'   => $p->end_time->format('H:i'),
                ];
            }
        }
        $wizardData['step3'] = ['days' => $practiceDayMap];

        $eventTypes = $this->fetchTable('ClubEventTypes')
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->find('selectable')
            ->orderBy(['ClubEventTypes_name_translation.content' => 'ASC'])
            ->all();

        $clubEventPlaces = [];
        foreach (
            $this->fetchTable('Places')
                ->find('translations')
                ->where(['Places.is_used_for_club_events' => true])
                ->orderBy(['Places_name_translation.content' => 'ASC'])
                ->all()
            as $f
        ) {
            $clubEventPlaces[$f->id] = $f->name;
        }

        $this->set($this->_newPlaceChoices()
            + compact('season', 'step', 'wizardData', 'wizardBase', 'eventTypes', 'clubEventPlaces'));

        return null;
    }
}
