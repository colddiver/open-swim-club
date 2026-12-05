<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed the club's expense categories for fresh installs.
 *
 * These had no seed at all, which meant a fresh install reached the finances
 * screens with an empty required dropdown and no way to record anything.
 * Legacy-imported installs already hold the rows; the GiveExpenseTypesAStableCode
 * migration backfills their codes instead, and explicit ids keep both routes
 * agreeing about which category is which.
 *
 * Idempotent: skips entirely once any expense type exists.
 */
class ClubExpenseTypesSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('ClubExpenseTypes');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('club_expense_types');
        $this->withoutWhoDidIt('ClubExpenseTypes', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEmptyEntity();
                $entity->set('id', $row['id']);
                $entity->set('code', $row['code']);

                $translations = $this->buildTranslations($row, ['name']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('ClubExpenseTypesSeed: could not seed "' . ($row['code'] ?? '?') .
                        '": ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
