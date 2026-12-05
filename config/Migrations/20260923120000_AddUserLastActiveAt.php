<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * When an account last did anything, to the minute.
 *
 * A deployment restarts the application under whoever is using it, and the pre-deploy check that
 * was meant to notice them read a sessions directory PHP never wrote to -- so it had always seen
 * nobody. Session files could not have answered the question anyway: most of them belong to
 * anonymous visitors, and nothing on the outside of one says whether somebody signed in.
 *
 * This column is what `App\Middleware\ActivityStampMiddleware` writes, at most once a minute per
 * account, and what `GET /feedback/api/activity` counts. It is an instant, stored UTC -- see
 * `$instantColumns` in config/bootstrap.php.
 *
 * Nullable with no back-fill: an account nobody has used since this shipped has no answer, which
 * is the truth. Indexed because the only question ever asked of it is a range.
 */
class AddUserLastActiveAt extends BaseMigration
{
    public function up(): void
    {
        $this->table('users')
            ->addColumn('last_active_at', 'datetime', [
                'null' => true,
                'default' => null,
                'comment' => 'UTC. Last authenticated request, throttled to one write a minute.',
            ])
            ->addIndex(['last_active_at'], ['name' => 'idx_users_last_active_at'])
            ->update();
    }

    public function down(): void
    {
        $this->table('users')
            ->removeIndexByName('idx_users_last_active_at')
            ->removeColumn('last_active_at')
            ->update();
    }
}
