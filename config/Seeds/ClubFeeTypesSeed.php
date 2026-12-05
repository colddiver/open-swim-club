<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed what a governing body charges the club for, on a fresh install.
 *
 * The season's finance tab counts governing-body costs by asking these what
 * they apply to, so an install without them reports a club that owes nothing.
 *
 * Idempotent: skips entirely once any fee type exists.
 */
class ClubFeeTypesSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('ClubFeeTypes');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('club_fee_types');
        $this->withoutWhoDidIt('ClubFeeTypes', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEmptyEntity();
                foreach (['id', 'code', 'applies_to', 'is_governing_body_fee'] as $field) {
                    $entity->set($field, $row[$field]);
                }

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('ClubFeeTypesSeed: could not seed "' . ($row['code'] ?? '?') .
                        '": ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
