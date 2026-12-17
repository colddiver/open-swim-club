<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Lib\PlainText;
use App\Model\Entity\Meet;
use Cake\Database\Expression\QueryExpression;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * The meets already here that a host's meet events file could be for.
 *
 * The file names the meet, its dates, its pool and its events; nothing in it is an id this database
 * holds. So a meet is a candidate when its dates meet the file's (a day either side, for a meet set
 * up with a slip of the calendar), and the rest of what the file says only ranks the candidates and
 * says why. Two meets on the same weekend happen, so the choice is always the person's: this offers,
 * it never decides.
 */
final class MeetMatches
{
    use LocatorAwareTrait;

    /** A candidate this good is offered first: its dates and at least one other thing agree. */
    public const LIKELY = 4.0;

    /** Words half the meets of a season have in their names, folded. */
    private const ANY_MEET = [
        'meet', 'swim', 'swimming', 'masters', 'master', 'championship', 'championships', 'champs', 'invitational',
        'open', 'cup', 'provincial', 'provincials', 'national', 'nationals', 'annual', 'the', 'and', 'club',
        'winter', 'spring', 'summer', 'fall', 'short', 'long', 'course', 'scm', 'lcm',
        'rencontre', 'competition', 'natation', 'maitres', 'championnat', 'championnats', 'invitation', 'coupe',
        'omnium', 'nationaux', 'provinciaux', 'annuel', 'annuelle', 'des', 'les', 'hiver', 'printemps', 'ete',
        'automne',
    ];

    /**
     * The candidates, best first.
     *
     * @param array<string, mixed> $proposal MeetDetailsFromFile::proposal()
     * @param array{events: list<array<string, mixed>>} $file MeetEventsFile::read()
     * @return list<array{meet: \App\Model\Entity\Meet, score: float, reasons: list<string>, swimmers: int, events: int, sameEvents: int}>
     */
    public function candidates(array $proposal, array $file): array
    {
        if (!$proposal['start'] instanceof Date) {
            return [];
        }
        $start = $proposal['start'];
        $end = $proposal['end'] instanceof Date ? $proposal['end'] : $start;

        // Wall-clock columns: the bounds are the club's days as typed, compared as they are stored.
        $meets = $this->fetchTable('Meets');
        $query = $meets->find();
        $until = $query->func()->coalesce(
            ['Meets.end_datetime' => 'identifier', 'Meets.start_datetime' => 'identifier'],
            ['datetime', 'datetime'],
        );
        $found = $query
            ->where(fn($exp) => $exp
                ->lte('Meets.start_datetime', $end->addDays(1)->format('Y-m-d') . ' 23:59:59', 'string')
                ->gte($until, $start->subDays(1)->format('Y-m-d') . ' 00:00:00', 'string'))
            ->orderBy(['Meets.start_datetime' => 'ASC'])
            ->limit(20)
            ->all()
            ->toList();
        if ($found === []) {
            return [];
        }
        $ids = array_map(fn($m) => (int)$m->get('id'), $found);

        $fileCodes = [];
        foreach ($file['events'] as $event) {
            $fileCodes[MeetEventsImport::code((int)$event['number'], $event['letter'] ?? null)] = true;
        }
        $codes = $this->eventCodes($ids);
        $swimmers = $this->fetchTable('MeetSwimmers')->unhydratedFind()
            ->select(['meet_id', 'n' => $query->func()->count('*')])
            ->where(['meet_id IN' => $ids])
            ->groupBy(['meet_id'])
            ->all()
            ->combine('meet_id', 'n')
            ->toArray();

        $out = [];
        foreach ($found as $meet) {
            assert($meet instanceof Meet);
            $mine = $codes[(int)$meet->id] ?? [];
            $same = count(array_intersect_key($mine, $fileCodes));
            [$score, $reasons] = $this->score($meet, $proposal, $start, $end, count($mine), $same);
            $out[] = [
                'meet' => $meet, 'score' => $score, 'reasons' => $reasons,
                'swimmers' => (int)($swimmers[$meet->id] ?? 0), 'events' => count($mine), 'sameEvents' => $same,
            ];
        }
        usort($out, fn($a, $b) => $b['score'] <=> $a['score']);

        return $out;
    }

