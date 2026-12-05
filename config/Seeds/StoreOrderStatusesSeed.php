<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed the store order statuses for fresh installs.
 *
 * These had no seed, and the manager screens depend on them: without
 * `fulfilled` and `cancelled` the Active tab shows every order ever placed and
 * the Fulfilled tab shows none. Ids match what a legacy-imported install ends up
 * with, so both routes agree, though nothing reads them by id any more.
 *
 * Idempotent: skips entirely once any status exists.
 */
class StoreOrderStatusesSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('StoreOrderStatuses');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('store_order_statuses');
        $this->withoutWhoDidIt('StoreOrderStatuses', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEmptyEntity();
                $entity->set('id', $row['id']);
                $entity->set('code', $row['code']);
                $entity->set('display_order', $row['display_order']);
                $entity->set('applies_to_individual_orders', true);
                $entity->set('applies_to_group_orders', true);

                $translations = $this->buildTranslations($row, ['name']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('StoreOrderStatusesSeed: could not seed "' . ($row['code'] ?? '?') .
                        '": ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
