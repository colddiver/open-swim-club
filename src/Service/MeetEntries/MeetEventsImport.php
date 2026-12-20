<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Lib\LocalDate;
use App\Model\Entity\Meet;
use App\Model\Entity\SwimGender;
use Cake\Datasource\EntityInterface;
use Cake\I18n\Date;
use Cake\I18n\Number;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\TableRegistry;

/**
 * The host's meet events file, made into the sessions and events of a meet the club is entering.
 *
 * An entry file names every swim by the host's event number, so the meet here has to have the
 * host's events under the host's numbers. Typing nineteen of them into the wizard is how a number
 * goes wrong; this reads them from the file the host published (App\Lib\Hytek\MeetEventsFile).
 *
 * It adds and corrects, and never takes away:
 *
 * - an event whose number the meet does not have yet is **added**, in the session the file puts it
 *   in -- the meet's session on that day at that time, created when there is none, with the host's
 *   limit on events in one session as its rule;
 * - one whose number it has is **updated** to the file's event and ages -- unless members have
 *   entered it and the file says it is a different event, which is a question for a person, and is
 *   reported instead;
 * - an event the file does not mention is **left alone** and reported, since it may be holding
 *   entries.
 *
 * The meet's own details -- its course, age rule, deadline, fees and limits -- are filled in only
 * where the meet has none; where it has, MeetDetailsFromFile compares them with the file, and a
 * person chooses.
 *
 * Swim events and their definitions are found, or made, the way the wizard's own event picker
 * makes them, so an imported event is the same row the wizard would have used.
 */
final class MeetEventsImport
{
    use LocatorAwareTrait;

    /** Stroke codes for SDIF/Hy-Tek stroke numbers 1–5; relays have two. */
    private const STROKE = [1 => 'FR', 2 => 'BK', 3 => 'BR', 4 => 'FL', 5 => 'IM'];
    private const RELAY_STROKE = [1 => 'FR', 5 => 'MR'];

    /** A session typed in by hand at 8:30 is the file's 9:00 one; the afternoon's is another. */
    private const SAME_SESSION_MINUTES = 120;

    public function __construct(private readonly Meet $meet)
    {
    }

    /**
     * @param array{meet: array<string, mixed>, events: list<array<string, mixed>>} $file MeetEventsFile::read()
     * @return array{added: int, updated: int, unchanged: int, sessionsCreated: int, conflicts: list<string>, notInFile: list<string>, skipped: list<string>, poolGuessed: bool, detailsRefused: bool, limitsToSet: list<int>}
     */
    public function apply(array $file): array
    {
        // Whole or not at all: half a meet's events look like all of them.
        return $this->fetchTable('MeetSessionEvents')->getConnection()
            ->transactional(fn(): array => $this->read($file));
    }

