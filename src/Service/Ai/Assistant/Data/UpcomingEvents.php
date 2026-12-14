<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Data;

use App\Service\Ai\Assistant\AssistantContext;
use Cake\I18n\Date;

/** `upcoming_events`: the club's events in the coming days, with how many have signed up. */
final class UpcomingEvents extends DataTool
{
    public function name(): string
    {
        return 'upcoming_events';
    }

    public function description(): string
    {
        return 'The club\'s events (socials, fundraisers, trips, meetings; not practices or meets) in the coming '
            . 'days: date, times, type, place, whether tentative, and how many have signed up.';
    }

    public function schema(): array
    {
        return self::object(['days' => ['type' => 'integer', 'description' => 'How far ahead, in days (default 30)']]);
    }

    protected function screen(array $input): array
    {
        return ['prefix' => 'Admin/Club', 'controller' => 'Events', 'action' => 'index'];
    }

    protected function read(array $input, AssistantContext $context): array
    {
        $days = max(1, min(366, self::id($input, 'days') ?? 30));
        // Event dates are the club's days: today is PHP's, in the club's zone.
        $today = Date::today();
        $events = $this->fetchTable('ClubEvents')->find()
            ->contain(['ClubEventTypes', 'Places'])
            ->where(['ClubEvents.date >=' => $today, 'ClubEvents.date <=' => $today->addDays($days)])
            ->orderBy(['ClubEvents.date' => 'ASC', 'ClubEvents.start_time' => 'ASC'])
            ->limit(50)
            ->all();
        $ids = $events->extract('id')->toList();
        $signedUp = [];
        if ($ids !== []) {
            $counts = $this->fetchTable('ClubEventParticipants')->unhydratedFind();
            $rows = $counts
                ->select(['ClubEventParticipants.club_event_id', 'c' => $counts->func()->count('*')])
                ->where(['ClubEventParticipants.club_event_id IN' => $ids])
                ->groupBy('ClubEventParticipants.club_event_id')
                ->all();
            foreach ($rows as $row) {
                $signedUp[(int)$row['club_event_id']] = (int)$row['c'];
            }
        }
        $out = [];
        foreach ($events as $event) {
            $out[] = [
                'id' => $event->get('id'),
                'name' => $event->get('name'),
                'date' => $event->get('date')?->format('Y-m-d'),
                'start' => $event->get('start_time')?->format('H:i'),
                'end' => $event->get('end_time')?->format('H:i'),
                'type' => $event->get('club_event_type')?->get('name'),
                'place' => $event->get('place')?->get('name'),
                'tentative' => (bool)$event->get('is_tentative'),
                'signed_up' => $signedUp[(int)$event->get('id')] ?? 0,
            ];
        }

        return ['from' => $today->format('Y-m-d'), 'days' => $days, 'events' => $out];
    }
}
