<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use App\Model\Table\StoreOrderStatusesTable;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;

/**
 * The order statuses, asked for every time. The real table remembers each code's id for the life of
 * the process, and an earlier test in the run may have asked while there were none.
 */
class UncachedOrderStatuses extends StoreOrderStatusesTable
{
    /** In place of the real one, for one test. */
    public static function install(): void
    {
        TableRegistry::getTableLocator()->set('StoreOrderStatuses', new self([
            'alias' => 'StoreOrderStatuses',
            'table' => 'store_order_statuses',
            'connection' => ConnectionManager::get('test'),
        ]));
    }

    public function idForCode(string $code): ?int
    {
        return $this->find()->where(['StoreOrderStatuses.code' => $code])->first()?->id;
    }
}
