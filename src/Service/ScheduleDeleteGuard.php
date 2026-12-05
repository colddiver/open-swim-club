<?php
declare(strict_types=1);

namespace App\Service;

use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Utility\Inflector;

/**
 * Whether a scheduled thing -- a practice, an event, a meet -- may still be
 * deleted rather than merely cancelled.
 *
 * The season and meet wizards generate schedules from rules, and those rules
 * cannot know about the Christmas break, a pool closure or a meet that never
 * got off the ground. Tidying that up is committee work and must not require a
 * superuser. But the same button, pointed at a date that has already passed or
 * one people have signed up for, quietly rewrites history: attendance is what a
 * member's package allowance is measured against, and a swum time is a result.
 *
 * So the line is drawn at "nothing has happened yet": in the future, and with
 * nobody attached. Superusers are exempt -- they get a confirmation screen that
 * says what they are removing instead.
 */
class ScheduleDeleteGuard
{
    use LocatorAwareTrait;

    /**
     * Whether this user is trusted to delete regardless of state.
     */
    public function isExempt(?object $identity): bool
    {
        return (bool)$identity?->get('is_superuser')
            || $identity?->get('role') === 'superuser';
    }

    /**
     * Whether the given moment is before today, in the club's timezone.
     *
     * Today counts as not past: a practice being deleted on the morning it is
     * due is still a practice nobody has attended.
     */
    public function isPast(?object $when): bool
    {
        if ($when === null) {
            return false;
        }
        $today = $this->fetchTable('SiteSettings')->now()->format('Y-m-d');

        return $when->format('Y-m-d') < $today;
    }

    /**
     * Rows attached to this record, per table, omitting the empty ones.
     *
     * Tables are named as in the database, and counted through their Table classes.
     *
     * @param array<string, string> $tablesToForeignKey e.g. ['meet_swimmers' => 'meet_id']
     * @return array<string, int>
     */
    public function dependents(array $tablesToForeignKey, mixed $id): array
    {
        $found = [];

        foreach ($tablesToForeignKey as $table => $column) {
            $attached = $this->fetchTable(Inflector::camelize($table));
            $n = $attached->find()->where([$attached->aliasField($column) => $id])->count();

            if ($n > 0) {
                $found[$table] = $n;
            }
        }

        return $found;
    }
}
