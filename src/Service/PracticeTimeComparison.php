<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\SwimmerStats;
use App\Model\Entity\SwimGender;
use App\Model\Table\SwimAgeGroupsTable;
use Cake\Chronos\ChronosDate;
use Cake\Database\Expression\QueryExpression;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use DateTimeInterface;

/**
 * Practice times set beside the official ones: the swimmer's personal best, the club record and the
 * records fetched from the governing body, for the same event and course.
 *
 * Practice times are not official, so none of those three is ever made of one — this only lines
 * them up. A time with a variation (a 50 *kick* free) gets no comparison at all: it is filed under
 * the event it resembles and is not that event.
 *
 * Each comparison needs the course. A meet result takes it from its meet; a practice time carries
 * its own, and one recorded before practice times had a course has none, so it is not compared.
 */
final class PracticeTimeComparison
{
    use LocatorAwareTrait;

    /** How the governing body's results name each stroke, by our stroke code. */
    private const RECORD_STROKES = [
        'FR' => ['Free', 'Freestyle'],
        'BK' => ['Back', 'Backstroke'],
        'BR' => ['Breast', 'Breaststroke'],
        'FL' => ['Fly', 'Butterfly'],
        'IM' => ['IM', 'I.M.', 'Medley', 'Individual Medley'],
    ];

    /**
     * @var array<string, array<string, mixed>> personal bests by user id
     */
    private array $bests = [];

    /**
     * @var array<string, mixed>|null
     */
    private ?array $clubRecords = null;

    /**
     * @var array<int, int>|null pool length by course id
     */
    private ?array $courseLengths = null;

    /**
     * @var array<int, string>|null M / F by gender id
     */
    private ?array $genderLetters = null;

    /**
     * @var array<int, array<string, list<\App\Model\Entity\SwimRecord>>> By distance and course.
     */
    private array $currentRecords = [];

    public function __construct(private readonly string $locale = 'en')
    {
    }

    /**
     * Compare each time with the official ones. `season_start` is that of the practice's season, which
     * says what age the swimmer counts as.
     *
     * @param list<array{user_id: string, stroke: string, distance: int, course_id: int|null, gender_id: int, date: mixed, birth_date: mixed, season_start?: mixed, variation: string|null, time: int}> $times
     * @return list<array{comparable: bool, personal_best: array{time: int, date: mixed, difference: int}|null, club_record: array{time: int, swimmer: string, difference: int}|null, records: list<array{region: string, time: int, holder: string, difference: int}>}>
     */
    public function compare(array $times): array
    {
        $this->loadRecords(array_map(fn(array $t): int => (int)$t['distance'], $times));
        $out = [];
        foreach ($times as $t) {
            $comparable = ($t['variation'] ?? null) === null && $t['course_id'] !== null;
            $result = ['comparable' => $comparable, 'personal_best' => null, 'club_record' => null, 'records' => []];
            if (!$comparable) {
                $out[] = $result;
                continue;
            }

            $stroke   = (string)$t['stroke'];
            $distance = (int)$t['distance'];
            $courseId = (int)$t['course_id'];
            $time     = (int)$t['time'];

            $best = $this->bestsFor((string)$t['user_id'])[$stroke][$distance][$courseId] ?? null;
            if ($best !== null && $best['best_time'] !== PHP_INT_MAX) {
                $result['personal_best'] = [
                    'time'       => (int)$best['best_time'],
                    'date'       => $best['pb_date'],
                    'difference' => $time - (int)$best['best_time'],
                ];
            }

            $club = $this->clubRecords()[$stroke][$distance][(int)$t['gender_id']][$courseId] ?? null;
            if ($club !== null) {
                $result['club_record'] = [
                    'time'       => (int)$club['time'],
                    'swimmer'    => (string)$club['swimmer'],
                    'difference' => $time - (int)$club['time'],
                ];
            }

            foreach ($this->records($t, $courseId) as $record) {
                $record['difference'] = $time - $record['time'];
                $result['records'][] = $record;
            }

            $out[] = $result;
        }

        return $out;
    }

