<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed swim_event_types (Pool / Open Water) with translated name.
 * Idempotent: skips entirely once any type exists.
 */
class SwimEventTypesSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('SwimEventTypes');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('swim_event_types');
        $this->withoutWhoDidIt('SwimEventTypes', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEntity([
                    'id' => (int)$row['id'],
                ], ['accessibleFields' => ['*' => true], 'validate' => false]);
                $entity->setNew(true); // force INSERT with explicit id

                $translations = $this->buildTranslations($row, ['name']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('SwimEventTypesSeed: could not seed type ' .
                        $row['id'] . ': ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
