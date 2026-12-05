<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubEventsTable;

/**
 * Events Controller
 *
 * @property \App\Model\Table\ClubEventsTable $ClubEvents
 */
class EventsController extends AppController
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
    protected ClubEventsTable $ClubEvents;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubEvents = $this->fetchTable('ClubEvents');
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

        $query = $this->ClubEvents->find()
            ->contain([
                'Seasons'        => fn($q) => $q->find('translations'),
                'ClubEventTypes' => fn($q) => $q->find('translations'),
                'Places'         => fn($q) => $q->find('translations'),
            ])
            ->orderBy(['ClubEvents.date' => 'ASC', 'ClubEvents.start_time' => 'ASC']);

        if ($seasonId) {
            $query->where(['ClubEvents.season_id' => (int)$seasonId]);
        }
        if ($dow !== null && $dow !== '') {
            // ISO N (1=Mon … 7=Sun) → MySQL DAYOFWEEK (1=Sun … 7=Sat)
            $mysqlDow = ((int)$dow % 7) + 1;
            $query->where(fn($exp, $q) => $exp->eq($q->expr('DAYOFWEEK(ClubEvents.date)'), $mysqlDow));
        }
        if ($timeFrom) {
            $query->where(['ClubEvents.start_time >=' => $timeFrom]);
        }
        if ($timeTo) {
            $query->where(['ClubEvents.start_time <=' => $timeTo]);
        }

        $events = $this->paginate($query, ['limit' => 100]);

        // Participant counts for the listed events.
        $ids = collection($events)->extract('id')->toList();
        $participants = array_fill_keys($ids, 0);
        if (!empty($ids)) {
            $countQuery = $this->fetchTable('ClubEventParticipants')->unhydratedFind();
            $counts = $countQuery
                ->select([
                    'ClubEventParticipants.club_event_id',
                    'c' => $countQuery->func()->count('*'),
                ])
                ->where(['ClubEventParticipants.club_event_id IN' => $ids])
                ->groupBy('ClubEventParticipants.club_event_id')
                ->all();
            foreach ($counts as $row) {
                $participants[(int)$row['club_event_id']] = (int)$row['c'];
            }
        }

        $seasons = $this->fetchTable('Seasons')->find('translations')
            ->orderBy(['Seasons.start_date' => 'DESC', 'Seasons.id' => 'DESC'])
            ->all()->combine('id', fn($s) => $s->name)->toArray();

        $this->set(compact('events', 'participants', 'seasons', 'seasonId', 'dow', 'timeFrom', 'timeTo'));
    }

    /**
     * View method
     *
     * @param string|null $id Event id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $event = $this->ClubEvents->find('translations')
            ->where(['ClubEvents.id' => $id])
            ->contain([
                'CreatedBy', 'ModifiedBy', 'Seasons', 'ClubEventTypes', 'ClubCommittees',
                'ClubCommitteeObjectives', 'ClubEventParticipants', 'Places',
            ])
            ->firstOrFail();

        // Load the associated place (with its geocoded location) for map display.
        $locationEntity = null;
        if (!empty($event->place_id)) {
            try {
                $place = $this->fetchTable('Places')->find('translations')
                    ->contain(['Locations'])
                    ->where(['Places.id' => $event->place_id])
                    ->first();
                $locationEntity = $place?->location ?? null;
            } catch (\Cake\Datasource\Exception\RecordNotFoundException) {}
        }

        $this->set('event', $event);
        $this->set('locationEntity', $locationEntity);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $event = $this->ClubEvents->newEmptyEntity();
        if ($this->request->is('post')) {
            $event = $this->ClubEvents->patchEntity($event, $this->request->getData());
            if ($this->ClubEvents->save($event)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $seasons             = $this->ClubEvents->Seasons->find('list', limit: 200);
        $eventTypes          = $this->ClubEvents->ClubEventTypes
            ->find('list', limit: 200, keyField: 'id', valueField: 'name')
            ->find('selectable');
        $committees          = $this->ClubEvents->ClubCommittees->find('list', limit: 200, keyField: 'id', valueField: 'name');
        $committeeObjectives = $this->ClubEvents->ClubCommitteeObjectives->find('list', limit: 200);
        [$places, $placeTypes, $swimCourses] = $this->_loadPlaceData();

        $this->set(compact('event', 'seasons', 'eventTypes', 'committees', 'committeeObjectives', 'places', 'placeTypes', 'swimCourses'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Event id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $event = $this->ClubEvents->find('translations')->where(['ClubEvents.id' => $id])->contain(['Seasons', 'ClubEventTypes', 'ClubCommittees', 'ClubCommitteeObjectives'])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $event = $this->ClubEvents->patchEntity($event, $this->request->getData());
            if ($this->ClubEvents->save($event)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $seasons             = $this->ClubEvents->Seasons->find('list', limit: 200);
        $eventTypes          = $this->ClubEvents->ClubEventTypes
            ->find('list', limit: 200, keyField: 'id', valueField: 'name')
            ->find('selectable', keep: $event->club_event_type_id);
        $committees          = $this->ClubEvents->ClubCommittees->find('list', limit: 200, keyField: 'id', valueField: 'name');
        $committeeObjectives = $this->ClubEvents->ClubCommitteeObjectives->find('list', limit: 200);
        [$places, $placeTypes, $swimCourses] = $this->_loadPlaceData();

        $this->set(compact('event', 'seasons', 'eventTypes', 'committees', 'committeeObjectives', 'places', 'placeTypes', 'swimCourses'));
        
        
    }

    private function _loadPlaceData(): array
    {
        $places = [];
        foreach (
            $this->fetchTable('Places')
                ->find('translations')
                ->where(['Places.is_used_for_club_events' => true])
                ->orderBy(['Places_name_translation.content' => 'ASC'])
                ->all()
            as $p
        ) {
            $places[$p->id] = $p->name;
        }
        $placeTypes  = $this->fetchTable('PlaceTypes')->find('list', keyField: 'id', valueField: 'name')->toArray();
        $swimCourses = $this->fetchTable('SwimCourses')->find('translations')->find('list', keyField: 'id', valueField: 'name')->toArray();
        return [$places, $placeTypes, $swimCourses];
    }

    /**
     * Delete method
     *
     * @param string|null $id Event id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $event = $this->ClubEvents->get($id);

        // Same line as practices: an executive may drop an event that has not
        // happened and nobody has signed up for. Past events, and events with
        // participants, are a record of something rather than a plan.
        $guard = new \App\Service\ScheduleDeleteGuard();
        if (!$guard->isExempt($this->request->getAttribute('identity'))) {
            if ($guard->isPast($event->date)) {
                $this->Flash->error(__('That event has already taken place, so it can no longer be deleted.'));

                return $this->redirect(['action' => 'index']);
            }
            $signedUp = array_sum($guard->dependents(
                ['club_event_participants' => 'club_event_id'],
                $event->id
            ));
            if ($signedUp > 0) {
                $this->Flash->error(__n(
                    'Someone has already signed up for that event, so it cannot be deleted.',
                    '{0} people have already signed up for that event, so it cannot be deleted.',
                    $signedUp,
                    $signedUp
                ));

                return $this->redirect(['action' => 'index']);
            }
        }

        if ($this->ClubEvents->delete($event)) {
            $this->Flash->success(__('The event has been deleted.'));
        } else {
            $this->Flash->error(__('The event could not be deleted. Please, try again.'));
        }

        // Only a local path is followed. Everywhere else validates `redirect`; this one did not.
        return $this->redirect($this->_localPath($this->request->getQuery('redirect')) ?? ['action' => 'index']);
    }

}