    /**
     * One swimmer's practice times, newest first, each with its comparisons.
     *
     * @return list<array<string, mixed>>
     */
    public function forSwimmer(string $userId, int $limit = 100): array
    {
        $rows = $this->fetchTable('SwimTimeEntries')->unhydratedFind()
            ->select([
                'id'          => 'SwimTimeEntries.id',
                'practice_id' => 'SwimTimeEntries.practice_id',
                'date'        => 'SwimTimeEntries.date',
                'time'        => 'SwimTimeEntries.time',
                'course_id'   => 'SwimTimeEntries.swim_course_id',
                'gender_id'   => 'SwimTimeEntries.swim_gender_id',
                'variation'   => 'SwimTimeEntries.sub_event_name',
                'note'        => 'SwimTimeEntries.notes',
                'stroke_id'   => 'SwimEventDefinitions.swim_stroke_id',
                'distance'    => 'SwimEventDefinitions.distance',
                'user_id'     => 'Users.id',
                'birth_date'  => 'Users.date_of_birth',
                'season_start' => 's.start_date',
            ])
            // Not through to SwimStrokes: see SwimStrokesTable::codesById().
            ->innerJoinWith('SwimEvents.SwimEventDefinitions')
            ->innerJoinWith('SwimTimeEntrySwimmers.Users')
            // Seasons are translated, so joined by table name.
            ->innerJoin(
                ['p' => 'season_practices'],
                fn(QueryExpression $on): QueryExpression => $on->equalFields('p.id', 'SwimTimeEntries.practice_id'),
            )
            ->innerJoin(
                ['s' => 'seasons'],
                fn(QueryExpression $on): QueryExpression => $on->equalFields('s.id', 'p.season_id'),
            )
            ->where([
                'SwimTimeEntries.practice_id IS NOT' => null,
                'SwimTimeEntrySwimmers.user_id'      => $userId,
            ])
            ->orderBy(['SwimTimeEntries.date' => 'DESC', 'SwimTimeEntries.id' => 'DESC'])
            ->limit($limit)
            ->applyOptions(['whoDidIt' => false])
            ->all()
            ->toList();

        /**
         * @var \App\Model\Table\SwimStrokesTable $strokes
         */
        $strokes = $this->fetchTable('SwimStrokes');
        $codes = $strokes->codesById();
        $times = array_map(fn(array $r) => [
            'user_id'    => (string)$r['user_id'],
            'stroke'     => $codes[(int)$r['stroke_id']] ?? '',
            'distance'   => (int)$r['distance'],
            'course_id'  => $r['course_id'] !== null ? (int)$r['course_id'] : null,
            'gender_id'  => (int)$r['gender_id'],
            'date'       => $r['date'],
            'birth_date' => $r['birth_date'],
            'season_start' => $r['season_start'],
            'variation'  => $r['variation'] !== null && $r['variation'] !== '' ? (string)$r['variation'] : null,
            'time'       => (int)$r['time'],
        ], $rows);

        $out = [];
        foreach ($this->compare($times) as $i => $comparison) {
            $out[] = $times[$i] + [
                'id'          => (int)$rows[$i]['id'],
                'practice_id' => (int)$rows[$i]['practice_id'],
                'note'        => $rows[$i]['note'],
                'course'      => $this->courseLength($times[$i]['course_id']),
            ] + $comparison;
        }

        return $out;
    }

    /** 25 or 50 for a course id, null for none. */
    public function courseLength(?int $courseId): ?int
    {
        $this->courseLengths ??= $this->fetchTable('SwimCourses')->unhydratedFind()
            ->select(['id', 'distance'])
            ->all()
            ->combine(fn($c) => (int)$c['id'], fn($c) => (int)$c['distance'])
            ->toArray();

        return $courseId === null ? null : ($this->courseLengths[$courseId] ?? null);
    }

    /** @return array<string, mixed> */
    private function bestsFor(string $userId): array
    {
        return $this->bests[$userId] ??= SwimmerStats::loadPersonalBests($userId);
    }

