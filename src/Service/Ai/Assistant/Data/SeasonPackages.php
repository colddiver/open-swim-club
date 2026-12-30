<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Data;

use App\Lib\PackageValidity;
use App\Model\Entity\Season;
use App\Model\Entity\SeasonMembershipPackage;
use App\Model\Table\SeasonPracticesTable;
use App\Service\Ai\Assistant\AssistantContext;
use App\Service\Cms\Wording;
use Cake\Datasource\EntityInterface;
use Cake\I18n\Date;

/**
 * `season_packages`: what a season sells to swimmers and when it practises, as the season manager's
 * Packages and Practices tabs show it: what somebody asks before they join. Coaches' packages are left out.
 */
final class SeasonPackages extends DataTool
{
    public function name(): string
    {
        return 'season_packages';
    }

    public function description(): string
    {
        return 'What a season offers swimmers: its dates and description, each membership package (price, who it is '
            . 'for, when it is on sale, the dates it covers, practices included, practice groups) and the weekly '
            . 'practice schedule (day, times, place, groups). Names and descriptions come in each of the club\'s '
            . 'languages that has one. Use it for questions on prices, packages and schedules, and before writing '
            . 'about them. Without season_id, the season open for registration, or else the one under way.';
    }

    public function schema(): array
    {
        return self::object(['season_id' => ['type' => 'integer', 'description' => 'From list_seasons']]);
    }

    protected function screen(array $input): array
    {
        return [
            'prefix' => 'Admin/Season',
            'controller' => 'SeasonManager',
            'action' => 'packages',
            $this->seasonId($input),
        ];
    }

    protected function read(array $input, AssistantContext $context): array|string
    {
        $season = $this->fetchTable('Seasons')->find('translations')
            ->where(['Seasons.id' => $this->seasonId($input)])
            ->first();
        if (!$season instanceof Season) {
            return 'There is no such season. Use list_seasons.';
        }
        /** @var \App\Model\Table\SiteSettingsTable $settings */
        $settings = $this->fetchTable('SiteSettings');

        return [
            'season' => [
                'id' => $season->id,
                'name' => self::said($season, 'name'),
                'description' => self::said($season, 'description'),
                'start' => $season->start_date->format('Y-m-d'),
                'end' => $season->end_date->format('Y-m-d'),
                'open_for_registration' => !$season->is_closed_for_registration
                    && $season->end_date->greaterThanOrEquals(Date::today()),
            ],
            'currency' => $settings->currency(),
            'packages' => $this->packages($season),
            'weekly_schedule' => $this->schedule($season),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function packages(Season $season): array
    {
        $today = Date::today();
        $packages = $this->fetchTable('SeasonMembershipPackages')->find('translations')
            ->contain(['ClubPracticeGroups' => ['finder' => 'translations']])
            ->where([
                'SeasonMembershipPackages.season_id' => $season->id,
                'SeasonMembershipPackages.is_coach_package' => false,
            ])
            ->orderBy(['SeasonMembershipPackages.fee' => 'ASC', 'SeasonMembershipPackages.id' => 'ASC'])
            ->all();
        $out = [];
        foreach ($packages as $package) {
            assert($package instanceof SeasonMembershipPackage);
            $covers = PackageValidity::window($package, $season);
            $out[] = [
                'name' => self::said($package, 'name'),
                'description' => self::said($package, 'description'),
                'price' => (float)$package->fee,
                'for' => match ($package->is_for_new_swimmers) {
                    null => 'any swimmer',
                    true => 'new swimmers: not yet registered with the governing body for the season\'s year',
                    false => 'returning swimmers: already registered with the governing body for the season\'s year',
                },
                'on_sale_from' => $package->available_start_date->format('Y-m-d'),
                'on_sale_until' => $package->available_end_date->format('Y-m-d'),
                'on_sale_today' => $package->available_start_date->lessThanOrEquals($today)
                    && $package->available_end_date->greaterThanOrEquals($today),
                'covers_from' => $covers['start']->format('Y-m-d'),
                'covers_until' => $covers['end']->format('Y-m-d'),
                // Null is no limit, and is sent as such rather than left for the model to guess.
                'practices_a_week' => $package->weekly_practice_limit === null
                    ? 'unlimited' : (float)$package->weekly_practice_limit,
                'practices_in_total' => $package->total_practice_limit === null
                    ? 'unlimited' : (float)$package->total_practice_limit,
                'practice_groups' => array_map(
                    fn(EntityInterface $group): array => self::said($group, 'name'),
                    array_values($package->club_practice_groups),
                ),
            ];
        }

        return $out;
    }

    /**
     * The usual week, read back from the practices still on the schedule. A season may change its week
     * partway, so each slot says from when to when.
     *
     * @return list<array<string, mixed>>
     */
    private function schedule(Season $season): array
    {
        $practices = $this->fetchTable('SeasonPractices')->find()
            ->contain([
                'Places' => ['finder' => 'translations'],
                'ClubPracticeGroups' => ['finder' => 'translations'],
            ])
            ->where([
                'SeasonPractices.season_id' => $season->id,
                'SeasonPractices.is_cancelled' => false,
                SeasonPracticesTable::onScheduleConditions(),
            ])
            ->orderBy(['SeasonPractices.date' => 'ASC', 'SeasonPractices.start_time' => 'ASC'])
            ->all();
        $slots = [];
        foreach ($practices as $practice) {
            $groups = [];
            foreach ((array)$practice->get('club_practice_groups') as $group) {
                $groups[(int)$group->get('id')] = self::said($group, 'name');
            }
            ksort($groups);
            $day = $practice->get('date');
            $start = $practice->get('start_time')->format('H:i');
            $end = $practice->get('end_time')->format('H:i');
            $key = implode('|', [
                $day->format('N'), $start, $end, (int)$practice->get('place_id'), implode(',', array_keys($groups)),
            ]);
            $slots[$key] ??= [
                // A machine's day name: the model says it in the language it writes in.
                'day' => $day->format('l'),
                'start' => $start,
                'end' => $end,
                'place' => $practice->get('place') !== null ? self::said($practice->get('place'), 'name') : null,
                'practice_groups' => array_values($groups),
                'first' => $day->format('Y-m-d'),
                'last' => $day->format('Y-m-d'),
                'practices' => 0,
            ];
            $slots[$key]['last'] = $day->format('Y-m-d');
            $slots[$key]['practices']++;
        }
        ksort($slots);

        return array_values($slots);
    }

    /**
     * A translated field as plain text, in each of the club's languages that has it.
     *
     * @return array<string, string>
     */
    private static function said(EntityInterface $row, string $field): array
    {
        $said = [];
        foreach (Wording::languages() as $locale) {
            $value = (string)(($row->get('_translations')[$locale] ?? null)?->get($field) ?? '');
            // Descriptions are rich text: a space where a tag was, or two paragraphs run together.
            $value = html_entity_decode(strip_tags(str_replace('<', ' <', $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $value = trim((string)preg_replace('/\s+/u', ' ', $value));
            if ($value !== '') {
                $said[$locale] = $value;
            }
        }

        return $said;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function seasonId(array $input): int
    {
        $seasons = $this->fetchTable('Seasons');

        return self::id($input, 'season_id')
            ?? (int)($seasons->find('currentRegistrationSeason')->first()?->get('id')
                ?? $seasons->find('currentSeason')->first()?->get('id')
                ?? 0);
    }
}
