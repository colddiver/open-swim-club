<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model;

use App\Test\TestCase\AppTestCase;
use Cake\Core\App;
use Cake\ORM\TableRegistry;
use ReflectionClass;

/**
 * Every mass-assignable foreign key must be a column that exists.
 *
 * `$_accessible` is a whitelist, not a permission check, and it fails in the worst order: a key
 * the whitelist does not list is dropped from newEntity() in silence, the INSERT goes out without
 * the column, and MySQL rejects it for having no default. A bare 500, for everybody, including
 * superusers -- and nothing in the code reads wrong.
 *
 * The schema refactor renamed several foreign keys (`practice_id` to `season_practice_id`,
 * `award_id` to `club_award_id`) and left the whitelists on the old names, so adding a guest to a
 * practice died while adding a registered swimmer worked: different table, different entity. Five
 * entities had it. This is the cheap check that says so.
 */
class AccessibleFieldsTest extends AppTestCase
{
    /**
     * A key ending in `_id` set to true must name a real column.
     *
     * `=> false` is fine at any time: blocking a field that does not exist costs nothing, and two
     * entities block `season_id` deliberately because it is a documented virtual property.
     * Association property names (`user`, `season`) are not columns and are skipped.
     */
    public function testEveryAccessibleForeignKeyIsARealColumn(): void
    {
        $problems = [];

        foreach ($this->tableClasses() as $alias) {
            $table = TableRegistry::getTableLocator()->get($alias);
            $entityClass = $table->getEntityClass();
            if (!class_exists($entityClass)) {
                continue;
            }

            $accessible = (new ReflectionClass($entityClass))
                ->getDefaultProperties()['_accessible'] ?? [];
            $columns = $table->getSchema()->columns();

            foreach ($accessible as $field => $allowed) {
                if ($allowed !== true || !str_ends_with((string)$field, '_id')) {
                    continue;
                }
                if (!in_array($field, $columns, true)) {
                    $problems[] = sprintf(
                        '%s: %s is accessible but %s has no such column',
                        $entityClass,
                        $field,
                        $table->getTable(),
                    );
                }
            }
        }

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    /** Every table class in the application, by alias. */
    private function tableClasses(): array
    {
        $aliases = [];
        foreach (glob(APP . 'Model' . DS . 'Table' . DS . '*Table.php') ?: [] as $path) {
            $alias = basename($path, 'Table.php');
            if (App::className($alias, 'Model/Table', 'Table')) {
                $aliases[] = $alias;
            }
        }
        sort($aliases);

        return $aliases;
    }
}
