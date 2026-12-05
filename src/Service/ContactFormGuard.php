<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Http\ServerRequest;
use Cake\Validation\Validation;

/**
 * Spam defences for the public contact form.
 *
 * The form mails the club's generic address with no login required, which makes
 * it a free relay for anyone who can read an HTML form.  CSRF alone does not stop
 * that — a bot that keeps cookies is handed a token like everybody else — so each
 * submission goes through four cheap, self-contained checks:
 *
 *  1. Honeypot   — a field hidden from humans that only a bot fills in.
 *  2. Fill time  — a signed timestamp planted when the form renders.  People need
 *                  seconds to type; scripts post the instant the page loads.
 *  3. Rate limit — rolling per-hour and per-day caps, counted per client IP and
 *                  per sender address, so one source cannot flood the inbox. The
 *                  counting is {@see RequestThrottle}, shared with every other
 *                  public form that sends mail.
 *  4. Content    — link counts, plus CR/LF in the fields that become mail headers,
 *                  which is both a spam signal and the shape of header injection.
 *
 * Nothing here calls an external service and nothing asks the visitor to solve a
 * puzzle: a genuine enquiry passes without noticing the form is guarded.
 *
 * Rejections split into two kinds.  "Silent" ones are near-certain bots and the
 * caller should show them the ordinary success message — a bot told *why* it was
 * blocked simply tunes itself until it gets through.  The rest are shown honestly,
 * because a real person can hit them (a tab left open all afternoon, a genuinely
 * busy household behind one address).
 */
final class ContactFormGuard
{
    // ── Form field names ──────────────────────────────────────────────────────

    /**
     * Honeypot: hidden from humans by CSS, so any value at all means a bot.
     *
     * Named off the beaten track on purpose. A field called `website` or `url`
     * matches the browsers' address-autofill schema and would eventually be filled
     * in for a real visitor, whose message would then be silently discarded. Bots
     * fill whatever inputs they find in the DOM, so the odd name costs nothing.
     */
    public const HONEYPOT_FIELD = 'contact_reference';

    public const TIMESTAMP_FIELD = FormTimer::TIMESTAMP_FIELD;
    public const SIGNATURE_FIELD = FormTimer::SIGNATURE_FIELD;

    // ── Rejection reasons ─────────────────────────────────────────────────────

    public const REASON_HONEYPOT         = 'honeypot';
    public const REASON_TOO_FAST         = FormTimer::TOO_FAST;
    public const REASON_HEADER_INJECTION = 'header_injection';
    public const REASON_LINKS            = 'links';
    public const REASON_NO_TOKEN         = FormTimer::NO_TOKEN;
    public const REASON_STALE            = FormTimer::STALE;
    public const REASON_BAD_EMAIL        = 'bad_email';
    public const REASON_TOO_LONG         = 'too_long';
    public const REASON_RATE_LIMITED     = 'rate_limited';

    // ── Thresholds ────────────────────────────────────────────────────────────

    private const MAX_MESSAGE_LENGTH = 5000;

    /** Links in the body of a genuine enquiry are rare; a wall of them is not. */
    private const MAX_LINKS_IN_MESSAGE = 2;


    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Timestamp + signature to plant in the form when it renders.
     *
     * Signed rather than stored in the session so the check survives a session
     * that expired while the visitor was writing, and costs no server-side state.
     *
     * @param bool $prefilled True when the form is being redrawn with a rejected
     *   submission's text still in it.
     * @return array{issued: int, signature: string}
     */
    public function issueToken(bool $prefilled = false): array
    {
        return $this->timer()->issue($prefilled);
    }

    /**
     * Inspect a submission.
     *
     * @param \Cake\Http\ServerRequest $request The contact-form POST.
     * @return string|null One of the REASON_* constants, or null when the message
     *   looks legitimate and should be delivered.
     */
    public function inspect(ServerRequest $request): ?string
    {
        $name    = (string)$request->getData('name', '');
        $email   = trim((string)$request->getData('email', ''));
        $subject = (string)$request->getData('subject', '');
        $message = (string)$request->getData('message', '');

        // Counted first, and counted on every attempt rather than only on the ones
        // that pass: a spammer whose messages are all rejected must still burn
        // through the allowance, otherwise the limit never bites.
        if (RequestThrottle::forContact()->hit($request, $email)) {
            return self::REASON_RATE_LIMITED;
        }

        if (trim((string)$request->getData(self::HONEYPOT_FIELD, '')) !== '') {
            return self::REASON_HONEYPOT;
        }

        // These three end up in mail headers.  A newline in any of them is an
        // attempt to bolt on a Bcc: or a second To:, never a real name.
        foreach ([$name, $email, $subject] as $headerValue) {
            if (preg_match('/[\r\n\0]/', $headerValue)) {
                return self::REASON_HEADER_INJECTION;
            }
        }

        $tokenReason = $this->timer()->check($request);
        if ($tokenReason !== null) {
            return $tokenReason;
        }

        if (!Validation::email($email)) {
            return self::REASON_BAD_EMAIL;
        }

        if (mb_strlen($message) > self::MAX_MESSAGE_LENGTH) {
            return self::REASON_TOO_LONG;
        }

        // A URL in the name or the subject line is the single most reliable tell:
        // it is how link spam gets read without the body ever being opened.
        if ($this->countLinks($name) > 0 || $this->countLinks($subject) > 0) {
            return self::REASON_LINKS;
        }

        if ($this->countLinks($message) > self::MAX_LINKS_IN_MESSAGE) {
            return self::REASON_LINKS;
        }

        return null;
    }

    /**
     * Whether a rejection should be hidden behind the ordinary success message.
     *
     * True for the checks no human trips: telling a bot which signal caught it is
     * telling it what to change.
     */
    public static function isSilent(string $reason): bool
    {
        return in_array($reason, [
            self::REASON_HONEYPOT,
            self::REASON_TOO_FAST,
            self::REASON_HEADER_INJECTION,
            self::REASON_LINKS,
        ], true);
    }

    /**
     * Message to show for a rejection a real person can plausibly hit.
     */
    public static function explain(string $reason): string
    {
        return match ($reason) {
            self::REASON_RATE_LIMITED => __('You have sent us several messages recently. Please wait a little while before sending another, or email us directly.'),
            self::REASON_BAD_EMAIL    => __('Please enter a valid email address so we can reply to you.'),
            self::REASON_TOO_LONG     => __('Your message is too long. Please shorten it and try again.'),
            self::REASON_NO_TOKEN,
            self::REASON_STALE        => __('This form has expired. Your message is below — please send it again.'),
            default                   => __('Your message could not be sent. Please try again later.'),
        };
    }

    // ── Checks ────────────────────────────────────────────────────────────────

    /**
     * Nobody types a name, an address, a subject and a message in under three seconds, and a form
     * left open six hours is stale. Signed as `contact-form`, as it was before the timer was shared.
     */
    private function timer(): FormTimer
    {
        return new FormTimer('contact-form', 3, 21600);
    }

    /**
     * Count the links in a value.  Deliberately crude — bare domains and BBCode
     * both count, because both are what link spam actually looks like.
     */
    private function countLinks(string $value): int
    {
        return preg_match_all('#(?:https?://|www\.|\[url|\[link)#i', $value);
    }
}
