<?php
declare(strict_types=1);

namespace App\Service;

use Cake\ORM\TableRegistry;

/**
 * Whether a piece of the club's money may still be changed.
 *
 * The rule is one sentence: an action is refused if the accounts it would
 * affect are closed. What makes that non-trivial is that the accounts affected
 * are not always the ones being edited. A meet's expenses roll into the season
 * its dates fall inside, and so does a restock's, so editing either can rewrite
 * a season that was settled months ago -- which is precisely what happened
 * before this existed: a season could be closed and a meet expense still added
 * to it through the meet's own screen.
 *
 * So the owner of a row is asked which season it touches, and the season decides.
 * Closed wins from either side: a meet marked financially complete stays closed
 * while its season runs on, and a meet inside a closed season is closed whatever
 * its own columns say.
 *
 * A row that touches no season -- an off-season meet, a restock in the gap
 * between two seasons -- is not blocked. There are no closed books for it to
 * disturb, and refusing the edit would protect nothing.
 */
class FinancialLockService
{
    /**
     * @return array{locked: bool, reason: string, source: string}
     *         `source` is season|meet|none, for a screen that wants to say where
     *         the lock came from.
     */
    public function forOwner(string $model, int|string|null $foreignKey, ?string $date = null): array
    {
        return match ($model) {
            'Seasons' => $this->forSeasonId((int)$foreignKey),
            'Meets'   => $this->forMeetId((int)$foreignKey),
            default   => $this->forDate($date),
        };
    }

    /** A season decides its own accounts. */
    public function forSeasonId(?int $seasonId): array
    {
        if ($seasonId === null) {
            return $this->open();
        }

        $seasons = TableRegistry::getTableLocator()->get('Seasons');
        $season  = $seasons->find()->where(['Seasons.id' => $seasonId])->first();
        if ($season === null) {
            return $this->open();
        }

        $state = $seasons->financialLockState($season);

        return [
            'locked' => $state['locked'],
            'reason' => $state['locked'] ? $state['reason'] : '',
            'source' => 'season',
        ];
    }

    /**
     * A meet is closed if it says so itself, or if the season it falls inside is
     * closed. Its own lock is checked first so that marking a meet complete
     * works mid-season, which is the whole point of it having one.
     */
    public function forMeetId(?int $meetId): array
    {
        if ($meetId === null) {
            return $this->open();
        }

        $meet = TableRegistry::getTableLocator()->get('Meets')->find()
            ->where(['Meets.id' => $meetId])->first();
        if ($meet === null) {
            return $this->open();
        }

        return $this->forMeet($meet);
    }

    /** @param object $meet A loaded meet entity. */
    public function forMeet(object $meet): array
    {
        $lockedAt = $meet->get('financials_locked_at');
        if ($lockedAt !== null) {
            return [
                'locked' => true,
                'reason' => (string)__('This meet was marked financially complete on {0}.',
                    $lockedAt->i18nFormat(\IntlDateFormatter::MEDIUM)),
                'source' => 'meet',
            ];
        }

        // No lock of its own: the season it rolls into has the final say, because
        // its expenses are part of that season's totals.
        $start = $meet->get('start_datetime');

        return $start === null ? $this->open() : $this->forDate($start->format('Y-m-d'));
    }

    /**
     * Anything placed by date -- a restock, a meet with no lock of its own --
     * belongs to the season its date falls inside, if there is one.
     */
    public function forDate(?string $date): array
    {
        if ($date === null) {
            return $this->open();
        }

        $season = TableRegistry::getTableLocator()->get('Seasons')->find()
            ->where(['Seasons.start_date <=' => $date, 'Seasons.end_date >=' => $date])
            ->first();

        return $season === null ? $this->open() : $this->forSeasonId($season->id);
    }

    /** Nothing closed to protect. */
    private function open(): array
    {
        return ['locked' => false, 'reason' => '', 'source' => 'none'];
    }
}
