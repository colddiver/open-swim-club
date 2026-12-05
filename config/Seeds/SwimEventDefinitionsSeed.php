<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed standard pool swim_event_definitions (individual + relay events),
 * including 25 m short-course sprints. No translated fields.
 *
 * Depends on the stroke / event-type / relay-size lookups it references.
 * Idempotent: skips entirely once any definition exists.
 */
class SwimEventDefinitionsSeed extends AppSeed
{
    /**
     * @return string[]
     */
    public function getDependencies(): array
    {
        return ['SwimStrokesSeed', 'SwimEventTypesSeed', 'SwimRelaySizesSeed'];
    }

    public function run(): void
    {
        $table = $this->ormTable('SwimEventDefinitions');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('swim_event_definitions');
        $this->withoutWhoDidIt('SwimEventDefinitions', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEntity([
                    'swim_event_type_id' => (int)$row['swim_event_type_id'],
                    'swim_stroke_id'     => (int)$row['swim_stroke_id'],
                    'distance'           => $row['distance'],
                    'is_relay'           => (bool)($row['is_relay'] ?? false),
                    'swim_relay_size_id' => $row['swim_relay_size_id'] ?? null,
                    'max_course_length'  => $row['max_course_length'] ?? null,
                ], ['accessibleFields' => ['*' => true], 'validate' => false]);

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('SwimEventDefinitionsSeed: could not seed definition ' .
                        "(stroke {$row['swim_stroke_id']}, {$row['distance']}m): " .
                        json_encode($entity->getErrors()));
                }
            }
        });
    }
}