    /**
     * Whether a meet's dates leave room for it to be the file's: they meet, a day either side, or
     * one of them has none. Reading a file into a meet on other dates is how a wrong file gets in.
     *
     * @param array<string, mixed> $proposal MeetDetailsFromFile::proposal()
     */
    public static function datesFit(Meet $meet, array $proposal): bool
    {
        if (!$proposal['start'] instanceof Date || $meet->start_datetime === null) {
            return true;
        }
        $fileEnd = $proposal['end'] instanceof Date ? $proposal['end'] : $proposal['start'];
        $meetStart = $meet->start_datetime->format('Y-m-d');
        $meetEnd = ($meet->end_datetime ?? $meet->start_datetime)->format('Y-m-d');

        return $meetStart <= $fileEnd->addDays(1)->format('Y-m-d')
            && $meetEnd >= $proposal['start']->subDays(1)->format('Y-m-d');
    }

    /**
     * How well a meet fits the file, and the reasons in words.
     *
     * @param array<string, mixed> $proposal
     * @return array{0: float, 1: list<string>}
     */
    private function score(Meet $meet, array $proposal, Date $start, Date $end, int $events, int $same): array
    {
        $score = 0.0;
        $reasons = [];
        $meetStart = $meet->start_datetime?->format('Y-m-d');
        $meetEnd = ($meet->end_datetime ?? $meet->start_datetime)?->format('Y-m-d');
        if ($meetStart === $start->format('Y-m-d') && $meetEnd === $end->format('Y-m-d')) {
            $score += 3;
            $reasons[] = __('the same dates');
        } elseif ($meetStart <= $end->format('Y-m-d') && $meetEnd >= $start->format('Y-m-d')) {
            $score += 2;
            $reasons[] = __('dates that overlap');
        } else {
            $score += 1;
            $reasons[] = __('dates a day apart');
        }
        if ($proposal['placeId'] !== null && (int)$meet->place_id === $proposal['placeId']) {
            $score += 2;
            $reasons[] = __('the same pool');
        }
        $likeness = self::likeness((string)$meet->name, (string)$proposal['name']);
        if ($likeness >= 0.5) {
            $score += 3 * $likeness;
            $reasons[] = __('a name like the file’s');
        }
        if ($events > 0 && $same > 0) {
            $score += 2 * $same / max($events, 1);
            $reasons[] = __n(
                '{0} of its event numbers is in the file',
                '{0} of its event numbers are in the file',
                $same,
                $same,
            );
        }
        if ($meet->is_externally_hosted && $meet->has_club_registration) {
            $score += 0.5;
        }

        return [$score, $reasons];
    }

    /**
     * The meets' events as host codes (`1A`, `12`), per meet.
     *
     * @param list<int> $meetIds
     * @return array<int, array<string, true>>
     */
    private function eventCodes(array $meetIds): array
    {
        // Sessions are translated: joined by table name, never through the association.
        $rows = $this->fetchTable('MeetSessionEvents')->unhydratedFind()
            ->select(['meet_id' => 'ms.meet_id', 'MeetSessionEvents.event_number', 'MeetSessionEvents.event_letter'])
            ->innerJoin(
                ['ms' => 'meet_sessions'],
                fn(QueryExpression $on): QueryExpression => $on
                    ->equalFields('ms.id', 'MeetSessionEvents.meet_session_id'),
            )
            ->where(['ms.meet_id IN' => $meetIds, 'MeetSessionEvents.event_number IS NOT' => null])
            ->all();
        $out = [];
        foreach ($rows as $row) {
            $code = MeetEventsImport::code((int)$row['event_number'], $row['event_letter']);
            $out[(int)$row['meet_id']][$code] = true;
        }

        return $out;
    }

    /**
     * Whether two names are certainly one meet's, for a caller that will not ask anybody: the same
     * words, or half of the words that tell meets apart. "Masters championships" tells nothing apart.
     */
    public static function sameName(string $a, string $b): bool
    {
        $x = self::words($a);
        $y = self::words($b);
        if ($x !== [] && array_diff_key($x, $y) === [] && array_diff_key($y, $x) === []) {
            return true;
        }
        $x = array_diff_key($x, array_flip(self::ANY_MEET));
        $y = array_diff_key($y, array_flip(self::ANY_MEET));

        return $x !== [] && $y !== []
            && count(array_intersect_key($x, $y)) / min(count($x), count($y)) >= 0.5;
    }

    /**
     * How much two meet names share: the words of the shorter that the longer has too. Years,
     * numbers and short words say little, so they are left out.
     */
    private static function likeness(string $a, string $b): float
    {
        $x = self::words($a);
        $y = self::words($b);
        if ($x === [] || $y === []) {
            return 0.0;
        }

        return count(array_intersect_key($x, $y)) / min(count($x), count($y));
    }

    /** @return array<string, true> */
    private static function words(string $text): array
    {
        $out = [];
        foreach (explode(' ', PlainText::fold($text)) as $word) {
            if (strlen($word) >= 3 && !ctype_digit($word)) {
                $out[$word] = true;
            }
        }

        return $out;
    }
}
