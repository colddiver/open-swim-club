<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\Datasource\EntityInterface;

/**
 * Where email will go when there is a mailer.
 *
 * **This class does nothing on purpose.** The host application configures no mail transport, so
 * there is nothing to send through — but the *call sites* are the part that is easy to lose. They
 * exist now, in the right places, doing nothing, so that turning email on later is implementing one
 * class rather than hunting through the plugin for every moment worth telling somebody about.
 *
 * See the README's "What is deliberately not here". In short:
 *
 * 1. Configure a transport and confirm the app can reach the relay.
 * 2. Add `Feedback.mail`: from, replyTo, triage recipients, digest hour.
 * 3. Implement the methods below against `Cake\Mailer\Mailer` — the signatures do not change.
 * 4. Add bilingual templates, selected by the **recipient's** locale, which is on the report.
 * 5. Send out of band from `bin/cake feedback notify`. A slow relay must not become a slow page and
 *    a dead one must not become a 500 inside the tool that reports 500s — email has no equivalent
 *    of the short timeout and swallowed failure that let {@see \Feedback\Service\ReportAnnouncer}
 *    put a chat message inline, and a digest is not urgent enough to want one.
 * 6. Per-user opt-out — one column, one checkbox on /feedback/mine.
 * 7. Rate-limit the digest to one per triager per day.
 *
 * Settled: a released fix notifies **the reporter only**. Everyone else who hit the failure is
 * reachable through the board and never asked to be written to; a failure touching forty sessions
 * must not become forty emails.
 */
class Notifier
{
    /** A new report arrived. Digest, not immediate — triage is a queue, not an interruption. */
    public static function reportCreated(EntityInterface $report): void
    {
    }

    /**
     * A fix came undone.
     *
     * The one event here worth interrupting somebody for: it means something believed finished is
     * not, and the sooner that is known the smaller the surprise.
     */
    public static function regressionDetected(EntityInterface $report, int $previousReportId): void
    {
    }

    /** Status changed — to the reporter. */
    public static function statusChanged(EntityInterface $report, string $from, string $to, ?string $note): void
    {
    }

    /** A visible note was added — to the reporter. */
    public static function noteAdded(EntityInterface $report, string $note): void
    {
    }
}
