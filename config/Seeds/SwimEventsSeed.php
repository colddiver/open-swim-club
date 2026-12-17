<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\I18n\DateTime;
use Cake\ORM\TableRegistry;

/**
 * Seed swim_events — one row per (swim_event_definition × event-applicable gender).
 *
 * Generated as the cartesian product of all seeded swim_event_definitions and
 * all swim_genders where applies_to_events = 1. No translated fields. Safe to
 * re-run: only inserts missing combinations.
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
        $locator = TableRegistry::getTableLocator();
        $events = $locator->get('SwimEvents');
        $there = $events->unhydratedFind()->select(['swim_event_definition_id', 'swim_gender_id'])->all()
            ->map(fn(array $row): string => $row['swim_event_definition_id'] . '-' . $row['swim_gender_id'])
            ->toList();
        $ids = fn(string $table, array $where = []): array => $locator->get($table)->unhydratedFind()
            ->select([$table . '.id'])->where($where)->orderBy([$table . '.id' => 'ASC'])
            ->all()->extract('id')->toList();
        $genders = $ids('SwimGenders', ['applies_to_events' => true]);

        $missing = [];
        foreach ($ids('SwimEventDefinitions') as $definition) {
            foreach ($genders as $gender) {
                if (!in_array($definition . '-' . $gender, $there, true)) {
                    $missing[] = ['swim_event_definition_id' => $definition, 'swim_gender_id' => $gender];
                }
            }
        }
        // The table has no Timestamp behaviour.
        $now = DateTime::now();
        $rows = $events->newEntities($missing);
        foreach ($rows as $row) {
            $row->patch(['created' => $now, 'modified' => $now], ['guard' => false]);
        }
        $events->saveManyOrFail($rows);
    }
}
