<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\Http\ServerRequest;

/**
 * What the reporter's browser recorded on the page they reported from.
 *
 * `webroot/js/console-recorder.js` keeps the page's uncaught errors, rejected promises, blocked
 * content, console errors and warnings, and its slow, failed or unfinished requests; the report form
 * posts that snapshot when the reporter leaves "include" ticked. This is the server's side of it:
 * one shape, enforced on the way in, and the two ways it is read back — the plain-text console the
 * pages show, and the section of the agent brief.
 *
 * ## Posted, so treated as claimed
 *
 * Unlike the page context, this arrives in the form body: there is no other way for a browser to
 * hand it over. So nothing in it is trusted beyond its shape. Unknown keys are dropped, every
 * string is clipped, every URL and message goes through the Scrubber, and the whole is capped — a
 * snapshot is evidence offered by the reporter's browser, not a record the application made.
 *
 * ## What it cannot contain
 *
 * Messages the browser writes about itself — a network error line, an intervention notice — are
 * not visible to a page, and neither is anything that happened before the recorder loaded. The
 * brief says so, so that an absence is not read as "nothing went wrong".
 */
class BrowserLog
{
    /** What a stored snapshot may hold, at most. The column is a TEXT, 64 KB. */
    public const MAX_BYTES = 60000;

    private const MAX_ENTRIES = 50;
    private const MAX_REQUESTS = 30;
    private const KINDS = ['error', 'rejection', 'resource', 'csp', 'console.error', 'console.warn'];
    private const STATES = ['done', 'failed', 'pending'];

    /** The one-time key the recorder stored the snapshot under, or null when there is none. */
    public static function captureKey(ServerRequest $request): ?string
    {
        $key = $request->getQuery('capture');

        return is_string($key) && preg_match('/^[a-z0-9]{1,20}$/', $key) ? $key : null;
    }

