<?php
declare(strict_types=1);

namespace App\Controller\Admin\Season;

use App\Controller\AppController;
use App\Model\Table\SeasonPracticesTable;
use App\Service\Email\CampaignCheck;
use Cake\Routing\Router;
use IntlDateFormatter;

/**
 * Practices Controller
 *
 * @property \App\Model\Table\SeasonPracticesTable $SeasonPractices
 */
class PracticesController extends AppController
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
    protected SeasonPracticesTable $SeasonPractices;

    public function initialize(): void
    {
        parent::initialize();
        $this->SeasonPractices = $this->fetchTable('SeasonPractices');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $seasonId = $this->request->getQuery('season_id');
        $dow      = $this->request->getQuery('dow');       // ISO 1=Mon … 7=Sun
        $timeFrom = $this->request->getQuery('time_from');  // HH:MM
        $timeTo   = $this->request->getQuery('time_to');

        $query = $this->SeasonPractices->find()
            ->contain([
                'Seasons'     => fn($q) => $q->find('translations'),
                'Places'      => fn($q) => $q->find('translations'),
                'ClubCoaches' => fn($q) => $q->contain(['Users']),
            ])
            ->orderBy(['SeasonPractices.date' => 'ASC', 'SeasonPractices.start_time' => 'ASC']);

        if ($seasonId) {
            $query->where(['SeasonPractices.season_id' => (int)$seasonId]);
        }
        if ($dow !== null && $dow !== '') {
            // ISO N (1=Mon … 7=Sun) → MySQL DAYOFWEEK (1=Sun … 7=Sat)
            $mysqlDow = ((int)$dow % 7) + 1;
            $query->where(fn($exp, $q) => $exp->eq($q->expr('DAYOFWEEK(SeasonPractices.date)'), $mysqlDow));
        }
        if ($timeFrom) {
            $query->where(['SeasonPractices.start_time >=' => $timeFrom]);
        }
        if ($timeTo) {
            $query->where(['SeasonPractices.start_time <=' => $timeTo]);
        }

        $practices = $this->paginate($query, ['limit' => 100]);

        // Attendance per listed practice = enrolled swimmers + registered guests.
        $ids = collection($practices)->extract('id')->toList();
        $attendance = array_fill_keys($ids, 0);
        if (!empty($ids)) {
            foreach (['SeasonPracticesSeasonMemberships', 'SeasonPracticeGuests'] as $tableName) {
                $countQuery = $this->fetchTable($tableName)->unhydratedFind();
                $counts = $countQuery
                    ->select([
                        $tableName . '.season_practice_id',
                        'c' => $countQuery->func()->count('*'),
                    ])
                    ->where([$tableName . '.season_practice_id IN' => $ids])
                    ->groupBy($tableName . '.season_practice_id')
                    ->all();
                foreach ($counts as $row) {
                    $pid = (int)$row['season_practice_id'];
                    $attendance[$pid] = ($attendance[$pid] ?? 0) + (int)$row['c'];
                }
            }
        }

        $seasons = $this->fetchTable('Seasons')->find('translations')
            ->orderBy(['Seasons.start_date' => 'DESC', 'Seasons.id' => 'DESC'])
            ->all()->combine('id', fn($s) => $s->name)->toArray();

        $this->set(compact('practices', 'attendance', 'seasons', 'seasonId', 'dow', 'timeFrom', 'timeTo'));
    }

    /**
     * View method
     *
     * @param string|null $id Practice id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $practice = $this->SeasonPractices->get($id, contain: [
                //'CreatedBy',
                //'ModifiedBy',
                //'Seasons',
                //'Places',
                'ClubWorkouts',
                'ClubCoaches' => ['Users', 'Seasons'],
                'SeasonMemberships',
                //'SeasonPracticeGuests'
            ]);

        $this->set('practice', $practice);
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $practice = $this->SeasonPractices->newEmptyEntity();
        // Opened for an extra practice a group email announced: filled from what the email says,
        // from the follow-up list or in the composer's modal (Docs/ai-assistance.md, section 5.3).
        $suggestionId = (int)$this->request->getQuery('suggestion');
        $embedded = $this->request->getQuery('embed') === '1';
        if ($embedded) {
            $this->viewBuilder()->setLayout('embedded');
        }
        $fromEmail = $suggestionId > 0 ? (new CampaignCheck())->prefillPractice($suggestionId) : null;
        if ($fromEmail !== null && !$this->request->is('post')) {
            $practice = $this->SeasonPractices->patchEntity($practice, $fromEmail['values'], ['validate' => false]);
        }
        $this->set('fromEmail', $fromEmail);
        if ($this->request->is('post')) {
            $practice = $this->SeasonPractices->patchEntity($practice, $this->request->getData());

            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $practice->created_by = $user_id;
            $practice->modified_by = $user_id;

            if ($this->SeasonPractices->save($practice)) {
                if ($fromEmail !== null) {
                    $decidedBy = $user_id ? (string)$user_id : null;
                    (new CampaignCheck())->createdPractice($suggestionId, $practice->id, $decidedBy);
                }
                if ($embedded) {
                    // The composer's modal closes on this.
                    $this->set('created', [
                        'id' => $practice->id,
                        'name' => $practice->date->i18nFormat(IntlDateFormatter::FULL)
                            . ' · ' . $practice->start_time->i18nFormat(IntlDateFormatter::SHORT),
                        'page' => Router::url(['action' => 'view', $practice->id], true),
                        'suggestion' => $suggestionId,
                    ]);

                    return $this->render('embedded_saved');
                }
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        // Seasons ordered most-recent first (matches the index dropdown).
        $seasons = $this->SeasonPractices->Seasons->find('translations')
            ->orderBy(['Seasons.start_date' => 'DESC', 'Seasons.id' => 'DESC'])
            ->all()->combine('id', fn($s) => $s->name)->toArray();
        $places  = $this->SeasonPractices->Places->find('translations')->find('list', keyField: 'id', valueField: 'name')->toArray();
        $placesWithLanes = $this->SeasonPractices->Places->unhydratedFind()->select(['id', 'lanes'])->all();
        $coaches     = $this->SeasonPractices->ClubCoaches->find('list', limit: 200);
        $memberships = $this->SeasonPractices->SeasonMemberships->find('list', limit: 200);
        $practiceGroups = $this->SeasonPractices->ClubPracticeGroups->find('translations')
            ->all()->combine('id', fn($g) => $g->name)->toArray();

        // Workout picker: type-filter list + rich rows (id, type, distance, description).
        $workoutTypes = $this->SeasonPractices->ClubWorkouts->ClubWorkoutTypes->find('translations')
            ->orderBy(['ClubWorkoutTypes.id' => 'ASC'])
            ->all()->combine('id', fn($t) => $t->name)->toArray();
        $workoutRows = $this->SeasonPractices->ClubWorkouts->find('translations')
            ->contain(['ClubWorkoutTypes' => fn($q) => $q->find('translations')])
            ->orderBy(['ClubWorkouts.club_workout_type_id' => 'ASC', 'ClubWorkouts.distance' => 'ASC'])
            ->all()
            ->map(fn($w) => [
                'id'          => (int)$w->id,
                'type_id'     => (int)$w->club_workout_type_id,
                'type'        => (string)($w->club_workout_type->name ?? ''),
                'distance'    => (int)$w->distance,
                // Plain-text snippet for the list/label; the full HTML renders in the preview pane.
                'description' => trim(preg_replace('/\s+/', ' ',
                    strip_tags(html_entity_decode((string)($w->description ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')))),
            ])->toList();

        $this->set(compact(
            'practice',
            'seasons',
            'places',
            'placesWithLanes',
            'workoutTypes',
            'workoutRows',
            'coaches',
            'memberships',
            'practiceGroups',
        ));
    }

    /**
     * Edit method
     *
     * @param string|null $id Practice id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $practice = $this->SeasonPractices->get($id, contain: ['ClubCoaches', 'SeasonMemberships']);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $practice = $this->SeasonPractices->patchEntity($practice, $this->request->getData());

            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $practice->modified_by = $user_id;

            if ($this->SeasonPractices->save($practice)) {
                if ($practice->is_cancelled) {
                    $this->fetchTable('ClubCoachesSeasonPractices')->deleteAll(
                        ['ClubCoachesSeasonPractices.season_practice_id' => $practice->id]
                    );
                }
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        // Seasons ordered most-recent first (matches the index dropdown).
        $seasons = $this->SeasonPractices->Seasons->find('translations')
            ->orderBy(['Seasons.start_date' => 'DESC', 'Seasons.id' => 'DESC'])
            ->all()->combine('id', fn($s) => $s->name)->toArray();
        $places  = $this->SeasonPractices->Places->find('translations')->find('list', keyField: 'id', valueField: 'name')->toArray();
        $placesWithLanes = $this->SeasonPractices->Places->unhydratedFind()->select(['id', 'lanes'])->all();
        $coaches     = $this->SeasonPractices->ClubCoaches->find('list', limit: 200);
        $memberships = $this->SeasonPractices->SeasonMemberships->find('list', limit: 200);

        // Workout picker: type-filter list + rich rows (id, type, distance, description).
        $workoutTypes = $this->SeasonPractices->ClubWorkouts->ClubWorkoutTypes->find('translations')
            ->orderBy(['ClubWorkoutTypes.id' => 'ASC'])
            ->all()->combine('id', fn($t) => $t->name)->toArray();
        $workoutRows = $this->SeasonPractices->ClubWorkouts->find('translations')
            ->contain(['ClubWorkoutTypes' => fn($q) => $q->find('translations')])
            ->orderBy(['ClubWorkouts.club_workout_type_id' => 'ASC', 'ClubWorkouts.distance' => 'ASC'])
            ->all()
            ->map(fn($w) => [
                'id'          => (int)$w->id,
                'type_id'     => (int)$w->club_workout_type_id,
                'type'        => (string)($w->club_workout_type->name ?? ''),
                'distance'    => (int)$w->distance,
                // Plain-text snippet for the list/label; the full HTML renders in the preview pane.
                'description' => trim(preg_replace('/\s+/', ' ',
                    strip_tags(html_entity_decode((string)($w->description ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')))),
            ])->toList();

        $this->set(compact('practice', 'seasons', 'places', 'placesWithLanes', 'workoutTypes', 'workoutRows', 'coaches', 'memberships'));

    }

    /**
     * Delete method
     *
     * @param string|null $id Practice id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    /**
     * Delete a practice.
     *
     * Executives may prune the schedule the season wizard generated -- the
     * Christmas break, a pool closure -- but only forward of today and only
     * where nobody has been marked present. A practice that has happened is a
     * record of something that happened, and attendance is what a member's
     * package allowance is measured against, so removing either quietly changes
     * history. A coach being assigned is not a bar: the practice is still in the
     * future, so they have not coached it.
     *
     * Superusers are not held to this; the confirmation screen tells them what
     * they are removing.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $practice = $this->SeasonPractices->get($id);

        if ($reason = $this->_undeletableReason($practice)) {
            $this->Flash->error($reason);

            return $this->redirect($this->_safeRedirect(['action' => 'index']));
        }

        if ($this->SeasonPractices->delete($practice)) {
            $this->Flash->success(__('The practice has been deleted.'));
        } else {
            $this->Flash->error(__('The practice could not be deleted. Please, try again.'));
        }

        return $this->redirect($this->_safeRedirect(['action' => 'index']));
    }

    /**
     * Why this practice may not be deleted by the current user, or null.
     */
    private function _undeletableReason(\Cake\Datasource\EntityInterface $practice): ?string
    {
        $guard = new \App\Service\ScheduleDeleteGuard();
        if ($guard->isExempt($this->request->getAttribute('identity'))) {
            return null;
        }

        if ($guard->isPast($practice->get('date'))) {
            return __('That practice has already taken place, so it can no longer be deleted. Cancel it instead if it did not run.');
        }

        $attached = $guard->dependents(
            ['season_practices_season_memberships' => 'season_practice_id'],
            $practice->get('id')
        );
        $attended = array_sum($attached);
        if ($attended > 0) {
            return __n(
                'Someone is already marked present at that practice, so it cannot be deleted.',
                '{0} people are already marked present at that practice, so it cannot be deleted.',
                $attended,
                $attended
            );
        }

        return null;
    }


}
