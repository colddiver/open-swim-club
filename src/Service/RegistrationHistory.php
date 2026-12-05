<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;

/**
 * Who on a season's registration list has been here before.
 *
 * "Returning" has to mean *before*. The registrations screen used to count a swimmer as returning
 * if they held a membership in any other season, which on a past season's list included seasons
 * they had not joined yet -- the 2024-25 page read "27 returning" above a table where only 18 of
 * them had ever been here at the time.
 */
class RegistrationHistory
{
    /**
     * For each swimmer on a season's list: are they new, or have they been here before?
     *
     * Three answers, because two would lose the useful one. Somebody back after sitting a year out
     * is not the same as somebody who has been here continuously, and a registrar chasing renewals
     * wants to tell them apart -- so a gap names the season it goes back to.
     *
     * A cancelled registration does not count as having been a member. Somebody who signed up and
     * withdrew never swam with the club, and calling them returning would overstate what the badge
     * means.
     *
     * @param \Cake\Datasource\EntityInterface $season
     * @param array<int, string> $userIds
     * @return array<string, array{kind: string, season: string|null}>
     */
    public function forSeason(EntityInterface $season, array $userIds): array
    {
        if (!$userIds) {
            return [];
        }

        $seasons = TableRegistry::getTableLocator()->get('Seasons');
        $start = $season->get('start_date');

        // Everything before this season, newest first. The first of them is "the previous season",
        // which is a property of the calendar rather than of any swimmer.
        $earlier = $seasons->find('translations')
            ->where(['Seasons.start_date <' => $start])
            ->orderBy(['Seasons.start_date' => 'DESC', 'Seasons.id' => 'DESC'])
            ->all()
            ->toList();

        if (!$earlier) {
            return array_fill_keys($userIds, ['kind' => 'new', 'season' => null]);
        }

        $rank = [];
        $names = [];
        foreach ($earlier as $i => $earlierSeason) {
            $rank[(int)$earlierSeason->get('id')] = $i;
            $names[(int)$earlierSeason->get('id')] = (string)($earlierSeason->get('name') ?? '');
        }
        $previousId = (int)$earlier[0]->get('id');

        // The most recent earlier season each of them was actually in.
        $best = [];
        $rows = TableRegistry::getTableLocator()->get('SeasonMemberships')->unhydratedFind()
            ->select(['user_id' => 'SeasonMemberships.user_id', 'season_id' => 'SeasonMemberships.season_id'])
            ->where([
                'SeasonMemberships.user_id IN' => $userIds,
                'SeasonMemberships.season_id IN' => array_keys($rank),
                'SeasonMemberships.is_cancelled' => false,
            ])
            ->all();

        foreach ($rows as $row) {
            $userId = (string)$row['user_id'];
            $seasonId = (int)$row['season_id'];
            if (!isset($best[$userId]) || $rank[$seasonId] < $rank[$best[$userId]]) {
                $best[$userId] = $seasonId;
            }
        }

        $history = [];
        foreach ($userIds as $userId) {
            $userId = (string)$userId;
            $lastSeen = $best[$userId] ?? null;
            if ($lastSeen === null) {
                $history[$userId] = ['kind' => 'new', 'season' => null];
            } elseif ($lastSeen === $previousId) {
                $history[$userId] = ['kind' => 'returning', 'season' => null];
            } else {
                $history[$userId] = ['kind' => 'lapsed', 'season' => $names[$lastSeen] ?: null];
            }
        }

        return $history;
    }
}
