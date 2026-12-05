<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The roles somebody held when they filed a report, or when a failure happened to them.
 *
 * Whatever the host's `Feedback.userRoles` callable answered at that moment, normalised by
 * `Feedback\Service\Roles` into a comma-separated list of short labels (`coach,member`). Kept on
 * the row rather than looked up later because roles in a host are often not stored facts: in Open Swim Club
 * a coach is a coach *for a season*, and by the time somebody triages a report about a refused
 * action the season may have changed and the answer with it.
 *
 * On the occurrence too, because one report collects many people: a refusal that happens to every
 * member and to no coach is a permission rule, and only the occurrences can say so.
 *
 * Null when nothing was recorded — no host callable, nobody signed in, or a report filed before
 * this column existed.
 */
class FeedbackReporterRoles extends BaseMigration
{
    public function up(): void
    {
        $this->table('feedback_reports')
            ->addColumn('reporter_roles', 'string', [
                'limit' => 255, 'null' => true, 'default' => null, 'after' => 'user_id',
            ])
            ->update();

        $this->table('feedback_report_occurrences')
            ->addColumn('user_roles', 'string', [
                'limit' => 255, 'null' => true, 'default' => null, 'after' => 'user_id',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('feedback_report_occurrences')
            ->removeColumn('user_roles')
            ->update();

        $this->table('feedback_reports')
            ->removeColumn('reporter_roles')
            ->update();
    }
}
