<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Model\Entity\Meet;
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
 * The meet's course and age rule follow the file too: they decide which seed times are valid and
 * how old every swimmer is.
 *
 * Swim events and their definitions are found, or made, the way the wizard's own event picker
 * makes them, so an imported event is the same row the wizard would have used.
 */
final class MeetEventsImport
{
    use LocatorAwareTrait;

    /** The seeded genders, by the letter a meet file uses. */
    private const GENDER = ['M' => 1, 'F' => 2, 'X' => 3];

    /** Stroke codes for SDIF/Hy-Tek stroke numbers 1–5; relays have two. */
    private const STROKE = [1 => 'FR', 2 => 'BK', 3 => 'BR', 4 => 'FL', 5 => 'IM'];
    private const RELAY_STROKE = [1 => 'FR', 5 => 'MR'];

    public function __construct(private readonly Meet $meet)
    {
    }

    /**
     * @param array{meet: array<string, mixed>, events: list<array<string, mixed>>} $file MeetEventsFile::read()
     * @return array{added: int, updated: int, unchanged: int, sessionsCreated: int, conflicts: list<string>, notInFile: list<int>, skipped: list<int>}
     */
    public function apply(array $file): array
    {
        $out = [
            'added' => 0, 'updated' => 0, 'unchanged' => 0, 'sessionsCreated' => 0,
            'conflicts' => [], 'notInFile' => [], 'skipped' => [],
        ];
        $strokeIds = array_flip($this->fetchTable('SwimStrokes')->codesById());
        $courseId = $this->courseId((string)$file['meet']['course']);

        $this->updateMeet($file['meet'], $courseId);
        $sessions = $this->sessionsByNumber($file['events'], $file['meet'], $courseId, $out);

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
                $existing[(int)$se->get('event_number')] = $se;
            }
        }

        $seen = [];
        foreach ($file['events'] as $event) {
            $code = $event['relay']
                ? (self::RELAY_STROKE[$event['stroke']] ?? null)
                : (self::STROKE[$event['stroke']] ?? null);
            $strokeId = $code !== null ? ($strokeIds[$code] ?? null) : null;
            $genderId = self::GENDER[$event['sex']] ?? null;
            if ($strokeId === null || $genderId === null) {
                $out['skipped'][] = $event['number'];
                continue;
            }
            $swimEventId = $this->swimEventId(
                (int)$strokeId,
                (int)$event['distance'],
                (bool)$event['relay'],
                $genderId,
            );
            $seen[$event['number']] = true;
            $fields = ['swim_event_id' => $swimEventId, 'age_min' => $event['ageMin'], 'age_max' => $event['ageMax']];

            $se = $existing[$event['number']] ?? null;
            if ($se === null) {
                $session = $sessions[$event['session']] ?? reset($sessions);
                $new = $sessionEvents->newEntity($fields + [
                    'meet_session_id' => $session->get('id'),
                    'event_number' => $event['number'],
                    'is_open' => true,
                    'display_order' => $event['number'],
                ]);
                if ($sessionEvents->save($new)) {
                    $out['added']++;
                }
                continue;
            }
            if ((int)$se->get('swim_event_id') !== $swimEventId && !empty($se->get('meet_registration_events'))) {
                $out['conflicts'][] = (string)$event['number'];
                continue;
            }
            $sessionEvents->patchEntity($se, $fields);
            if (!$se->isDirty()) {
                $out['unchanged']++;
            } elseif ($sessionEvents->save($se)) {
                $out['updated']++;
            }
        }

        $out['notInFile'] = array_values(array_diff(array_keys($existing), array_keys($seen)));
        sort($out['notInFile']);

        return $out;
    }

    /** The course and age rule the file states; the name and dates only where the meet has none. */
    private function updateMeet(array $fileMeet, ?int $courseId): void
    {
        $meets = $this->fetchTable('Meets');
        $meet = $this->meet;
        if ($courseId !== null) {
            $meet->set('swim_course_id', $courseId);
        }
        $ageUp = $fileMeet['ageUp'] ?? null;
        $start = $fileMeet['start'] ?? null;
        if ($ageUp instanceof Date && $start instanceof Date) {
            if ($ageUp->format('m-d') === '12-31' && $ageUp->year === $start->year) {
                $meet->set('age_rule', 'age_on_dec31');
            } elseif ($ageUp->equals($start)) {
                $meet->set('age_rule', 'age_on_start_date');
            } else {
                $meet->set(['age_rule' => 'age_on_specific_date', 'age_rule_date' => $ageUp]);
            }
        }
        if ($meet->start_datetime === null && $start instanceof Date) {
            $meet->set('start_datetime', $start->format('Y-m-d') . ' 00:00:00');
        }
        if ($meet->end_datetime === null && ($fileMeet['end'] ?? null) instanceof Date) {
            $meet->set('end_datetime', $fileMeet['end']->format('Y-m-d') . ' 23:59:00');
        }
        if ($meet->isDirty()) {
            $meets->save($meet);
        }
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

    /** The course a meet file names, as this database's row: S is a 25 m pool, L a 50 m one. */
    private function courseId(string $course): ?int
    {
        $metres = match ($course) {
            'L' => 50,
            'S' => 25,
            default => null,
        };
        if ($metres === null) {
            return null;
        }
        $row = $this->fetchTable('SwimCourses')->find()->select(['id'])->where(['distance' => $metres])->first();

        return $row !== null ? (int)$row->get('id') : null;
    }
}