    /**
     * @param array{meet: array<string, mixed>, events: list<array<string, mixed>>} $file
     * @return array{added: int, updated: int, unchanged: int, sessionsCreated: int, conflicts: list<string>, notInFile: list<string>, skipped: list<string>, poolGuessed: bool, detailsRefused: bool, limitsToSet: list<int>}
     */
    private function read(array $file): array
    {
        $out = [
            'added' => 0, 'updated' => 0, 'unchanged' => 0, 'sessionsCreated' => 0,
            'conflicts' => [], 'notInFile' => [], 'skipped' => [],
            'poolGuessed' => false, 'detailsRefused' => false, 'limitsToSet' => [],
        ];
        $strokeIds = array_flip($this->fetchTable('SwimStrokes')->codesById());
        $courseId = MeetDetailsFromFile::courseId((string)$file['meet']['course']);

        $out['detailsRefused'] = !$this->updateMeet($file['meet'], $courseId);
        $sessions = $this->sessionsByNumber($file, $courseId, $out);

        $sessionEvents = $this->fetchTable('MeetSessionEvents');
        $existing = [];
        $sessionIds = array_map(fn($s) => $s->get('id'), $sessions);
        foreach ($this->allSessionIds() as $id) {
            $sessionIds[] = $id;
        }
        if ($sessionIds) {
            foreach (
                $sessionEvents->find()
                    ->where([
                        'meet_session_id IN' => array_values(array_unique($sessionIds)),
                        'event_number IS NOT' => null,
                    ])
                    ->contain(['MeetRegistrationEvents' => fn($q) => $q->select(['id', 'meet_session_event_id'])])
                    ->all() as $se
            ) {
                $existing[self::code((int)$se->get('event_number'), $se->get('event_letter'))] = $se;
            }
        }

        $seen = [];
        foreach ($file['events'] as $event) {
            $code = $event['relay']
                ? (self::RELAY_STROKE[$event['stroke']] ?? null)
                : (self::STROKE[$event['stroke']] ?? null);
            $strokeId = $code !== null ? ($strokeIds[$code] ?? null) : null;
            $genderId = SwimGender::IDS[$event['sex']] ?? null;
            if ($strokeId === null || $genderId === null) {
                $out['skipped'][] = self::code($event['number'], $event['letter'] ?? null);
                continue;
            }
            $swimEventId = $this->swimEventId(
                (int)$strokeId,
                (int)$event['distance'],
                (bool)$event['relay'],
                $genderId,
            );
            // The number and its letter name one event: `1A` and `1B` are two age groups, two events.
            $code = self::code($event['number'], $event['letter'] ?? null);
            if (isset($seen[$code])) {
                continue; // Its final, after its heats: entered once, where it is first swum.
            }
            $seen[$code] = true;
            $fields = ['swim_event_id' => $swimEventId, 'age_min' => $event['ageMin'], 'age_max' => $event['ageMax']];

            $se = $existing[$code] ?? null;
            if ($se === null) {
                $session = $sessions[$event['session']] ?? (reset($sessions) ?: null);
                if ($session === null) {
                    $out['skipped'][] = $code;
                    continue;
                }
                $new = $sessionEvents->newEntity($fields + [
                    'meet_session_id' => $session->get('id'),
                    'event_number' => $event['number'],
                    'event_letter' => $event['letter'] ?? null,
                    'is_open' => true,
                    'display_order' => $event['order'] ?? $event['number'],
                ]);
                if ($sessionEvents->save($new)) {
                    $out['added']++;
                } else {
                    $out['skipped'][] = $code;
                }
                continue;
            }
            if ((int)$se->get('swim_event_id') !== $swimEventId && !empty($se->get('meet_registration_events'))) {
                $out['conflicts'][] = $code;
                continue;
            }
            $sessionEvents->patchEntity($se, $fields);
            if (!$se->isDirty()) {
                $out['unchanged']++;
            } elseif ($sessionEvents->save($se)) {
                $out['updated']++;
            } else {
                $out['skipped'][] = $code;
            }
        }

        // Only in the sessions the file is about: another day's events are another file's. A .hyv says none.
        $about = array_map(fn($s): int => (int)$s->get('id'), $sessions);
        $asked = ($file['format'] ?? 'ev3') === 'ev3'
            ? array_filter($existing, fn($se): bool => in_array((int)$se->get('meet_session_id'), $about, true))
            : $existing;
        $out['notInFile'] = array_values(array_diff(
            array_map('strval', array_keys($asked)),
            array_map('strval', array_keys($seen)),
        ));
        sort($out['notInFile'], SORT_NATURAL);

        return $out;
    }

