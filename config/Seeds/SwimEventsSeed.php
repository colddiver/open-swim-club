<?php
declare(strict_types=1);

use App\Seed\AppSeed;

/**
 * Seed swim_events — one row per (swim_event_definition × event-applicable gender).
 *
 * Generated as the cartesian product of all seeded swim_event_definitions and
 * all swim_genders where applies_to_events = 1. No translated fields, so this
 * stays a set-based insert. Safe to re-run: only inserts missing combinations.
 *
 * Depends on the definitions and genders it joins.
 */
class SwimEventsSeed extends AppSeed
{
    /**
     * @return string[]
     */
    public function getDependencies(): array
    {
        return ['SwimEventDefinitionsSeed', 'GendersSeed'];
    }

    public function run(): void
    {
        // INSERT ... SELECT: builds one event per (definition x gender) pair in a
        // single statement. The ORM has no set-based insert, so the alternative
        // would be reading both tables into PHP and saving the cross product row
        // by row — hundreds of round trips for a first-run seed.
        $this->execute("
            INSERT INTO swim_events (swim_event_definition_id, swim_gender_id, created, modified)
            SELECT d.id, g.id, NOW(), NOW()
            FROM swim_event_definitions d
            CROSS JOIN swim_genders g
            WHERE g.applies_to_events = 1
            AND NOT EXISTS (
                SELECT 1 FROM swim_events e
                WHERE e.swim_event_definition_id = d.id
                AND e.swim_gender_id = g.id
            )
        ");
    }
}
