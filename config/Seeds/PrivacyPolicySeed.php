<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed the default club privacy policy with translated description.
 *
 * Idempotent: skips entirely once any privacy policy exists.
 */
class PrivacyPolicySeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('ClubPrivacyPolicies');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('privacy_policy');
        $this->withoutWhoDidIt('ClubPrivacyPolicies', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEmptyEntity();
                $translations = $this->buildTranslations($row, ['description']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }
                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('PrivacyPolicySeed: could not seed privacy_policy: ' .
                        json_encode($entity->getErrors()));
                }
            }
        });
    }
}
