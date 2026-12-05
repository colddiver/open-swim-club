<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed place types (Pool / Open Water / Dry Land) with translated name.
 *
 * Built-in types are marked is_system_type so admins cannot delete them.
 * Idempotent: skips entirely once any place type exists.
 */
class PlaceTypesSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('PlaceTypes');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('place_types');
        $this->withoutWhoDidIt('PlaceTypes', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEmptyEntity();
                $translations = $this->buildTranslations($row, ['name']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }
                if (isset($row['is_system_type'])) {
                    $entity->set('is_system_type', (bool)$row['is_system_type']);
                }
                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('PlaceTypesSeed: could not seed place_type: ' .
                        json_encode($entity->getErrors()));
                }
            }
        });
    }
}
