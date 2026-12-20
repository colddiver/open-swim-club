<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Lib\LocalDate;
use App\Lib\SwimTime;
use App\Model\Entity\MeetRegistrationEvent;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * The events a swimmer entered, session by session, in the language now set: what the confirmation page and
 * the confirmation email say of a registration.
 */
final class EnteredEvents
{
    use LocatorAwareTrait;

    /**
     * The sessions the swimmer is in, in the order they are swum. A combo is under its own name, its events
     * after it; an event's time is the seed time, or NT.
     *
     * @return list<array{session: string, when: string, entries: list<array{code: string, label: string, time: string}>}>
     */
    public function of(string $registrationId): array
    {
        return $this->ofMany([$registrationId])[$registrationId] ?? [];
    }

    /**
     * The same for many registrations at once; one with nothing entered is not in it.
     *
     * @param list<string> $registrationIds
     * @return array<string, list<array{session: string, when: string, entries: list<array{code: string, label: string, time: string}>}>> By registration id.
     */
    public function ofMany(array $registrationIds): array
    {
        if ($registrationIds === []) {
            return [];
        }
        $event = ['SwimEvents' => ['SwimEventDefinitions' => ['SwimStrokes'], 'SwimGenders']];
        $events = $this->fetchTable('MeetRegistrationEvents')->find()
            ->contain(['MeetSessionEvents' => $event])
            ->where(['MeetRegistrationEvents.meet_swimmer_registration_id IN' => $registrationIds])
            ->all()
            ->sortBy(fn(MeetRegistrationEvent $row): array => [
                (int)$row->meet_session_event?->display_order,
                (int)$row->meet_session_event?->event_number,
                (string)$row->meet_session_event?->event_letter,
            ], SORT_ASC, SORT_REGULAR);
        $combos = $this->fetchTable('MeetRegistrationEventCombos')->find()
            ->contain(['MeetEventCombos' => ['MeetEventComboItems' => ['MeetSessionEvents' => $event]]])
            ->where(['MeetRegistrationEventCombos.meet_swimmer_registration_id IN' => $registrationIds])
            ->all();

        $entries = [];
        /** @var \App\Model\Entity\MeetRegistrationEventCombo $row */
        foreach ($combos as $row) {
            $combo = $row->meet_event_combo;
            if ($combo === null) {
                continue;
            }
            $labels = [];
            foreach ($combo->meet_event_combo_items ?? [] as $item) {
                $labels[] = (string)$item->meet_session_event?->swim_event?->label;
            }
            $entries[$row->meet_swimmer_registration_id][(int)$combo->meet_session_id][] = [
                'code' => '',
                'label' => implode(' — ', array_filter([(string)$combo->name, implode(', ', array_filter($labels))])),
                'time' => '',
            ];
        }
        /** @var \App\Model\Entity\MeetRegistrationEvent $row */
        foreach ($events as $row) {
            $entered = $row->meet_session_event;
            if ($entered === null) {
                continue;
            }
            $entries[$row->meet_swimmer_registration_id][(int)$entered->meet_session_id][] = [
                'code' => (string)$entered->event_code,
                'label' => (string)$entered->swim_event?->label,
                'time' => SwimTime::format($row->seed_time === null ? null : (int)$row->seed_time) ?? 'NT',
            ];
        }

        return $entries === [] ? [] : $this->bySession($entries);
    }

    /**
     * What every swimmer confirmed for a meet is entered in, by who entered it: the club, or themselves.
     *
     * @return array<string, list<array{byClub: bool, sessions: list<array{session: string, when: string, entries: list<array{code: string, label: string, time: string}>}>}>> By meet swimmer id.
     */
    public function ofMeet(int $meetId): array
    {
        $registrations = $this->fetchTable('MeetSwimmerRegistrations')->find()
            ->innerJoinWith('MeetSwimmers', fn($q) => $q->where(['MeetSwimmers.meet_id' => $meetId]))
            ->where(['MeetSwimmerRegistrations.registration_status' => 'confirmed'])
            ->all();
        $sessions = $this->ofMany(array_map('strval', $registrations->extract('id')->toList()));
        $out = [];
        foreach ($registrations as $registration) {
            $id = (string)$registration->get('id');
            if (isset($sessions[$id])) {
                $out[(string)$registration->get('meet_swimmer_id')][] = [
                    'byClub' => AdminEntries::isClubs($registration),
                    'sessions' => $sessions[$id],
                ];
            }
        }

        return $out;
    }

    /**
     * How many events, or combos, a list holds.
     *
     * @param list<array{session: string, when: string, entries: list<array{code: string, label: string, time: string}>}> $sessions
     */
    public static function count(array $sessions): int
    {
        return array_sum(array_map(fn(array $session): int => count($session['entries']), $sessions));
    }

    /**
     * The same as a table for an email; empty when nothing was entered.
     */
    public function html(string $registrationId): string
    {
        $cell = 'padding:6px 12px;border-bottom:1px solid #dee2e6;text-align:left';
        $rows = '';
        foreach ($this->of($registrationId) as $session) {
            $rows .= '<tr><th colspan="3" style="' . $cell . ';background:#f8f9fa">' . h($session['session'])
                . ($session['when'] !== ''
                    ? ' <span style="font-weight:normal;color:#6c757d">' . h($session['when']) . '</span>'
                    : '')
                . '</th></tr>';
            foreach ($session['entries'] as $entry) {
                $rows .= '<tr><td style="' . $cell . ';color:#6c757d">' . h($entry['code']) . '</td>'
                    . '<td style="' . $cell . '">' . h($entry['label']) . '</td>'
                    . '<td style="' . $cell . ';text-align:right">' . h($entry['time']) . '</td></tr>';
            }
        }

        return $rows === ''
            ? ''
            : '<p><strong>' . h(__('Your events')) . '</strong></p>'
                . '<table style="width:100%;border-collapse:collapse;margin:0 0 16px">' . $rows . '</table>';
    }

    /**
     * @param non-empty-array<string, array<int, list<array{code: string, label: string, time: string}>>> $entries
     *   By registration, then session.
     * @return array<string, list<array{session: string, when: string, entries: list<array{code: string, label: string, time: string}>}>>
     */
    private function bySession(array $entries): array
    {
        $sessions = $this->fetchTable('MeetSessions');
        $meetIds = $sessions->find()
            ->where(['MeetSessions.id IN' => array_keys(array_replace(...array_values($entries)))])
            ->all()->extract('meet_id')->toList();
        // All of a meet's: one without a name is called by its place among them, as in the wizard.
        $program = $sessions->find()
            ->where(['MeetSessions.meet_id IN' => array_unique($meetIds)])
            ->orderBy(['MeetSessions.date' => 'ASC', 'MeetSessions.start_time' => 'ASC', 'MeetSessions.id' => 'ASC'])
            ->all();
        $out = [];
        $numbers = [];
        /** @var \App\Model\Entity\MeetSession $session */
        foreach ($program as $session) {
            $number = $numbers[$session->meet_id] = ($numbers[$session->meet_id] ?? 0) + 1;
            foreach ($entries as $registrationId => $theirs) {
                if (!isset($theirs[(int)$session->id])) {
                    continue;
                }
                $out[$registrationId][] = [
                    'session' => (string)$session->name ?: __('Session {0}', $number),
                    'when' => implode(', ', array_filter([
                        LocalDate::day($session->date),
                        LocalDate::time($session->start_time),
                    ])),
                    'entries' => $theirs[(int)$session->id],
                ];
            }
        }

        return $out;
    }
}
