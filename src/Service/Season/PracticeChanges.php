<?php
declare(strict_types=1);

namespace App\Service\Season;

use App\Model\Entity\SeasonPractice;
use Cake\I18n\Time;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Cancelling a practice and moving it to other times: one place for what both mean.
 *
 * The season manager's practices tab and the campaign check (Docs/ai-assistance.md, section 5.3)
 * both change practices this way, so a practice cancelled from an email reads exactly as one
 * cancelled from the tab: in the newsletter's practice changes and on the members' schedule.
 */
final class PracticeChanges
{
    use LocatorAwareTrait;

    /**
     * Cancel a practice, or put it back.
     *
     * @return bool Whether it was saved
     */
    public function setCancelled(SeasonPractice $practice, bool $cancelled, ?string $userId): bool
    {
        $practice->is_cancelled = $cancelled;
        $practice->modified_by = $userId;

        return (bool)$this->fetchTable('SeasonPractices')->save($practice);
    }

    /**
     * Move a practice to other times on the same day. It is then off its regular time, which is
     * what the newsletter's practice changes and the schedule read.
     *
     * @return bool Whether it was saved; false too when the end is not after the start
     */
    public function retime(SeasonPractice $practice, Time $start, Time $end, ?string $userId): bool
    {
        if ($end->format('H:i') <= $start->format('H:i')) {
            return false;
        }
        $practice->start_time = $start;
        $practice->end_time = $end;
        $practice->is_not_regular_datetime = true;
        $practice->modified_by = $userId;

        return (bool)$this->fetchTable('SeasonPractices')->save($practice);
    }
}
