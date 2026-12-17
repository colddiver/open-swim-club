<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\SeasonMembership;
use App\Model\Entity\SwimTimeEntry;
use Cake\Datasource\EntityInterface;
use Cake\I18n\Date;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Saves times swum at a practice, whether a stopwatch timed them or a coach typed them in.
 *
 * One place, because the two ways in must not disagree about what a practice time is:
 *
 * - **An event and a course.** The stroke and distance pick the event for the swimmer's gender; the
 *   course comes from the pool — a 25 m pool is short course, a 50 m pool is whichever it was set up
 *   as — and is stored on the time, because a practice has no meet to carry it.
 * - **A variation.** A practice swims things no meet does: a 50 kick free is recorded as a 50 free
 *   with the variation `kick` in `sub_event_name`, plus an optional free-text note. A time with a
 *   variation is not compared with anything, since it is not the event it is filed under.
 * - **Never a record or a personal best.** Practice times are not official. `counts_for_club_records`
 *   is false on every one, and the queries behind both read meets only.
 * - **All or nothing.** Every row is checked before any is written, and a batch with one bad row
 *   saves none of them, each failure named against its row — so a coach correcting row seven does not
 *   have to work out which of the first six went in.
 *
 * When the person saving is a coach, executive or administrator, a swimmer who is not yet marked
 * present at the practice is marked present, in the lane chosen for them. A member timing a fellow
 * swimmer cannot take attendance, so their times leave it alone; that is why coaches finish
 * attendance before handing the stopwatch round.
 */
final class PracticeTimeRecorder
{
    use LocatorAwareTrait;

    /** What a practice swims that a meet does not, stored in `sub_event_name`. */
    public const VARIATIONS = ['kick', 'pull', 'drill', 'fins', 'other'];

    /** Keeps a note a note. */
    public const NOTE_MAX = 500;

    /** Nobody swims an hour-long repeat at a practice; anything longer is a typo. */
    private const LONGEST = 360000;

    /**
     * @var array<int, int>|null
     */
    private ?array $courses = null;

    private ?Date $seasonStart = null;

    public function __construct(
        /** The practice, with its Place contained so the pool length is known. */
        private readonly EntityInterface $practice,
        /** Whether whoever is saving may take attendance. */
        private readonly bool $marksAttendance,
    ) {
    }

    /**
     * The variations, labelled in the reader's language, for a form or a list.
     *
     * @return array<string, string>
     */
    public static function variationLabels(): array
    {
        return [
            'kick'  => __('Kick'),
            'pull'  => __('Pull'),
            'drill' => __('Drill'),
            'fins'  => __('Fins'),
            'other' => __('Other'),
        ];
    }

    /**
     * The course a time at this practice was swum in, or null when it cannot be known.
     *
     * A 25 m pool can only be short course, whatever was asked. A 50 m pool takes the course given,
     * long course if none was. A pool of no recorded length takes whatever was given.
     */
    public function courseId(?int $asked): ?int
    {
        $courses = $this->courseIdsByLength();
        $poolLength = $this->practice->get('place')?->get('pool_length');
        if ($poolLength !== null && (int)$poolLength === 25) {
            return $courses[25] ?? null;
        }
        if ($asked !== null && in_array($asked, $courses, true)) {
            return $asked;
        }

        return $poolLength !== null && (int)$poolLength === 50 ? ($courses[50] ?? null) : null;
    }

