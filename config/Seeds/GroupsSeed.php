<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed user groups (Admin = 1, User = 2) with translated name + description.
 *
 * Row order determines the auto-increment id; SetupController::_createAdminUser()
 * expects the admin group at id = 1.
 *
 * Idempotent: skips entirely once any group exists.
 */
class GroupsSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('Groups');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('groups');
        $this->withoutWhoDidIt('Groups', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $entity = $table->newEmptyEntity();
                $translations = $this->buildTranslations($row, ['name', 'description']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }
                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('GroupsSeed: could not seed group: ' .
                        json_encode($entity->getErrors()));
                }
            }
        });
    }
}
