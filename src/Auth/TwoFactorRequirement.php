<?php
declare(strict_types=1);

namespace App\Auth;

use Cake\Core\Configure;
use CakeDC\Auth\Authentication\OneTimePasswordAuthenticationCheckerInterface;

/**
 * Who has to pass a second factor (audit finding F10).
 *
 * The superuser can run arbitrary SQL, restore a backup, reset the site and sign in as anyone; an
 * administrator or a club executive can create accounts, change roles and replace the payment
 * credentials. A password alone is too little for that, so TOTP is **mandatory** for all of them
 * (App\Auth\Staff) -- they are walked through enrolling on their next sign-in and cannot reach
 * admin functions until they have.
 *
 * An ordinary member is not required to, but **may opt in** from their profile. Once they have
 * enrolled -- a verified shared secret on their account -- they are challenged like anyone else;
 * until then they sign in with a password as before. So for a member the question "is it required"
 * is simply "have they turned it on", which `secret_verified` already records.
 *
 * The whole feature still hangs off `OneTimePasswordAuthenticator.login`: set that to false and
 * nobody is challenged, which is the switch to reach for if TOTP ever needs turning off in a hurry.
 */
class TwoFactorRequirement implements OneTimePasswordAuthenticationCheckerInterface
{
    public function isEnabled(): bool
    {
        return Configure::read('OneTimePasswordAuthenticator.login') !== false;
    }

    /**
     * @param array<string, mixed>|null $user The authenticating user's data.
     */
    public function isRequired(?array $user = null): bool
    {
        if (empty($user) || !$this->isEnabled()) {
            return false;
        }

        // Mandatory for everyone who can reach the admin area (Staff), executives included. True
        // even before they enrol, which is what forces the enrolment: the login flow sends a
        // required user with no verified secret to the QR-code step rather than letting them in.
        if (Staff::is($user)) {
            return true;
        }

        // A member is challenged only once they have chosen to enrol.
        return !empty($user['secret_verified']);
    }
}
