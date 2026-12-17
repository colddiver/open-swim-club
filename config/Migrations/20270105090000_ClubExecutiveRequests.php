<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Who sits on the committee decides who can open the admin area, so an executive asks for somebody to be
 * added or removed, and a superuser decides.
 */
class ClubExecutiveRequests extends BaseMigration
{
    public function change(): void
    {
        $this->table('club_executive_requests', ['id' => false, 'primary_key' => ['id']])
            ->addColumn('id', 'integer', ['autoIncrement' => true, 'null' => false, 'signed' => false])
            ->addColumn('season_id', 'integer', ['null' => false, 'signed' => false])
            ->addColumn('user_id', 'uuid', ['null' => false, 'comment' => 'who would be added or removed'])
            ->addColumn('club_executive_role_id', 'integer', ['null' => false, 'signed' => false])
            ->addColumn('wants', 'string', ['limit' => 10, 'null' => false, 'comment' => 'add | remove'])
            ->addColumn('status', 'string', [
                'limit' => 10, 'null' => false, 'default' => 'pending',
                'comment' => 'pending | approved | refused | withdrawn',
            ])
            // 1 while it waits and null after: the key then allows one waiting and any number decided.
            ->addColumn('waiting', 'boolean', ['null' => true, 'default' => true])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('created_by', 'uuid', ['null' => true, 'default' => null, 'comment' => 'who asked'])
            ->addColumn('decided_at', 'datetime', ['null' => true, 'default' => null, 'comment' => 'UTC'])
            ->addColumn('decided_by', 'uuid', ['null' => true, 'default' => null])
            ->addIndex(
                ['season_id', 'user_id', 'club_executive_role_id', 'waiting'],
                ['name' => 'idx_one_waiting', 'unique' => true],
            )
            ->addIndex(['status'], ['name' => 'idx_status'])
            ->addIndex(['user_id'], ['name' => 'idx_user_id'])
            ->addIndex(['club_executive_role_id'], ['name' => 'idx_role_id'])
            ->addForeignKey('season_id', 'seasons', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey(
                'club_executive_role_id',
                'club_executive_roles',
                'id',
                ['delete' => 'CASCADE', 'update' => 'CASCADE'],
            )
            ->create();
    }
}
