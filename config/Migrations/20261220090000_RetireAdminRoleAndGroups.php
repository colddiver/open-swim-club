<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Retire the `admin` role and the account groups.
 *
 * Who can do what now comes from two places only: the superuser flag on the account, and club
 * data (a seat on the committee, a coaching assignment, a registration). The `admin` role gave what
 * a committee seat gives, the whole admin area, but it was set by hand and never ended. Groups
 * decided nothing at all: nothing read them.
 *
 * An account that held the admin role becomes an ordinary user. Its holders are listed when this
 * runs: a superuser can give each one a seat on the committee (Season Management → the season →
 * Committee) or the superuser flag. A superuser who also carried the role keeps everything.
 */
class RetireAdminRoleAndGroups extends BaseMigration
{
    public function up(): void
    {
        $admins = $this->getQueryBuilder('select')
            ->select(['username', 'email'])
            ->from('users')
            ->where(['role' => 'admin', 'is_superuser' => false])
            ->execute()
            ->fetchAll('assoc');
        foreach ($admins as $admin) {
            $this->getIo()?->warning(sprintf(
                'No longer an administrator: %s (%s). Give them a committee seat or the superuser '
                . 'flag if they still need the admin area.',
                $admin['username'],
                $admin['email'],
            ));
        }
        $this->getQueryBuilder('update')->update('users')
            ->set('role', 'user')
            ->where(['role' => 'admin'])
            ->execute();

        $users = $this->table('users');
        if ($users->hasForeignKey('group_id')) {
            $users->dropForeignKey('group_id')->update();
        }
        if ($users->hasIndex('group_id')) {
            $users->removeIndex(['group_id'])->update();
        }
        if ($users->hasColumn('group_id')) {
            $users->removeColumn('group_id')->update();
        }

        $this->getQueryBuilder('delete')->delete('content_translations')
            ->where(['model' => 'Groups'])
            ->execute();
        if ($this->hasTable('groups')) {
            $this->table('groups')->drop()->save();
        }
    }

    /**
     * Puts the table and the column back, empty: which accounts held the admin role is not
     * recorded anywhere to restore.
     */
    public function down(): void
    {
        $this->table('groups')
            ->addColumn('created', 'datetime', ['default' => null, 'null' => true])
            ->addColumn('created_by', 'uuid', ['default' => null, 'null' => true])
            ->addColumn('modified', 'datetime', ['default' => null, 'null' => true])
            ->addColumn('modified_by', 'uuid', ['default' => null, 'null' => true])
            ->create();

        $this->table('users')
            ->addColumn('group_id', 'integer', [
                'default' => null, 'null' => true, 'signed' => false, 'after' => 'token_send_requested',
            ])
            ->update();
    }
}
