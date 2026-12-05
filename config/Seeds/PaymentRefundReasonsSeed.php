<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed the reasons a refund can carry, on a fresh install.
 *
 * Idempotent: skips entirely once any reason exists, so a legacy-imported
 * install keeps the rows its migration created.
 */
class PaymentRefundReasonsSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('PaymentRefundReasons');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('payment_refund_reasons');
        $this->withoutWhoDidIt('PaymentRefundReasons', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEmptyEntity();
                $entity->set('id', $row['id']);
                $entity->set('code', $row['code']);

                $translations = $this->buildTranslations($row, ['name']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('PaymentRefundReasonsSeed: could not seed "' . ($row['code'] ?? '?') .
                        '": ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
