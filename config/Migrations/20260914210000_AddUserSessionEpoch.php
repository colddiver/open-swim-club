<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * A stamp that changes when an account's password changes (audit finding F18).
 *
 * Every signed-in session records the value it saw at sign-in; when a password is changed the
 * account's stamp is moved on, and any session still carrying the old one is signed out on its next
 * request. That is what makes "I changed my password" also mean "and everywhere I was signed in is
 * now signed out" -- the point of changing it after a device is lost or a shared machine forgotten.
 *
 * Nullable-free with a default of 0 so it applies cleanly to every existing row without a
 * back-fill: an untouched account reads 0, a session that predates this column stamps 0 to match,
 * and the first password change moves both on together.
 */
class AddUserSessionEpoch extends BaseMigration
{
    public function up(): void
    {
        $this->table('users')
            ->addColumn('session_epoch', 'integer', [
                'default' => 0,
                'null' => false,
                'signed' => false,
                'comment' => 'Bumped on password change; sessions carrying an older value are signed out.',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('users')->removeColumn('session_epoch')->update();
    }
}
