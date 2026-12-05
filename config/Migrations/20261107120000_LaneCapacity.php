<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * How many swimmers one lane holds before it counts as crowded.
 *
 * - `season_practices.lane_capacity`: the number that applies to this practice. Set per weekly
 *   slot in the season wizard, next to the lanes the slot uses, and written onto every practice of
 *   the slot the way `lanes` is. It is per season and per slot because it is a property of how the
 *   water is used: a 50 m pool run as two 25 m courses holds more per lane than one run long
 *   course, and the club may draw the line differently next season without rewriting this one's
 *   reports.
 * - `places.lane_capacity`: the pool's usual number. It pre-fills the wizard, and applies to any
 *   practice that has no number of its own (a season built before this column existed).
 *
 * Null everywhere means unknown: lanes are counted and shown, never flagged.
 */
class LaneCapacity extends BaseMigration
{
    public function change(): void
    {
        $this->table('places')
            ->addColumn('lane_capacity', 'integer', [
                'null' => true,
                'default' => null,
                'signed' => false,
                'after' => 'lanes',
                'comment' => 'Usual swimmers per lane before it is flagged as crowded; pre-fills the season wizard',
            ])
            ->update();

        $this->table('season_practices')
            ->addColumn('lane_capacity', 'integer', [
                'null' => true,
                'default' => null,
                'signed' => false,
                'after' => 'lanes',
                'comment' => 'Swimmers per lane before it is flagged; null = the pool\'s usual number',
            ])
            ->update();
    }
}
