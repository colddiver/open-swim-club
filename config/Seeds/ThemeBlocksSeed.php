<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed CMS theme blocks. Idempotent per-row on block_name.
 */
class ThemeBlocksSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('CmsThemeBlocks');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('theme_blocks');
        $this->withoutWhoDidIt('CmsThemeBlocks', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $existing = $table->find()
                    ->where(['block_name' => $row['block_name']])->first();
                if ($existing) {
                    continue;
                }
                $entity = $table->newEntity([
                    'block_name'   => $row['block_name'],
                    'label'        => $row['label']        ?? null,
                    'description'  => $row['description']  ?? null,
                    'block_html'   => $row['block_html']   ?? null,
                    'default_html' => $row['default_html'] ?? $row['block_html'] ?? null,
                ], ['accessibleFields' => ['*' => true], 'validate' => false]);
                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('ThemeBlocksSeed: could not seed theme_block ' .
                        $row['block_name'] . ': ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