    /** @return array<string, mixed> */
    private function clubRecords(): array
    {
        if ($this->clubRecords === null) {
            /** @var \App\Model\Table\SwimTimeEntriesTable $entries */
            $entries = $this->fetchTable('SwimTimeEntries');
            $this->clubRecords = $entries->clubRecords($this->locale)['absolute'];
        }

        return $this->clubRecords;
    }

    /**
     * The current records fetched from the governing body for this swim: same event, course,
     * gender, and the age band the swimmer was in that season. One per region fetched.
     *
     * @param array<string, mixed> $t
     * @return list<array{region: string, time: int, holder: string}>
     */
    private function records(array $t, int $courseId): array
    {
        $names  = self::RECORD_STROKES[$t['stroke']] ?? [];
        $length = $this->courseLength($courseId);
        $gender = $this->genderLetter((int)$t['gender_id']);
        $age    = $this->age($t['birth_date'], $t['date'], $t['season_start'] ?? null);
        if ($names === [] || $length === null || $gender === null || $age === null) {
            return [];
        }

        $course = $length === 50 ? 'LCM' : 'SCM';
        // Women's sets are filed as F; the source writes W.
        $genders = $gender === 'F' ? ['F', 'W'] : ['M'];

        $out = [];
        foreach ($this->currentRecords[(int)$t['distance']][$course] ?? [] as $record) {
            if (
                !in_array($record->stroke, $names, true)
                || !in_array($record->record_set->gender ?? null, $genders, true)
                || $record->min_age > $age
                || ($record->max_age !== null && $record->max_age < $age)
            ) {
                continue;
            }
            $out[] = [
                'region' => (string)$record->record_set?->region_name,
                'time'   => $record->centiseconds(),
                'holder' => (string)$record->holder_name,
            ];
        }

        return $out;
    }

    /**
     * The current records over these distances, in one go: there are a few hundred at most.
     *
     * @param list<int> $distances
     */
    private function loadRecords(array $distances): void
    {
        $missing = array_diff(array_unique($distances), array_keys($this->currentRecords));
        if ($missing === []) {
            return;
        }
        $this->currentRecords += array_fill_keys($missing, []);
        $records = $this->fetchTable('SwimRecords')->find()
            ->contain(['RecordSets'])
            ->where(['SwimRecords.is_current' => true, 'SwimRecords.distance IN' => array_values($missing)])
            ->orderBy(['RecordSets.region_name' => 'ASC', 'SwimRecords.id' => 'ASC'])
            ->all();
        /** @var \App\Model\Entity\SwimRecord $record */
        foreach ($records as $record) {
            $this->currentRecords[(int)$record->distance][(string)$record->course][] = $record;
        }
    }

    private function genderLetter(int $genderId): ?string
    {
        if ($this->genderLetters === null) {
            $this->genderLetters = [];
            $genders = $this->fetchTable('SwimGenders')->find('translations', locales: ['en'])->all();
            foreach ($genders as $gender) {
                $id = (int)$gender->get('id');
                $english = $gender->get('_translations')['en'] ?? null;
                $this->genderLetters[$id] = array_search($id, SwimGender::IDS, true)
                    ?: strtoupper((string)$english?->get('acronym'));
            }
        }
        $letter = $this->genderLetters[$genderId] ?? null;

        return in_array($letter, ['M', 'F'], true) ? $letter : null;
    }

    /** The age a swimmer counts as for a swim at practice, by the club's rule: that of their age group. */
    private function age(mixed $born, mixed $on, mixed $seasonStart): ?int
    {
        $born = $this->date($born);
        $on   = $this->date($on);

        return $born && $on
            ? (int)$born->diffInYears(SwimAgeGroupsTable::ageIsTakenOn($this->date($seasonStart), $on))
            : null;
    }

    /** A date however the query gave it: Cake's Date (which is not a DateTimeInterface) or text. */
    private function date(mixed $value): ?Date
    {
        if ($value instanceof ChronosDate || $value instanceof DateTimeInterface) {
            return new Date($value->format('Y-m-d'));
        }
        if (is_string($value) && $value !== '') {
            return new Date(substr($value, 0, 10));
        }

        return null;
    }
}