    /**
     * Record one event's times for one or more swimmers.
     *
     * A save that names itself (`save_key`, the browser's own, kept until it is told the times are
     * saved) may come twice: the answer was lost, or Save was pressed twice. A time it already wrote
     * is not written again, and counts as saved.
     *
     * @param array{stroke: string, distance: int, course_id?: int|null, variation?: string|null, note?: string|null, save_key?: string|null} $event
     * @param list<array{user_id: string, time: int|null, lane?: mixed, splits?: list<array{distance: float|int, lap_time: int, cumulative_time: int}>}> $rows
     *        `time` in centiseconds, null when what was written is not a time.
     * @return array{saved: list<int>, errors: array<int, string>, marked_present: list<string>}
     *         `errors` keyed by row index, plus -1 for a problem with the event itself. Nothing is
     *         saved when there is any.
     */
    public function record(array $event, array $rows): array
    {
        $stroke    = strtoupper(trim($event['stroke']));
        $distance  = (int)$event['distance'];
        $courseId  = $this->courseId(isset($event['course_id']) ? (int)$event['course_id'] : null);
        $variation = $this->variation($event['variation'] ?? null);
        $note      = $this->note($event['note'] ?? null);
        $saveKey   = trim((string)($event['save_key'] ?? ''));

        $errors = [];
        if ($variation === false) {
            $errors[-1] = __('That is not one of the variations.');
        }
        if ($stroke === '' || $distance <= 0) {
            $errors[-1] = __('Choose a stroke and a distance.');
        }
        if ($rows === []) {
            $errors[-1] = __('Enter at least one time.');
        }

        $memberships = $this->memberships(array_column($rows, 'user_id'));
        $attending   = $this->attending(array_map(fn($m) => (string)$m->id, array_values($memberships)));
        $lanes       = $this->lanes();
        $events      = [];
        $prepared    = [];
        $seen        = [];

        foreach ($rows as $i => $row) {
            $userId = (string)$row['user_id'];
            $membership = $memberships[$userId] ?? null;
            $time = $row['time'];

            if ($membership === null) {
                $errors[$i] = __('Not registered for this season.');
                continue;
            }
            if (isset($seen[$userId])) {
                $errors[$i] = __('This swimmer already has a time in this list.');
                continue;
            }
            $seen[$userId] = true;

            if ($time === null || $time <= 0 || $time >= self::LONGEST) {
                $errors[$i] = __('Not a time. Write it as 1:05.32 or 65.32.');
                continue;
            }

            $user = $membership->get('user');
            $genderId = $user?->get('swim_gender_id');
            if ($genderId === null) {
                $errors[$i] = __('The swimmer’s profile has no gender, which picks the event.');
                continue;
            }
            $ageGroupId = $membership->get('swim_age_group_id') ?? $this->ageGroupId($user->get('date_of_birth'));
            if ($ageGroupId === null) {
                $errors[$i] = __('The swimmer is in no age group.');
                continue;
            }

            if (!isset($events[$genderId]) && !isset($errors[-1])) {
                $events[$genderId] = $this->event($stroke, $distance, (int)$genderId, $courseId);
            }
            $eventId = $events[$genderId] ?? null;
            if (is_string($eventId)) {
                $errors[-1] = $eventId;
                continue;
            }

            $markPresent = false;
            $lane = null;
            if ($this->marksAttendance && !isset($attending[(string)$membership->id])) {
                $lane = $this->lane($row['lane'] ?? null, $lanes);
                if ($lane === false) {
                    $errors[$i] = __('That is not one of this practice’s lanes.');
                    continue;
                }
                $markPresent = true;
            }

            $prepared[$i] = [
                'membership'   => $membership,
                'user_id'      => $userId,
                'event_id'     => $eventId,
                'gender_id'    => (int)$genderId,
                'age_group_id' => (int)$ageGroupId,
                'time'         => $time,
                'splits'       => $row['splits'] ?? [],
                'mark_present' => $markPresent,
                'lane'         => $lane,
            ];
        }

        if ($errors) {
            ksort($errors);

            return ['saved' => [], 'errors' => $errors, 'marked_present' => []];
        }

        $entries = $this->fetchTable('SwimTimeEntries');
        $saved = [];
        $marked = [];
        $entries->getConnection()->transactional(function () use (
            $prepared,
            $courseId,
            $variation,
            $note,
            $saveKey,
            $entries,
            &$saved,
            &$marked,
        ): void {
            $links = $this->fetchTable('SwimTimeEntrySwimmers');
            $splits = $this->fetchTable('SwimTimeEntrySplits');
            $present = $this->fetchTable('SeasonPracticesSeasonMemberships');

            // One save at a time for this practice, so that the second of two sees what the first wrote.
            $practices = $this->fetchTable('SeasonPractices');
            $practices->find()->select(['SeasonPractices.id'])
                ->where(['SeasonPractices.id' => $this->practice->get('id')])
                ->epilog('FOR UPDATE')
                ->all();

            foreach ($prepared as $row) {
                $key = $saveKey === '' ? null : $this->timeKey($saveKey, $row, $courseId, $variation ?: null);
                $already = $key === null ? null : $entries->find()->where(['save_key' => $key])->first();
                if ($already !== null) {
                    $saved[] = (int)$already->get('id');
                    continue;
                }

                /** @var \App\Model\Entity\SwimTimeEntry $entry */
                $entry = $entries->saveOrFail($entries->newEntity([
                    'practice_id'             => $this->practice->get('id'),
                    'swim_event_id'           => $row['event_id'],
                    'swim_course_id'          => $courseId,
                    'swim_age_group_id'       => $row['age_group_id'],
                    'swim_gender_id'          => $row['gender_id'],
                    'date'                    => $this->practice->get('date')->format('Y-m-d'),
                    'time'                    => $row['time'],
                    'sub_event_name'          => $variation ?: null,
                    'notes'                   => $note,
                    'is_valid'                => true,
                    'is_personal_best'        => false,
                    'is_editable'             => true,
                    'counts_for_club_records' => false,
                    'save_key'                => $key,
                ]));
                $links->saveOrFail($links->newEntity([
                    'swim_time_entry_id' => $entry->id,
                    'user_id'            => $row['user_id'],
                ]));
                foreach ($row['splits'] as $split) {
                    $splits->saveOrFail($splits->newEntity([
                        'swim_time_entry_id' => $entry->id,
                        'distance'           => (float)$split['distance'],
                        'lap_time'           => (int)$split['lap_time'],
                        'cumulative_time'    => (int)$split['cumulative_time'],
                    ]));
                }
                if ($row['mark_present']) {
                    $attendance = $present->newEntity([
                        'season_practice_id'   => $this->practice->get('id'),
                        'season_membership_id' => $row['membership']->id,
                        'lane'                 => $row['lane'],
                    ]);
                    // Somebody may tick them present in the same moment, and that is no reason to lose
                    // the times. Not atomic: a refusal inside a nested transaction undoes the outer one.
                    if ($present->save($attendance, ['atomic' => false])) {
                        $marked[] = $row['user_id'];
                    } elseif (!isset($attendance->getError('season_membership_id')['_isUnique'])) {
                        throw new PersistenceFailedException($attendance, ['save']);
                    }
                }
                $saved[] = (int)$entry->id;
            }
        });

        return ['saved' => $saved, 'errors' => [], 'marked_present' => $marked];
    }

