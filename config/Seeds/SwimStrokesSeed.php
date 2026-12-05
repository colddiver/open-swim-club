<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed swim_strokes with translated name + acronym.
 * Idempotent: skips entirely once any stroke exists.
 */
class SwimStrokesSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('SwimStrokes');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('swim_strokes');
        $this->withoutWhoDidIt('SwimStrokes', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEntity([
                    'id'   => (int)$row['id'],
                    'code' => $row['code'],
                ], ['accessibleFields' => ['*' => true], 'validate' => false]);
                $entity->setNew(true); // force INSERT with explicit id

                $translations = $this->buildTranslations($row, ['name', 'acronym']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('SwimStrokesSeed: could not seed stroke ' .
                        $row['code'] . ': ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
