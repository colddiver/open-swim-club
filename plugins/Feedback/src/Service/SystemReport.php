<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\Http\ServerRequest;
use Feedback\Error\CrashCapture;
use Throwable;

/**
 * How a host files a report about something it noticed with nobody watching.
 *
 * The plugin finds crashes, refused actions, dead links and long lists on its own, because each of
 * them happens to somebody on a page. Some faults happen to nobody: a payment provider's webhook
 * finds a charge the books have never heard of, a refund bounces at the member's bank, the
 * provider's signature stops verifying because somebody rotated a secret. The host's own code is
 * the only thing that knows, and until now it could only write a log line nobody reads.
 *
 *     SystemReport::file(
 *         Classifier::PAYMENT,
 *         'unmatched_charge:' . $intentId,
 *         'Charge with no payment: pi_…',
 *         'Stripe took $40.00 from a card, and no payment in this application records it. …',
 *     );
 *
 * - **The subject is the report's identity.** The same subject again is an occurrence on the same
 *   report, so name the thing, not the moment: a provider reference, an event type and a code
 *   location -- never a timestamp.
 * - **The title and summary are the host's words**, read by whoever triages. Name amounts and
 *   references; never a card number, a secret, or anything somebody outside typed.
 * - **It never throws and never blocks**: a report that cannot be written goes to the capture log
 *   for `bin/cake feedback ingest`, and a class the host has switched off files nothing.
 *
 * See CrashCapture::system() for what such a report looks like once it is filed.
 */
final class SystemReport
{
    /**
     * @param string $class One of `Classifier::SYSTEM`.
     * @param string $subject What it is about. With the class, the report's identity.
     * @param string $title The report's title, for triage.
     * @param string $summary The one paragraph a person reads first.
     * @param \Throwable|null $exception What was thrown, when something was.
     * @param \Cake\Http\ServerRequest|null $request The request it happened on, if any.
     * @return int|null The report id, or null when nothing was filed.
     */
    public static function file(
        string $class,
        string $subject,
        string $title,
        string $summary,
        ?Throwable $exception = null,
        ?ServerRequest $request = null,
    ): ?int {
        return CrashCapture::system($class, $subject, $title, $summary, $exception, $request);
    }
}
