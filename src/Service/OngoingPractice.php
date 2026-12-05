<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use DateTimeImmutable;

/**
 * The practice somebody is almost certainly signing in for.
 *
 * A coach, an executive or a season member who signs in while a practice is actually running is
 * nearly always there to take attendance, run the stopwatch or add a photograph of the board --
 * none of which is on the home page. Sending them there costs three taps on a phone at the side of
 * a pool, which is the worst place in the club to be navigating a website.
 *
 * The window is the one the practice screen already enforces, so what this offers and what that
 * screen will let them do cannot disagree: from when attendance opens (a leader) or the stopwatch
 * opens (a member) until the stopwatch closes. Attendance stays open indefinitely afterwards by
 * design, and that is deliberately *not* used here -- "a practice you could still tidy up" is not
 * the same question as "a practice that is happening".
 */
class OngoingPractice
{
    /**
     * The practice running right now for this person, or null.
     *
     * @return \Cake\Datasource\EntityInterface|null
     */
    public function forUser(?EntityInterface $user): ?EntityInterface
    {
        if ($user === null) {
            return null;
        }

        $locator = TableRegistry::getTableLocator();
        /** @var \App\Model\Table\SiteSettingsTable $settings */
        $settings = $locator->get('SiteSettings');
        $timezone = $settings->timezone();
        $now = new DateTimeImmutable('now', $timezone);

        /*
         * Yesterday as well as today: a practice that starts at 21:00 and runs past midnight is
         * still on at 00:10, and its row carries yesterday's date.
         */
        $dates = [
            $now->modify('-1 day')->format('Y-m-d'),
            $now->format('Y-m-d'),
        ];

        $practices = $locator->get('SeasonPractices')->find()
            ->where([
                'SeasonPractices.date IN' => $dates,
                'OR' => [
                    'SeasonPractices.is_cancelled IS' => null,
                    'SeasonPractices.is_cancelled' => false,
                ],
            ])
            ->orderBy(['SeasonPractices.start_time' => 'ASC'])
            ->all()
            ->toList();

        if (!$practices) {
            return null;
        }

        $isLeader = $this->isLeader($user);
        $best = null;
        $bestDistance = null;

        foreach ($practices as $practice) {
            $isMember = $this->isMemberOf($user, (int)$practice->get('season_id'));

            // Neither a leader nor a member of that season: there is nothing here for them, and
            // both the attendance panel and the stopwatch would refuse them on arrival.
            if (!$isLeader && !$isMember) {
                continue;
            }

            $access = new PracticeAccess($practice, $timezone, $isLeader, $isMember, $now);

            if (!$this->isRunning($access, $isLeader)) {
                continue;
            }

            // With two groups in the pool at once, the one whose hour is closest to now is the
            // one they are standing beside.
            $distance = abs($access->start()->getTimestamp() - $now->getTimestamp());
            if ($bestDistance === null || $distance < $bestDistance) {
                $best = $practice;
                $bestDistance = $distance;
            }
        }

        return $best;
    }

    /**
     * Is this practice happening, as far as this person is concerned?
     *
     * A leader gets the earlier of the two openings, because taking attendance is the first thing
     * they do and it opens before the hour.
     */
    private function isRunning(PracticeAccess $access, bool $isLeader): bool
    {
        $opens = $isLeader ? $access->attendanceOpensAt() : $access->stopwatchOpensAt();
        $closes = $access->stopwatchClosesAt();

        if ($opens === null || $closes === null) {
            return false;
        }
        $now = $access->now();

        return $now >= $opens && $now <= $closes;
    }

    /** Coach, club executive, admin or superuser — the same test the practice screen makes. */
    private function isLeader(EntityInterface $user): bool
    {
        if (
            in_array($user->get('role'), ['admin', 'superuser'], true)
            || (bool)$user->get('is_superuser')
        ) {
            return true;
        }

        $locator = TableRegistry::getTableLocator();
        $userId = $user->get('id');

        return $locator->get('ClubCoaches')->exists(['user_id' => $userId])
            || $locator->get('ClubExecutives')->exists(['user_id' => $userId]);
    }

    private function isMemberOf(EntityInterface $user, int $seasonId): bool
    {
        return TableRegistry::getTableLocator()->get('SeasonMemberships')->exists([
            'user_id' => $user->get('id'),
            'season_id' => $seasonId,
            'OR' => [
                'is_cancelled IS' => null,
                'is_cancelled' => false,
            ],
        ]);
    }
}
