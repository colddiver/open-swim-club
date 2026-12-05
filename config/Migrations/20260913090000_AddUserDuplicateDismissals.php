<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Pairs of accounts somebody has looked at and decided are two different people.
 *
 * The duplicate finder works from data rather than from a record of decisions, so without this it
 * would suggest the same pair every time anybody opened the screen. Four of the pairs it finds on
 * this club's data are couples sharing an email address -- they will never stop matching, and the
 * only useful answer is for a human to say so once.
 *
 * The pair is stored with the smaller id first so that (a, b) and (b, a) cannot both be recorded,
 * which the unique index then enforces.
 */
class AddUserDuplicateDismissals extends BaseMigration
{
    public function up(): void
    {
        $this->table('user_duplicate_dismissals')
            ->addColumn('user_a_id', 'char', ['limit' => 36, 'null' => false])
            ->addColumn('user_b_id', 'char', ['limit' => 36, 'null' => false])
            ->addColumn('note', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('created', 'datetime', ['null' => true])
            ->addColumn('created_by', 'char', ['limit' => 36, 'null' => true])
            ->addIndex(['user_a_id', 'user_b_id'], ['unique' => true, 'name' => 'uq_user_duplicate_pair'])
            ->create();
    }

    public function down(): void
    {
        $this->table('user_duplicate_dismissals')->drop()->save();
    }
}
