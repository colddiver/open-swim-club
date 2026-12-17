<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\WhosComing;

/**
 * Public read-only club events controller.
 */
class ClubEventsController extends AppController
{
    public function beforeFilter(\Cake\Event\EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->Authorization->skipAuthorization();
    }

    public function index(): void
    {
        $events = $this->fetchTable('ClubEvents')
            ->find()
            ->contain(['ClubEventTypes', 'Places'])
            ->where(['ClubEvents.date >=' => date('Y-m-d')])
            ->orderByAsc('ClubEvents.date')
            ->all();

        $this->set(compact('events'));
    }

    public function view(int $id): ?\Cake\Http\Response
    {
        try {
            $event = $this->fetchTable('ClubEvents')
                ->find('translations')
                ->where(['ClubEvents.id' => $id])
                ->contain(['ClubEventTypes', 'Seasons'])
                ->firstOrFail();
        } catch (\Cake\Datasource\Exception\RecordNotFoundException) {
            $this->Flash->error(__('Event not found.'));
            return $this->redirect(['action' => 'index']);
        }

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

        // Participants (attendance + carpooling)
        $participantsTable = $this->fetchTable('ClubEventParticipants');
        $identity          = $this->request->getAttribute('identity');

        $participants = $participantsTable->find()
            ->contain(['Users'])
            ->where(['ClubEventParticipants.club_event_id' => $id])
            ->orderByAsc('Users.first_name')
            ->orderByAsc('Users.last_name')
            ->all();

        $myParticipant = null;
        if ($identity) {
            foreach ($participants as $p) {
                if ($p->user_id === $identity->get('id')) {
                    $myParticipant = $p;
                    break;
                }
            }
        }

        $mayReadNames = WhosComing::mayReadNames($identity);
        $this->set(compact('event', 'locationEntity', 'participants', 'mayReadNames', 'myParticipant', 'identity'));
        return null;
    }

    /**
     * POST /club-events/participate/{eventId}
     *
     * Saves or removes a ClubEventParticipant record for the authenticated user.
     * Submitting without is_attending (i.e. "I'm not going") deletes the record.
     * Submitting with is_attending preserves or creates the record with ride flags.
     */
    public function participate(int $eventId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            return $this->redirect('/login?redirect=' . urlencode("/club-events/view/{$eventId}"));
        }

        $data        = $this->request->getData();
        $isAttending = !empty($data['is_attending']);
        $needsRide   = !empty($data['is_needing_transportation']);
        $offersRide  = !empty($data['is_providing_transportation']);

        $participantsTable = $this->fetchTable('ClubEventParticipants');
        $userId = $identity->get('id');

        $participant = $participantsTable->find()
            ->where(['club_event_id' => $eventId, 'user_id' => $userId])
            ->first();

        if (!$isAttending) {
            // "I'm not going" — remove the record
            if ($participant) {
                $participantsTable->delete($participant);
            }
            return $this->redirect("/club-events/view/{$eventId}");
        }

        if (!$participant) {
            $participant = $participantsTable->newEmptyEntity();
            $participant->club_event_id = $eventId;
            $participant->user_id       = $userId;
        }

        $participant->is_needing_transportation   = $needsRide;
        $participant->is_providing_transportation = $offersRide;

        if (!$participantsTable->save($participant)) {
            // Redirecting silently would tell the member their response was
            // saved when it was not.
            \Cake\Log\Log::error(sprintf(
                '[ClubEvents] participant save failed (event %s, user %s): %s',
                (string)$eventId,
                (string)$userId,
                json_encode($participant->getErrors())
            ));
            $this->Flash->error(__('Your response could not be saved. Please try again.'));
        }

        return $this->redirect("/club-events/view/{$eventId}");
    }
}
