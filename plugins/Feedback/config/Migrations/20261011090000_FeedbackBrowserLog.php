<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * What the reporter's browser recorded on the page a report was filed from: console errors and
 * warnings, blocked content, and requests that failed, were slow or were still waiting.
 *
 * JSON, cleaned and capped at 60 KB by `Feedback\Service\BrowserLog`, so a TEXT holds it. Null for
 * every report filed without one — opened directly, unticked, or filed by the application itself.
 */
class FeedbackBrowserLog extends BaseMigration
{
    public function up(): void
    {
        $this->table('feedback_reports')
            ->addColumn('browser_log', 'text', ['null' => true, 'default' => null, 'after' => 'stack_trace'])
            ->update();
    }

    public function down(): void
    {
        $this->table('feedback_reports')
            ->removeColumn('browser_log')
            ->update();
    }
}
