<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\Http\ServerRequest;
use Throwable;

/**
 * What makes two failures "the same one".
 *
 * Forty users hitting one crash must be one report with forty occurrences, or the list is
 * unreadable by lunchtime. But what counts as the same failure differs by class, so the identity
 * does too.
 */
class Fingerprint
{
    /** Frames under these paths are framework, not application. */
    private const VENDOR_MARKERS = ['/vendor/', '\\vendor\\'];

    public static function of(
        string $class,
        Throwable $exception,
        ?ServerRequest $request,
        string $appRoot,
    ): string {
        $parts = match ($class) {
            // Two callers of one broken helper are two different bugs, and the top application
            // frame is what separates them.
            Classifier::CRASH => [
                $exception::class,
                self::normalise($exception->getMessage()),
                self::topAppFrame($exception, $appRoot) ?? '',
            ],
            // The same button failing the same way, wherever it was pressed from.
            Classifier::BLOCKED => [
                $exception::class,
                $request !== null ? PageContext::route((string)$request->getUri()->getPath()) ?? '' : '',
            ],
            // No stack frame: it is meaningless for a routing miss, and including it would split
            // one dead link into one report per way of reaching it. The referer is part of the
            // identity because the same missing page linked from two templates is two bugs to fix.
            default => [
                (string)Classifier::status($exception),
                self::normalise($request !== null ? $request->getUri()->getPath() : ''),
                self::normalise($request === null
                    ? ''
                    : (string)parse_url($request->getHeaderLine('Referer'), PHP_URL_PATH)),
            ],
        };

        return sha1(implode('|', $parts));
    }

    /**
     * Fold the parts of a message that vary per occurrence.
     *
     * `Record not found in table "deployments" with primary key [4711]` and the same for 4712 are
     * one bug. Without this every affected record produces its own report and the count that should
     * drive priority always reads 1.
     */
    public static function normalise(string $text): string
    {
        $patterns = [
            // UUIDs first — they contain digits, so the numeric rule would only half-eat them.
            '~[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}~i' => '?',
            '~\d+~' => '?',
            // Quoted values: identifiers, filenames, user input echoed into a message.
            '~"[^"]*"~' => '"?"',
            "~'[^']*'~" => "'?'",
        ];

        $out = $text;
        foreach ($patterns as $pattern => $replacement) {
            $out = (string)preg_replace($pattern, $replacement, $out);
        }

        return mb_substr(trim($out), 0, 300);
    }

    /**
     * The topmost stack frame inside the application, as `file:line`.
     *
     * Framework frames are skipped because every crash has the same eighty of them; the five that
     * matter are yours. Falls back to where the exception was constructed, which for an exception
     * thrown from inside vendor code is the most honest answer available.
     */
    public static function topAppFrame(Throwable $exception, string $appRoot): ?string
    {
        foreach ($exception->getTrace() as $frame) {
            $file = $frame['file'] ?? null;
            if (!is_string($file) || !self::isAppFile($file, $appRoot)) {
                continue;
            }

            return self::relative($file, $appRoot) . ':' . (int)($frame['line'] ?? 0);
        }

        $file = $exception->getFile();

        return $file !== '' ? self::relative($file, $appRoot) . ':' . $exception->getLine() : null;
    }

    /**
     * A stack trace with the framework collapsed.
     *
     * A full CakePHP trace is around eighty frames of middleware. Keeping every application frame
     * in full and reducing runs of framework frames to a count leaves something a person can read
     * and an agent can use.
     */
    public static function trimTrace(Throwable $exception, string $appRoot, int $maxLines = 60): string
    {
        $lines = [];
        $vendorRun = 0;

        foreach ($exception->getTrace() as $frame) {
            $file = $frame['file'] ?? null;
            $call = ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? '');

            if (is_string($file) && self::isAppFile($file, $appRoot)) {
                if ($vendorRun > 0) {
                    $lines[] = sprintf('    … %d framework frame(s) …', $vendorRun);
                    $vendorRun = 0;
                }
                $lines[] = sprintf('%s:%d  %s', self::relative($file, $appRoot), (int)($frame['line'] ?? 0), $call);
            } else {
                $vendorRun++;
            }

            if (count($lines) >= $maxLines) {
                $lines[] = '    … truncated …';
                break;
            }
        }

        if ($vendorRun > 0) {
            $lines[] = sprintf('    … %d framework frame(s) …', $vendorRun);
        }

        return implode("\n", $lines);
    }

    public static function relative(string $file, string $appRoot): string
    {
        $root = rtrim($appRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        return str_starts_with($file, $root) ? substr($file, strlen($root)) : $file;
    }

    private static function isAppFile(string $file, string $appRoot): bool
    {
        foreach (self::VENDOR_MARKERS as $marker) {
            if (str_contains($file, $marker)) {
                return false;
            }
        }

        return str_starts_with($file, rtrim($appRoot, DIRECTORY_SEPARATOR));
    }
}
