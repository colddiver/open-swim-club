<?php
declare(strict_types=1);

namespace App\Auth;

use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * For which seasons a coach or an executive counts as one.
 *
 * A season's coaches and executives have their access while it runs, and from the day it opens for
 * registration. A coach's ends with the season. The executives keep theirs until there is a new
 * committee: between two seasons they are the ones who set up the next.
 *
 * Everything that asks "is this a coach?" or "who are the executives?" goes through here: the account
 * (User::$is_coach, User::$is_executive), the list of who may do what, and the emails.
 */
final class ClubRoles
{
    use LocatorAwareTrait;

    public const COACHES = 'ClubCoaches';
    public const EXECUTIVES = 'ClubExecutives';

    /**
     * The seasons this role is held through, the one running first.
     *
     * @param string $role COACHES or EXECUTIVES.
     * @return list<int>
     */
    public function seasons(string $role): array
    {
        /** @var \App\Model\Table\SeasonsTable $seasons */
        $seasons = $this->fetchTable('Seasons');
        $active = $seasons->active();
        if ($role !== self::EXECUTIVES) {
            return $active;
        }
        if ($active !== [] && $this->fetchTable($role)->exists([$role . '.season_id IN' => $active])) {
            return $active;
        }
        $latest = $this->fetchTable($role)->unhydratedFind()
            ->select([$role . '.season_id'])
            ->innerJoinWith('Seasons')
            ->orderBy(['Seasons.start_date' => 'DESC', 'Seasons.id' => 'DESC'])
            ->first();

        return $latest === null ? [] : [(int)$latest['season_id']];
    }

    public function holds(string $role, string $userId): bool
    {
        $seasons = $this->seasons($role);

        return $seasons !== [] && $this->fetchTable($role)->exists([
            $role . '.season_id IN' => $seasons,
            $role . '.user_id' => $userId,
        ]);
    }

    /**
     * The one season whose coaches or executives are written to when an email is about no season in
     * particular: never every season's.
     */
    public function season(string $role): ?int
    {
        foreach ($this->seasons($role) as $season) {
            if ($this->fetchTable($role)->exists([$role . '.season_id' => $season])) {
                return $season;
            }
        }

        return null;
    }
}