    /**
     * What one time of one save is known by. Its content is part of it: a time changed before Save is
     * pressed again is another time.
     *
     * @param array{user_id: string, event_id: int, time: int} $row
     */
    private function timeKey(string $saveKey, array $row, ?int $courseId, ?string $variation): string
    {
        return hash('sha256', implode('|', [
            $saveKey,
            $this->practice->get('id'),
            $row['user_id'],
            $row['event_id'],
            $courseId,
            $variation,
            $row['time'],
        ]));
    }

    /**
     * Correct a time already recorded at this practice: the time, its variation, its note.
     *
     * The event stays as it was. A time filed under the wrong stroke is deleted and entered again,
     * which is clearer in the change history than an event quietly swapped underneath it.
     *
     * @return string|null Why it was refused, or null once saved.
     */
    public function correct(SwimTimeEntry $entry, ?int $time, ?string $variation, ?string $note): ?string
    {
        if ((int)$entry->practice_id !== (int)$this->practice->get('id')) {
            return __('That time is not from this practice.');
        }
        if ($time === null || $time <= 0 || $time >= self::LONGEST) {
            return __('Not a time. Write it as 1:05.32 or 65.32.');
        }
        $variation = $this->variation($variation);
        if ($variation === false) {
            return __('That is not one of the variations.');
        }

        $entry->time = $time;
        $entry->sub_event_name = $variation ?: null;
        $entry->notes = $this->note($note);
        $this->fetchTable('SwimTimeEntries')->saveOrFail($entry);

        return null;
    }

