<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed the built-in payment methods (Cash, Cheque, PayPal, Interac e-Transfer,
 * Stripe, Staff Payment) for fresh installs. Legacy-imported installs already
 * have these rows; the AddCodeAndSystemFlagToPaymentTypes migration backfills
 * their code/is_system_type instead.
 *
 * Translated names go to content_translations; id / code / is_system_type are
 * physical columns. Idempotent: skips entirely once any payment type exists.
 */
class PaymentTypesSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('PaymentTypes');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('payment_types');
        $this->withoutWhoDidIt('PaymentTypes', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEmptyEntity();
                $entity->set('id', $row['id']);
                $entity->set('code', $row['code']);
                $entity->set('is_system_type', (bool)$row['is_system_type']);

                $translations = $this->buildTranslations($row, ['name']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('PaymentTypesSeed: could not seed payment type "' .
                        ($row['code'] ?? '?') . '": ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