    /**
     * What an import did, as a person reads it: one line for what was read, and one warning for
     * each thing that needs a look.
     *
     * @param array{meet: array<string, mixed>, events: list<array<string, mixed>>, unread?: list<string>} $file MeetEventsFile::read()
     * @param array{added: int, updated: int, unchanged: int, conflicts: list<string>, notInFile: list<string>, skipped: list<string>, poolGuessed: bool, detailsRefused: bool, limitsToSet: list<int>} $result apply()
     * @return array{done: string, warnings: list<string>}
     */
    public static function summary(array $file, array $result): array
    {
        $warnings = [];
        if ($result['poolGuessed']) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $warnings[] = __('The file gives a pool length this site does not have (yards, for example), so the new sessions were given one of its own. Check the course of each session in the meet wizard.');
        }
        if ($result['detailsRefused']) {
            $warnings[] = __(
                'The course and dates in the file could not be saved on the meet. Enter them in the meet wizard.',
            );
        }
        if ($result['conflicts']) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $warnings[] = __('Not changed, because members have entered them and the file describes a different event: {0}. Check the meet package.', implode(', ', $result['conflicts']));
        }
        if ($result['notInFile']) {
            $warnings[] = __(
                'This meet has events the host’s file does not: {0}. They were left as they are.',
                implode(', ', $result['notInFile']),
            );
        }
        if ($result['skipped']) {
            $warnings[] = __(
                'These events could not be read or saved, and were skipped: {0}.',
                implode(', ', $result['skipped']),
            );
        }
        if (!empty($file['unread'])) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $warnings[] = __('The file has events this site cannot read, such as diving, so this meet does not have them: {0}.', implode(', ', $file['unread']));
        }
        if ($result['limitsToSet']) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $warnings[] = __('The host limits how many events a swimmer may enter in one session, and these sessions of the meet have no such rule: {0}. Add it in the meet wizard.', implode(', ', $result['limitsToSet']));
        }
        array_push($warnings, ...self::conditions($file));

        return [
            'done' => __(
                'Read {0} events from the host’s file: {1} added, {2} updated, {3} already right.',
                count($file['events']),
                $result['added'],
                $result['updated'],
                $result['unchanged'],
            ),
            'warnings' => $warnings,
        ];
    }

    /**
     * What the host asks that the meet has no field for, so that somebody acts on it: fees that are
     * the club's rather than a swimmer's, and what makes the host refuse an entry.
     *
     * @param array{meet: array<string, mixed>, events: list<array<string, mixed>>} $file
     * @return list<string>
     */
    private static function conditions(array $file): array
    {
        $meet = $file['meet'];
        $currency = TableRegistry::getTableLocator()->get('SiteSettings')->currency();
        $money = fn(float $amount): string => (string)Number::currency($amount, $currency);
        $range = fn(array $fees): string => min($fees) === max($fees)
            ? $money(min($fees))
            : $money(min($fees)) . ' – ' . $money(max($fees));
        $fees = ['relay' => [], 'individual' => []];
        $free = 0;
        foreach ($file['events'] as $event) {
            if (($event['fee'] ?? null) !== null) {
                $fees[$event['relay'] ? 'relay' : 'individual'][] = (float)$event['fee'];
            } elseif (!$event['relay']) {
                $free++;
            }
        }
        $out = [];
        $clubs = [];
        if (($meet['teamFee'] ?? null) !== null) {
            $clubs[] = __('{0} per team', $money($meet['teamFee']));
        }
        if (($meet['facilityFee'] ?? null) !== null) {
            $clubs[] = __('{0} per team for the facility', $money($meet['facilityFee']));
        }
        if ($fees['relay'] !== []) {
            $clubs[] = __('{0} per relay', $range($fees['relay']));
        }
        if ($clubs !== []) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $out[] = __('The host also charges the club, and this is not added to what swimmers pay: {0}.', implode(', ', $clubs));
        }
        // One fee for every individual event is the meet's per-event fee (MeetDetailsFromFile).
        if ($fees['individual'] !== [] && ($free > 0 || min($fees['individual']) !== max($fees['individual']))) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $out[] = __('The host’s fee is not the same for every individual event ({0}), so none was set. Set the meet’s fees yourself.', $range($fees['individual']));
        }
        if ($meet['refusesNoTime'] ?? false) {
            $out[] = __('The host refuses entries with no time: every swimmer needs a seed time.');
        }
        // Hy-Tek writes 01/01/1970 when the host set none.
        if (($meet['timesSince'] ?? null) instanceof Date && $meet['timesSince']->year > 1970) {
            $out[] = __(
                'The host takes entry times swum on or after {0} only.',
                LocalDate::day($meet['timesSince']),
            );
        }
        $qualifying = [];
        foreach ($file['events'] as $event) {
            if ($event['qualifying'] ?? false) {
                $qualifying[] = self::code($event['number'], $event['letter'] ?? null);
            }
        }
        if ($qualifying !== []) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $out[] = __('The host has qualifying times for these events, and this site does not check them: {0}. See the meet package.', implode(', ', array_unique($qualifying)));
        }

        return $out;
    }

    /** An event's name in the host's numbering: `12`, or `1A` for one age group of event 1. */
    public static function code(int $number, ?string $letter): string
    {
        return $number . (string)$letter;
    }

    /** The course and dates, where the meet has none yet. False when they were refused. */
    private function updateMeet(array $fileMeet, ?int $courseId): bool
    {
        $meet = $this->meet;
        if ($meet->swim_course_id === null && $courseId !== null) {
            $meet->set('swim_course_id', $courseId);
        }
        $start = $fileMeet['start'] ?? null;
        if ($meet->start_datetime === null && $start instanceof Date) {
            $meet->set('start_datetime', $start->format('Y-m-d') . ' 00:00:00');
        }
        if ($meet->end_datetime === null && ($fileMeet['end'] ?? null) instanceof Date) {
            $meet->set('end_datetime', $fileMeet['end']->format('Y-m-d') . ' 23:59:00');
        }

        return !$meet->isDirty() || $this->fetchTable('Meets')->save($meet) !== false;
    }

    /**
     * The meet's sessions keyed by the file's session numbers, with any it is short of created on the
     * day and at the time the file gives.
     *
     * A host may publish a file a day, each with its own sessions, so a session is found by what it
     * is and not by its place in the list: the one that has its events already, or else the one on
     * its day nearest its time. A `.hyv` has no schedule: its events go in the first session.
     *
     * @param array{meet: array<string, mixed>, events: list<array<string, mixed>>, format?: string} $file
     * @param array<string, mixed> $out
     * @return array<int, \Cake\Datasource\EntityInterface>
     */
    private function sessionsByNumber(array $file, ?int $courseId, array &$out): array
    {
        $table = $this->fetchTable('MeetSessions');
        $have = $table->find()
            ->where(['MeetSessions.meet_id' => $this->meet->id])
            ->orderBy(['MeetSessions.date' => 'ASC', 'MeetSessions.start_time' => 'ASC', 'MeetSessions.id' => 'ASC'])
            ->all()
            ->indexBy('id')
            ->toArray();

        $start = $file['meet']['start'] instanceof Date ? $file['meet']['start'] : new Date();
        $wanted = [];
        foreach ($file['events'] as $event) {
            $number = $event['session'];
            $wanted[$number] ??= [
                'date' => $start->addDays(max(0, (int)$event['day'] - 1)),
                'time' => $event['time'], 'course' => $event['course'] ?? null,
                'codes' => [], 'limits' => ['all' => 0, 'individual' => 0, 'relay' => 0],
            ];
            $wanted[$number]['codes'][] = self::code($event['number'], $event['letter'] ?? null);
            // Hy-Tek repeats a session's limits on each of its events, and leaves 0 where one does not apply.
            foreach ($event['limits'] ?? [] as $category => $max) {
                $wanted[$number]['limits'][$category] = max($wanted[$number]['limits'][$category], (int)$max);
            }
        }
        ksort($wanted);

        $scheduled = ($file['format'] ?? 'ev3') === 'ev3';
        $sessions = $this->matchSessions($wanted, $have, $scheduled);
        foreach ($wanted as $number => $session) {
            if (isset($sessions[$number])) {
                if (!$this->hasSessionLimit($sessions[$number]) && $this->sessionLimits($session['limits'], $file)) {
                    $out['limitsToSet'][] = $number;
                }
                continue;
            }
            $course = $session['course'] !== null ? MeetDetailsFromFile::courseId($session['course']) : $courseId;
            $new = $table->newEntity([
                'meet_id' => $this->meet->id,
                'date' => $session['date'],
                'start_time' => $session['time'],
                'swim_course_id' => $course ?? $this->meet->swim_course_id ?? 1,
            ]);
            if (!$table->save($new)) {
                continue;
            }
            $out['sessionsCreated']++;
            $out['poolGuessed'] = $out['poolGuessed'] || $course === null;
            $this->limitSession($new, $this->sessionLimits($session['limits'], $file));
            $sessions[$number] = $new;
        }

        return $sessions;
    }

    /**
     * Which of the meet's sessions each of the file's is; one that is none of them is left out.
     *
     * @param array<int, array<string, mixed>> $wanted By the file's session number.
     * @param array<int, \Cake\Datasource\EntityInterface> $have By id, in order.
     * @return array<int, \Cake\Datasource\EntityInterface>
     */
    private function matchSessions(array $wanted, array $have, bool $scheduled): array
    {
        if ($have === []) {
            return [];
        }
        if (!$scheduled) {
            return array_fill_keys(array_keys($wanted), reset($have));
        }
        $found = [];
        $holds = [];
        $events = $this->fetchTable('MeetSessionEvents')->unhydratedFind()
            ->select(['meet_session_id', 'event_number', 'event_letter'])
            ->where(['meet_session_id IN' => array_keys($have), 'event_number IS NOT' => null])
            ->all();
        foreach ($events as $event) {
            $holds[self::code((int)$event['event_number'], $event['event_letter'])] = (int)$event['meet_session_id'];
        }
        $take = function (int $number, int $id) use (&$found, &$have): void {
            $found[$number] = $have[$id];
            unset($have[$id]);
        };
        foreach ($wanted as $number => $session) {
            $in = array_count_values(array_intersect_key($holds, array_flip($session['codes'])));
            arsort($in);
            $id = array_key_first($in);
            if ($id !== null && isset($have[$id])) {
                $take($number, $id);
            }
        }
        // The same time first, so that a near miss does not take another session's place.
        foreach ([0, self::SAME_SESSION_MINUTES] as $within) {
            foreach ($wanted as $number => $session) {
                if (isset($found[$number])) {
                    continue;
                }
                $best = null;
                foreach ($have as $id => $candidate) {
                    $apart = $this->minutesApart($candidate, $session['date'], $session['time']);
                    if ($apart !== null && $apart <= $within && ($best === null || $apart < $best[1])) {
                        $best = [(int)$id, $apart];
                    }
                }
                if ($best !== null) {
                    $take($number, $best[0]);
                }
            }
        }

        return $found;
    }

    /** How far a session is from a time on a day, in minutes; null on another day. No time said is near any. */
    private function minutesApart(EntityInterface $session, Date $date, ?string $time): ?int
    {
        $on = $session->get('date');
        if ($on !== null && $on->format('Y-m-d') !== $date->format('Y-m-d')) {
            return null;
        }
        $at = $session->get('start_time');
        if ($on === null || $at === null || $time === null) {
            return self::SAME_SESSION_MINUTES;
        }
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return abs((int)$at->format('G') * 60 + (int)$at->format('i') - $hours * 60 - $minutes);
    }

    /**
     * The host's limits in one session that say more than its limits for the whole meet do.
     *
     * @param array{all: int, individual: int, relay: int} $limits 0 for none.
     * @param array{meet: array<string, mixed>} $file
     * @return array<string, int> By a rule's event category.
     */
    private function sessionLimits(array $limits, array $file): array
    {
        return array_filter(
            $limits,
            fn(int $max, string $category): bool => $max > 0
                && $max < ($file['meet']['maxEvents'][$category] ?? PHP_INT_MAX),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    private function hasSessionLimit(EntityInterface $session): bool
    {
        return $this->fetchTable('MeetRuleGroups')
            ->exists(['session_id' => $session->get('id'), 'scope' => 'session', 'rule_type' => 'max_events']);
    }

    /** @param array<string, int> $limits sessionLimits() */
    private function limitSession(EntityInterface $session, array $limits): void
    {
        $groups = $this->fetchTable('MeetRuleGroups');
        foreach ($limits as $category => $max) {
            $groups->saveOrFail($groups->newEntity([
                'meet_id' => $this->meet->id, 'session_id' => $session->get('id'), 'rule_type' => 'max_events',
                'scope' => 'session', 'logic' => 'OR', 'event_category' => $category,
                'min_required' => null, 'max_allowed' => $max,
                'description' => match ($category) {
                    'individual' => __('At most {0} individual events in one session (the host’s limit).', $max),
                    'relay' => __('At most {0} relays in one session (the host’s limit).', $max),
                    default => __('At most {0} events in one session (the host’s limit).', $max),
                },
            ]));
        }
    }

    /** @return list<int> */
    private function allSessionIds(): array
    {
        return $this->fetchTable('MeetSessions')->find()
            ->select(['MeetSessions.id'])
            ->where(['MeetSessions.meet_id' => $this->meet->id])
            ->all()
            ->extract('id')
            ->toList();
    }

    /** The swim event for a stroke, distance and gender, made if this database has never had it. */
    private function swimEventId(int $strokeId, int $distance, bool $relay, int $genderId): int
    {
        $definitions = $this->fetchTable('SwimEventDefinitions');
        $where = [
            'swim_event_type_id' => 1,
            'swim_stroke_id' => $strokeId,
            'distance' => $distance,
            'is_relay' => (int)$relay,
        ];
        $definition = $definitions->find()->where($where)->first();
        if ($definition === null) {
            $definition = $definitions->newEntity($where + ($relay ? ['swim_relay_size_id' => 1] : []));
            $definitions->saveOrFail($definition);
        }
        $definitionId = (int)$definition->get('id');

        $events = $this->fetchTable('SwimEvents');
        $event = $events->find()
            ->where(['swim_event_definition_id' => $definitionId, 'swim_gender_id' => $genderId])
            ->first();
        if ($event === null) {
            $event = $events->newEntity(['swim_event_definition_id' => $definitionId, 'swim_gender_id' => $genderId]);
            $events->saveOrFail($event);
        }

        return (int)$event->get('id');
    }
}