    /**
     * The event this stroke and distance are for a swimmer of this gender, or why there is none.
     */
    private function event(string $stroke, int $distance, int $genderId, ?int $courseId): int|string
    {
        /** @var \App\Model\Table\SwimStrokesTable $strokes */
        $strokes = $this->fetchTable('SwimStrokes');
        $strokeId = array_search($stroke, $strokes->codesById(), true);
        $row = $strokeId === false ? null : $this->fetchTable('SwimEvents')->unhydratedFind()
            ->select([
                'id'          => 'SwimEvents.id',
                'max_course'  => 'SwimEventDefinitions.max_course_length',
            ])
            ->innerJoinWith('SwimEventDefinitions')
            ->where([
                'SwimEventDefinitions.swim_stroke_id' => $strokeId,
                'SwimEventDefinitions.distance' => (float)$distance,
                'SwimEventDefinitions.is_relay' => false,
                'SwimEvents.swim_gender_id'     => $genderId,
            ])
            ->first();

        if ($row === null) {
            return __('There is no {0} m {1} event.', $distance, $stroke);
        }

        $courseLength = array_search($courseId, $this->courseIdsByLength(), true);
        if ($row['max_course'] !== null && $courseLength !== false && $courseLength > (float)$row['max_course']) {
            return __('A {0} m race cannot be swum long course.', $distance);
        }

        return (int)$row['id'];
    }

    /** The group of somebody whose membership has none: by the season of the practice, not of today. */
    private function ageGroupId(?Date $born): ?int
    {
        $this->seasonStart ??= $this->fetchTable('Seasons')->get($this->practice->get('season_id'))->get('start_date');
        /** @var \App\Model\Table\SwimAgeGroupsTable $groups */
        $groups = $this->fetchTable('SwimAgeGroups');

        return $groups->idForDateOfBirth($born, $this->seasonStart, $this->practice->get('date'));
    }

    /**
     * Each swimmer's membership of this practice's season, with the swimmer, by user id.
     *
     * @param list<string> $userIds
     * @return array<string, \App\Model\Entity\SeasonMembership>
     */
    private function memberships(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $found = [];
        $rows = $this->fetchTable('SeasonMemberships')->find()
            ->find('held')
            ->contain(['Users'])
            ->where([
                'SeasonMemberships.user_id IN' => array_map('strval', $userIds),
                'SeasonMemberships.season_id'  => $this->practice->get('season_id'),
            ])
            ->orderBy(['SeasonMemberships.created' => 'DESC'])
            ->all();
        foreach ($rows as $membership) {
            if ($membership instanceof SeasonMembership) {
                // The newest, when somebody holds two.
                $found[(string)$membership->user_id] ??= $membership;
            }
        }

        return $found;
    }

    /**
     * Which of these memberships are already marked present here.
     *
     * @param list<string> $membershipIds
     * @return array<string, true>
     */
    private function attending(array $membershipIds): array
    {
        if ($membershipIds === []) {
            return [];
        }

        $ids = $this->fetchTable('SeasonPracticesSeasonMemberships')->unhydratedFind()
            ->select(['season_membership_id'])
            ->where([
                'season_practice_id'      => $this->practice->get('id'),
                'season_membership_id IN' => $membershipIds,
            ])
            ->all()
            ->extract('season_membership_id')
            ->toList();

        return array_fill_keys(array_map('strval', $ids), true);
    }

    /**
     * The lanes this practice has.
     *
     * @return list<int>
     */
    private function lanes(): array
    {
        $raw = $this->practice->get('lanes');
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }

        return is_array($raw) ? array_values(array_map('intval', $raw)) : [];
    }

    /**
     * A lane as given, checked against the practice; null for none, false for one it does not have.
     *
     * @param list<int> $lanes
     */
    private function lane(mixed $value, array $lanes): int|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        return in_array((int)$value, $lanes, true) ? (int)$value : false;
    }

    /** A known variation, '' for none, false for anything else. */
    private function variation(?string $value): string|false
    {
        $value = strtolower(trim((string)$value));
        if ($value === '') {
            return '';
        }

        return in_array($value, self::VARIATIONS, true) ? $value : false;
    }

    private function note(?string $value): ?string
    {
        $value = trim((string)$value);

        return $value === '' ? null : mb_substr($value, 0, self::NOTE_MAX);
    }

    /**
     * Course ids by pool length — 25 and 50 — from the table rather than assumed.
     *
     * @return array<int, int>
     */
    private function courseIdsByLength(): array
    {
        return $this->courses ??= $this->fetchTable('SwimCourses')->unhydratedFind()
            ->select(['id', 'distance'])
            ->all()
            ->combine(fn($c) => (int)$c['distance'], fn($c) => (int)$c['id'])
            ->toArray();
    }
}
