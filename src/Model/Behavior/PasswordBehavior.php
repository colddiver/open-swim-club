<?php
declare(strict_types=1);

namespace App\Model\Behavior;

use Cake\Core\Configure;
use CakeDC\Users\Model\Behavior\PasswordBehavior as BasePasswordBehavior;

/**
 * Extends the CakeDC PasswordBehavior to qualify column names with the table
 * alias in the lookup query. Without this, the self-join added by the WhoDidIt
 * behavior causes "Column 'username' in WHERE is ambiguous" errors.
 */
class PasswordBehavior extends BasePasswordBehavior
{
    /**
     * @inheritDoc
     */
    protected function _getUser($reference)
    {
        $findWith = (array)Configure::read('Users.PasswordReset.findWith', ['username', 'email']);
        $schema   = $this->_table->getSchema();
        $alias    = $this->_table->getAlias();
        $orConditions = [];

        foreach ($findWith as $field) {
            if ($schema->hasColumn($field)) {
                // Qualify with the table alias to avoid ambiguity when the
                // users table is self-joined (e.g. WhoDidIt created_by / modified_by).
                $orConditions["{$alias}.{$field}"] = $reference;
            }
        }

        if (empty($orConditions)) {
            return null;
        }

        return $this->_table->find()
            ->where(['OR' => $orConditions])
            ->first();
    }
}
