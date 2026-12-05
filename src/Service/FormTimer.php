<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Http\ServerRequest;
use Cake\Utility\Security;

/**
 * How long a public form was open before it was posted.
 *
 * A signed timestamp is planted in the form when it renders and read back when it is posted.
 * People need seconds to type; scripts post the instant the page loads, or replay a form they
 * fetched hours ago. Signed rather than stored in the session, so the check survives a session that
 * expired while the visitor was typing and costs no server-side state.
 *
 * Lifted out of {@see ContactFormGuard} so registration could have the same check. Each form signs
 * with its own purpose, so a token planted in one is no good in the other.
 */
final class FormTimer
{
    public const TIMESTAMP_FIELD = 'form_started';
    public const SIGNATURE_FIELD = 'form_check';

    // The values are ContactFormGuard's reasons, which predate this class and are logged by name.
    public const TOO_FAST = 'too_fast';
    public const NO_TOKEN = 'no_token';
    public const STALE = 'stale_form';

    /**
     * @param string $purpose Which form this is; part of what is signed.
     * @param int $minSeconds Anything posted sooner than this is a script. Kept low on purpose:
     *   it is a backstop behind the honeypot, and there is no reason to risk a fast typist.
     * @param int $maxAgeSeconds A form older than this is stale, and the visitor just resubmits.
     */
    public function __construct(
        private readonly string $purpose,
        private readonly int $minSeconds = 3,
        private readonly int $maxAgeSeconds = 21600,
    ) {
    }

    /**
     * Timestamp and signature to plant in the form when it renders.
     *
     * @param bool $prefilled True when the form is being redrawn with a rejected submission's text
     *   still in it. That fill time has been paid once already; backdating stops an impatient
     *   resubmit from looking like a script.
     * @return array{issued: int, signature: string}
     */
    public function issue(bool $prefilled = false): array
    {
        $issued = time() - ($prefilled ? $this->minSeconds : 0);

        return ['issued' => $issued, 'signature' => $this->sign($issued)];
    }

    /**
     * @param \Cake\Http\ServerRequest $request The form's POST.
     * @return string|null One of the constants above, or null when the timing looks human.
     */
    public function check(ServerRequest $request): ?string
    {
        $issued = (string)$request->getData(self::TIMESTAMP_FIELD, '');
        $signature = (string)$request->getData(self::SIGNATURE_FIELD, '');

        if ($issued === '' || $signature === '' || !ctype_digit($issued)) {
            return self::NO_TOKEN;
        }

        if (!hash_equals($this->sign((int)$issued), $signature)) {
            // Forged or tampered with. Nobody edits this by hand, so treat it the same as a
            // missing form rather than as a bot, and let them resubmit.
            return self::NO_TOKEN;
        }

        $age = time() - (int)$issued;

        if ($age < $this->minSeconds) {
            return self::TOO_FAST;
        }

        if ($age > $this->maxAgeSeconds) {
            return self::STALE;
        }

        return null;
    }

    private function sign(int $issued): string
    {
        return hash_hmac('sha256', $this->purpose . ':' . $issued, (string)Security::getSalt());
    }
}
