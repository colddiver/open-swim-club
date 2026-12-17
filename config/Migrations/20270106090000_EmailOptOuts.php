<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The addresses that asked not to get the club's newsletters and announcements. Kept by address and
 * not by account: a meet's guests and volunteers have none, and get them too.
 */
class EmailOptOuts extends BaseMigration
{
    public function change(): void
    {
        $this->table('email_opt_outs')
            ->addColumn('email', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['email'], ['name' => 'idx_email', 'unique' => true])
            ->create();
    }
}
