<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Data;

use App\Lib\SwimmerStats;
use App\Model\Entity\Season;
use App\Service\Ai\Assistant\AssistantContext;

/**
 * `attendance_vs_packages`: who swims more than their package allows, as the season manager's
 * Attendance tab measures it (SeasonManagerController::attendance()).
 */
final class AttendanceVsPackages extends DataTool
{
    public function name(): string
    {
        return 'attendance_vs_packages';
    }

    public function description(): string
    {
        return 'For a season, swimmers\' attendance measured against the practice limits of their membership '
            . 'package, as the season\'s Attendance tab shows: how many swimmers, how many have limits, how many are '
            . 'over their weekly limit on average, how many over their total. Names only if member data is allowed. '
            . 'Without season_id, the season under way.';
    }

    public function schema(): array
    {
        return self::object(['season_id' => ['type' => 'integer', 'description' => 'From list_seasons']]);
    }

    protected function offersNames(): bool
    {
        return true;
    }

    protected function screen(array $input): array
    {
        return [
            'prefix' => 'Admin/Season',
            'controller' => 'SeasonManager',
            'action' => 'attendance',
            $this->seasonId($input),
        ];
    }

    protected function read(array $input, AssistantContext $context): array|string
    {
        $season = $this->fetchTable('Seasons')->find()->where(['Seasons.id' => $this->seasonId($input)])->first();
        if (!$season instanceof Season) {
            return 'There is no such season. Use list_seasons.';
        }
        // Same selection as the tab: not cancelled, not a coach's membership (NULL on old rows).
        $memberships = $this->fetchTable('SeasonMemberships')->find()
            ->contain(['Users', 'SeasonMembershipPackages'])
            ->where([
                'SeasonMemberships.season_id' => $season->id,
                'SeasonMemberships.is_cancelled' => false,
                'OR' => [
                    'SeasonMemberships.is_coach_membership' => false,
                    'SeasonMemberships.is_coach_membership IS' => null,
                ],
            ])
            ->all();
        $out = ['season' => ['id' => $season->id, 'name' => $season->name], 'swimmers' => 0, 'with_limits' => 0,
            'over_weekly' => 0, 'over_total' => 0];
        $names = ['over_weekly' => [], 'over_total' => []];
        $attended = SwimmerStats::attendances($season);
        foreach ($memberships as $m) {
            $package = $m->get('season_membership_package');
            $stats = SwimmerStats::practiceStats($attended[(string)$m->get('user_id')] ?? [], $season, $package);
            $weekly = $package?->get('weekly_practice_limit');
            $total = $package?->get('total_practice_limit');
            $eval = SwimmerStats::evaluatePackageAttendance(
                (float)$stats['avg_per_week'],
                (int)$stats['total_attended'],
                $weekly !== null ? (float)$weekly : null,
                $total !== null ? (float)$total : null,
            );
            $out['swimmers']++;
            $name = trim($m->get('user')?->get('first_name') . ' ' . $m->get('user')?->get('last_name'));
            $out['with_limits'] += $eval['has_limits'] ? 1 : 0;
            foreach (['over_weekly', 'over_total'] as $state) {
                if ($eval[$state]) {
                    $out[$state]++;
                    $names[$state][] = $name;
                }
            }
        }
        if ($this->names()) {
            $out['names'] = $names;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function seasonId(array $input): int
    {
        return self::id($input, 'season_id')
            ?? (int)($this->fetchTable('Seasons')->find('currentSeason')->first()?->get('id') ?? 0);
    }
}
