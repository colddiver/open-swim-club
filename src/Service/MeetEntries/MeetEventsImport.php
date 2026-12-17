<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Model\Entity\Meet;
use App\Model\Entity\SwimGender;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;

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
 *   in -- that session created when the meet has fewer than the file needs;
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

    /** The seeded genders, by the letter a meet file uses. */

    /** Stroke codes for SDIF/Hy-Tek stroke numbers 1–5; relays have two. */
    private const STROKE = [1 => 'FR', 2 => 'BK', 3 => 'BR', 4 => 'FL', 5 => 'IM'];
    private const RELAY_STROKE = [1 => 'FR', 5 => 'MR'];

    public function __construct(private readonly Meet $meet)
    {
    }

    /**
     * @param array{meet: array<string, mixed>, events: list<array<string, mixed>>} $file MeetEventsFile::read()
     * @return array{added: int, updated: int, unchanged: int, sessionsCreated: int, conflicts: list<string>, notInFile: list<string>, skipped: list<string>, poolGuessed: bool, detailsRefused: bool}
     */
    public function apply(array $file): array
    {
        // Whole or not at all: half a meet's events look like all of them.
        return $this->fetchTable('MeetSessionEvents')->getConnection()
            ->transactional(fn(): array => $this->read($file));
    }

    /**
     * @param array{meet: array<string, mixed>, events: list<array<string, mixed>>} $file
     * @return array{added: int, updated: int, unchanged: int, sessionsCreated: int, conflicts: list<string>, notInFile: list<string>, skipped: list<string>, poolGuessed: bool, detailsRefused: bool}
     */
    private function read(array $file): array
    {
        $out = [
            'added' => 0, 'updated' => 0, 'unchanged' => 0, 'sessionsCreated' => 0,
            'conflicts' => [], 'notInFile' => [], 'skipped' => [],
            'poolGuessed' => false, 'detailsRefused' => false,
        ];
        $strokeIds = array_flip($this->fetchTable('SwimStrokes')->codesById());
        $courseId = MeetDetailsFromFile::courseId((string)$file['meet']['course']);

        $out['detailsRefused'] = !$this->updateMeet($file['meet'], $courseId);
        $sessions = $this->sessionsByNumber($file['events'], $file['meet'], $courseId, $out);
        $out['poolGuessed'] = $courseId === null && $out['sessionsCreated'] > 0;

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
                    'display_order' => $event['number'],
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

        $out['notInFile'] = array_values(array_diff(
            array_map('strval', array_keys($existing)),
            array_map('strval', array_keys($seen)),
        ));
        sort($out['notInFile'], SORT_NATURAL);

        return $out;
    }

    /**
     * What an import did, as a person reads it: one line for what was read, and one warning for
     * each thing that needs a look.
     *
     * @param array{events: list<array<string, mixed>>} $file
     * @param array{added: int, updated: int, unchanged: int, conflicts: list<string>, notInFile: list<string>, skipped: list<string>, poolGuessed: bool, detailsRefused: bool} $result apply()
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
     * The meet's sessions keyed by the file's session numbers: the first session for session 1 and
     * so on, in date order, with any the meet is short of created on the day the file gives.
     *
     * @param list<array<string, mixed>> $events
     * @param array<string, mixed> $fileMeet
     * @param array<string, mixed> $out
     * @return array<int, \Cake\Datasource\EntityInterface>
     */
    private function sessionsByNumber(array $events, array $fileMeet, ?int $courseId, array &$out): array
    {
        $table = $this->fetchTable('MeetSessions');
        $have = $table->find()
            ->where(['MeetSessions.meet_id' => $this->meet->id])
            ->orderBy(['MeetSessions.date' => 'ASC', 'MeetSessions.start_time' => 'ASC', 'MeetSessions.id' => 'ASC'])
            ->all()
            ->toList();

        $wanted = [];
        foreach ($events as $event) {
            $wanted[$event['session']] ??= ['day' => $event['day'], 'time' => $event['time']];
        }
        ksort($wanted);

        $start = $fileMeet['start'] instanceof Date ? $fileMeet['start'] : new Date();
        $sessions = [];
        $i = 0;
        foreach ($wanted as $number => $when) {
            $session = $have[$i++] ?? null;
            if ($session === null) {
                $session = $table->newEntity([
                    'meet_id' => $this->meet->id,
                    'date' => $start->addDays(max(0, (int)$when['day'] - 1)),
                    'start_time' => $when['time'],
                    'swim_course_id' => $courseId ?? $this->meet->swim_course_id ?? 1,
                ]);
                if (!$table->save($session)) {
                    continue;
                }
                $out['sessionsCreated']++;
            }
            $sessions[$number] = $session;
        }

        return $sessions;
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
