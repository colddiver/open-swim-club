<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * `audit_logs`, brought into line with what dereuromark/cakephp-audit-stash writes.
 *
 * lorenzo/audit-stash was abandoned; its maintained successor keeps the namespace and the
 * behaviour but its table persister writes three things differently, and it saves only the
 * columns the table has -- so a missing one is dropped in silence, and `transaction` (NOT NULL)
 * would refuse every row:
 *
 *  - `transaction` is now `transaction_key`, upstream's rename to get off a reserved word (its
 *    index, `idx_audit_transaction`, follows the column);
 *  - `display_value` is new: the record's display field as it was, the one thing a reader has
 *    to go on once the record is deleted;
 *  - `type` widens from 7 to 64 so a custom event type fits, as upstream's did.
 *
 * The table stays ours rather than the plugin's -- see AddAuditLogs for why (`primary_key` holds
 * UUIDs) -- so `migrations migrate -p AuditStash` is never run.
 */
class AlignAuditLogsWithAuditStashSuccessor extends BaseMigration
{
    public function up(): void
    {
        $this->table('audit_logs')
            ->renameColumn('transaction', 'transaction_key')
            ->changeColumn('type', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('display_value', 'string', ['limit' => 255, 'null' => true, 'after' => 'primary_key'])
            ->update();
    }

    public function down(): void
    {
        $this->table('audit_logs')
            ->removeColumn('display_value')
            ->changeColumn('type', 'string', ['limit' => 7, 'null' => false])
            ->renameColumn('transaction_key', 'transaction')
            ->update();
    }
}
