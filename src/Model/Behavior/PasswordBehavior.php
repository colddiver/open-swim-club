<?php
declare(strict_types=1);

namespace App\Model\Behavior;

use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use CakeDC\Users\Exception\UserNotActiveException;
use CakeDC\Users\Model\Behavior\PasswordBehavior as BasePasswordBehavior;

/**
 * Extends the CakeDC PasswordBehavior to qualify column names with the table
 * alias in the lookup query. Without this, the self-join added by the WhoDidIt
 * behavior causes "Column 'username' in WHERE is ambiguous" errors.
 */
class PasswordBehavior extends BasePasswordBehavior
{
    /**
     * No link of any kind for an account the club switched off: one to confirm its address would
     * switch it on again.
     *
     * @inheritDoc
     */
    public function resetToken($reference, array $options = []): ?EntityInterface
    {
        if ($reference && $this->_getUser($reference)?->get('deactivated_at') !== null) {
            throw new UserNotActiveException('The club switched this account off.'); // for the log
        }

        return parent::resetToken($reference, $options);
    }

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
