<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed starter season_rebate_rules. Resolves each rule's rebate_type_code to a
 * seeded season_rebate_type id, so it must run after SeasonRebateTypesSeed.
 *
 * Idempotent: skips entirely once any rule exists.
 */
class SeasonRebateRulesSeed extends AppSeed
{
    /**
     * @return string[]
     */
    public function getDependencies(): array
    {
        return ['SeasonRebateTypesSeed'];
    }

    public function run(): void
    {
        $rules = $this->ormTable('SeasonRebateRules');
        if ($rules->find()->count() > 0) {
            return;
        }

        $types = $this->ormTable('SeasonRebateTypes')
            ->find()->select(['id', 'code'])->all()
            ->indexBy('code')->toArray();

        $rows = $this->loadData('season_rebate_rules');
        $this->withoutWhoDidIt('SeasonRebateRules', function ($rules) use ($rows, $types): void {
            foreach ($rows as $row) {
                $type = $types[$row['rebate_type_code']] ?? null;
                if (!$type) {
                    Log::warning('SeasonRebateRulesSeed: unknown rebate_type_code "' .
                        $row['rebate_type_code'] . '", skipping rule.');
                    continue;
                }

                $entity = $rules->newEmptyEntity();
                $entity->set('season_rebate_type_id', $type->id);
                $entity->set('season_id', $row['season_id']);
                $entity->set('min_family_members', $row['min_family_members']);
                $entity->set('min_age', $row['min_age']);
                $entity->set('max_age', $row['max_age']);
                $entity->set('requires_student_status', $row['requires_student_status']);
                $entity->set('requires_senior_status', $row['requires_senior_status']);

                if (!$rules->save($entity, ['checkRules' => false])) {
                    Log::warning('SeasonRebateRulesSeed: could not seed rule for "' .
                        $row['rebate_type_code'] . '": ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
