<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed swim_relay_sizes (4- and 8-person relays). No translated fields.
 * Idempotent: skips entirely once any size exists.
 */
class SwimRelaySizesSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('SwimRelaySizes');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('swim_relay_sizes');
        $this->withoutWhoDidIt('SwimRelaySizes', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEntity([
                    'id'        => (int)$row['id'],
                    'team_size' => (int)$row['team_size'],
                ], ['accessibleFields' => ['*' => true], 'validate' => false]);
                $entity->setNew(true); // force INSERT with explicit id

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('SwimRelaySizesSeed: could not seed relay size ' .
                        $row['id'] . ': ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
