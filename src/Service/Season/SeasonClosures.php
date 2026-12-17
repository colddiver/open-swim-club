<?php
declare(strict_types=1);

namespace App\Service\Season;

use App\Model\Entity\AiSuggestion;
use App\Model\Entity\Season;
use App\Model\Table\AiSuggestionsTable;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Proposed practice cancellations for a season (Docs/ai-assistance.md, section 7.3).
 *
 * Two sources: the province's statutory holidays, from HolidayCalendar, and the closures a model
 * read from a pool's notice (ClosureNoticeExtraction). Each is offered for the days that still
 * have a practice on, from today on; applying one cancels those practices through
 * PracticeChanges, as the practices tab's own Cancel button does.
 *
 * Decisions are kept in ai_suggestions (task season_closures, subject the season), so that a
 * holiday the club practises on is not offered again. A holiday gets a row only once someone
 * decides; a notice's closures get theirs, proposed, when it is read.
 */
final class SeasonClosures
{
    use LocatorAwareTrait;

    public const TASK = 'season_closures';
    public const HOLIDAY = 'holiday';
    public const NOTICE = 'notice';

    public function __construct(private readonly ?HolidayCalendar $calendar)
    {
    }

    /** With the calendar of the club's province, as the site settings name it. */
    public static function forSite(): self
    {
        $settings = (new self(null))->fetchTable('SiteSettings')
            ->find('list', keyField: 'setting_key', valueField: 'setting_value')
            ->where(['setting_key IN' => ['base_location_country_code', 'base_location_state']])
            ->toArray();

        return new self(HolidayCalendar::for(
            $settings['base_location_country_code'] ?? null,
            $settings['base_location_state'] ?? null,
        ));
    }

    public function calendar(): ?HolidayCalendar
    {
        return $this->calendar;
    }

    /**
     * What is proposed, in date order: each with the practices still on that it would cancel.
     *
     * @return list<array{key: string, kind: string, from: string, to: string, name: string|null,
     *   quote: string|null, practices: list<\App\Model\Entity\SeasonPractice>}>
     */
    public function proposals(Season $season, Date $today): array
    {
        $from = max($season->start_date->format('Y-m-d'), $today->format('Y-m-d'));
        $to = $season->end_date->format('Y-m-d');
        if ($from > $to) {
            return [];
        }
        $open = [];
        /** @var iterable<\App\Model\Entity\SeasonPractice> $practices */
        $practices = $this->fetchTable('SeasonPractices')->find()
            ->where([
                'SeasonPractices.season_id' => $season->id,
                'SeasonPractices.is_cancelled' => false,
                'SeasonPractices.date >=' => $from,
                'SeasonPractices.date <=' => $to,
            ])
            ->contain(['Places'])
            ->orderBy(['SeasonPractices.date' => 'ASC', 'SeasonPractices.start_time' => 'ASC'])
            ->all();
        foreach ($practices as $practice) {
            $open[$practice->date->format('Y-m-d')][] = $practice;
        }
        $on = function (string $first, string $last) use ($open): array {
            $found = [];
            foreach ($open as $date => $list) {
                if ($date >= $first && $date <= $last) {
                    array_push($found, ...$list);
                }
            }

            return $found;
        };

        $proposals = [];
        $decided = [];
        foreach ($this->suggestions($season, self::HOLIDAY) as $row) {
            $decided[(string)($row->payload['date'] ?? '')] = true;
        }
        foreach ($this->calendar?->between(new Date($from), new Date($to)) ?? [] as $holiday) {
            $list = $on($holiday['date'], $holiday['date']);
            if (!isset($decided[$holiday['date']]) && $list !== []) {
                $proposals[] = [
                    'key' => self::HOLIDAY . ':' . $holiday['date'], 'kind' => self::HOLIDAY,
                    'from' => $holiday['date'], 'to' => $holiday['date'], 'name' => $holiday['name'],
                    'quote' => null, 'practices' => $list,
                ];
            }
        }
        foreach ($this->suggestions($season, self::NOTICE, AiSuggestionsTable::PROPOSED) as $row) {
            $first = max((string)($row->payload['from'] ?? ''), $from);
            $last = (string)($row->payload['to'] ?? '');
            $list = $on($first, $last);
            if ($list !== []) {
                $proposals[] = [
                    'key' => self::NOTICE . ':' . $row->id, 'kind' => self::NOTICE,
                    'from' => (string)$row->payload['from'], 'to' => $last, 'name' => null,
                    'quote' => (string)($row->payload['quote'] ?? ''), 'practices' => $list,
                ];
            }
        }
        usort($proposals, fn(array $a, array $b): int => [$a['from'], $a['to']] <=> [$b['from'], $b['to']]);

        return $proposals;
    }

