<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed the reasons stock is allowed to move for, on a fresh install.
 *
 * The application looks these up by code and gives up quietly when one is
 * missing -- a sale then goes unrecorded -- so a fresh install needs them all.
 * A legacy-imported install already holds the two the old site had; the
 * NameInventoryMovementReasons and ReserveStockForPendingOrders migrations add
 * the rest, and this seed skips out of the way once any row exists.
 */
class StoreInventoryMovementReasonsSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('StoreInventoryMovementReasons');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('store_inventory_movement_reasons');
        $this->withoutWhoDidIt('StoreInventoryMovementReasons', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEmptyEntity();
                $entity->set('code', $row['code']);

                $translations = $this->buildTranslations($row, ['name']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('StoreInventoryMovementReasonsSeed: could not seed "' . ($row['code'] ?? '?') .
                        '": ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
