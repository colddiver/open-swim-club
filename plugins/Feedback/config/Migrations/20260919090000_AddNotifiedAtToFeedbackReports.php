<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The outbox column, and the receipt.
 *
 * A report is announced as it is filed; the column is what stops it being announced twice. It is
 * stamped before the send and cleared again if the send fails, so a row with no `notified_at` is
 * exactly a report nobody has been told about — which is what `bin/cake feedback notify` selects
 * when it catches up on whatever could not be delivered at the time.
 * See `plugins/Feedback/README.md` § *Telegram*.
 *
 * **Existing reports are stamped as though they had been sent.** Without that, the first run after
 * this migration would walk the entire archive twenty rows at a time and replay months of history
 * into the chat. Notification starts from here; what is already on the triage board has been seen.
 */
class AddNotifiedAtToFeedbackReports extends BaseMigration
{
    public function up(): void
    {
        $this->table('feedback_reports')
            ->addColumn('notified_at', 'datetime', ['null' => true, 'default' => null])
            // Every query that reads this column asks for the NULLs, and there are progressively
            // fewer of them in a table that only grows.
            ->addIndex(['notified_at'])
            ->update();

        // UTC_TIMESTAMP rather than NOW(): these columns hold instants, read back as UTC.
        $this->execute('UPDATE feedback_reports SET notified_at = UTC_TIMESTAMP() WHERE notified_at IS NULL');
    }

    public function down(): void
    {
        $this->table('feedback_reports')
            ->removeColumn('notified_at')
            ->update();
    }
}
