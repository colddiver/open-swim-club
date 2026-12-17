<?php
declare(strict_types=1);

namespace App\Auth;

use App\Model\Entity\User;
use ArrayAccess;
use Authentication\IdentityInterface;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;

/**
 * Who somebody is to the club, for everything that treats them differently: a superuser, somebody the
 * admin area admits, or somebody who leads practices. Asked here and nowhere else; which seasons a
 * coach or an executive counts for is `ClubRoles`.
 *
 * Whoever can reach the admin area must use two-factor (TwoFactorRequirement), is never remembered by
 * cookie (StaffAwareCookieAuthenticator), and is told so by the screens. Executives were left out of the
 * two-factor rule while the admin area, Site Settings and its payment credentials included, was open to
 * them.
 */
final class Staff
{
    /**
     * Who can reach the admin area: superusers and the club's executives, as `config/permissions.php`
     * grants it.
     *
     * @param mixed $identity A User entity, an authentication identity, or the user data an
     *   authenticator holds (an array with at least `id`).
     */
    public static function is(mixed $identity): bool
    {
        return self::isSuperuser($identity) || self::has($identity, 'is_executive');
    }

    /**
     * A superuser owns the site: its settings, its security, and who the executives are.
     *
     * The flag is what says so. CakeDC's add-superuser command and "view as" write the role as well.
     */
    public static function isSuperuser(mixed $identity): bool
    {
        $user = self::unwrap($identity);

        return !empty($user['is_superuser']) || ($user['role'] ?? null) === 'superuser';
    }

    /**
     * Who leads: coaches, executives and superusers. They take attendance, enter times at any hour and
     * look after a practice's photographs.
     */
    public static function leads(mixed $identity): bool
    {
        return self::is($identity) || self::has($identity, 'is_coach');
    }

    /**
     * What the club's data says about them. It is worked out by the entity, so data as an authenticator
     * holds it is looked up first.
     */
    private static function has(mixed $identity, string $property): bool
    {
        $user = self::unwrap($identity);
        if ($user instanceof EntityInterface) {
            return (bool)$user->get($property);
        }
        $id = $user['id'] ?? null;
        if ($id === null || $id === '') {
            return false;
        }
        $found = TableRegistry::getTableLocator()->get('Users')->find()->where(['Users.id' => $id])->first();

        return $found instanceof User && (bool)$found->get($property);
    }

    /**
     * @return \Cake\Datasource\EntityInterface|\ArrayAccess<string, mixed>|array<string, mixed>
     */
    private static function unwrap(mixed $identity): mixed
    {
        if ($identity instanceof IdentityInterface) {
            $identity = $identity->getOriginalData();
        }

        return is_array($identity) || $identity instanceof ArrayAccess ? $identity : [];
    }
}
