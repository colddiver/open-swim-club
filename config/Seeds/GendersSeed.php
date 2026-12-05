<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed swim_genders (M / F / Mixed) with translated name + acronym.
 *
 * Idempotent: skips entirely once any gender exists.
 */
class GendersSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('SwimGenders');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('genders');
        $this->withoutWhoDidIt('SwimGenders', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEntity([
                    'id'                     => (int)$row['id'],
                    'applies_to_individuals' => (bool)($row['applies_to_individuals'] ?? true),
                    'applies_to_events'      => (bool)($row['applies_to_events'] ?? true),
                ], ['accessibleFields' => ['*' => true], 'validate' => false]);
                $entity->setNew(true); // force INSERT even though id is explicitly set

                $translations = $this->buildTranslations($row, ['name', 'acronym']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('GendersSeed: could not seed gender: ' .
                        json_encode($entity->getErrors()));
                }
            }
        });
    }
}