    /**
     * Keep the closures a notice was read into, to be proposed. One already proposed is not
     * proposed twice.
     *
     * @param list<array{from: string, to: string, quote: string}> $closures
     * @return int How many were new.
     */
    public function record(Season $season, array $closures, ?int $runId): int
    {
        $have = [];
        foreach ($this->suggestions($season, self::NOTICE, AiSuggestionsTable::PROPOSED) as $row) {
            $have[($row->payload['from'] ?? '') . '|' . ($row->payload['to'] ?? '')] = true;
        }
        $table = $this->fetchTable('AiSuggestions');
        $added = 0;
        foreach ($closures as $closure) {
            if (isset($have[$closure['from'] . '|' . $closure['to']])) {
                continue;
            }
            $have[$closure['from'] . '|' . $closure['to']] = true;
            $table->saveOrFail($table->newEntity([
                'task' => self::TASK, 'subject_source' => 'seasons', 'subject_id' => $season->id,
                'kind' => self::NOTICE, 'payload' => $closure, 'status' => AiSuggestionsTable::PROPOSED,
                'ai_run_id' => $runId,
            ]));
            $added++;
        }

        return $added;
    }

    /**
     * Cancel the practices a proposal names, and record that it was applied.
     *
     * Only when all of them were: otherwise it stays proposed, for the practices that are left.
     *
     * @return int|null How many practices were cancelled; null when the key names no proposal.
     */
    public function apply(Season $season, string $key, ?string $userId, Date $today): ?int
    {
        $proposal = $this->find($season, $key, $today);
        if ($proposal === null) {
            return null;
        }
        $changes = new PracticeChanges();
        $cancelled = 0;
        foreach ($proposal['practices'] as $practice) {
            $cancelled += $changes->setCancelled($practice, true, $userId) ? 1 : 0;
        }
        if ($cancelled === count($proposal['practices'])) {
            $this->decide($season, $proposal, AiSuggestionsTable::APPLIED, $userId);
        }

        return $cancelled;
    }

    /** Set a proposal aside, for good. False when the key names no proposal. */
    public function dismiss(Season $season, string $key, ?string $userId, Date $today): bool
    {
        $proposal = $this->find($season, $key, $today);
        if ($proposal === null) {
            return false;
        }
        $this->decide($season, $proposal, AiSuggestionsTable::DISMISSED, $userId);

        return true;
    }

    /** Whether a proposal is still open, some of its practices with it. */
    public function isOpen(Season $season, string $key, Date $today): bool
    {
        return $this->find($season, $key, $today) !== null;
    }

    /**
     * @return array{key: string, kind: string, from: string, to: string, name: string|null,
     *   quote: string|null, practices: list<\App\Model\Entity\SeasonPractice>}|null
     */
    private function find(Season $season, string $key, Date $today): ?array
    {
        foreach ($this->proposals($season, $today) as $proposal) {
            if ($proposal['key'] === $key) {
                return $proposal;
            }
        }

        return null;
    }

    /**
     * @param array{key: string, kind: string, from: string, to: string, name: string|null} $proposal
     */
    private function decide(Season $season, array $proposal, string $status, ?string $userId): void
    {
        $table = $this->fetchTable('AiSuggestions');
        $decision = ['status' => $status, 'decided_by' => $userId, 'decided_at' => DateTime::now()];
        if ($proposal['kind'] === self::NOTICE) {
            $row = $table->get((int)substr($proposal['key'], strlen(self::NOTICE . ':')));
            $table->saveOrFail($table->patchEntity($row, $decision));

            return;
        }
        $table->saveOrFail($table->newEntity([
            'task' => self::TASK, 'subject_source' => 'seasons', 'subject_id' => $season->id,
            'kind' => self::HOLIDAY, 'payload' => ['date' => $proposal['from'], 'name' => $proposal['name']],
        ] + $decision));
    }

    /**
     * @return list<\App\Model\Entity\AiSuggestion>
     */
    private function suggestions(Season $season, string $kind, ?string $status = null): array
    {
        $query = $this->fetchTable('AiSuggestions')->find()->where([
            'AiSuggestions.task' => self::TASK,
            'AiSuggestions.subject_source' => 'seasons',
            'AiSuggestions.subject_id' => $season->id,
            'AiSuggestions.kind' => $kind,
        ]);
        if ($status !== null) {
            $query->where(['AiSuggestions.status' => $status]);
        }

        /** @var list<\App\Model\Entity\AiSuggestion> $rows */
        $rows = array_values(array_filter(
            $query->orderBy(['AiSuggestions.id' => 'ASC'])->all()->toList(),
            fn($row): bool => $row instanceof AiSuggestion && is_array($row->payload),
        ));

        return $rows;
    }
}