    /**
     * The posted snapshot, cleaned, as the JSON to store — or null when there is nothing in it.
     */
    public static function fromPost(mixed $posted): ?string
    {
        if (!is_string($posted) || $posted === '' || strlen($posted) > 4 * self::MAX_BYTES) {
            return null;
        }
        $raw = json_decode($posted, true);
        if (!is_array($raw)) {
            return null;
        }

        $log = self::normalise($raw);
        if ($log['entries'] === [] && $log['requests'] === []) {
            return null;
        }

        $json = (string)json_encode($log, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        // Too big: drop stacks first, since the message usually says enough, then the oldest
        // entries, which are the furthest from what the reporter was looking at.
        if (strlen($json) > self::MAX_BYTES) {
            foreach ($log['entries'] as &$entry) {
                $entry['stack'] = '';
            }
            unset($entry);
            $json = (string)json_encode($log, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        $size = strlen($json);
        while ($size > self::MAX_BYTES && $log['entries'] !== []) {
            array_shift($log['entries']);
            $json = (string)json_encode($log, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $size = strlen($json);
        }

        return $json;
    }

    /**
     * A stored snapshot, back as an array, or null when there is none.
     *
     * @return array{page: string, age: int, nav: array{ttfb: int, domReady: int, load: int}|null, entries: list<array{kind: string, t: int, message: string, source: string, stack: string}>, requests: list<array{method: string, url: string, status: int|null, state: string, start: int, duration: int, type: string}>}|null
     */
    public static function decode(?string $stored): ?array
    {
        if ($stored === null || $stored === '') {
            return null;
        }
        $raw = json_decode($stored, true);

        return is_array($raw) ? self::normalise($raw) : null;
    }

    /**
     * The console, one line per entry, the way a developer reads one — with the stack indented
     * under the line it belongs to.
     *
     * @param array{entries: list<array{kind: string, t: int, message: string, source: string, stack: string}>} $log
     */
    public static function consoleText(array $log): string
    {
        $lines = [];
        foreach ($log['entries'] as $e) {
            $lines[] = sprintf(
                '%8s  %-13s %s%s',
                self::seconds($e['t']),
                $e['kind'],
                $e['message'],
                $e['source'] !== '' ? '  (' . $e['source'] . ')' : '',
            );
            if ($e['stack'] !== '') {
                foreach (explode("\n", $e['stack']) as $frame) {
                    if (trim($frame) !== '') {
                        $lines[] = str_repeat(' ', 12) . trim($frame);
                    }
                }
            }
        }

        return implode("\n", $lines);
    }

    /**
     * The requests, slowest first, as rows any view can lay out.
     *
     * @param array{requests: list<array{method: string, url: string, status: int|null, state: string, start: int, duration: int, type: string}>} $log
     * @return list<array{state: string, request: string, status: string, started: string, took: string}>
     */
    public static function requestRows(array $log): array
    {
        $rows = [];
        foreach ($log['requests'] as $r) {
            $rows[] = [
                'state' => $r['state'],
                'request' => $r['method'] . ' ' . $r['url'] . ($r['type'] !== '' ? ' [' . $r['type'] . ']' : ''),
                'status' => $r['status'] === null ? '—' : (string)$r['status'],
                'started' => self::seconds($r['start']),
                // "So far" for one still waiting: it is the duration at the moment of the report,
                // not how long it took.
                'took' => self::duration($r['duration']) . ($r['state'] === 'pending' ? ' so far' : ''),
            ];
        }

        return $rows;
    }

    /**
     * The section of the agent brief.
     *
     * In English whatever the reader's language, like the rest of the brief: it is read by a
     * developer or an agent, and the console it quotes is in English anyway.
     *
     * @param array{page: string, age: int, nav: array{ttfb: int, domReady: int, load: int}|null, entries: list<array{kind: string, t: int, message: string, source: string, stack: string}>, requests: list<array{method: string, url: string, status: int|null, state: string, start: int, duration: int, type: string}>} $log
     */
    public static function markdown(array $log): string
    {
        $lines = ['**Browser console and requests**', ''];

        $about = sprintf('Recorded in the reporter\'s browser on `%s`, %s after the page loaded.', $log['page'], self::duration($log['age']));
        if ($log['nav'] !== null) {
            $about .= sprintf(
                ' Page timings: first byte %s · DOM ready %s · loaded %s.',
                self::duration($log['nav']['ttfb']),
                self::duration($log['nav']['domReady']),
                self::duration($log['nav']['load']),
            );
        }
        $lines[] = $about;
        $lines[] = 'Times are from the start of the page. Messages the browser writes about itself '
            . '(network error lines, interventions) cannot be seen by a page and are not here.';
        $lines[] = '';

        if ($log['entries'] !== []) {
            $lines[] = '```';
            // A fence inside a message would end the block early.
            $lines[] = str_replace('```', "'''", self::consoleText($log));
            $lines[] = '```';
        } else {
            $lines[] = 'No errors or warnings were recorded.';
        }
        $lines[] = '';

        if ($log['requests'] !== []) {
            $lines[] = 'Requests that failed, took a second or more, or were still waiting (slowest first):';
            $lines[] = '';
            $lines[] = '| State | Request | Status | Started | Took |';
            $lines[] = '|---|---|---|---|---|';
            foreach (self::requestRows($log) as $row) {
                $lines[] = '| ' . implode(' | ', array_map(
                    fn(string $cell): string => str_replace('|', '\|', $cell),
                    [$row['state'], '`' . str_replace('`', "'", $row['request']) . '`', $row['status'], $row['started'], $row['took']],
                )) . ' |';
            }
        } else {
            $lines[] = 'No request failed, took a second or more, or was still waiting.';
        }

        return implode("\n", $lines);
    }

    /** "+1.2s" — when something happened, from the start of the page. */
    private static function seconds(int $ms): string
    {
        return '+' . number_format($ms / 1000, 1) . 's';
    }

    private static function duration(int $ms): string
    {
        return $ms < 1000 ? $ms . ' ms' : number_format($ms / 1000, 1) . ' s';
    }

    /**
     * The one shape, whatever arrived: known keys, known values, clipped and scrubbed.
     *
     * @param array<mixed> $raw
     * @return array{page: string, age: int, nav: array{ttfb: int, domReady: int, load: int}|null, entries: list<array{kind: string, t: int, message: string, source: string, stack: string}>, requests: list<array{method: string, url: string, status: int|null, state: string, start: int, duration: int, type: string}>}
     */
    private static function normalise(array $raw): array
    {
        $entries = [];
        foreach (array_slice(self::listOf($raw['entries'] ?? null), -self::MAX_ENTRIES) as $e) {
            $kind = self::str($e['kind'] ?? '', 20);
            if (!in_array($kind, self::KINDS, true)) {
                continue;
            }
            $entries[] = [
                'kind' => $kind,
                't' => self::ms($e['t'] ?? 0),
                'message' => (string)Scrubber::text(self::str($e['message'] ?? '', 1000)),
                'source' => (string)Scrubber::url(self::str($e['source'] ?? '', 500)),
                'stack' => (string)Scrubber::text(self::str($e['stack'] ?? '', 2000)),
            ];
        }

        $requests = [];
        foreach (array_slice(self::listOf($raw['requests'] ?? null), 0, self::MAX_REQUESTS) as $r) {
            $state = self::str($r['state'] ?? '', 10);
            if (!in_array($state, self::STATES, true)) {
                continue;
            }
            $method = strtoupper(self::str($r['method'] ?? 'GET', 10));
            $status = $r['status'] ?? null;
            $requests[] = [
                'method' => preg_match('/^[A-Z]{3,7}$/', $method) ? $method : 'GET',
                'url' => (string)Scrubber::url(self::str($r['url'] ?? '', 500)),
                'status' => is_int($status) && $status >= 0 && $status < 1000 ? $status : null,
                'state' => $state,
                'start' => self::ms($r['start'] ?? 0),
                'duration' => self::ms($r['duration'] ?? 0),
                'type' => preg_replace('/[^a-z]/', '', strtolower(self::str($r['type'] ?? '', 20))) ?? '',
            ];
        }

        // Slowest first, whatever order they arrived in: the one that took longest is the one to read.
        usort($requests, fn(array $a, array $b): int => $b['duration'] <=> $a['duration']);

        $nav = null;
        if (is_array($raw['nav'] ?? null)) {
            $nav = [
                'ttfb' => self::ms($raw['nav']['ttfb'] ?? 0),
                'domReady' => self::ms($raw['nav']['domReady'] ?? 0),
                'load' => self::ms($raw['nav']['load'] ?? 0),
            ];
        }

        return [
            'page' => (string)Scrubber::url(self::str($raw['page'] ?? '', 500)),
            'age' => self::ms($raw['age'] ?? 0),
            'nav' => $nav,
            'entries' => $entries,
            'requests' => $requests,
        ];
    }

    /** @return list<array<mixed>> */
    private static function listOf(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    private static function str(mixed $value, int $limit): string
    {
        return is_scalar($value) ? mb_substr(trim((string)$value), 0, $limit) : '';
    }

    /** Milliseconds, bounded to a day: anything else is not a timing. */
    private static function ms(mixed $value): int
    {
        return is_numeric($value) ? max(0, min(86400000, (int)$value)) : 0;
    }
}
