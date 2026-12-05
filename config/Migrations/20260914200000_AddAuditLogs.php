<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Who changed what, and when -- with the values before and after.
 *
 * `WhoDidIt` stamps `modified_by` on about half the tables, and the previous value is gone the
 * moment a row is saved. This is the other half of the answer: one row per saved or deleted
 * entity, written by AuditStash's behaviour through {@see \App\Service\AuditTrail}, with the
 * changed fields as JSON.
 *
 * The plugin ships its own migration and this is not it, for one reason: its `primary_key` is an
 * unsigned integer, and ten of this schema's tables -- users, payments, season memberships, store
 * orders among them -- have UUID keys. A `char(36)` holds both.
 *
 * `user_id`, `user_name` and `ip` are lifted out of the metadata JSON by the persister so the
 * screen can filter on who without parsing every row. What is left of the metadata (the URL, and
 * who was impersonating whom) stays in `meta`.
 */
class AddAuditLogs extends BaseMigration
{
    public function up(): void
    {
        $this->table('audit_logs', ['signed' => false])
            ->addColumn('transaction', 'char', ['limit' => 36, 'null' => false])
            ->addColumn('type', 'string', ['limit' => 7, 'null' => false])
            ->addColumn('source', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('primary_key', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('parent_source', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('original', 'text', ['limit' => 16777215, 'null' => true])
            ->addColumn('changed', 'text', ['limit' => 16777215, 'null' => true])
            ->addColumn('meta', 'text', ['null' => true])
            ->addColumn('user_id', 'char', ['limit' => 36, 'null' => true])
            ->addColumn('user_name', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('ip', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('created', 'datetime', ['null' => true])
            ->addIndex(['source', 'primary_key'], ['name' => 'idx_audit_record'])
            ->addIndex(['created'], ['name' => 'idx_audit_created'])
            ->addIndex(['user_id'], ['name' => 'idx_audit_user'])
            ->addIndex(['transaction'], ['name' => 'idx_audit_transaction'])
            ->create();
    }

    public function down(): void
    {
        $this->table('audit_logs')->drop()->save();
    }
}
