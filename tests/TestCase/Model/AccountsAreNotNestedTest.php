<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Plugin;
use Cake\ORM\TableRegistry;

/**
 * No record lets a form write the account it points at.
 *
 * patchEntity() marshals every association a table has unless told otherwise, so an entity that
 * lists `'user' => true` in `$_accessible` takes a posted `user[password]` and saves it on the
 * account. `user_id` is what a form needs.
 *
 * This keeps a form from creating an account. One already loaded with the record is written before
 * the entity is asked, so a form that loads the person also passes `'associated' => []`; see
 * AccountTakeoverTest for the coach form, which did that to superusers.
 */
class AccountsAreNotNestedTest extends AppTestCase
{
    /** No entity class of their own, so nothing to guard; the swim-time import writes them, no form does. */
    private const WRITTEN_BY_CODE = ['UserImportSessions', 'UserSwimServices'];

    public function testNoAssociationWithAccountsIsAssignable(): void
    {
        $open = [];
        $checked = 0;
        foreach ($this->tables() as $alias) {
            if (in_array($alias, self::WRITTEN_BY_CODE, true)) {
                continue;
            }
            $table = TableRegistry::getTableLocator()->get($alias);
            $entity = $table->newEmptyEntity();
            foreach ($table->associations() as $association) {
                // The plugin's own, which only resolves from the plugin's Users table.
                if ($association->getName() === 'SocialAccounts') {
                    continue;
                }
                if ($association->getTarget()->getTable() !== 'users') {
                    continue;
                }
                $checked++;
                if ($entity->isAccessible($association->getProperty())) {
                    $open[] = $alias . ' → ' . $association->getProperty();
                }
            }
        }

        $this->assertGreaterThan(50, $checked);
        $this->assertSame([], $open, 'A form for these records can rewrite or create an account. Make the property false.');
    }

    /**
     * @return list<string>
     */
    private function tables(): array
    {
        $aliases = [];
        foreach (['' => APP, 'Feedback.' => Plugin::classPath('Feedback'), 'HereGeocoding.' => Plugin::classPath('HereGeocoding')] as $plugin => $path) {
            foreach ((array)glob($path . 'Model' . DS . 'Table' . DS . '*Table.php') as $file) {
                $aliases[] = $plugin . basename((string)$file, 'Table.php');
            }
        }

        return $aliases;
    }
}
