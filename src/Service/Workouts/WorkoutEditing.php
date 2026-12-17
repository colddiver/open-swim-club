<?php
declare(strict_types=1);

namespace App\Service\Workouts;

use App\Auth\Staff;
use App\Model\Entity\ClubCoach;
use App\Model\Entity\Season;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;

/**
 * Who may open a practice's workout on the coaching page (CoachingController::workout), the page
 * that carries *Build with AI*.
 *
 * The coaching page answers for the current season only, to a coach of that season or to a
 * superuser. The practice page and the season manager link to it, so they ask here rather than
 * guess: a link the page then refuses is a redirect to the dashboard with an error.
 */
final class WorkoutEditing
{
    /**
     * The season the coaching area works in: the active one, else the one open for registration.
     */
    public static function currentSeason(): ?Season
    {
        $seasons = TableRegistry::getTableLocator()->get('Seasons');
        /** @var \App\Model\Entity\Season|null $season */
        $season = $seasons->find('currentSeason')->first()
            ?? $seasons->find('currentRegistrationSeason')->first();

        return $season;
    }

    /**
     * The user's coach record in this season, if they coach it.
     */
    public static function coachFor(Season $season, mixed $userId): ?ClubCoach
    {
        if ($userId === null) {
            return null;
        }
        /** @var \App\Model\Entity\ClubCoach|null $coach */
        $coach = TableRegistry::getTableLocator()->get('ClubCoaches')->find()
            ->contain(['ClubCoachRoles'])
            ->where(['ClubCoaches.user_id' => $userId, 'ClubCoaches.season_id' => $season->id])
            ->first();

        return $coach;
    }

    /**
     * May this identity edit the workout of this practice on the coaching page?
     *
     * @param mixed $identity The request's identity, or null when signed out.
     * @param \Cake\Datasource\EntityInterface $practice A season practice.
     */
    public static function mayEdit(mixed $identity, EntityInterface $practice): bool
    {
        if ($identity === null) {
            return false;
        }
        $season = self::currentSeason();
        if ($season === null || (int)$practice->get('season_id') !== (int)$season->id) {
            return false;
        }

        return Staff::isSuperuser($identity)
            || self::coachFor($season, $identity->get('id')) !== null;
    }
}
