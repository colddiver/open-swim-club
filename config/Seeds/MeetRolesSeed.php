<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed standard meet_roles with translated name.
 * Idempotent: skips entirely once any role exists.
 */
class MeetRolesSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('MeetRoles');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('meet_roles');
        $this->withoutWhoDidIt('MeetRoles', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEntity([
                    'id'               => (int)$row['id'],
                    'is_core_official' => (bool)($row['is_core_official'] ?? false),
                    'number_required'  => (int)($row['number_required'] ?? 1),
                    'per_session'      => (bool)($row['per_session'] ?? true),
                    'per_pool_lane'    => (bool)($row['per_pool_lane'] ?? false),
                ], ['accessibleFields' => ['*' => true], 'validate' => false]);
                $entity->setNew(true); // force INSERT with explicit id

                $translations = $this->buildTranslations($row, ['name', 'description']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('MeetRolesSeed: could not seed role ' .
                        ($row['en_name'] ?? $row['id']) . ': ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
