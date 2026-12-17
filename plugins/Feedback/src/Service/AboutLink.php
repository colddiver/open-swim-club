<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\Utility\Security;

/**
 * The `about` of a link from an error page to the form: which automatic report the answer is for.
 *
 * Signed for the person the error page was shown to, so that nobody attaches a note to a report by
 * typing its number.
 */
final class AboutLink
{
    public static function make(int $reportId, ?string $userId): string
    {
        return $reportId . '-' . self::signature($reportId, $userId);
    }

    /** The report it names, or null when it was not made for this person. */
    public static function read(mixed $about, ?string $userId): ?int
    {
        if (!is_string($about) || preg_match('/^(\d{1,10})-([0-9a-f]{32})$/', $about, $m) !== 1) {
            return null;
        }

        return hash_equals(self::signature((int)$m[1], $userId), $m[2]) ? (int)$m[1] : null;
    }

    private static function signature(int $reportId, ?string $userId): string
    {
        return substr(hash_hmac('sha256', "feedback-about:$reportId:$userId", Security::getSalt()), 0, 32);
    }
}
