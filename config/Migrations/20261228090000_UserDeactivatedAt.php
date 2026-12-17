<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * When the club switched an account off.
 *
 * `active` is false both for an account whose address was never confirmed and for one the club
 * switched off, and nothing told them apart: whoever was switched off could ask for the confirmation
 * email again and be back in.
 *
 * The accounts that are off today are sorted by what is known of them. One that was ever activated
 * or signed in was switched off. So was one with neither a confirmation link outstanding nor a
 * sign-up left to finish: it did not come from the sign-up form. The rest are still waiting. The
 * date is the account's last change, the nearest thing recorded.
 */
class UserDeactivatedAt extends BaseMigration
{
    public function up(): void
    {
        $this->table('users')
            ->addColumn('deactivated_at', 'datetime', [
                'default' => null,
                'null' => true,
                'after' => 'active',
                'comment' => 'When the club switched the account off (UTC); null if it is on, or never confirmed.',
            ])
            ->update();

        $query = $this->getUpdateBuilder();
        $query->update('users')
            ->set($query->expr('deactivated_at = modified'))
            ->where([
                'active' => 0,
                'OR' => [
                    'activation_date IS NOT' => null,
                    'last_login IS NOT' => null,
                    'AND' => [
                        'token IS' => null,
                        'OR' => [
                            'additional_data IS' => null,
                            'additional_data NOT LIKE' => '%"needs_profile"%',
                        ],
                    ],
                ],
            ])
            ->execute();
    }

    public function down(): void
    {
        $this->table('users')->removeColumn('deactivated_at')->update();
    }
}
