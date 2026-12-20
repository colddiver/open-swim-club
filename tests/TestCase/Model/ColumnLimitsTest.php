<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model;

use App\Test\TestCase\AppTestCase;
use Cake\ORM\TableRegistry;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What a column cannot hold is an error on its field. It was an exception from the database, and a 500.
 */
class ColumnLimitsTest extends AppTestCase
{
    /** @return array<string, array{string, string, mixed}> */
    public static function tooBig(): array
    {
        return [
            'text too long' => ['StoreOrderStatuses', 'code', str_repeat('é', 400)],
            'a whole number too big' => ['SwimCourses', 'distance', 99999999999],
            'one too small' => ['SwimCourses', 'distance', -99999999999],
            'an amount too big' => ['StoreProducts', 'base_price', '99999999999999.00'],
        ];
    }

    #[DataProvider('tooBig')]
    public function testItIsRefusedOnItsField(string $table, string $field, mixed $value): void
    {
        $table = TableRegistry::getTableLocator()->get($table);
        $row = $table->newEmptyEntity();
        $row->set($field, $value, ['guard' => false]);

        $this->assertFalse($table->save($row));
        $this->assertArrayHasKey('columnLimit', $row->getError($field));
    }

    public function testWhatJustFitsIsSaved(): void
    {
        $table = TableRegistry::getTableLocator()->get('StoreOrderStatuses');
        $length = (int)$table->getSchema()->getColumn('code')['length'];
        // Counted in characters, as the database does, not in bytes.
        $row = $table->newEmptyEntity();
        $row->set('code', str_repeat('é', $length), ['guard' => false]);

        $this->assertNotFalse($table->save($row), (string)json_encode($row->getErrors()));
        $table->deleteOrFail($row);
    }
}
