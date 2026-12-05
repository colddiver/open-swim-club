<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed a starter catalogue of season rebate types (family / multi-swimmer,
 * mid-season join, club executive, mid-season cancellation credit).
 *
 * Translated name/notes are written to content_translations via TranslateBehavior;
 * code / is_percentage / amount / max_amount are physical columns.
 *
 * Idempotent: skips entirely once any rebate type exists, so re-runs and
 * admin-created types are never disturbed.
 */
class SeasonRebateTypesSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('SeasonRebateTypes');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('season_rebate_types');
        $this->withoutWhoDidIt('SeasonRebateTypes', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEmptyEntity();
                $entity->set('code', $row['code']);
                $entity->set('is_percentage', (bool)$row['is_percentage']);
                $entity->set('amount', $row['amount']);
                $entity->set('max_amount', $row['max_amount'] ?? null);

                $translations = $this->buildTranslations($row, ['name', 'notes']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('SeasonRebateTypesSeed: could not seed rebate type "' .
                        ($row['code'] ?? '?') . '": ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
