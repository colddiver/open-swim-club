<?php
declare(strict_types=1);

namespace App\Controller\Admin\Season;

use App\Controller\AppController;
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
use App\Service\RequestThrottle;
use App\Service\Season\SeasonDocument;
use App\Service\Season\SeasonWizardValidator;
use Cake\Core\Configure;
use Cake\Database\Expression\IdentifierExpression;
use Cake\Http\Response;
use Cake\Log\Log;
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
                'OR' => [
                    'SeasonPractices.is_cancelled IS' => null,
                    'SeasonPractices.is_cancelled' => false,
                ],
            ]);

        $members = $this->fetchTable('SeasonMemberships')->find();
        $members
            ->select(['count' => $members->func()->count('*')])
            ->where([
                'SeasonMemberships.season_id' => new IdentifierExpression('Seasons.id'),
                'OR' => [
                    'SeasonMemberships.is_cancelled IS' => null,
                    'SeasonMemberships.is_cancelled' => false,
                ],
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
                'ClubAwardRecipients',
                'ClubExecutives', 'ClubExecutives.Users', 'ClubExecutives.ClubExecutiveRoles',
                'ClubCoaches', 'ClubCoaches.Users',
                'ClubCommitteeMembers', 'ClubCommitteeObjectives',
                'ClubEvents', 'ClubEvents.ClubEventTypes',
                'SeasonMembershipPackages',
                'SeasonMemberships' => function ($q) {
                    return $q->contain([
                        'Users',
                        'SeasonMembershipPackages',
                        'SwimAgeGroups' => fn($sq) => $sq->find('translations'),
                    ]);
                },
                'ClubNewsArticles', 'SeasonPractices', 'SeasonPractices.Places',
                'StoreOrders', 'ClubExpenses', 'ClubRevenues',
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
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $season->created_by = $user_id;
            $season->modified_by = $user_id;
            
            if ($this->Seasons->save($season)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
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
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $season->modified_by = $user_id;
            
            if ($this->Seasons->save($season)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set('liabilityWaivers', $this->liabilityWaiverOptions());
        $this->set(compact('season'));
        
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
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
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
        $json = fn(array $data): Response => $this->response->withType('application/json')
            ->withStringBody((string)json_encode($data));
        if (!$this->describes()) {
            return $json(['ai' => 'off']);
        }
        $identity = $this->request->getAttribute('identity');
        $userId = $identity !== null ? (string)$identity->get('id') : null;
        try {
            $text = DocumentInput::text($this->request, __('Paste the schedule’s text, or choose its file.'));
        } catch (RuntimeException $e) {
            return $json(['ai' => 'unavailable', 'error' => $e->getMessage()]);
        }
        if (RequestThrottle::forAi()->hit($this->request, $userId)) {
            return $json([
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
            return $json([
                'ai' => 'unavailable',
                'error' => __('The model did not read the schedule. Enter the practices as usual, or try again later.'),
            ]);
        }
        $session->write('SeasonWizardSchedule', [
            'proposal' => $document->proposedSlots($reading['rows']),
            'notes' => $reading['notes'],
            'dropped' => $reading['dropped'],
        ]);

        return $json(['ai' => 'ok', 'rows' => count($reading['rows'])]);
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
        $data     = $this->_loadSeasonIntoWizard($id);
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
                return $this->_finalizeSeasonWizard($wizardData);
            } else {
                // 'next' and 'skip' both advance to the next step
                return $this->redirect($wizardBase . '/' . min($step + 1, $totalSteps));
            }
        }

        $places       = [];
        $placesByType = [];
        $placeLanes   = [];
        // Each pool's usual swimmers per lane, which pre-fills a slot when the pool is picked.
        $placeLaneCapacity = [];
        $clubEventPlaces = [];
        $placesTable  = $this->fetchTable('Places');
        foreach (
            $placesTable
                ->find('translations')
                ->where(['Places.is_used_for_season_practices' => true])
                ->orderBy(['Places_name_translation.content' => 'ASC'])
                ->all()
            as $f
        ) {
            $places[$f->id] = $f->name;
            $placesByType[(int)$f->place_type_id][$f->id] = $f->name;
            $placeLanes[$f->id] = (int)($f->lanes ?? 0);
            $usual = $f->get('lane_capacity');
            $placeLaneCapacity[$f->get('id')] = $usual !== null ? (int)$usual : null;
        }
        $this->set('placeLaneCapacity', $placeLaneCapacity);
        $eventPlaces = $placesTable
            ->find('translations')
            ->where(['Places.is_used_for_club_events' => true])
            ->orderBy(['Places_name_translation.content' => 'ASC'])
            ->all();
        foreach ($eventPlaces as $f) {
            $clubEventPlaces[$f->id] = $f->name;
        }

        $eventTypes = $this->fetchTable('ClubEventTypes')
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->find('selectable')
            ->orderBy(['ClubEventTypes_name_translation.content' => 'ASC'])
            ->all();

        // Compute practice cost totals for step 4 recommendation
        $practiceCosts = $this->_calculatePracticeCosts($wizardData);

        // Fetch the most recent season's data for pre-fill in steps 1 and 2
        $previousSeason = $this->fetchTable('Seasons')
            ->find('translations')
            ->contain(['SeasonMembershipPackages'])
            ->orderBy(['Seasons.id' => 'DESC'])
            ->limit(1)
            ->first();

        $clubRoles = $this->fetchTable('ClubExecutiveRoles')
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['ClubExecutiveRoles_name_translation.content' => 'ASC'])
            ->all();

        $coachRoles = $this->fetchTable('ClubCoachRoles')
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['ClubCoachRoles_name_translation.content' => 'ASC'])
            ->all();

        $users = $this->fetchTable('Users')
            ->find()
            ->select(['id', 'first_name', 'last_name'])
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->all()
            ->combine('id', function ($u) { return $u->last_name . ', ' . $u->first_name; })
            ->toArray();

        $storeProducts = $this->fetchTable('StoreProducts')
            ->find('translations')
            ->contain(['StoreProductVariants', 'StoreProductPhotos'])
            ->where(['StoreProducts.is_active' => true])
            ->orderBy(['StoreProducts.id' => 'ASC'])
            ->all();

        $swimCourses   = $this->fetchTable('SwimCourses')->find('translations')->find('list', keyField: 'id', valueField: 'name')->toArray();
        $placeTypes = $this->fetchTable('PlaceTypes')->find('list', keyField: 'id', valueField: 'name')->toArray();

        $liabilityWaivers = $this->liabilityWaiverOptions();

        $feeTypes = $this->fetchTable('ClubFeeTypes')
            ->find('translations')
            ->orderBy(['ClubFeeTypes.applies_to' => 'ASC', 'ClubFeeTypes.code' => 'ASC'])
            ->all()
            ->toArray();

        $governingBodyYears = $this->fetchTable('ClubGoverningBodyYears')
            ->find()
            ->contain(['ClubGoverningBodies'])
            ->orderBy(['ClubGoverningBodyYears.start_date' => 'DESC'])
            ->all()
            ->combine('id', fn($y) => ($y->club_governing_body->name ?? '?') . ' — ' . $y->year_label)
            ->toArray();

        $practiceGroups = $this->fetchTable('ClubPracticeGroups')
            ->find('translations')
            ->orderBy(['ClubPracticeGroups.sort_order' => 'ASC'])
            ->all()
            ->toArray();

        // Build coach packages list from step 4 wizard data for use in step 6.
        $coachPackages = $this->_buildCoachPackagesForStep6($wizardData, $practiceGroups);

        // Last season's words for anyone who has coached before, so a returning
        // coach's biography can be carried forward instead of retyped. Offered,
        // not imposed: step 6 pre-fills the box and the administrator edits it.
        $previousCoachBios = $this->_coachBiosByUser($seasonId ?? null);

        // Edit-mode-only variables — null/empty defaults for new-season wizard.
        $existingSeasonWidget = null; // a brand-new season never has a widget yet
        $eventsLocked         = false;
        $eventsLockCounts     = [];
        $eventImpact          = [];
        $eventGroups          = [];
        $practiceImpact       = [];
        $totalPracticeCount   = 0;
        $pastPracticeCount    = 0;
        $protectedByAssocCount = 0;

        // A model reads a pool's schedule into step 3 (not in the edit wizard).
        $this->set('readsSchedule', $this->describes());
        $this->set('scheduleProposals', $session->read('SeasonWizardSchedule'));

        // Governing-body fees inherited from the year covering the season's start.
        $inherited     = $this->_inheritedGovBodyFees($wizardData['step1']['start_date'] ?? null);
        $govBodyYear   = $inherited['year'];
        $govFeeTypes   = $inherited['feeTypes'];
        $govFeesByType = $inherited['feesByType'];
        $govBody       = $inherited['body'];

        $this->set(compact(
            'step', 'totalSteps', 'wizardData', 'places', 'placesByType', 'placeLanes', 'clubEventPlaces', 'eventTypes',
            'practiceCosts', 'previousSeason', 'clubRoles', 'coachRoles',
            'users', 'wizardBase', 'storeProducts', 'swimCourses', 'placeTypes',
            'liabilityWaivers', 'feeTypes', 'governingBodyYears', 'practiceGroups',
            'coachPackages', 'previousCoachBios', 'existingSeasonWidget', 'govBodyYear', 'govFeeTypes', 'govFeesByType', 'govBody',
            'eventsLocked', 'eventsLockCounts', 'eventImpact', 'eventGroups',
            'practiceImpact', 'totalPracticeCount', 'pastPracticeCount', 'protectedByAssocCount'
        ));

        return null;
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
     * Calculate estimated practice costs from wizard data.
     *
     * @param array $wizardData Session wizard data.
     * @return array Keys: facility, coaching, total, practices.
     */
    private function _calculatePracticeCosts(array $wizardData): array
    {
        $step1 = $wizardData['step1'] ?? [];
        $step3 = $wizardData['step3'] ?? [];
        $days  = $step3['days'] ?? [];

        if (empty($step1['start_date']) || empty($step1['end_date']) || empty($days)) {
            return ['facility' => 0.0, 'coaching' => 0.0, 'total' => 0.0, 'practices' => 0];
        }

        $startDate = new \DateTime($step1['start_date']);
        $endDate   = new \DateTime($step1['end_date']);
        $endDate->setTime(23, 59, 59);

        $totalPlace  = 0.0;
        $totalCoaching  = 0.0;
        $totalPractices = 0;
        $current        = clone $startDate;

        while ($current <= $endDate) {
            $dow = (int)$current->format('N'); // 1=Mon … 7=Sun
            $d   = $days[$dow] ?? null;
            if ($d && !empty($d['enabled'])) {
                foreach ($d['slots'] ?? [] as $slot) {
                    if (!empty($slot['start_time']) && !empty($slot['end_time'])) {
                        $costType = $slot['cost_type'] ?? 'per_hour';
                        $place = (float)($slot['pool_rental_fee_per_hour'] ?? 0);
                        $coaching = (float)($slot['coaching_fee_per_hour']    ?? 0);
                        if ($costType === 'unit') {
                            $totalPlace  += $place;
                            $totalCoaching  += $coaching;
                            $totalPractices++;
                        } else {
                            $s = new \DateTime($slot['start_time']);
                            $e = new \DateTime($slot['end_time']);
                            if ($e > $s) {
                                $hours = ($e->getTimestamp() - $s->getTimestamp()) / 3600.0;
                                $totalPlace  += $place * $hours;
                                $totalCoaching  += $coaching * $hours;
                                $totalPractices++;
                            }
                        }
                    }
                }
            }
            $current->modify('+1 day');
        }

        return [
            'facility'  => round($totalPlace, 2),
            'coaching'  => round($totalCoaching, 2),
            'total'     => round($totalPlace + $totalCoaching, 2),
            'practices' => $totalPractices,
        ];
    }

    /**
     * Validate wizard session data before any DB writes.
     * Returns a flat list of human-readable error strings (empty = no errors).
     *
     * @param array $data Full wizard session data.
     * @return string[]
     */
    /**
     * Apply the biographies submitted for a coach in the wizard.
     *
     * A coach gets a fresh club_coaches row every season and the biography hangs
     * off that row, so a returning coach starts blank each year unless the text
     * is carried over. The wizard offers last season's words as a starting point
     * (see _coachBiosByUser); this is the half that saves whatever the
     * administrator settled on.
     *
     * Only writes when at least one locale has text. An untouched, empty block
     * must not overwrite a biography that is already on the row.
     *
     * @param \Cake\Datasource\EntityInterface $coach The coach being saved.
     * @param array $coachData One row of the step-6 submission.
     * @param array<int, string> $locales Configured locales.
     */
    private function _applyCoachBiography($coach, array $coachData, array $locales): void
    {
        $submitted = $coachData['biography'] ?? [];
        if (!is_array($submitted)) {
            return;
        }

        $values  = [];
        $hasText = false;
        foreach ($locales as $locale) {
            $value = trim((string)($submitted[$locale] ?? ''));
            $values[$locale] = $value;
            if (trim(strip_tags($value)) !== '') {
                $hasText = true;
            }
        }

        if (!$hasText && $coach->isNew()) {
            return;
        }

        // Through translation() rather than set('_translations', [...]): the
        // behaviour expects translation entities, and raw arrays only survive
        // when they go through the marshaller.
        foreach ($values as $locale => $value) {
            $coach->translation($locale)->set('biography', $value);
        }
        $coach->setDirty('_translations', true);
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

    /**
     * Run a callback with email triggers suppressed, restoring the prior flag
     * afterwards. Wraps the season wizard's bulk exec/coach upserts so the
     * EmailTriggerBehavior on ClubExecutives/ClubCoaches does NOT blast a
     * `.assigned` notification to the whole team on every wizard save or edit.
     * Deliberate single assignments (Admin\Club\ExecutivesController,
     * Admin\Club\CoachesController, SeasonManagerController) are unaffected and
     * still notify. The flag is also honoured by EmailDispatcher itself, so it is
     * scoped to the save transaction only — coach-membership invites, sent after
     * the transaction, are NOT suppressed.
     *
     * @param callable $fn The work to run while triggers are suppressed.
     * @return mixed Whatever $fn returns.
     */
    private function _withTriggersSuppressed(callable $fn): mixed
    {
        $prev = \Cake\Core\Configure::read('App.emailTriggers.suppress');
        \Cake\Core\Configure::write('App.emailTriggers.suppress', true);
        try {
            return $fn();
        } finally {
            \Cake\Core\Configure::write('App.emailTriggers.suppress', $prev);
        }
    }

    /**
     * Finalize the wizard: persist season, practices, expenses, and events.
     *
     * @param array $data All wizard step data from session.
     * @return \Cake\Http\Response
     */
    private function _finalizeSeasonWizard(array $data): \Cake\Http\Response
    {
        $preflightErrors = (new SeasonWizardValidator())->errors($data);
        if (!empty($preflightErrors)) {
            foreach ($preflightErrors as $msg) {
                $this->Flash->error($msg);
            }
            return $this->redirect('/admin/season/seasons/wizard/8');
        }

        $s1 = $data['step1'] ?? [];
        $s2 = $data['step2'] ?? [];
        $s3 = $data['step3'] ?? [];
        $s4 = $data['step4'] ?? [];
        $s5 = $data['step5'] ?? [];
        $s6 = $data['step6'] ?? [];
        $s7 = $data['step7'] ?? [];
        $s8 = $data['step8'] ?? [];

        $this->_persistPlaceRentalRates($s3['days'] ?? []);

        $userId = $this->request->getAttribute('identity')?->id ?? null;

        $seasonsTable       = $this->fetchTable('Seasons');
        $practicesTable     = $this->fetchTable('SeasonPractices');
        $eventsTable        = $this->fetchTable('ClubEvents');
        $expensesTable      = $this->fetchTable('ClubExpenses');
        $expenseTypesTable  = $this->fetchTable('ClubExpenseTypes');
        $packagesTable      = $this->fetchTable('SeasonMembershipPackages');
        $execsTable         = $this->fetchTable('ClubExecutives');
        $coachesTable       = $this->fetchTable('ClubCoaches');
        $usersTable         = $this->fetchTable('Users');
        $swimAgeGroupsTable = $this->fetchTable('SwimAgeGroups');

        // Extract non-translation fields from step 1; _translations come directly from form.
        $s1Clean = array_diff_key($s1, array_flip(['_translations']));
        $seasonData = array_merge($s1Clean, [
            '_translations'              => $s1['_translations'] ?? [],
            'club_liability_waiver_id'   => !empty($s1['club_liability_waiver_id']) ? (int)$s1['club_liability_waiver_id'] : null,
            'is_closed_for_registration' => 0,
        ]);

        $season = $seasonsTable->newEntity($seasonData);
        // created_by / modified_by are not mass-assignable; set directly.
        $season->set('created_by',  $userId, ['guard' => false]);
        $season->set('modified_by', $userId, ['guard' => false]);

        $coachMembershipEmails = []; // filled inside transaction, read outside

        $conn = $seasonsTable->getConnection();
        // Suppress exec/coach `.assigned` emails during the bulk wizard save; the
        // deliberate single-assignment admin pages still notify.
        $this->_withTriggersSuppressed(fn() => $conn->transactional(function () use (
            $season, $seasonsTable, $practicesTable, $eventsTable, $expensesTable,
            $expenseTypesTable, $packagesTable, $execsTable, $coachesTable,
            $usersTable, $swimAgeGroupsTable,
            $s2, $s3, $s4, $s5, $s6, $s7, $s1, $userId, &$coachMembershipEmails
        ) {
            if (!$seasonsTable->save($season)) {
                throw new \RuntimeException(__('The season could not be saved.'));
            }

            $seasonId  = $season->id;
            $startDate = new \DateTime($s1['start_date']);
            $endDate   = new \DateTime($s1['end_date']);
            $endDate->setTime(23, 59, 59);

            // Create practices
            $pgJunctionTable = $this->fetchTable('ClubPracticeGroupsSeasonPractices');
            $days    = $s3['days'] ?? [];
            $current = clone $startDate;
            while ($current <= $endDate) {
                $dow = (int)$current->format('N');
                $d   = $days[$dow] ?? null;
                if ($d && !empty($d['enabled'])) {
                    foreach ($d['slots'] ?? [] as $slot) {
                        if (!empty($slot['start_time']) && !empty($slot['end_time'])) {
                            $practice = $practicesTable->newEntity([
                                'date'             => $current->format('Y-m-d'),
                                'start_time'       => $slot['start_time'],
                                'end_time'         => $slot['end_time'],
                                'season_id'        => $seasonId,
                                'place_id'      => !empty($slot['place_id']) ? (int)$slot['place_id'] : null,
                                'place_type_id' => !empty($slot['place_type_id']) ? (int)$slot['place_type_id'] : 1,
                                'lanes'         => $this->_normalizeSlotLanes($slot),
                                'lane_capacity' => $this->_normalizeSlotLaneCapacity($slot),
                            ]);
                            $practice->set('created_by',  $userId, ['guard' => false]);
                            $practice->set('modified_by', $userId, ['guard' => false]);
                            if (!$practicesTable->save($practice)) {
                                throw new \RuntimeException(__('A practice could not be saved.'));
                            }
                            foreach ($slot['practice_group_ids'] ?? [] as $pgId) {
                                if (!empty($pgId)) {
                                    $pgJunctionTable->saveOrFail($pgJunctionTable->newEntity([
                                        'club_practice_group_id' => (int)$pgId,
                                        'season_practice_id'     => $practice->id,
                                    ]));
                                }
                            }
                        }
                    }
                }
                $current->modify('+1 day');
            }

            // Create recurring events
            $eventTemplates = $s5['events'] ?? [];
            foreach ($eventTemplates as $tpl) {
                $translations = $tpl['_translations'] ?? [];
                $hasName = false;
                foreach ($translations as $tData) {
                    if (!empty($tData['name'])) { $hasName = true; break; }
                }
                if (!$hasName) {
                    continue;
                }
                $this->_createRecurringEvents($eventsTable, $practicesTable, $tpl, $season, $userId);
            }

            // Save fee schedules from step 2, collect saved IDs indexed by step2 idx
            $feeSchedulesTable = $this->fetchTable('ClubFeeSchedules');
            $govFeeTypeIds = $this->fetchTable('ClubFeeTypes')->find()
                ->where(['is_governing_body_fee' => true])->all()->extract('id')->toList();
            $pkgFeeScheduleIds = []; // step2 index => saved schedule id
            foreach ($s2['fees'] ?? [] as $feeIdx => $fee) {
                if (empty($fee['fee_type_id']) || !isset($fee['amount'])) continue;
                // Governing-body fees are year-owned — never create a per-season copy.
                if (in_array((int)$fee['fee_type_id'], $govFeeTypeIds, true)) continue;
                $schedule = $feeSchedulesTable->newEntity([
                    'club_fee_type_id'           => (int)$fee['fee_type_id'],
                    'season_id'                  => $seasonId,
                    'amount'                     => (float)$fee['amount'],
                    'non_refundable_amount'      => !empty($fee['non_refundable_amount']) ? (float)$fee['non_refundable_amount'] : 0.00,
                    'non_refundable_after'       => !empty($fee['non_refundable_after']) ? $fee['non_refundable_after'] : null,
                    'valid_from'                 => !empty($fee['valid_from']) ? $fee['valid_from'] : null,
                    'valid_until'                => !empty($fee['valid_until']) ? $fee['valid_until'] : null,
                ]);
                $schedule->set('created_by',  $userId, ['guard' => false]);
                $schedule->set('modified_by', $userId, ['guard' => false]);
                $feeSchedulesTable->saveOrFail($schedule);
                $pkgFeeScheduleIds[$feeIdx] = $schedule->id;
            }

            $pkgFeesTable   = $this->fetchTable('SeasonMembershipPackageFees');
            $pkgGroupsTable = $this->fetchTable('SeasonMembershipPackagePracticeGroups');

            // Save membership packages; track coach packages by step4 index for step 6 matching.
            $savedCoachPkgsByIdx = []; // step4 array index => saved package entity
            foreach ($s4['packages'] ?? [] as $pkgIdx => $pkg) {
                $pkgTranslations = $pkg['_translations'] ?? [];
                $hasPkgName = false;
                foreach ($pkgTranslations as $tData) {
                    if (!empty($tData['name'])) { $hasPkgName = true; break; }
                }
                if (!$hasPkgName) {
                    continue;
                }
                $isForNewSwimmers = null;
                if (isset($pkg['is_for_new_swimmers']) && $pkg['is_for_new_swimmers'] !== '' && $pkg['is_for_new_swimmers'] !== null) {
                    $isForNewSwimmers = (bool)(int)$pkg['is_for_new_swimmers'];
                }
                $package = $packagesTable->newEntity([
                    '_translations'        => $pkgTranslations,
                    'season_id'            => $seasonId,
                    'fee'                  => isset($pkg['fee']) && $pkg['fee'] !== '' ? (float)$pkg['fee'] : null,
                    'is_for_new_swimmers'  => $isForNewSwimmers,
                    'is_coach_package'     => !empty($pkg['is_coach_package']),
                    // Practice limits apply to swimmer packages only; null = unlimited.
                    'weekly_practice_limit' => (empty($pkg['is_coach_package']) && isset($pkg['weekly_practice_limit']) && $pkg['weekly_practice_limit'] !== '') ? (float)$pkg['weekly_practice_limit'] : null,
                    'total_practice_limit'  => (empty($pkg['is_coach_package']) && isset($pkg['total_practice_limit'])  && $pkg['total_practice_limit']  !== '') ? (float)$pkg['total_practice_limit']  : null,
                    // Dates are NOT NULL. Swimmer packages are required to set them
                    // (UI + preflight); coach packages default to the season range.
                    'available_start_date' => !empty($pkg['available_start_date']) ? $pkg['available_start_date'] : (!empty($s1['start_date']) ? $s1['start_date'] : null),
                    'available_end_date'   => !empty($pkg['available_end_date'])   ? $pkg['available_end_date']   : (!empty($s1['end_date']) ? $s1['end_date'] : null),
                    // When the package *covers*, as opposed to when it may be bought.
                    // Left null on purpose when blank: null means the whole season,
                    // so defaulting these to the season dates would only bake in a
                    // copy that then goes stale if the season's dates move.
                    'validity_start_date'  => !empty($pkg['validity_start_date']) ? $pkg['validity_start_date'] : null,
                    'validity_end_date'    => !empty($pkg['validity_end_date'])   ? $pkg['validity_end_date']   : null,
                    'expiry_date'          => !empty($pkg['available_end_date'])
                        ? $pkg['available_end_date'] . ' 23:59:59'
                        : (!empty($s1['end_date']) ? $s1['end_date'] . ' 23:59:59' : null),
                ]);
                $package->set('created_by',  $userId, ['guard' => false]);
                $package->set('modified_by', $userId, ['guard' => false]);
                $packagesTable->saveOrFail($package);

                if (!empty($pkg['is_coach_package'])) {
                    $savedCoachPkgsByIdx[$pkgIdx] = $package;
                }

                // Link fee schedules. A 'gov:{id}' value references a year-owned
                // governing-body fee schedule directly; a numeric value is a step-2
                // index resolved to the schedule created above.
                $selectedFeeIdxs = array_filter((array)($pkg['fee_schedule_idxs'] ?? []));
                foreach ($selectedFeeIdxs as $feeIdx) {
                    if (is_string($feeIdx) && str_starts_with($feeIdx, 'gov:')) {
                        $schedId = (int)substr($feeIdx, 4);
                    } else {
                        $schedId = $pkgFeeScheduleIds[$feeIdx] ?? null;
                    }
                    if (!$schedId) continue;
                    $pkgFeeJunction = $pkgFeesTable->newEntity([
                        'season_membership_package_id' => $package->id,
                        'club_fee_schedule_id'         => $schedId,
                        'sort_order'                   => 0,
                    ]);
                    $pkgFeesTable->saveOrFail($pkgFeeJunction);
                }

                // Link practice groups
                foreach (array_filter((array)($pkg['practice_group_ids'] ?? [])) as $pgId) {
                    $pkgGroupsTable->saveOrFail($pkgGroupsTable->newEntity([
                        'season_membership_package_id' => $package->id,
                        'club_practice_group_id'       => (int)$pgId,
                    ]));
                }
            }

            // Save club executives
            foreach ($s6['executives'] ?? [] as $exec) {
                if (empty($exec['user_id']) || empty($exec['club_role_id'])) {
                    continue;
                }
                $executive = $execsTable->newEntity([
                    'club_executive_role_id' => (int)$exec['club_role_id'],
                    'user_id'                => $exec['user_id'],
                    'season_id'              => $seasonId,
                ]);
                $executive->set('created_by',  $userId, ['guard' => false]);
                $executive->set('modified_by', $userId, ['guard' => false]);
                $execsTable->saveOrFail($executive);
            }

            $membershipsTable = $this->fetchTable('SeasonMemberships');
            $configuredLocales = \Cake\Core\Configure::read('App.configuredLocales', ['en']);

            // Save coaches and auto-create swimmer memberships where a coach package is selected
            foreach ($s6['coaches'] ?? [] as $coachData) {
                if (empty($coachData['user_id'])) {
                    continue;
                }
                $coach = $coachesTable->newEntity([
                    'user_id'                      => $coachData['user_id'],
                    'season_id'                    => $seasonId,
                    'fee'                          => round((float)($coachData['fee'] ?? 0), 2),
                    'fee_type'                     => $coachData['fee_type'] ?? 'hourly',
                    'club_coach_role_id'           => !empty($coachData['coach_role_id']) ? (int)$coachData['coach_role_id'] : null,
                    'is_place_pass_provided'    => !empty($coachData['is_place_pass_provided']),
                    'is_club_membership_waived'    => !empty($coachData['is_club_membership_waived']),
                ]);
                $this->_applyCoachBiography($coach, $coachData, $configuredLocales);
                $coach->set('created_by',  $userId, ['guard' => false]);
                $coach->set('modified_by', $userId, ['guard' => false]);
                $coachesTable->saveOrFail($coach);

                // Auto-create swimmer membership if a coach package was selected
                $coachPkgIdx = $coachData['coach_package_id'] ?? '';
                if ($coachPkgIdx !== '' && isset($savedCoachPkgsByIdx[(int)$coachPkgIdx])) {
                    $coachPkg   = $savedCoachPkgsByIdx[(int)$coachPkgIdx];
                    $isFree     = ($coachPkg->fee === null || $coachPkg->fee <= 0);
                    $pgId       = !empty($coachData['coach_practice_group_id']) ? (int)$coachData['coach_practice_group_id'] : null;

                    // Resolve swim age group from user's date of birth (Dec 31 policy)
                    $swimAgeGroupId = null;
                    $coachUser = $usersTable->find()->select(['date_of_birth'])->where(['Users.id' => $coachData['user_id']])->first();
                    if ($coachUser && $coachUser->date_of_birth) {
                        $refDate = new \DateTime(date('Y') . '-12-31');
                        $dob = new \DateTime($coachUser->date_of_birth->format('Y-m-d'));
                        $age = (int)$refDate->diff($dob)->y;
                        $ageGroup = $swimAgeGroupsTable->find()->where([
                            'OR' => ['min_age IS' => null, 'min_age <=' => $age],
                        ])->andWhere([
                            'OR' => ['max_age IS' => null, 'max_age >=' => $age],
                        ])->first();
                        $swimAgeGroupId = $ageGroup?->id;
                    }

                    $membership = $membershipsTable->newEntity([
                        'user_id'                      => $coachData['user_id'],
                        'season_id'                    => $seasonId,
                        'season_membership_package_id' => $coachPkg->id,
                        'club_practice_group_id'       => $pgId,
                        'swim_age_group_id'            => $swimAgeGroupId,
                        'total_cost'                   => $coachPkg->fee ?? 0,
                        'is_paid'                      => $isFree ? true : false,
                        'is_coach_membership'          => true,
                        'is_complete'                  => $isFree ? true : false,
                        'is_cancelled'                 => false,
                    ]);
                    $membership->set('created_by',  $userId, ['guard' => false]);
                    $membership->set('modified_by', $userId, ['guard' => false]);
                    $membershipsTable->saveOrFail($membership);
                    // Track for email after transaction commits
                    $coachMembershipEmails[] = [
                        'user_id'       => $coachData['user_id'],
                        'membership_id' => $membership->id,
                        'pkg_fee'       => $coachPkg->fee,
                        'pkg_name'      => $coachPkg->name ?? '',
                    ];
                }
            }

            // Step 7: link regular store products + create group order
            $this->_persistSeasonStoreProducts($seasonsTable, $seasonId, $s7, $userId);
        }));

        // Send coach membership invitation emails (outside transaction so URLs resolve cleanly)
        $this->_sendCoachMembershipEmails($coachMembershipEmails, $season->name ?? '');

        // Step 8: optionally create a jumbotron widget
        if (!empty($s8['create_widget'])) {
            $this->_createSeasonJumbotronWidget($season, $s8, $s1);
        }

        $this->request->getSession()->delete('SeasonWizard');
        $this->Flash->success(__('The season has been created successfully with all practices and events.'));

        return $this->redirect(['action' => 'view', $season->id]);
    }

    /**
     * Generate individual event records from a recurring-event template.
     *
     * @param \Cake\ORM\Table              $eventsTable
     * @param \Cake\ORM\Table              $practicesTable
     * @param array                        $tpl     Event template from step 5.
     * @param \App\Model\Entity\Season     $season
     * @param mixed                        $userId
     * @param \DateTime|null               $fromDate  Only create events on/after this date.
     * @param bool                         $dryRun    Return count without saving.
     * @return int Number of events created (or that would be created on dry run).
     */
    private function _createRecurringEvents(
        \Cake\ORM\Table $eventsTable,
        \Cake\ORM\Table $practicesTable,
        array $tpl,
        \App\Model\Entity\Season $season,
        mixed $userId,
        ?\DateTime $fromDate = null,
        bool $dryRun = false
    ): int {
        $recMode   = $tpl['recurrence_mode'] ?? null;
        $seasonId  = $season->id;
        $startDate = new DateTime($season->start_date->format('Y-m-d'));
        $endDate   = new DateTime($season->end_date->format('Y-m-d'));

        $eventTypeId = (int)($tpl['event_type_id'] ?? 0);
        if (!$eventTypeId) {
            return 0;
        }

        $dates = [];

        // ── New recurrence modes ───────────────────────────────────────────────
        if ($recMode === 'standard') {
            $frequency = $tpl['std_frequency'] ?? 'weekly';
            $interval  = max(1, (int)($tpl['std_interval'] ?? 1));
            $stdDays   = array_map('intval', (array)($tpl['std_days'] ?? []));

            switch ($frequency) {
                case 'daily':
                    // Step N days from season start; include if day-of-week matches (or no filter)
                    $cur = clone $startDate;
                    while ($cur <= $endDate) {
                        if (empty($stdDays) || in_array((int)$cur->format('N'), $stdDays)) {
                            $dates[] = $cur->format('Y-m-d');
                        }
                        $cur->modify('+' . $interval . ' days');
                    }
                    break;

                case 'weekly':
                    // Every N weeks; within each included week add all selected days
                    $weekStart = clone $startDate;
                    $dow = (int)$weekStart->format('N');
                    if ($dow > 1) {
                        $weekStart->modify('-' . ($dow - 1) . ' days'); // back to Monday
                    }
                    while ($weekStart <= $endDate) {
                        foreach ($stdDays ?: [1, 2, 3, 4, 5, 6, 7] as $d) {
                            $candidate = (clone $weekStart)->modify('+' . ($d - 1) . ' days');
                            if ($candidate >= $startDate && $candidate <= $endDate) {
                                $dates[] = $candidate->format('Y-m-d');
                            }
                        }
                        $weekStart->modify('+' . $interval . ' weeks');
                    }
                    break;

                case 'monthly':
                    // Every N months; within each included month add all occurrences of selected days
                    $monthStart = (clone $startDate)->modify('first day of this month');
                    $monthStart->setTime(0, 0, 0);
                    $counter = 0;
                    while ($monthStart <= $endDate) {
                        if ($counter % $interval === 0) {
                            $monthEnd = (clone $monthStart)->modify('last day of this month');
                            $cur      = clone $monthStart;
                            while ($cur <= $monthEnd) {
                                if (empty($stdDays) || in_array((int)$cur->format('N'), $stdDays)) {
                                    if ($cur >= $startDate && $cur <= $endDate) {
                                        $dates[] = $cur->format('Y-m-d');
                                    }
                                }
                                $cur->modify('+1 day');
                            }
                        }
                        $monthStart->modify('+1 month');
                        $counter++;
                    }
                    break;

                case 'yearly':
                    // Every N years; within each included year add all occurrences of selected days
                    $yearStart = new \DateTime($startDate->format('Y') . '-01-01');
                    $counter   = 0;
                    while ($yearStart <= $endDate) {
                        if ($counter % $interval === 0) {
                            $yearEnd = new \DateTime($yearStart->format('Y') . '-12-31');
                            $cur     = clone $yearStart;
                            while ($cur <= $yearEnd) {
                                if (empty($stdDays) || in_array((int)$cur->format('N'), $stdDays)) {
                                    if ($cur >= $startDate && $cur <= $endDate) {
                                        $dates[] = $cur->format('Y-m-d');
                                    }
                                }
                                $cur->modify('+1 day');
                            }
                        }
                        $yearStart->modify('+1 year');
                        $counter++;
                    }
                    break;
            }
        } elseif ($recMode === 'practice') {
            $offset     = max(0, (int)($tpl['prac_offset'] ?? 0));
            $direction  = ($tpl['prac_before_after'] ?? 'after') === 'before' ? '-' : '+';
            $occurrence = $tpl['prac_occurrence'] ?? 'all';
            $pracDay    = (int)($tpl['prac_day'] ?? 0); // 0 = any
            $period     = $tpl['prac_period'] ?? 'month';

            $practiceRows = $practicesTable->find()
                ->select(['date'])
                ->where([$practicesTable->getAlias() . '.season_id' => $seasonId])
                ->orderBy([$practicesTable->getAlias() . '.date' => 'ASC'])
                ->all()
                ->toArray();

            // Filter to specific day of week if requested
            if ($pracDay > 0) {
                $practiceRows = array_values(array_filter(
                    $practiceRows,
                    fn($p) => (int)(new DateTime($p->date->format('Y-m-d')))->format('N') === $pracDay,
                ));
            }

            if ($occurrence === 'all') {
                foreach ($practiceRows as $p) {
                    $d = new DateTime($p->date->format('Y-m-d'));
                    if ($offset > 0) {
                        $d->modify($direction . $offset . ' days');
                    }
                    $dates[] = $d->format('Y-m-d');
                }
            } else {
                // Group by period, keep first or last practice date in each group
                $grouped = [];
                foreach ($practiceRows as $p) {
                    $d = new DateTime($p->date->format('Y-m-d'));
                    switch ($period) {
                        case 'week':
                            $key = $d->format('o') . '-W' . $d->format('W');
                            break;
                        case 'year':
                            $key = $d->format('Y');
                            break;
                        default: // month
                            $key = $d->format('Y-m');
                    }
                    $dateStr = $p->date->format('Y-m-d');
                    if ($occurrence === 'first') {
                        $grouped[$key] = $grouped[$key] ?? $dateStr;
                    } else { // last
                        $grouped[$key] = $dateStr;
                    }
                }
                foreach ($grouped as $dateStr) {
                    $d = new \DateTime($dateStr);
                    if ($offset > 0) {
                        $d->modify($direction . $offset . ' days');
                    }
                    $dates[] = $d->format('Y-m-d');
                }
            }
        } else {
            // ── Legacy recurrence_type values (backward compatibility) ──────────
            $recType = $tpl['recurrence_type'] ?? '';
            switch ($recType) {
                case 'after_last_practice_of_month':
                case 'after_first_practice_of_month':
                    $practiceDow = (int)($tpl['recurrence_practice_dow'] ?? 0);
                    $practices   = $practicesTable->find()
                        ->select(['date'])
                        ->where([$practicesTable->getAlias() . '.season_id' => $seasonId])
                        ->orderBy([$practicesTable->getAlias() . '.date' => 'ASC'])
                        ->all();
                    $byMonth = [];
                    foreach ($practices as $p) {
                        $dateStr = $p->date->format('Y-m-d');
                        if ($practiceDow > 0) {
                            if ((int)(new \DateTime($dateStr))->format('N') !== $practiceDow) {
                                continue;
                            }
                        }
                        $ym = substr($dateStr, 0, 7);
                        if ($recType === 'after_last_practice_of_month') {
                            $byMonth[$ym] = $dateStr;
                        } else {
                            $byMonth[$ym] = $byMonth[$ym] ?? $dateStr;
                        }
                    }
                    $dates = array_values($byMonth);
                    break;

                case 'after_every_practice':
                    $practices = $practicesTable->find()
                        ->select(['date'])
                        ->where([$practicesTable->getAlias() . '.season_id' => $seasonId])
                        ->orderBy([$practicesTable->getAlias() . '.date' => 'ASC'])
                        ->all();
                    foreach ($practices as $p) {
                        $dates[] = $p->date->format('Y-m-d');
                    }
                    break;

                case 'specific_day_of_week':
                    $dow = (int)($tpl['recurrence_dow'] ?? $tpl['recurrence_param'] ?? 1);
                    $cur = clone $startDate;
                    while ($cur <= $endDate) {
                        if ((int)$cur->format('N') === $dow) {
                            $dates[] = $cur->format('Y-m-d');
                        }
                        $cur->modify('+1 day');
                    }
                    break;

                case 'nth_weekday_of_month':
                    $dow        = (int)($tpl['recurrence_dow'] ?? 1);
                    $nth        = (int)($tpl['recurrence_nth'] ?? 1);
                    $monthStart = (clone $startDate)->modify('first day of this month');
                    $monthStart->setTime(0, 0, 0);
                    while ($monthStart <= $endDate) {
                        $monthEnd = (clone $monthStart)->modify('last day of this month');
                        if ($nth > 0) {
                            $candidate = clone $monthStart;
                            while ((int)$candidate->format('N') !== $dow) {
                                $candidate->modify('+1 day');
                            }
                            $candidate->modify('+' . ($nth - 1) . ' weeks');
                            if ($candidate->format('Y-m') === $monthStart->format('Y-m')
                                && $candidate >= $startDate && $candidate <= $endDate) {
                                $dates[] = $candidate->format('Y-m-d');
                            }
                        } else {
                            $candidate = clone $monthEnd;
                            while ((int)$candidate->format('N') !== $dow) {
                                $candidate->modify('-1 day');
                            }
                            if ($candidate >= $startDate && $candidate <= $endDate) {
                                $dates[] = $candidate->format('Y-m-d');
                            }
                        }
                        $monthStart->modify('+1 month');
                    }
                    break;
            }
        }

        // Filter by fromDate if provided
        if ($fromDate !== null) {
            $fromStr = $fromDate->format('Y-m-d');
            $dates   = array_values(array_filter($dates, fn($d) => $d >= $fromStr));
        }

        if ($dryRun) {
            return count($dates);
        }

        foreach ($dates as $date) {
            $event = $eventsTable->newEntity([
                'season_id'           => $seasonId,
                '_translations'       => $tpl['_translations'] ?? [],
                'club_event_type_id'  => $eventTypeId,
                'date'                => $date,
                'start_time'          => $tpl['start_time'] ?? '18:00:00',
                'end_time'            => $tpl['end_time']   ?? '20:00:00',
                'place_id'            => !empty($tpl['place_id']) ? (int)$tpl['place_id'] : null,
                'requires_travel'     => 0,
                'is_tentative'        => 0,
                'is_submitted'        => 0,
                'is_approved'         => 0,
            ]);
            $event->set('created_by',  $userId, ['guard' => false]);
            $event->set('modified_by', $userId, ['guard' => false]);
            $eventsTable->saveOrFail($event);
        }
        return count($dates);
    }

    // ── Full edit wizard for an existing season ────────────────────────────────

    /**
     * Edit an existing season using the 8-step wizard.
     *
     * @param int $id   Season ID.
     * @param int $step Current wizard step (1–8).
     * @return \Cake\Http\Response|null
     */
    public function editWizard(int $id, int $step = 1): \Cake\Http\Response|null
    {
        $session    = $this->request->getSession();
        $sessionKey = "SeasonWizardEdit_{$id}";
        $wizardData = $session->read($sessionKey) ?? [];
        $totalSteps = 8;

        $wizardBase = '/admin/season/seasons/edit-wizard/' . $id;

        // Bump this version whenever _loadSeasonIntoWizard changes structure so old
        // cached sessions are automatically discarded and reloaded from the DB.
        // v5: restore package fee_schedule_idxs + practice_group_ids and lane/limit fields.
        // v6: round-trip package id so saves are non-destructive (preserve member links).
        // v7: round-trip fee-schedule id too (non-destructive fee + executive saves).
        $loaderVersion = 7;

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
            $dbPracticeCount = $this->fetchTable('SeasonPractices')->find()->where(['season_id' => $id])->count();
            if ($dbPracticeCount > 0) {
                $isStale = true;
            }
        }
        if (empty($wizardData) || $isStale) {
            $wizardData = $this->_loadSeasonIntoWizard($id);
            $wizardData['_loaded_version'] = $loaderVersion;
            $session->write($sessionKey, $wizardData);
        }

        if ($this->request->is(['post', 'put'])) {
            $postData = $this->request->getData();
            $action   = $postData['_wizard_action'] ?? 'next';
            unset($postData['_wizard_action']);

            $wizardData["step{$step}"] = $postData;
            $session->write($sessionKey, $wizardData);

            if ($action === 'back' && $step > 1) {
                return $this->redirect($wizardBase . '/' . ($step - 1));
            } elseif ($action === 'update') {
                return $this->_updateSeasonWizard($wizardData, $id);
            } elseif ($action === 'cancel') {
                $session->delete($sessionKey);
                return $this->redirect(['action' => 'view', $id]);
            } else {
                return $this->redirect($wizardBase . '/' . min($step + 1, $totalSteps));
            }
        }

        $places       = [];
        $placesByType = [];
        $placeLanes   = [];
        // Each pool's usual swimmers per lane, which pre-fills a slot when the pool is picked.
        $placeLaneCapacity = [];
        $clubEventPlaces = [];
        $placesTable  = $this->fetchTable('Places');
        foreach (
            $placesTable
                ->find('translations')
                ->where(['Places.is_used_for_season_practices' => true])
                ->orderBy(['Places_name_translation.content' => 'ASC'])
                ->all()
            as $f
        ) {
            $places[$f->id] = $f->name;
            $placesByType[(int)$f->place_type_id][$f->id] = $f->name;
            $placeLanes[$f->id] = (int)($f->lanes ?? 0);
            $usual = $f->get('lane_capacity');
            $placeLaneCapacity[$f->get('id')] = $usual !== null ? (int)$usual : null;
        }
        $this->set('placeLaneCapacity', $placeLaneCapacity);
        foreach (
            $placesTable
                ->find('translations')
                ->where(['Places.is_used_for_club_events' => true])
                ->orderBy(['Places_name_translation.content' => 'ASC'])
                ->all()
            as $f
        ) {
            $clubEventPlaces[$f->id] = $f->name;
        }

        $eventTypes = $this->fetchTable('ClubEventTypes')
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->find('selectable')
            ->orderBy(['ClubEventTypes_name_translation.content' => 'ASC'])
            ->all();

        $practiceCosts = $this->_calculatePracticeCosts($wizardData);

        $previousSeason = null; // Not needed in edit mode

        $clubRoles = $this->fetchTable('ClubExecutiveRoles')
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['ClubExecutiveRoles_name_translation.content' => 'ASC'])
            ->all();

        $coachRoles = $this->fetchTable('ClubCoachRoles')
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['ClubCoachRoles_name_translation.content' => 'ASC'])
            ->all();

        $users = $this->fetchTable('Users')
            ->find()
            ->select(['id', 'first_name', 'last_name'])
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->all()
            ->combine('id', function ($u) { return $u->last_name . ', ' . $u->first_name; })
            ->toArray();

        $storeProducts = $this->fetchTable('StoreProducts')
            ->find('translations')
            ->contain(['StoreProductVariants', 'StoreProductPhotos'])
            ->where(['StoreProducts.is_active' => true])
            ->orderBy(['StoreProducts.id' => 'ASC'])
            ->all();

        $editMode = true;
        $seasonId = $id;

        // Compute practice impact (counts + regen preview) — consolidates all practice DB queries.
        $practiceImpact        = $this->_computePracticeImpact($id, $wizardData);
        $totalPracticeCount    = $practiceImpact['total_count'];
        $pastPracticeCount     = $practiceImpact['past_count'];
        $protectedByAssocCount = $practiceImpact['protected_count'];

        // Load existing event groups and compute per-group redefinition impact.
        $eventGroups = $this->_loadEventGroups($id);
        $eventImpact = $this->_computeEventImpact($id, $wizardData, $eventGroups);

        // Legacy eventsLocked/eventsLockCounts kept for create-wizard path (not edit).
        $eventsLocked     = false;
        $eventsLockCounts = ['participants' => 0];

        $swimCourses   = $this->fetchTable('SwimCourses')->find('translations')->find('list', keyField: 'id', valueField: 'name')->toArray();
        $placeTypes = $this->fetchTable('PlaceTypes')->find('list', keyField: 'id', valueField: 'name')->toArray();

        $liabilityWaivers = $this->liabilityWaiverOptions();

        $feeTypes = $this->fetchTable('ClubFeeTypes')
            ->find('translations')
            ->orderBy(['ClubFeeTypes.applies_to' => 'ASC', 'ClubFeeTypes.code' => 'ASC'])
            ->all()
            ->toArray();

        $governingBodyYears = $this->fetchTable('ClubGoverningBodyYears')
            ->find()
            ->contain(['ClubGoverningBodies'])
            ->orderBy(['ClubGoverningBodyYears.start_date' => 'DESC'])
            ->all()
            ->combine('id', fn($y) => ($y->club_governing_body->name ?? '?') . ' — ' . $y->year_label)
            ->toArray();

        $practiceGroups = $this->fetchTable('ClubPracticeGroups')
            ->find('translations')
            ->orderBy(['ClubPracticeGroups.sort_order' => 'ASC'])
            ->all()
            ->toArray();

        // Build coach packages list from step 4 wizard data for use in step 6.
        $coachPackages = $this->_buildCoachPackagesForStep6($wizardData, $practiceGroups);

        // Last season's words for anyone who has coached before, so a returning
        // coach's biography can be carried forward instead of retyped. Offered,
        // not imposed: step 6 pre-fills the box and the administrator edits it.
        $previousCoachBios = $this->_coachBiosByUser($seasonId ?? null);

        // Existing season widget (if any) — step 8 offers creation only when none exists.
        $existingSeasonWidget = $this->_seasonWidget($id);

        // Governing-body fees inherited from the year covering the season's start.
        $inherited     = $this->_inheritedGovBodyFees($wizardData['step1']['start_date'] ?? null);
        $govBodyYear   = $inherited['year'];
        $govFeeTypes   = $inherited['feeTypes'];
        $govFeesByType = $inherited['feesByType'];
        $govBody       = $inherited['body'];

        $this->set(compact(
            'step', 'totalSteps', 'wizardData', 'places', 'placesByType', 'placeLanes', 'clubEventPlaces', 'eventTypes',
            'practiceCosts', 'previousSeason', 'clubRoles', 'coachRoles',
            'users', 'wizardBase', 'editMode', 'seasonId', 'storeProducts',
            'swimCourses', 'placeTypes', 'liabilityWaivers', 'feeTypes', 'governingBodyYears',
            'practiceGroups', 'coachPackages', 'previousCoachBios', 'existingSeasonWidget', 'govBodyYear', 'govFeeTypes', 'govFeesByType', 'govBody',
            'totalPracticeCount', 'pastPracticeCount', 'protectedByAssocCount', 'practiceImpact',
            'eventsLocked', 'eventsLockCounts', 'eventImpact', 'eventGroups'
        ));

        return $this->render('wizard'); // reuse the same wizard.php template

    }

    /**
     * Load an existing season's data into the wizard session format.
     *
     * @param int $id Season ID.
     * @return array Wizard data array keyed by step1..step6.
     */
    private function _loadSeasonIntoWizard(int $id): array
    {
        $season = $this->Seasons->find('translations')
            ->contain([
                'SeasonMembershipPackages' => fn($q) => $q->find('translations'),
                'StoreProducts'            => fn($q) => $q->contain(['StoreProductVariants']),
            ])
            ->where(['Seasons.id' => $id])
            ->firstOrFail();

        // Query executives and coaches separately to avoid TranslateBehavior interference.
        $rawExecutives = $this->fetchTable('ClubExecutives')
            ->find()
            ->select(['id', 'user_id', 'season_id', 'club_executive_role_id'])
            ->where(['season_id' => $id])
            ->all();

        // find('translations') rather than a plain select: the biography is a
        // translated field, so it only comes back through the behaviour.
        $rawCoaches = $this->fetchTable('ClubCoaches')
            ->find('translations')
            ->where(['ClubCoaches.season_id' => $id])
            ->all();

        $configuredLocales = \Cake\Core\Configure::read('App.configuredLocales', ['en']);

        // Step 1: basic info + translated names
        $allTrans = $season->get('_translations') ?? [];
        $translations = [];
        foreach ($configuredLocales as $locale) {
            $translations[$locale] = [
                'name'        => $allTrans[$locale]->name        ?? $season->name        ?? '',
                'description' => $allTrans[$locale]->description ?? $season->description ?? '',
            ];
        }

        $step1 = [
            '_translations'            => $translations,
            'start_date'               => $season->start_date?->format('Y-m-d') ?? '',
            'end_date'                 => $season->end_date?->format('Y-m-d') ?? '',
            'club_liability_waiver_id' => $season->club_liability_waiver_id ?? '',
        ];

        // Step 2: fee schedules for this season — governing-body fees are excluded
        // (they are year-owned now, not re-entered per season).
        $existingFeeSchedules = $this->fetchTable('ClubFeeSchedules')
            ->find()
            ->matching('ClubFeeTypes', fn($q) => $q->where(['ClubFeeTypes.is_governing_body_fee' => false]))
            ->where(['ClubFeeSchedules.season_id' => $id])
            ->all();
        $fees = [];
        $feeScheduleIdToIdx = []; // per-season schedule id -> step-2 index (for package checkbox restore)
        foreach ($existingFeeSchedules as $sched) {
            $feeScheduleIdToIdx[(int)$sched->id] = count($fees);
            $fees[] = [
                'id'                    => $sched->id,
                'fee_type_id'           => $sched->club_fee_type_id,
                'amount'                => $sched->amount,
                'non_refundable_amount' => $sched->non_refundable_amount ?? 0,
                'non_refundable_after'  => $sched->non_refundable_after?->format('Y-m-d') ?? '',
                'valid_from'            => $sched->valid_from?->format('Y-m-d') ?? '',
                'valid_until'           => $sched->valid_until?->format('Y-m-d') ?? '',
            ];
        }
        $step2 = ['fees' => $fees];

        // Step 3: reconstruct schedule template from existing practices, grouped by DOW/time/facility.
        $existingPractices = $this->fetchTable('SeasonPractices')
            ->find()
            ->select(['SeasonPractices.id', 'SeasonPractices.date', 'SeasonPractices.start_time',
                      'SeasonPractices.end_time', 'SeasonPractices.place_id', 'SeasonPractices.place_type_id',
                      'SeasonPractices.lanes'])
            ->contain(['ClubPracticeGroups'])
            ->where(['SeasonPractices.season_id' => $id])
            ->all();

        // What each place charges per hour, so the wizard shows the rate the club
        // has recorded rather than a zero it will have to retype.
        $placeRates = $this->fetchTable('Places')->find()
            ->select(['id', 'hourly_rental_rate'])
            ->where(['Places.hourly_rental_rate IS NOT' => null])
            ->all()
            ->combine('id', 'hourly_rental_rate')
            ->toArray();

        $slotsByDow = [];
        foreach ($existingPractices as $p) {
            $dateStr = is_object($p->date) ? $p->date->format('Y-m-d') : (string)($p->date ?? '');
            if (!$dateStr) continue;
            $dow = (int)(new \DateTime($dateStr))->format('N');
            $st  = is_object($p->start_time) ? $p->start_time->format('H:i') : substr((string)($p->start_time ?? ''), 0, 5);
            $et  = is_object($p->end_time)   ? $p->end_time->format('H:i')   : substr((string)($p->end_time   ?? ''), 0, 5);
            $fid = $p->place_id ?? '';
            $key = "{$st}_{$et}_{$fid}";
            if (!isset($slotsByDow[$dow][$key])) {
                $slotsByDow[$dow][$key] = [
                    'place_id'              => $fid,
                    'place_type_id'         => (int)($p->place_type_id ?? 1),
                    'start_time'               => $st,
                    'end_time'                 => $et,
                    'practice_group_ids'       => [],
                    'pool_rental_fee_per_hour' => (float)($placeRates[$fid] ?? 0),
                    'coaching_fee_per_hour'    => 0,
                    'cost_type'                => 'per_hour',
                    'lanes'                    => $p->lanes ?? '',
                    'lane_capacity'            => $p->lane_capacity ?? '',
                ];
            }
            foreach ($p->club_practice_groups ?? [] as $pg) {
                if (!in_array($pg->id, $slotsByDow[$dow][$key]['practice_group_ids'], true)) {
                    $slotsByDow[$dow][$key]['practice_group_ids'][] = $pg->id;
                }
            }
        }
        $step3Days = [];
        foreach ($slotsByDow as $dow => $slotsMap) {
            $step3Days[$dow] = ['enabled' => true, 'slots' => array_values($slotsMap)];
        }
        $step3 = ['days' => $step3Days];

        // Step 4: membership packages
        // Restore each package's included-fee checkboxes and practice-group links.
        // Fee checkbox keys are the step-2 index for per-season fees, or 'gov:{id}'
        // for a governing-body year-owned schedule.
        $pkgIds = array_map(fn($p) => $p->id, $season->membership_packages ?? []);
        $pkgFeeIdxs = [];
        $pkgGroupIds = [];
        if (!empty($pkgIds)) {
            foreach (
                $this->fetchTable('SeasonMembershipPackageFees')->find()
                    ->contain(['ClubFeeSchedules'])
                    ->where(['SeasonMembershipPackageFees.season_membership_package_id IN' => $pkgIds])
                    ->all() as $link
            ) {
                $sched = $link->club_fee_schedule;
                if (!$sched) {
                    continue;
                }
                if ($sched->club_governing_body_year_id !== null) {
                    $key = 'gov:' . $sched->id;
                } elseif (isset($feeScheduleIdToIdx[(int)$sched->id])) {
                    $key = $feeScheduleIdToIdx[(int)$sched->id];
                } else {
                    continue;
                }
                $pkgFeeIdxs[$link->season_membership_package_id][] = $key;
            }
            foreach (
                $this->fetchTable('SeasonMembershipPackagePracticeGroups')->find()
                    ->where(['season_membership_package_id IN' => $pkgIds])
                    ->all() as $pgLink
            ) {
                $pkgGroupIds[$pgLink->season_membership_package_id][] = (int)$pgLink->club_practice_group_id;
            }
        }

        $packages = [];
        foreach ($season->membership_packages ?? [] as $pkg) {
            $pkgAllTrans = $pkg->get('_translations') ?? [];
            $pkgTrans = [];
            foreach ($configuredLocales as $locale) {
                $pkgTrans[$locale] = [
                    'name'        => $pkgAllTrans[$locale]->name        ?? $pkg->name        ?? '',
                    'description' => $pkgAllTrans[$locale]->description ?? $pkg->description ?? '',
                ];
            }
            $isForNew = $pkg->is_for_new_swimmers;
            $packages[] = [
                'id'                   => $pkg->id,
                '_translations'        => $pkgTrans,
                'is_for_new_swimmers'  => $isForNew === null ? '' : ($isForNew ? '1' : '0'),
                'is_coach_package'     => !empty($pkg->is_coach_package) ? '1' : '0',
                'fee'                  => $pkg->fee !== null ? (string)$pkg->fee : '',
                'fee_schedule_idxs'    => $pkgFeeIdxs[$pkg->id] ?? [],
                'practice_group_ids'   => $pkgGroupIds[$pkg->id] ?? [],
                'available_start_date' => $pkg->available_start_date?->format('Y-m-d') ?? '',
                'available_end_date'   => $pkg->available_end_date?->format('Y-m-d') ?? '',
                'validity_start_date'  => $pkg->validity_start_date?->format('Y-m-d') ?? '',
                'validity_end_date'    => $pkg->validity_end_date?->format('Y-m-d') ?? '',
                'weekly_practice_limit' => $pkg->weekly_practice_limit !== null ? rtrim(rtrim((string)$pkg->weekly_practice_limit, '0'), '.') : '',
                'total_practice_limit'  => $pkg->total_practice_limit  !== null ? rtrim(rtrim((string)$pkg->total_practice_limit, '0'), '.') : '',
            ];
        }
        $step4 = ['packages' => $packages];

        // Step 5: leave empty (recurring events are additive, not replaced)
        $step5 = [];

        // Step 7: existing regular store products + group order
        $regularProductIds = array_map(fn($p) => $p->id, $season->store_products ?? []);
        $groupOrder = $this->fetchTable('StoreGroupOrders')
            ->find()
            ->where(['season_id' => $id])
            ->first();
        $groupProductIds = [];
        if ($groupOrder) {
            $variantIds = $this->fetchTable('StoreGroupOrderItems')
                ->unhydratedFind()
                ->select(['store_product_variant_id'])
                ->where(['store_group_order_id' => $groupOrder->id])
                ->all()
                ->map(fn($r) => $r['store_product_variant_id'])
                ->toArray();
            if (!empty($variantIds)) {
                $groupProductIds = $this->fetchTable('StoreProductVariants')
                    ->unhydratedFind()
                    ->select(['store_product_id'])
                    ->where(['id IN' => $variantIds])
                    ->all()
                    ->map(fn(array $r): int => (int)$r['store_product_id'])
                    ->toArray();
                $groupProductIds = array_values(array_unique($groupProductIds));
            }
        }
        $step7 = [
            'regular_product_ids' => $regularProductIds,
            'group_product_ids'   => $groupProductIds,
            'deadline'            => $groupOrder?->deadline?->format('Y-m-d\TH:i') ?? '',
        ];

        // Step 6: executives and coaches (from separate queries above)
        $executives = [];
        foreach ($rawExecutives as $exec) {
            $executives[] = [
                'club_role_id' => $exec->club_executive_role_id,
                'user_id'      => $exec->user_id,
            ];
        }
        $coaches = [];
        foreach ($rawCoaches as $coach) {
            $bios = [];
            $coachTrans = $coach->get('_translations') ?? [];
            foreach ($configuredLocales as $locale) {
                $bios[$locale] = (string)($coachTrans[$locale]->biography ?? '');
            }
            $coaches[] = [
                'biography'                    => $bios,
                'user_id'                      => $coach->user_id,
                'fee'                          => $coach->fee ?? 0,
                'fee_type'                     => $coach->fee_type ?? 'hourly',
                'coach_role_id'                => $coach->club_coach_role_id ?? '',
                'is_swimmer_registration_paid' => !empty($coach->is_swimmer_registration_paid) ? 1 : 0,
                'is_coach_registration_paid'   => !empty($coach->is_coach_registration_paid)   ? 1 : 0,
                'is_place_pass_provided'    => !empty($coach->is_place_pass_provided)    ? 1 : 0,
                'is_club_membership_waived'    => !empty($coach->is_club_membership_waived)    ? 1 : 0,
            ];
        }
        $step6 = [
            'executives' => $executives,
            'coaches'    => $coaches,
        ];

        return compact('step1', 'step2', 'step3', 'step4', 'step5', 'step6', 'step7');
    }

    /**
     * Practice ids that carry dependent records — attendance, guests or coach
     * assignments — and must therefore survive a regeneration.
     *
     * @param int[] $practiceIds
     * @return int[]
     */
    private function _protectedPracticeIds(array $practiceIds): array
    {
        if (!$practiceIds) {
            return [];
        }

        $protected = [];
        foreach ([
            'SeasonPracticesSeasonMemberships',
            'SeasonPracticeGuests',
            'ClubCoachesSeasonPractices',
        ] as $tableName) {
            $ids = $this->fetchTable($tableName)->unhydratedFind()
                ->select([$tableName . '.season_practice_id'])
                ->where([$tableName . '.season_practice_id IN' => $practiceIds])
                ->distinct()
                ->all()
                ->extract('season_practice_id')
                ->toList();
            foreach ($ids as $id) {
                $protected[] = (int)$id;
            }
        }

        return array_values(array_unique($protected));
    }

    /**
     * Club-event ids that already have participants and must survive a
     * regeneration.
     *
     * @param int[] $eventIds
     * @return int[]
     */
    private function _protectedEventIds(array $eventIds): array
    {
        if (!$eventIds) {
            return [];
        }

        // Uniqued in PHP rather than with SQL DISTINCT: DISTINCT spans every
        // selected column, so it would silently stop deduplicating the moment
        // another column joins the select — which is exactly what happens if
        // WhoDidIt is enabled for ClubEventParticipants.
        $ids = $this->fetchTable('ClubEventParticipants')->unhydratedFind()
            ->select(['ClubEventParticipants.club_event_id'])
            ->where(['ClubEventParticipants.club_event_id IN' => $eventIds])
            ->all()
            ->extract('club_event_id')
            ->toList();

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Compute the full practice impact for the edit wizard:
     * DB counts (total, past, protected) + regen preview (deletions, estimated creations).
     * This consolidates all practice-related queries into one place.
     *
     * @param int   $id         Season ID.
     * @param array $wizardData Current wizard session data.
     * @return array
     */
    private function _computePracticeImpact(int $id, array $wizardData): array
    {
        $s3    = $wizardData['step3'] ?? [];
        $s1    = $wizardData['step1'] ?? [];
        $today = date('Y-m-d');

        $practicesTable = $this->fetchTable('SeasonPractices');

        $allIds = $practicesTable->find()->select(['id'])->where(['season_id' => $id])
            ->all()->extract('id')->toArray();
        $totalCount = count($allIds);

        $protectedIds    = [];
        $protectedCount  = 0;
        $pastCount       = 0;

        if (!empty($allIds)) {
            $protectedIds   = $this->_protectedPracticeIds($allIds);
            $protectedCount = count($protectedIds);
            $pastCount      = $practicesTable->find()
                ->where([
                    'SeasonPractices.id IN'  => $allIds,
                    'SeasonPractices.date <' => $today,
                ])
                ->count();
        }

        $base = [
            'total_count'     => $totalCount,
            'past_count'      => $pastCount,
            'protected_count' => $protectedCount,
            'regen_enabled'   => false,
        ];

        if (empty($s3['regenerate_practices'])) {
            return $base;
        }

        // Resolve from-date
        $regenFrom = $s3['regenerate_from'] ?? 'today';
        if ($regenFrom === 'season_start') {
            try { $fromDate = new \DateTime($s1['start_date']); } catch (\Exception $e) { $fromDate = new \DateTime($today); }
        } elseif ($regenFrom === 'custom') {
            try { $fromDate = new \DateTime($s3['regenerate_from_custom'] ?? $today); } catch (\Exception $e) { $fromDate = new \DateTime($today); }
        } else {
            $fromDate = new \DateTime($today);
        }
        $fromDateStr = $fromDate->format('Y-m-d');

        // Count future practices: total future, protected future, unprotected future (= deletable)
        $futureTotalCount      = 0;
        $futureProtectedCount  = 0;
        if (!empty($allIds)) {
            $futureTotalCount = $practicesTable->find()
                ->where([
                    'SeasonPractices.id IN'   => $allIds,
                    'SeasonPractices.date >=' => $fromDateStr,
                ])
                ->count();
            if (!empty($protectedIds)) {
                $futureProtectedCount = $practicesTable->find()
                    ->where([
                        'SeasonPractices.id IN'   => $protectedIds,
                        'SeasonPractices.date >=' => $fromDateStr,
                    ])
                    ->count();
            }
        }
        $futureUnprotectedCount = $futureTotalCount - $futureProtectedCount;

        // Estimate new practices to be created: iterate PHP DOW (N: 1=Mon … 7=Sun)
        try { $endDate = new \DateTime($s1['end_date']); } catch (\Exception $e) { $endDate = new \DateTime('+1 year'); }
        $dayLabels = [1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday')];
        $days      = $s3['days'] ?? [];
        $newByDay  = [];
        $newTotal  = 0;

        foreach (range(1, 7) as $dow) {
            $d = $days[$dow] ?? null;
            if (!$d || empty($d['enabled'])) continue;
            $validSlots = [];
            foreach ($d['slots'] ?? [] as $slot) {
                if (!empty($slot['start_time']) && !empty($slot['end_time'])) {
                    $validSlots[] = $slot['start_time'] . '–' . $slot['end_time'];
                }
            }
            if (!$validSlots) continue;

            // Count weekday occurrences from fromDate to endDate
            $cur         = clone $fromDate;
            $occurrences = 0;
            while ($cur <= $endDate) {
                if ((int)$cur->format('N') === $dow) $occurrences++;
                $cur->modify('+1 day');
            }
            if (!$occurrences) continue;

            $dayTotal  = $occurrences * count($validSlots);
            $newTotal += $dayTotal;
            $newByDay[$dow] = [
                'label'       => $dayLabels[$dow],
                'occurrences' => $occurrences,
                'slot_count'  => count($validSlots),
                'slot_times'  => $validSlots,
                'total'       => $dayTotal,
            ];
        }

        return array_merge($base, [
            'regen_enabled'          => true,
            'from_date'              => $fromDateStr,
            'from_label'             => $regenFrom,
            'future_total'           => $futureTotalCount,
            'future_unprotected'     => $futureUnprotectedCount,
            'future_protected'       => $futureProtectedCount,
            'new_total'              => $newTotal,
            'new_by_day'             => $newByDay,
        ]);
    }

    /**
     * Load existing club events for a season, grouped by (event_type_id, primary name).
     * Returns groups with per-event id+date arrays and counts of past/future/protected events.
     *
     * @param int $id Season ID.
     * @return array Sorted array of group arrays.
     */
    private function _loadEventGroups(int $id): array
    {
        $eventsTable   = $this->fetchTable('ClubEvents');
        $today         = date('Y-m-d');
        $primaryLocale = (\Cake\Core\Configure::read('App.configuredLocales', ['en']))[0] ?? 'en';

        $events = $eventsTable->find('translations')
            ->select(['id', 'club_event_type_id', 'date'])
            ->where(['season_id' => $id])
            ->orderBy(['ClubEvents.date' => 'ASC'])
            ->all();

        $groups = [];
        foreach ($events as $ev) {
            $allTrans    = $ev->get('_translations') ?? [];
            $translations = [];
            foreach ($allTrans as $locale => $trans) {
                if (!empty($trans->name)) $translations[$locale] = $trans->name;
            }
            $primaryName = $translations[$primaryLocale] ?? ($ev->name ?? '') ?? (reset($translations) ?: '');

            $typeId  = (int)$ev->club_event_type_id;
            $key     = $typeId . '_' . substr(md5($primaryName), 0, 12);
            $dateStr = $ev->date->format('Y-m-d');

            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'key'             => $key,
                    'type_id'         => $typeId,
                    'name'            => $primaryName,
                    'translations'    => $translations,
                    'events'          => [],
                    'past_count'      => 0,
                    'future_count'    => 0,
                    'protected_count' => 0,
                ];
            }
            $groups[$key]['events'][] = ['id' => (int)$ev->id, 'date' => $dateStr];
            $dateStr < $today ? $groups[$key]['past_count']++ : $groups[$key]['future_count']++;
        }

        // Protected event IDs (those with participants)
        $allIds = [];
        foreach ($groups as $g) { foreach ($g['events'] as $e) { $allIds[] = $e['id']; } }
        $protectedSet = [];
        foreach ($this->_protectedEventIds($allIds) as $eventId) {
            $protectedSet[$eventId] = true;
        }
        foreach ($groups as &$g) {
            $g['protected_count'] = count(array_filter($g['events'], fn($e) => isset($protectedSet[$e['id']])));
        }
        unset($g);

        usort($groups, fn($a, $b) => [$a['type_id'], $a['name']] <=> [$b['type_id'], $b['name']]);
        return $groups;
    }

    /**
     * Compute per-group event redefinition impact for the edit wizard step 8 preview.
     *
     * @param int   $id          Season ID.
     * @param array $wizardData  Session wizard data.
     * @param array $eventGroups Output of _loadEventGroups().
     * @return array Impact summary with 'any_regen_enabled', 'total_future_unprotected',
     *               'total_new', and 'groups' keyed by group key.
     */
    private function _computeEventImpact(int $id, array $wizardData, array $eventGroups = []): array
    {
        $s5            = $wizardData['step5'] ?? [];
        $redefinitions = $s5['redefinitions'] ?? [];
        $today         = date('Y-m-d');

        $eventsTable    = $this->fetchTable('ClubEvents');
        $practicesTable = $this->fetchTable('SeasonPractices');
        $season         = null;

        $groupImpacts            = [];
        $anyRegenEnabled         = false;
        $totalFutureUnprotected  = 0;
        $totalNew                = 0;

        foreach ($eventGroups as $group) {
            $key   = $group['key'];
            $redef = $redefinitions[$key] ?? null;

            if (empty($redef['enabled'])) {
                $groupImpacts[$key] = ['regen_enabled' => false, 'key' => $key, 'name' => $group['name']];
                continue;
            }
            $anyRegenEnabled = true;

            // Resolve from-date
            $fromLabel = $redef['from_label'] ?? 'today';
            if ($fromLabel === 'season_start') {
                if (!$season) $season = $this->Seasons->get($id, select: ['id', 'start_date', 'end_date']);
                $fromDate = new DateTime($season->start_date->format('Y-m-d'));
            } elseif ($fromLabel === 'custom') {
                try { $fromDate = new \DateTime($redef['from_date_custom'] ?? $today); } catch (\Exception $e) { $fromDate = new \DateTime($today); }
            } else {
                $fromLabel = 'today';
                $fromDate  = new \DateTime($today);
            }
            $fromStr = $fromDate->format('Y-m-d');

            // Future events in this group (>= fromDate)
            $futureEvents = array_filter($group['events'], fn($e) => $e['date'] >= $fromStr);
            $futureIds    = array_column(array_values($futureEvents), 'id');

            $futureProtected = 0;
            if (!empty($futureIds)) {
                $prot = array_flip($this->_protectedEventIds($futureIds));
                $futureProtected = count(array_filter($futureIds, fn($eid) => isset($prot[$eid])));
            }
            $futureUnprotected = count($futureIds) - $futureProtected;

            // Dry-run estimate for new events
            if (!$season) $season = $this->Seasons->get($id, select: ['id', 'start_date', 'end_date']);
            $tpl = array_merge($redef, [
                '_translations' => array_map(fn($nm) => ['name' => $nm], $group['translations']),
                'event_type_id' => $group['type_id'],
            ]);
            $newCount = $this->_createRecurringEvents($eventsTable, $practicesTable, $tpl, $season, null, $fromDate, true);

            $totalFutureUnprotected += $futureUnprotected;
            $totalNew               += $newCount;

            $groupImpacts[$key] = [
                'regen_enabled'      => true,
                'key'                => $key,
                'name'               => $group['name'],
                'type_id'            => $group['type_id'],
                'from_date'          => $fromStr,
                'from_label'         => $fromLabel,
                'future_total'       => count($futureIds),
                'future_unprotected' => $futureUnprotected,
                'future_protected'   => $futureProtected,
                'new_total'          => $newCount,
            ];
        }

        return [
            'any_regen_enabled'       => $anyRegenEnabled,
            'total_future_unprotected'=> $totalFutureUnprotected,
            'total_new'               => $totalNew,
            'groups'                  => $groupImpacts,
        ];
    }

    /**
     * Apply the edit-wizard changes to an existing season.
     *
     * @param array $data All wizard step data from session.
     * @param int   $id   Season ID.
     * @return \Cake\Http\Response
     */
    /**
     * Keep the rate a place charges where it belongs: on the place.
     *
     * The wizard asks for a pool rate beside each practice slot, which is where
     * somebody setting up a season thinks about it -- but it was only ever used
     * to estimate what the season would cost and then thrown away, so nothing in
     * the club's books could ever say what an hour in the pool costs. It is
     * stored on the place now, where the practices, the finance screens and the
     * next season can all read it.
     *
     * Only an hourly rate is written: a slot priced per practice is not an
     * hourly figure, and recording it as one would misstate every projection
     * drawn from it.
     *
     * @param array $days The wizard's step 3, as posted.
     */
    private function _persistPlaceRentalRates(array $days): void
    {
        $places = $this->fetchTable('Places');

        foreach ($days as $day) {
            foreach ($day['slots'] ?? [] as $slot) {
                $placeId = (int)($slot['place_id'] ?? 0);
                $rate    = (float)($slot['pool_rental_fee_per_hour'] ?? 0);
                if ($placeId <= 0 || $rate <= 0 || ($slot['cost_type'] ?? 'per_hour') !== 'per_hour') {
                    continue;
                }

                $place = $places->find()->where(['Places.id' => $placeId])->first();
                if (!$place || (float)($place->hourly_rental_rate ?? 0) === $rate) {
                    continue;
                }
                $place->set('hourly_rental_rate', $rate);
                $places->save($place);
            }
        }
    }

    private function _updateSeasonWizard(array $data, int $id): \Cake\Http\Response
    {
        $preflightErrors = (new SeasonWizardValidator())->errors($data);
        if (!empty($preflightErrors)) {
            foreach ($preflightErrors as $msg) {
                $this->Flash->error($msg);
            }
            return $this->redirect("/admin/season/seasons/edit-wizard/{$id}/8");
        }

        $s1 = $data['step1'] ?? [];
        $s2 = $data['step2'] ?? [];
        $s3 = $data['step3'] ?? [];
        $s4 = $data['step4'] ?? [];
        $s5 = $data['step5'] ?? [];
        $s6 = $data['step6'] ?? [];
        $s7 = $data['step7'] ?? [];
        $s8 = $data['step8'] ?? [];

        $this->_persistPlaceRentalRates($s3['days'] ?? []);

        $userId = $this->request->getAttribute('identity')?->id ?? null;

        $seasonsTable       = $this->fetchTable('Seasons');
        $practicesTable     = $this->fetchTable('SeasonPractices');
        $eventsTable        = $this->fetchTable('ClubEvents');
        $expensesTable      = $this->fetchTable('ClubExpenses');
        $expenseTypesTable  = $this->fetchTable('ClubExpenseTypes');
        $packagesTable      = $this->fetchTable('SeasonMembershipPackages');
        $execsTable         = $this->fetchTable('ClubExecutives');
        $coachesTable       = $this->fetchTable('ClubCoaches');
        $usersTable         = $this->fetchTable('Users');
        $swimAgeGroupsTable = $this->fetchTable('SwimAgeGroups');

        $season = $seasonsTable->find('translations')
            ->where(['Seasons.id' => $id])
            ->firstOrFail();

        $s1Clean = array_diff_key($s1, array_flip(['_translations']));
        $patchData = array_merge($s1Clean, [
            '_translations'            => $s1['_translations'] ?? [],
            'club_liability_waiver_id' => !empty($s1['club_liability_waiver_id']) ? (int)$s1['club_liability_waiver_id'] : null,
        ]);
        $season = $seasonsTable->patchEntity($season, $patchData);
        $season->set('modified_by', $userId, ['guard' => false]);

        $coachMembershipEmails = [];

        $conn = $seasonsTable->getConnection();
        // Suppress exec/coach `.assigned` emails during the bulk wizard edit; the
        // deliberate single-assignment admin pages still notify.
        $this->_withTriggersSuppressed(fn() => $conn->transactional(function () use (
            $season, $seasonsTable, $practicesTable, $eventsTable, $expensesTable,
            $expenseTypesTable, $packagesTable, $execsTable, $coachesTable,
            $usersTable, $swimAgeGroupsTable,
            $s2, $s3, $s4, $s5, $s6, $s7, $s1, $id, $userId, &$coachMembershipEmails
        ) {
            if (!$seasonsTable->save($season)) {
                throw new \RuntimeException(__('The season could not be saved.'));
            }

            // Step 3: selective practice regeneration — only if explicitly requested.
            // Protected practices (those with attendance/assignment data) are never deleted.
            $regeneratePractices = !empty($s3['regenerate_practices']);
            if ($regeneratePractices && !empty($s3['days'])) {
                // Find practice IDs with any associations — these are always preserved.
                $allPracticeIds = $practicesTable->find()->select(['id'])
                    ->where(['season_id' => $id])->all()->extract('id')->toArray();
                $protectedIds = [];
                if (!empty($allPracticeIds)) {
                    $protectedIds = $this->_protectedPracticeIds($allPracticeIds);
                }

                // Determine the start of the date range to regenerate.
                $regenFrom = $s3['regenerate_from'] ?? 'today';
                if ($regenFrom === 'season_start') {
                    $fromDate = new \DateTime($s1['start_date']);
                } elseif ($regenFrom === 'custom') {
                    try { $fromDate = new \DateTime($s3['regenerate_from_custom'] ?? 'today'); }
                    catch (\Exception $e) { $fromDate = new \DateTime('today'); }
                } else {
                    $fromDate = new \DateTime('today');
                }

                // Delete unprotected practices from fromDate onwards.
                // Columns are qualified because the WhoDidIt behavior joins
                // `users` (CreatedBy/ModifiedBy), making a bare `id` ambiguous.
                $deleteQuery = $practicesTable->find()
                    ->where([
                        'SeasonPractices.season_id' => $id,
                        'SeasonPractices.date >='   => $fromDate->format('Y-m-d'),
                    ]);
                if (!empty($protectedIds)) {
                    $deleteQuery->where(['SeasonPractices.id NOT IN' => $protectedIds]);
                }
                $practicesTable->deleteMany($deleteQuery->all());

                // Also remove unprotected practices that fall OUTSIDE the season's
                // date window. These are orphans left behind when the season's
                // start/end dates were changed (the date change does not reconcile
                // existing practices), so a schedule regeneration would otherwise
                // leave the old, out-of-range practices in place.
                $orphanQuery = $practicesTable->find()
                    ->where([
                        'SeasonPractices.season_id' => $id,
                        'OR' => [
                            'SeasonPractices.date <' => $s1['start_date'],
                            'SeasonPractices.date >' => $s1['end_date'],
                        ],
                    ]);
                if (!empty($protectedIds)) {
                    $orphanQuery->where(['SeasonPractices.id NOT IN' => $protectedIds]);
                }
                $practicesTable->deleteMany($orphanQuery->all());

                // Build a set of (date_startTime_facilityId) keys for practices that remain in
                // the regeneration range, to prevent creating duplicates against protected ones.
                $remaining = $practicesTable->find()
                    ->select(['date', 'start_time', 'place_id'])
                    ->where(['season_id' => $id, 'date >=' => $fromDate->format('Y-m-d')])
                    ->all();
                $existingKeys = [];
                foreach ($remaining as $rp) {
                    $rpDate = is_object($rp->date) ? $rp->date->format('Y-m-d') : (string)$rp->date;
                    $rpSt   = is_object($rp->start_time) ? $rp->start_time->format('H:i') : substr((string)($rp->start_time ?? ''), 0, 5);
                    $existingKeys["{$rpDate}_{$rpSt}_{$rp->place_id}"] = true;
                }

                $pgJunctionTable = $this->fetchTable('ClubPracticeGroupsSeasonPractices');
                $endDate = new \DateTime($s1['end_date']);
                $endDate->setTime(23, 59, 59);
                $days    = $s3['days'] ?? [];
                $current = clone $fromDate;

                while ($current <= $endDate) {
                    $dow = (int)$current->format('N');
                    $d   = $days[$dow] ?? null;
                    if ($d && !empty($d['enabled'])) {
                        foreach ($d['slots'] ?? [] as $slot) {
                            if (empty($slot['start_time']) || empty($slot['end_time'])) continue;
                            $dupKey = $current->format('Y-m-d') . '_' . $slot['start_time'] . '_' . ($slot['place_id'] ?? '');
                            if (isset($existingKeys[$dupKey])) continue; // skip: protected practice at same slot

                            $practice = $practicesTable->newEntity([
                                'date'             => $current->format('Y-m-d'),
                                'start_time'       => $slot['start_time'],
                                'end_time'         => $slot['end_time'],
                                'season_id'        => $id,
                                'place_id'      => !empty($slot['place_id']) ? (int)$slot['place_id'] : null,
                                'place_type_id' => !empty($slot['place_type_id']) ? (int)$slot['place_type_id'] : 1,
                                'lanes'         => $this->_normalizeSlotLanes($slot),
                                'lane_capacity' => $this->_normalizeSlotLaneCapacity($slot),
                            ]);
                            $practice->set('created_by',  $userId, ['guard' => false]);
                            $practice->set('modified_by', $userId, ['guard' => false]);
                            $practicesTable->saveOrFail($practice);
                            foreach ($slot['practice_group_ids'] ?? [] as $pgId) {
                                if (!empty($pgId)) {
                                    $pgJunctionTable->saveOrFail($pgJunctionTable->newEntity([
                                        'club_practice_group_id' => (int)$pgId,
                                        'season_practice_id'     => $practice->id,
                                    ]));
                                }
                            }
                            $existingKeys[$dupKey] = true; // mark so same day won't be double-created
                        }
                    }
                    $current->modify('+1 day');
                }
            }

            // Always sync lane assignments from the step-3 slots onto every matching
            // practice — including protected ones that regeneration skips — so lane
            // changes apply across the whole season even without a full regeneration.
            if (!empty($s3['days'])) {
                $this->_syncPracticeLanes($practicesTable, $id, $s3);
            }

            // Step 2: upsert fee schedules NON-DESTRUCTIVELY by round-tripped id, so
            // each schedule keeps its database id across edits (the package-fee
            // junctions — and anything that may reference a schedule in future —
            // stay valid). Year-owned governing-body schedules have season_id NULL
            // and are never touched here.
            $feeSchedulesTable = $this->fetchTable('ClubFeeSchedules');
            $pkgFeesTbl        = $this->fetchTable('SeasonMembershipPackageFees');
            $govFeeTypeIds = $this->fetchTable('ClubFeeTypes')->find()
                ->where(['is_governing_body_fee' => true])->all()->extract('id')->toList();
            $existingFeeScheds = $feeSchedulesTable->find()
                ->where(['ClubFeeSchedules.season_id' => $id])->all()->indexBy('id')->toArray();
            $keptFeeSchedIds   = [];
            $pkgFeeScheduleIds = [];
            foreach ($s2['fees'] ?? [] as $feeIdx => $fee) {
                if (empty($fee['fee_type_id']) || !isset($fee['amount'])) continue;
                // Governing-body fees are year-owned — never create a per-season copy.
                if (in_array((int)$fee['fee_type_id'], $govFeeTypeIds, true)) continue;
                $schedFields = [
                    'club_fee_type_id'      => (int)$fee['fee_type_id'],
                    'season_id'             => $id,
                    'amount'                => (float)$fee['amount'],
                    'non_refundable_amount' => !empty($fee['non_refundable_amount']) ? (float)$fee['non_refundable_amount'] : 0.00,
                    'non_refundable_after'  => !empty($fee['non_refundable_after']) ? $fee['non_refundable_after'] : null,
                    'valid_from'            => !empty($fee['valid_from']) ? $fee['valid_from'] : null,
                    'valid_until'           => !empty($fee['valid_until']) ? $fee['valid_until'] : null,
                ];
                $feeSchedId = !empty($fee['id']) ? (int)$fee['id'] : null;
                if ($feeSchedId && isset($existingFeeScheds[$feeSchedId])) {
                    $schedule = $feeSchedulesTable->patchEntity($existingFeeScheds[$feeSchedId], $schedFields);
                    $keptFeeSchedIds[$feeSchedId] = true;
                } else {
                    $schedule = $feeSchedulesTable->newEntity($schedFields);
                    $schedule->set('created_by', $userId, ['guard' => false]);
                }
                $schedule->set('modified_by', $userId, ['guard' => false]);
                $feeSchedulesTable->saveOrFail($schedule);
                $pkgFeeScheduleIds[$feeIdx] = $schedule->id;
            }
            // Remove fee schedules dropped in the wizard (and any legacy per-season
            // gov-body copies, which the loader never re-adds). Clear their package
            // junctions first so none are left dangling.
            foreach ($existingFeeScheds as $exSchedId => $exSched) {
                if (isset($keptFeeSchedIds[$exSchedId])) {
                    continue;
                }
                $pkgFeesTbl->deleteAll(['club_fee_schedule_id' => $exSchedId]);
                $feeSchedulesTable->delete($exSched);
            }

            $pkgFeesTable   = $this->fetchTable('SeasonMembershipPackageFees');
            $pkgGroupsTable = $this->fetchTable('SeasonMembershipPackagePracticeGroups');

            // Step 4: upsert membership packages NON-DESTRUCTIVELY.
            //
            // Packages must keep their database id across edits: a member's
            // registration (season_memberships.season_membership_package_id) and
            // its content_translations are FK'd to that id. The wizard form
            // round-trips each existing package's id (hidden field), so we patch
            // existing rows in place and only create rows for genuinely new
            // packages. Deleting + recreating here would orphan every member's
            // registration on each save.
            $existingPkgs = $packagesTable->find('translations')
                ->where(['SeasonMembershipPackages.season_id' => $id])
                ->all()->indexBy('id')->toArray();
            $keptPkgIds          = [];
            $savedCoachPkgsByIdx = [];
            foreach ($s4['packages'] ?? [] as $pkgIdx => $pkg) {
                $pkgTranslations = $pkg['_translations'] ?? [];
                $hasPkgName = false;
                foreach ($pkgTranslations as $tData) {
                    if (!empty($tData['name'])) { $hasPkgName = true; break; }
                }
                if (!$hasPkgName) continue;
                $isForNewSwimmers = null;
                if (isset($pkg['is_for_new_swimmers']) && $pkg['is_for_new_swimmers'] !== '' && $pkg['is_for_new_swimmers'] !== null) {
                    $isForNewSwimmers = (bool)(int)$pkg['is_for_new_swimmers'];
                }
                $pkgFields = [
                    '_translations'        => $pkgTranslations,
                    'season_id'            => $id,
                    'fee'                  => isset($pkg['fee']) && $pkg['fee'] !== '' ? (float)$pkg['fee'] : null,
                    'is_for_new_swimmers'  => $isForNewSwimmers,
                    'is_coach_package'     => !empty($pkg['is_coach_package']),
                    // Practice limits apply to swimmer packages only; null = unlimited.
                    'weekly_practice_limit' => (empty($pkg['is_coach_package']) && isset($pkg['weekly_practice_limit']) && $pkg['weekly_practice_limit'] !== '') ? (float)$pkg['weekly_practice_limit'] : null,
                    'total_practice_limit'  => (empty($pkg['is_coach_package']) && isset($pkg['total_practice_limit'])  && $pkg['total_practice_limit']  !== '') ? (float)$pkg['total_practice_limit']  : null,
                    // Dates are NOT NULL. Swimmer packages are required to set them
                    // (UI + preflight); coach packages default to the season range.
                    'available_start_date' => !empty($pkg['available_start_date']) ? $pkg['available_start_date'] : (!empty($s1['start_date']) ? $s1['start_date'] : null),
                    'available_end_date'   => !empty($pkg['available_end_date'])   ? $pkg['available_end_date']   : (!empty($s1['end_date']) ? $s1['end_date'] : null),
                    // When the package *covers*, as opposed to when it may be bought.
                    // Left null on purpose when blank: null means the whole season,
                    // so defaulting these to the season dates would only bake in a
                    // copy that then goes stale if the season's dates move.
                    'validity_start_date'  => !empty($pkg['validity_start_date']) ? $pkg['validity_start_date'] : null,
                    'validity_end_date'    => !empty($pkg['validity_end_date'])   ? $pkg['validity_end_date']   : null,
                    'expiry_date'          => !empty($pkg['available_end_date'])
                        ? $pkg['available_end_date'] . ' 23:59:59'
                        : (!empty($s1['end_date']) ? $s1['end_date'] . ' 23:59:59' : null),
                ];

                $pkgId = !empty($pkg['id']) ? (int)$pkg['id'] : null;
                if ($pkgId && isset($existingPkgs[$pkgId])) {
                    // Update existing package in place — id (and member links) preserved.
                    $package = $packagesTable->patchEntity($existingPkgs[$pkgId], $pkgFields);
                    $keptPkgIds[$pkgId] = true;
                } else {
                    $package = $packagesTable->newEntity($pkgFields);
                    $package->set('created_by', $userId, ['guard' => false]);
                }
                $package->set('modified_by', $userId, ['guard' => false]);
                $packagesTable->saveOrFail($package);

                if (!empty($pkg['is_coach_package'])) {
                    $savedCoachPkgsByIdx[$pkgIdx] = $package;
                }

                // Reconcile this package's fee-schedule + practice-group junctions
                // (no external references, so clear-and-readd is safe).
                $pkgFeesTable->deleteAll(['season_membership_package_id' => $package->id]);
                $pkgGroupsTable->deleteAll(['season_membership_package_id' => $package->id]);

                // 'gov:{id}' references a year-owned governing-body fee schedule;
                // numeric values are step-2 indices resolved above.
                $selectedFeeIdxs = array_filter((array)($pkg['fee_schedule_idxs'] ?? []));
                foreach ($selectedFeeIdxs as $feeIdx) {
                    if (is_string($feeIdx) && str_starts_with($feeIdx, 'gov:')) {
                        $schedId = (int)substr($feeIdx, 4);
                    } else {
                        $schedId = $pkgFeeScheduleIds[$feeIdx] ?? null;
                    }
                    if (!$schedId) continue;
                    $pkgFeeJunction = $pkgFeesTable->newEntity([
                        'season_membership_package_id' => $package->id,
                        'club_fee_schedule_id'         => $schedId,
                        'sort_order'                   => 0,
                    ]);
                    $pkgFeesTable->saveOrFail($pkgFeeJunction);
                }

                // Link practice groups
                foreach (array_filter((array)($pkg['practice_group_ids'] ?? [])) as $pgId) {
                    $pkgGroupsTable->saveOrFail($pkgGroupsTable->newEntity([
                        'season_membership_package_id' => $package->id,
                        'club_practice_group_id'       => (int)$pgId,
                    ]));
                }
            }

            // Remove packages dropped in the wizard — but NEVER delete one that
            // still has registrations, or we'd orphan those members. Deleting via
            // the ORM also cleans up its content_translations + junction rows.
            $smTable = $this->fetchTable('SeasonMemberships');
            foreach ($existingPkgs as $exId => $exPkg) {
                if (isset($keptPkgIds[$exId])) {
                    continue;
                }
                $stillUsed = $smTable->find()
                    ->where(['season_membership_package_id' => $exId])->count() > 0;
                if (!$stillUsed) {
                    $packagesTable->delete($exPkg);
                }
            }

            // Step 5: per-group event redefinitions (delete future unprotected + recreate)
            $eventGroups   = $this->_loadEventGroups($id);
            $groupsByKey   = array_combine(array_column($eventGroups, 'key'), $eventGroups);
            foreach ($s5['redefinitions'] ?? [] as $key => $redef) {
                if (empty($redef['enabled'])) continue;
                $group = $groupsByKey[$key] ?? null;
                if (!$group) continue;

                $evFromLabel = $redef['from_label'] ?? 'today';
                if ($evFromLabel === 'season_start') {
                    $evFromDate = new DateTime($season->start_date->format('Y-m-d'));
                } elseif ($evFromLabel === 'custom') {
                    try { $evFromDate = new \DateTime($redef['from_date_custom'] ?? 'today'); } catch (\Exception $e) { $evFromDate = new \DateTime('today'); }
                } else {
                    $evFromDate = new \DateTime('today');
                }
                $evFromStr = $evFromDate->format('Y-m-d');

                // Delete unprotected future events in this group
                $futureIds = array_column(
                    array_filter($group['events'], fn($e) => $e['date'] >= $evFromStr),
                    'id'
                );
                if (!empty($futureIds)) {
                    $evProtSet = array_flip($this->_protectedEventIds($futureIds));
                    $toDelete   = array_filter($futureIds, fn($eid) => !isset($evProtSet[$eid]));
                    if (!empty($toDelete)) {
                        // Qualify id — ClubEvents has WhoDidIt, which joins users.
                        $eventsTable->deleteMany($eventsTable->find()->where(['ClubEvents.id IN' => array_values($toDelete)])->all());
                    }
                }

                // Create new events from fromDate using the redefined schedule
                $tpl = array_merge($redef, [
                    '_translations' => array_map(fn($nm) => ['name' => $nm], $group['translations']),
                    'event_type_id' => $group['type_id'],
                ]);
                $this->_createRecurringEvents($eventsTable, $practicesTable, $tpl, $season, $userId, $evFromDate);
            }

            // Additive: new event templates from step5 form (always)
            foreach ($s5['events'] ?? [] as $tpl) {
                $hasName = false;
                foreach ($tpl['_translations'] ?? [] as $tData) {
                    if (!empty($tData['name'])) { $hasName = true; break; }
                }
                if (!$hasName) continue;
                $this->_createRecurringEvents($eventsTable, $practicesTable, $tpl, $season, $userId);
            }

            // Step 6: upsert executives NON-DESTRUCTIVELY (keyed on user + role) so
            // each row keeps its id and created/created_by audit fields across saves.
            $existingExecs = $execsTable->find()
                ->where(['season_id' => $id])->all()
                ->reduce(function ($acc, $e) {
                    $acc[$e->user_id . ':' . $e->club_executive_role_id] = $e;
                    return $acc;
                }, []);
            $keptExecKeys = [];
            foreach ($s6['executives'] ?? [] as $exec) {
                if (empty($exec['user_id']) || empty($exec['club_role_id'])) {
                    continue;
                }
                $execKey   = $exec['user_id'] . ':' . (int)$exec['club_role_id'];
                $executive = $existingExecs[$execKey] ?? $execsTable->newEntity([
                    'club_executive_role_id' => (int)$exec['club_role_id'],
                    'user_id'                => $exec['user_id'],
                    'season_id'              => $id,
                ]);
                if ($executive->isNew()) {
                    $executive->set('created_by', $userId, ['guard' => false]);
                }
                $executive->set('modified_by', $userId, ['guard' => false]);
                $execsTable->saveOrFail($executive);
                $keptExecKeys[$execKey] = true;
            }
            // Remove executives no longer listed in the wizard.
            foreach ($existingExecs as $execKey => $exec) {
                if (!isset($keptExecKeys[$execKey])) {
                    $execsTable->delete($exec);
                }
            }

            // Coach swimmer memberships are also upserted by user_id (not deleted +
            // recreated), so their attendance (season_practices_season_memberships)
            // and payment status survive a wizard re-save.
            $membershipsTable = $this->fetchTable('SeasonMemberships');
            $attendanceTable  = $this->fetchTable('SeasonPracticesSeasonMemberships');
            $existingCoachMemberships = $membershipsTable->find()
                ->where(['season_id' => $id, 'is_coach_membership' => true])->all()
                ->reduce(function ($acc, $m) { $acc[(string)$m->user_id] = $m; return $acc; }, []);
            $keptCoachMembershipUserIds = [];

            // Coaches: upsert by user_id so existing ClubCoach rows keep their id.
            // A destructive delete+recreate would orphan the per-practice coach
            // assignments (club_coaches_season_practices reference club_coach_id),
            // making every practice show no coach.
            $coachAssignTable = $this->fetchTable('ClubCoachesSeasonPractices');
            $existingCoaches  = $coachesTable->find()
                ->where(['season_id' => $id])->all()
                ->reduce(function ($acc, $c) { $acc[(string)$c->user_id] = $c; return $acc; }, []);
            $keptCoachUserIds = [];
            $configuredLocales = \Cake\Core\Configure::read('App.configuredLocales', ['en']);
            foreach ($s6['coaches'] ?? [] as $coachData) {
                if (empty($coachData['user_id'])) {
                    continue;
                }
                $uid   = (string)$coachData['user_id'];
                $coach = $existingCoaches[$uid] ?? $coachesTable->newEntity(['user_id' => $uid, 'season_id' => $id]);
                $coach->set([
                    'fee'                       => round((float)($coachData['fee'] ?? 0), 2),
                    'fee_type'                  => $coachData['fee_type'] ?? 'hourly',
                    'club_coach_role_id'        => !empty($coachData['coach_role_id']) ? (int)$coachData['coach_role_id'] : null,
                    'is_place_pass_provided'    => !empty($coachData['is_place_pass_provided']),
                    'is_club_membership_waived' => !empty($coachData['is_club_membership_waived']),
                ]);
                $this->_applyCoachBiography($coach, $coachData, $configuredLocales);
                if ($coach->isNew()) {
                    $coach->set('created_by', $userId, ['guard' => false]);
                }
                $coach->set('modified_by', $userId, ['guard' => false]);
                $coachesTable->saveOrFail($coach);
                $keptCoachUserIds[$uid] = true;

                // Auto-create swimmer membership if a coach package was selected
                $coachPkgIdx = $coachData['coach_package_id'] ?? '';
                if ($coachPkgIdx !== '' && isset($savedCoachPkgsByIdx[(int)$coachPkgIdx])) {
                    $coachPkg   = $savedCoachPkgsByIdx[(int)$coachPkgIdx];
                    $isFree     = ($coachPkg->fee === null || $coachPkg->fee <= 0);
                    $pgId       = !empty($coachData['coach_practice_group_id']) ? (int)$coachData['coach_practice_group_id'] : null;

                    // Resolve swim age group from user's date of birth (Dec 31 policy)
                    $swimAgeGroupId = null;
                    $coachUser = $usersTable->find()->select(['date_of_birth'])->where(['Users.id' => $coachData['user_id']])->first();
                    if ($coachUser && $coachUser->date_of_birth) {
                        $refDate = new \DateTime(date('Y') . '-12-31');
                        $dob = new \DateTime($coachUser->date_of_birth->format('Y-m-d'));
                        $age = (int)$refDate->diff($dob)->y;
                        $ageGroup = $swimAgeGroupsTable->find()->where([
                            'OR' => ['min_age IS' => null, 'min_age <=' => $age],
                        ])->andWhere([
                            'OR' => ['max_age IS' => null, 'max_age >=' => $age],
                        ])->first();
                        $swimAgeGroupId = $ageGroup?->id;
                    }

                    $membership = $existingCoachMemberships[$uid] ?? $membershipsTable->newEntity([
                        'user_id'             => $uid,
                        'season_id'           => $id,
                        'is_coach_membership' => true,
                        'is_cancelled'        => false,
                    ]);
                    $wasNew = $membership->isNew();
                    $membership->set([
                        'season_membership_package_id' => $coachPkg->id,
                        'club_practice_group_id'       => $pgId,
                        'swim_age_group_id'            => $swimAgeGroupId,
                        'total_cost'                   => $coachPkg->fee ?? 0,
                    ]);
                    if ($wasNew) {
                        // Only set payment/completion on creation — never reset an
                        // existing coach's paid/complete status on a wizard re-save.
                        $membership->set('is_paid', $isFree);
                        $membership->set('is_complete', $isFree);
                        $membership->set('created_by', $userId, ['guard' => false]);
                    }
                    $membership->set('modified_by', $userId, ['guard' => false]);
                    $membershipsTable->saveOrFail($membership);
                    $keptCoachMembershipUserIds[$uid] = true;
                    if ($wasNew) {
                        $coachMembershipEmails[] = [
                            'user_id'       => $coachData['user_id'],
                            'membership_id' => $membership->id,
                            'pkg_fee'       => $coachPkg->fee,
                            'pkg_name'      => $coachPkg->name ?? '',
                        ];
                    }
                }
            }

            // Remove coach memberships no longer needed (coach removed, or no package
            // selected this time), cleaning up their attendance rows first.
            foreach ($existingCoachMemberships as $uid => $m) {
                if (!isset($keptCoachMembershipUserIds[$uid])) {
                    $attendanceTable->deleteAll(['season_membership_id' => $m->id]);
                    $membershipsTable->delete($m);
                }
            }

            // Remove coaches no longer listed, along with their practice assignments.
            foreach ($existingCoaches as $uid => $coach) {
                if (!isset($keptCoachUserIds[$uid])) {
                    $coachAssignTable->deleteAll(['club_coach_id' => $coach->id]);
                    $coachesTable->delete($coach);
                }
            }

            // Step 7: replace store products + group order
            $this->_persistSeasonStoreProducts($seasonsTable, $id, $s7, $userId);
        }));

        // Send coach membership invitation emails (outside transaction)
        $this->_sendCoachMembershipEmails($coachMembershipEmails, $season->name ?? '');

        // Step 8: optionally create a jumbotron widget (no-op if one already exists).
        if (!empty($s8['create_widget'])) {
            $this->_createSeasonJumbotronWidget($season, $s8, $s1);
        }

        $this->request->getSession()->delete("SeasonWizardEdit_{$id}");
        $this->Flash->success(__('The season has been updated successfully.'));

        return $this->redirect(['action' => 'view', $id]);
    }

    /**
     * Normalises a step-3 slot's submitted lane selection into a sorted JSON
     * array of lane numbers for storage on season_practices.lanes, or null when
     * no lanes apply (non-pool place, or nothing selected).
     */
    private function _normalizeSlotLanes(array $slot): ?string
    {
        $raw = $slot['lanes'] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }
        $arr = is_array($raw) ? $raw : json_decode((string)$raw, true);
        if (!is_array($arr)) {
            return null;
        }
        $lanes = array_values(array_unique(array_filter(
            array_map('intval', $arr),
            fn($v) => $v > 0
        )));
        sort($lanes);

        return empty($lanes) ? null : json_encode($lanes);
    }

    /**
     * A slot's swimmers per lane: a whole number of at least one, or null for "the pool's usual".
     */
    private function _normalizeSlotLaneCapacity(array $slot): ?int
    {
        $value = filter_var($slot['lane_capacity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $value === false ? null : $value;
    }

    /**
     * Applies each enabled step-3 slot's lane selection to every season practice
     * that matches the slot's weekday, place and time window — protected practices
     * included — so lane changes from the wizard propagate across the whole season.
     */
    private function _syncPracticeLanes(\Cake\ORM\Table $practicesTable, int $seasonId, array $s3): void
    {
        foreach ($s3['days'] ?? [] as $dow => $d) {
            if (empty($d['enabled'])) {
                continue;
            }
            foreach ($d['slots'] ?? [] as $slot) {
                if (empty($slot['start_time']) || empty($slot['end_time'])) {
                    continue;
                }
                $conditions = [
                    'season_id'  => $seasonId,
                    'start_time' => $slot['start_time'],
                    'end_time'   => $slot['end_time'],
                    // MySQL WEEKDAY(): 0=Monday … 6=Sunday → ISO weekday minus one.
                    'WEEKDAY(date) = ' . ((int)$dow - 1),
                ];
                if (!empty($slot['place_id'])) {
                    $conditions['place_id'] = (int)$slot['place_id'];
                } else {
                    $conditions['place_id IS'] = null;
                }
                $practicesTable->updateAll(
                    [
                        'lanes'         => $this->_normalizeSlotLanes($slot),
                        'lane_capacity' => $this->_normalizeSlotLaneCapacity($slot),
                    ],
                    $conditions
                );
            }
        }
    }

    /**
     * Persist step-7 store product selections for a season.
     * Replaces existing regular-product links and group order.
     *
     * @param \Cake\ORM\Table $seasonsTable
     * @param int             $seasonId
     * @param array           $s7     Step-7 wizard data.
     * @param mixed           $userId
     */
    private function _persistSeasonStoreProducts(
        \Cake\ORM\Table $seasonsTable,
        int $seasonId,
        array $s7,
        mixed $userId
    ): void {
        // Unlink any existing regular-product join rows
        $seasonForLink = $seasonsTable->find()->contain(['StoreProducts'])->where(['Seasons.id' => $seasonId])->first();
        if ($seasonForLink && !empty($seasonForLink->store_products)) {
            $seasonsTable->StoreProducts->unlink($seasonForLink, $seasonForLink->store_products);
        }

        // Link new regular products
        $regularIds = array_filter((array)($s7['regular_product_ids'] ?? []));
        if (!empty($regularIds)) {
            $season = $seasonsTable->get($seasonId);
            $productsToLink = array_filter(
                array_map(
                    fn($id) => $this->fetchTable('StoreProducts')->find()->where(['StoreProducts.id' => (int)$id])->first(),
                    $regularIds
                ),
                fn($p) => $p !== null
            );
            if (!empty($productsToLink)) {
                $seasonsTable->StoreProducts->link($season, array_values($productsToLink));
            }
        }

        // Upsert the season's group order. This must be NON-destructive: members
        // may already have placed group-order purchases (store_group_order_user_items)
        // that would be lost if we deleted and recreated the order on every edit.
        $groupOrdersTable = $this->fetchTable('StoreGroupOrders');
        $itemsTable       = $this->fetchTable('StoreGroupOrderItems');
        $variantsTable    = $this->fetchTable('StoreProductVariants');
        $userItemsTable   = $this->fetchTable('StoreGroupOrderUserItems');

        $existing = $groupOrdersTable->find()->where(['season_id' => $seasonId])->first();
        $groupIds = array_filter((array)($s7['group_product_ids'] ?? []));

        if (empty($groupIds)) {
            // No group products configured. Only remove the order if nobody has
            // ordered from it yet; otherwise keep it to preserve collected orders.
            if ($existing) {
                $hasUserItems = $userItemsTable->find()
                    ->where(['store_group_order_id' => $existing->id])->count() > 0;
                if (!$hasUserItems) {
                    $groupOrdersTable->delete($existing);
                }
            }

            return;
        }

        $deadline   = trim($s7['deadline'] ?? '');
        $groupOrder = $existing ?? $groupOrdersTable->newEntity([
            'id'                    => \Cake\Utility\Text::uuid(),
            'season_id'             => $seasonId,
            'store_order_status_id' => $this->fetchTable('StoreOrderStatuses')->idForCode('pending'),
        ]);
        $groupOrder->set('deadline', $deadline !== '' ? $deadline : null);
        if ($groupOrder->isNew()) {
            $groupOrder->set('created_by', $userId, ['guard' => false]);
        }
        $groupOrder->set('modified_by', $userId, ['guard' => false]);
        $groupOrdersTable->save($groupOrder);

        // Reconcile the offered variants against the selected products without
        // touching variants people have already ordered.
        $desired = [];
        foreach ($groupIds as $productId) {
            foreach ($variantsTable->find()->where(['store_product_id' => (int)$productId])->all() as $v) {
                $desired[(int)$v->id] = true;
            }
        }

        $current = [];
        foreach ($itemsTable->find()->where(['store_group_order_id' => $groupOrder->id])->all() as $it) {
            $current[(int)$it->store_product_variant_id] = $it;
        }

        // Add newly-offered variants.
        foreach (array_keys($desired) as $vid) {
            if (!isset($current[$vid])) {
                $itemsTable->save($itemsTable->newEntity([
                    'store_group_order_id'     => $groupOrder->id,
                    'store_product_variant_id' => $vid,
                ]));
            }
        }

        // Remove variants no longer offered — but only if nobody has ordered them.
        foreach ($current as $vid => $itemEntity) {
            if (isset($desired[$vid])) {
                continue;
            }
            $ordered = $userItemsTable->find()->where([
                'store_group_order_id'     => $groupOrder->id,
                'store_product_variant_id' => $vid,
            ])->count() > 0;
            if (!$ordered) {
                $itemsTable->delete($itemEntity);
            }
        }
    }

    /**
     * Email each coach the season wizard just gave a membership to.
     *
     * Restored after being deleted by accident: it sat directly above
     * _createPracticeExpenses(), which b41ba98b removed on purpose, and went with it while both
     * call sites stayed. Completing the season wizard has been a fatal "call to undefined method"
     * ever since -- on creating a season and on editing one -- and nothing caught it, because the
     * smoke test only issues GETs and this is reached by a POST at the end of a nine-step wizard.
     * PHPStan found it in the first run against this codebase.
     *
     * Failure to send is swallowed on purpose: a misconfigured mailer must not undo a season that
     * has already been written.
     *
     * @param array $emails Entries carrying `user_id` and `membership_id`.
     * @param string $seasonName Human-readable season name, for the email subject.
     */
    private function _sendCoachMembershipEmails(array $emails, string $seasonName): void
    {
        if (empty($emails)) {
            return;
        }

        $usersTable = $this->fetchTable('Users');

        foreach ($emails as $entry) {
            $user = $usersTable->find()
                ->select(['id', 'email', 'first_name', 'last_name'])
                ->where(['Users.id' => $entry['user_id']])
                ->first();

            if (!$user || empty($user->email)) {
                continue;
            }

            try {
                $membership = $this->fetchTable('SeasonMemberships')->find()
                    ->where(['SeasonMemberships.id' => $entry['membership_id']])->first();
                if ($membership) {
                    (new EmailDispatcher())->dispatch('coach_membership.invited', $membership);
                }
            } catch (Throwable $e) {
                Log::error('[CoachMembership] trigger dispatch failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Create a jumbotron widget for a newly created season.
     *
     * @param \App\Model\Entity\Season $season
     * @param array                    $s8  Step-8 (review) wizard data.
     * @param array                    $s1  Step-1 wizard data (for fallback name).
     */
    private function _createSeasonJumbotronWidget(
        \App\Model\Entity\Season $season,
        array $s8,
        array $s1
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
        $asked = (string)$this->request->getQuery('redirect');
        if ($asked !== '' && str_starts_with($asked, '/') && !str_starts_with($asked, '//')) {
            $savedData['exit_url'] = $asked;
            $this->request->getSession()->write($sessionKey, $savedData);
        }

        return $savedData['exit_url'] ?? $default;
    }

    public function addPractices(int $id, int $step = 1): \Cake\Http\Response|null
    {
        $season     = $this->Seasons->get($id);
        $sessionKey = "SeasonPracticeWizard.{$id}";
        $session    = $this->request->getSession();
        $savedData  = $session->read($sessionKey) ?? [];
        $wizardBase = '/admin/season/seasons/add-practices/' . $id;
        $exit       = $this->_rememberWizardExit($savedData, $sessionKey, ['action' => 'view', $id]);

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
                $savedData['step3'] = $postData;
                $session->write($sessionKey, $savedData);
            }

            if ($action === 'create') {
                return $this->_finalizePracticeWizard($season, $savedData);
            }

            return $this->redirect($wizardBase . '/2');
        }

        $wizardData           = $savedData;
        $wizardData['step1']  = [
            'start_date' => $season->start_date->format('Y-m-d'),
            'end_date'   => $season->end_date->format('Y-m-d'),
        ];

        $places       = [];
        $placesByType = [];
        foreach (
            $this->fetchTable('Places')
                ->find('translations')
                ->where(['Places.is_used_for_season_practices' => true])
                ->orderBy(['Places_name_translation.content' => 'ASC'])
                ->all()
            as $f
        ) {
            $places[$f->id] = $f->name;
            $placesByType[(int)$f->place_type_id][$f->id] = $f->name;
        }

        $practiceCosts = $this->_calculatePracticeCosts($wizardData);

        $this->set(compact('season', 'step', 'wizardData', 'wizardBase', 'places', 'placesByType', 'practiceCosts'));
        return null;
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
                return $this->_finalizeEventWizard($season, $savedData);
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

        $placeTypes  = $this->fetchTable('PlaceTypes')
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();
        $swimCourses = $this->fetchTable('SwimCourses')
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();

        $this->set(compact('season', 'step', 'wizardData', 'wizardBase', 'eventTypes',
            'clubEventPlaces', 'placeTypes', 'swimCourses'));
        return null;
    }

    /**
     * Persist the practice schedule from the add-practices mini-wizard.
     */
    private function _finalizePracticeWizard(\App\Model\Entity\Season $season, array $wizardData): \Cake\Http\Response
    {
        $s3 = $wizardData['step3'] ?? [];
        $s1 = [
            'start_date' => $season->start_date->format('Y-m-d'),
            'end_date'   => $season->end_date->format('Y-m-d'),
        ];
        $userId            = $this->request->getAttribute('identity')?->id ?? null;
        $practicesTable    = $this->fetchTable('SeasonPractices');
        $expensesTable     = $this->fetchTable('ClubExpenses');
        $expenseTypesTable = $this->fetchTable('ClubExpenseTypes');

        $practicesTable->getConnection()->transactional(
            function () use ($season, $practicesTable, $expensesTable, $expenseTypesTable, $s1, $s3, $userId) {
                $startDate = new \DateTime($s1['start_date']);
                $endDate   = new \DateTime($s1['end_date']);
                $endDate->setTime(23, 59, 59);
                $days    = $s3['days'] ?? [];
                $current = clone $startDate;
                while ($current <= $endDate) {
                    $dow = (int)$current->format('N');
                    $d   = $days[$dow] ?? null;
                    if ($d && !empty($d['enabled'])) {
                        foreach ($d['slots'] ?? [] as $slot) {
                            if (!empty($slot['start_time']) && !empty($slot['end_time'])) {
                                $practice = $practicesTable->newEntity([
                                    'date'             => $current->format('Y-m-d'),
                                    'start_time'       => $slot['start_time'],
                                    'end_time'         => $slot['end_time'],
                                    'season_id'        => $season->id,
                                    'place_id'      => !empty($slot['place_id']) ? (int)$slot['place_id'] : null,
                                    'place_type_id' => !empty($slot['place_type_id']) ? (int)$slot['place_type_id'] : 1,
                                ]);
                                $practice->set('created_by',  $userId, ['guard' => false]);
                                $practice->set('modified_by', $userId, ['guard' => false]);
                                if (!$practicesTable->save($practice)) {
                                    throw new \RuntimeException(__('A practice could not be saved.'));
                                }
                            }
                        }
                    }
                    $current->modify('+1 day');
                }
            }
        );

        $this->request->getSession()->delete("SeasonPracticeWizard.{$season->id}");
        $this->Flash->success(__('Practices have been added to the season successfully.'));

        return $this->redirect($wizardData['exit_url'] ?? ['action' => 'view', $season->id]);
    }

    /**
     * Persist the recurring events from the add-events mini-wizard.
     */
    private function _finalizeEventWizard(\App\Model\Entity\Season $season, array $wizardData): \Cake\Http\Response
    {
        $s5             = $wizardData['step5'] ?? [];
        $userId         = $this->request->getAttribute('identity')?->id ?? null;
        $eventsTable    = $this->fetchTable('ClubEvents');
        $practicesTable = $this->fetchTable('SeasonPractices');

        $eventsTable->getConnection()->transactional(
            function () use ($season, $eventsTable, $practicesTable, $s5, $userId) {
                foreach ($s5['events'] ?? [] as $tpl) {
                    $hasName = false;
                    foreach ($tpl['_translations'] ?? [] as $tData) {
                        if (!empty($tData['name'])) { $hasName = true; break; }
                    }
                    if (!$hasName) continue;
                    $this->_createRecurringEvents($eventsTable, $practicesTable, $tpl, $season, $userId);
                }
            }
        );

        $this->request->getSession()->delete("SeasonEventWizard.{$season->id}");
        $this->Flash->success(__('Recurring events have been added to the season successfully.'));

        return $this->redirect($wizardData['exit_url'] ?? ['action' => 'view', $season->id]);
    }

}
