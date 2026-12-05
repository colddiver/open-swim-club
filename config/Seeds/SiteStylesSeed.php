<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed site styles (CSS values). Idempotent per-row on style_key.
 */
class SiteStylesSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('SiteStyles');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('site_styles');
        $this->withoutWhoDidIt('SiteStyles', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $existing = $table->find()
                    ->where(['style_key' => $row['style_key']])->first();
                if ($existing) {
                    continue;
                }
                $entity = $table->newEntity([
                    'style_key'   => $row['style_key'],
                    'css_content' => $row['css_content'] ?? '',
                ], ['accessibleFields' => ['*' => true], 'validate' => false]);
                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('SiteStylesSeed: could not seed site_style ' .
                        $row['style_key'] . ': ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
