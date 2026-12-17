<?php
declare(strict_types=1);

namespace App\Model\Behavior;

use Cake\Datasource\EntityInterface;
use CakeDC\Users\Exception\TokenExpiredException;
use CakeDC\Users\Exception\UserNotFoundException;
use CakeDC\Users\Model\Behavior\RegisterBehavior as BaseRegisterBehavior;

/**
 * Extends the CakeDC RegisterBehavior to qualify the token column with the
 * table alias in the lookup query. Without this, the self-join added by the
 * WhoDidIt behavior causes "Column 'token' in WHERE is ambiguous" errors.
 */
class RegisterBehavior extends BaseRegisterBehavior
{
    /**
     * @inheritDoc
     */
    public function validate($token, $callback = null)
    {
        $alias = $this->_table->getAlias();

        $user = $token ? $this->_table->find()
            ->select(['token_expires', 'id', 'active', 'deactivated_at', 'token'])
            ->where(["{$alias}.token" => $token])
            ->first() : null;

        if (empty($user)) {
            throw new UserNotFoundException(__d('cake_d_c/users', 'User not found for the given token and email.'));
        }
        if ($user->tokenExpired()) {
            throw new TokenExpiredException(__d('cake_d_c/users', 'Token has already expired user with no token'));
        }
        if (!method_exists($this, (string)$callback)) {
            return $user;
        }

        return $this->_table->getBehavior('Register')->{$callback}($user);
    }

    /**
     * A confirmation link switches on an account that was waiting for it, not one the club switched
     * off since.
     *
     * @inheritDoc
     */
    public function activateUser(EntityInterface $user)
    {
        if ($user->get('deactivated_at') !== null) {
            throw new UserNotFoundException(__d('cake_d_c/users', 'User not found for the given token and email.'));
        }

        return parent::activateUser($user);
    }
}
