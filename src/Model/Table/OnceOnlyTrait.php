<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Database\Exception\QueryException;
use Cake\Datasource\EntityInterface;
use PDOException;
use Throwable;

/**
 * For a table whose rows are unique by a key in the database. Two requests at once both find nothing
 * there and both insert, and the key refuses the second: that is an answer, the same as a rule's, and
 * not a crash. save() returns false, with the error on the field onceOnlyField() names.
 */
trait OnceOnlyTrait
{
    /** What MariaDB calls a duplicate key. */
    private const DUPLICATE = 1062;

    /**
     * @param array<string, mixed> $options
     */
    public function save(EntityInterface $entity, array $options = []): EntityInterface|false
    {
        try {
            return parent::save($entity, $options);
        } catch (Throwable $e) {
            $cause = $e instanceof QueryException ? $e->getPrevious() : null;
            if (!$cause instanceof PDOException || (int)($cause->errorInfo[1] ?? 0) !== self::DUPLICATE) {
                throw $e;
            }
            $entity->setError($this->onceOnlyField($cause->getMessage()), [
                '_isUnique' => __d('cake', 'This value is already in use'),
            ]);

            return false;
        }
    }

    /** The field to put the error on, from the database's message, which names the key. */
    abstract protected function onceOnlyField(string $message): string;
}
