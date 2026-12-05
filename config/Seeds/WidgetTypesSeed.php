<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed CMS widget types. Idempotent: skips entirely once any type exists.
 *
 * WidgetTemplatesSeed depends on this seed and resolves widget-type ids by slug.
 */
class WidgetTypesSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('CmsWidgetTypes');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('widget_types');
        $this->withoutWhoDidIt('CmsWidgetTypes', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEntity([
                    'name' => $row['name'],
                    'slug' => $row['slug'],
                ], ['accessibleFields' => ['*' => true], 'validate' => false]);
                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('WidgetTypesSeed: could not seed widget_type ' .
                        $row['slug'] . ': ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
