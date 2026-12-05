<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The Feedback plugin's four tables.
 *
 * See `plugins/Feedback/README.md`.
 *
 * ## Two decisions visible in the column types
 *
 * **`user_id` is a plain varchar(36) with no foreign key.** This app's `users.id` is `char(36)`;
 * another app's may be an integer. The plugin is meant to lift into either, and the cost of the
 * soft reference — no referential integrity on a reporter — is one nullable display name.
 *
 * **Reports are `int` auto-increment, not UUIDs.** The reference people quote to each other is
 * `FB-412`, and sequential is the point: it is sayable out loud and it sorts.
 */
class FeedbackTables extends BaseMigration
{
    public function up(): void
    {
        $this->table('feedback_reports')
            ->addColumn('kind', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('source', 'string', ['limit' => 10, 'null' => false, 'default' => 'user'])
            // crash | blocked_action | broken_link — only for source=auto.
            ->addColumn('auto_class', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('http_status', 'integer', ['limit' => 5, 'null' => true])
            ->addColumn('status', 'string', ['limit' => 20, 'null' => false, 'default' => 'new'])
            ->addColumn('decline_reason', 'string', ['limit' => 30, 'null' => true])
            ->addColumn('priority', 'string', ['limit' => 10, 'null' => true])

            ->addColumn('title', 'string', ['limit' => 200, 'null' => false])
            // Triage's rewrite for the shared board. `title` keeps what the reporter actually wrote.
            ->addColumn('public_title', 'string', ['limit' => 200, 'null' => true])
            ->addColumn('is_public', 'boolean', ['null' => false, 'default' => true])

            ->addColumn('summary', 'text', ['null' => true])
            ->addColumn('expected', 'text', ['null' => true])
            ->addColumn('steps', 'text', ['null' => true])
            ->addColumn('current_text', 'text', ['null' => true])
            ->addColumn('suggested_text', 'text', ['null' => true])
            ->addColumn('benefit', 'text', ['null' => true])

            ->addColumn('page_url', 'string', ['limit' => 500, 'null' => true])
            ->addColumn('page_route', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('page_title', 'string', ['limit' => 255, 'null' => true])
            // For a broken link this is where the fix goes — it names the template that built the
            // bad link, which `page_url` cannot.
            ->addColumn('referer', 'string', ['limit' => 500, 'null' => true])
            ->addColumn('url_is_relevant', 'boolean', ['null' => false, 'default' => true])
            ->addColumn('locale', 'string', ['limit' => 10, 'null' => true])

            ->addColumn('user_id', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('user_agent', 'string', ['limit' => 400, 'null' => true])
            ->addColumn('viewport', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('app_version', 'string', ['limit' => 60, 'null' => true])

            ->addColumn('fingerprint', 'string', ['limit' => 40, 'null' => true])
            ->addColumn('exception_class', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('exception_message', 'text', ['null' => true])
            ->addColumn('exception_file', 'string', ['limit' => 500, 'null' => true])
            ->addColumn('exception_line', 'integer', ['null' => true])
            ->addColumn('stack_trace', 'text', ['limit' => 16777215, 'null' => true])

            ->addColumn('occurrence_count', 'integer', ['null' => false, 'default' => 1])
            ->addColumn('affected_users', 'integer', ['null' => false, 'default' => 1])
            ->addColumn('first_seen_at', 'datetime', ['null' => true])
            ->addColumn('last_seen_at', 'datetime', ['null' => true])
            ->addColumn('assigned_to', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('resolution', 'text', ['null' => true])
            ->addColumn('duplicate_of_id', 'integer', ['null' => true])

            ->addColumn('created', 'datetime', ['null' => true])
            ->addColumn('modified', 'datetime', ['null' => true])
            ->addColumn('created_by', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('modified_by', 'string', ['limit' => 36, 'null' => true])

            // The admin list's default view, the dedup lookup, "my reports", and the board.
            ->addIndex(['status', 'kind'])
            ->addIndex(['fingerprint'])
            ->addIndex(['user_id'])
            ->addIndex(['is_public', 'status'])
            ->addIndex(['created'])
            ->create();

        // Self-reference, added after the table exists.
        $this->table('feedback_reports')
            ->addForeignKey('duplicate_of_id', 'feedback_reports', 'id', [
                'delete' => 'SET_NULL',
                'update' => 'NO_ACTION',
            ])
            ->update();

        $this->table('feedback_report_occurrences')
            ->addColumn('report_id', 'integer', ['null' => false])
            ->addColumn('user_id', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('page_url', 'string', ['limit' => 500, 'null' => true])
            ->addColumn('request_method', 'string', ['limit' => 10, 'null' => true])
            ->addColumn('referer', 'string', ['limit' => 500, 'null' => true])
            ->addColumn('occurred_at', 'datetime', ['null' => true])
            ->addColumn('created', 'datetime', ['null' => true])
            ->addIndex(['report_id'])
            // Rate limiting asks "has this user hit this report in the last minute", which is this
            // pair plus a time bound.
            ->addIndex(['report_id', 'user_id'])
            ->create();

        $this->table('feedback_report_occurrences')
            ->addForeignKey('report_id', 'feedback_reports', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
            ])
            ->update();

        $this->table('feedback_report_events')
            ->addColumn('report_id', 'integer', ['null' => false])
            ->addColumn('event_type', 'string', ['limit' => 30, 'null' => false])
            ->addColumn('from_value', 'string', ['limit' => 50, 'null' => true])
            ->addColumn('to_value', 'string', ['limit' => 50, 'null' => true])
            ->addColumn('note', 'text', ['null' => true])
            // Lets triage keep an internal note without needing a second system for it.
            ->addColumn('is_visible_to_reporter', 'boolean', ['null' => false, 'default' => true])
            ->addColumn('created_by', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('created', 'datetime', ['null' => true])
            ->addIndex(['report_id'])
            ->create();

        $this->table('feedback_report_events')
            ->addForeignKey('report_id', 'feedback_reports', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
            ])
            ->update();

        $this->table('feedback_screenshots')
            ->addColumn('report_id', 'integer', ['null' => false])
            // Generated, never the uploader's filename.
            ->addColumn('filename', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('mime_type', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('byte_size', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('width', 'integer', ['null' => true])
            ->addColumn('height', 'integer', ['null' => true])
            ->addColumn('capture_method', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('created_by', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('created', 'datetime', ['null' => true])
            ->addIndex(['report_id'])
            ->create();

        $this->table('feedback_screenshots')
            ->addForeignKey('report_id', 'feedback_reports', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
            ])
            ->update();
    }

    public function down(): void
    {
        // Children first: each holds a foreign key into feedback_reports.
        $this->table('feedback_screenshots')->drop()->save();
        $this->table('feedback_report_events')->drop()->save();
        $this->table('feedback_report_occurrences')->drop()->save();
        $this->table('feedback_reports')->drop()->save();
    }
}
