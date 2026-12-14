<?php
declare(strict_types=1);

namespace App\Auth;

use App\Model\Entity\User;
use ArrayAccess;
use Authentication\IdentityInterface;
use Cake\ORM\TableRegistry;

/**
 * Who can reach the admin area: superusers and the club's executives, as
 * `config/permissions.php` grants it.
 *
 * One answer for everything that treats them differently from members: they must use two-factor
 * (TwoFactorRequirement), they are never remembered by cookie (StaffAwareCookieAuthenticator), and
 * the screens tell them so. Executives were left out of the two-factor rule while the admin area,
 * Site Settings and its payment credentials included, was open to them.
 */
final class Staff
{
    /**
     * @param mixed $identity A User entity, an authentication identity, or the user data an
     *   authenticator holds (an array with at least `id`).
     */
    public static function is(mixed $identity): bool
    {
        if ($identity instanceof IdentityInterface) {
            $identity = $identity->getOriginalData();
        }
        if (!is_array($identity) && !$identity instanceof ArrayAccess) {
            return false;
        }
        if (!empty($identity['is_superuser']) || ($identity['role'] ?? null) === 'superuser') {
            return true;
        }
        if ($identity instanceof User) {
            return $identity->is_executive;
        }

        // User data as an authenticator holds it: whether they sit on the committee is not in it.
        $id = $identity['id'] ?? null;
        if ($id === null || $id === '') {
            return false;
        }
        $user = TableRegistry::getTableLocator()->get('Users')->find()
            ->where(['Users.id' => $id])
            ->first();

        return $user instanceof User && $user->is_executive;
    }
}
