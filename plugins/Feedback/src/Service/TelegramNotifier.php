<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Http\Client;
use Cake\Http\Client\Response;
use Cake\Log\Log;
use Throwable;

/**
 * One report, as a message in a chat.
 *
 * **This class knows how to send, never when.** That belongs to
 * {@see \Feedback\Service\ReportAnnouncer}, which is called as a report is filed, and to
 * {@see \Feedback\Command\FeedbackNotifyCommand}, which catches up on whatever the announcer could
 * not deliver. Both stamp `notified_at`; neither asks this class about it. Keeping the two apart is
 * what makes the message itself testable without a database, a network or a clock, and it is why
 * nothing here reaches for the table.
 *
 * ## Why Telegram, and why one chat
 *
 * A single bot posting into a single chat serves every application that carries this plugin. The
 * alternative — a bot per application — is a token to create and rotate per app and a chat
 * membership to maintain per app, to arrive at the same message in the same place. Everybody in
 * the chat sees it the moment it is posted, which is all "notify two parties simultaneously" ever
 * needed to mean, and `#appName` on the last line lets Telegram's own hashtag search filter the
 * one thread by application.
 *
 * ## No parse_mode
 *
 * The body is whatever a reporter typed. Asking Telegram to parse it as Markdown or HTML turns an
 * unbalanced asterisk in somebody's bug report into a 400 from the API — and there is no escaping
 * routine here to get wrong, because plain text needs none. {@see \Feedback\Service\Markdown} does
 * the equivalent job for the web view; this is the same concern answered by not asking.
 */
class TelegramNotifier
{
    /** Telegram refuses a `sendMessage` longer than this, in characters. */
    public const MAX_MESSAGE = 4096;

    /**
     * How much of the reporter's own words to carry.
     *
     * Well under the limit on purpose. The message is a notification, not the report: enough to
     * decide whether to stop what you are doing, with the whole thing one tap away.
     */
    private const MAX_EXCERPT = 700;

    private const API = 'https://api.telegram.org';

    /**
     * When Telegram last answered 429, how long it asked us to wait.
     *
     * @var int|null
     */
    private ?int $retryAfter = null;

    private Client $http;

    public function __construct(?Client $http = null)
    {
        // Ten seconds, for the caller that supplies no client of its own — the catch-up command,
        // where nobody is waiting on the answer. The announcer builds its own with a much shorter
        // one, because there a person is waiting; see ReportAnnouncer::TIMEOUT.
        $this->http = $http ?? new Client(['timeout' => 10]);
    }

    /**
     * Whether there is anywhere to send.
     *
     * All four answers have to be present. A host that has set none of them is the normal case —
     * the plugin ships with the feature off — and one that has set some of them has a
     * half-finished deployment, which should also send nothing rather than fail every two minutes.
     */
    public static function enabled(): bool
    {
        $config = Configure::read('Feedback.telegram');

        return is_array($config)
            && (bool)($config['enabled'] ?? false)
            && trim((string)($config['botToken'] ?? '')) !== ''
            && trim((string)($config['chatId'] ?? '')) !== ''
            && self::appName() !== '';
    }

    /**
     * Post one report. True when Telegram accepted it.
     *
     * A false is not an error to act on here: the caller simply leaves `notified_at` unset and the
     * next run tries again. What it must check is {@see retryAfter()}, which is set when the false
     * means "you are going too fast" rather than "that one failed".
     */
    public function send(EntityInterface $report): bool
    {
        $this->retryAfter = null;

        if (!self::enabled()) {
            return false;
        }

        $config = (array)Configure::read('Feedback.telegram');
        $payload = [
            'chat_id' => (string)$config['chatId'],
            'text' => self::message($report),
            // The link is to a page that requires a session, so a preview would be a login form
            // at best. See the class docblock for the absent parse_mode.
            'disable_web_page_preview' => 'true',
        ];

        $thread = trim((string)($config['threadId'] ?? ''));
        if ($thread !== '') {
            $payload['message_thread_id'] = $thread;
        }

        try {
            $response = $this->http->post(
                self::API . '/bot' . $config['botToken'] . '/sendMessage',
                $payload,
            );
        } catch (Throwable $e) {
            // No 'scope' key, here or below: both log engines are configured `scopes => null`,
            // which means unscoped only, and a scoped message is discarded without a word.
            Log::error('[Feedback] Telegram could not be reached: ' . $e->getMessage(), ['exception' => $e]);

            return false;
        }

        if ($response->isOk()) {
            return true;
        }

        if ($response->getStatusCode() === 429) {
            $this->retryAfter = self::retryAfterFrom($response);
            Log::error(sprintf(
                '[Feedback] Telegram is rate limiting; pausing for %d second(s).',
                $this->retryAfter,
            ));

            return false;
        }

        // The body says what went wrong in words — "chat not found", "bot was blocked by the
        // user". The URL is deliberately not logged: it carries the bot token.
        Log::error(sprintf(
            '[Feedback] Telegram refused %s with HTTP %d: %s',
            (string)$report->get('reference'),
            $response->getStatusCode(),
            mb_substr(trim($response->getStringBody()), 0, 300),
        ));

        return false;
    }

    /**
     * Seconds Telegram asked us to wait, or null if the last send failed for another reason.
     *
     * Only meaningful straight after a {@see send()} that returned false.
     */
    public function retryAfter(): ?int
    {
        return $this->retryAfter;
    }

    /**
     * The message itself.
     *
     * Public and static because it is the part worth pinning in a test, and it needs nothing but
     * the entity to build:
     *
     *     [openswimclub] FB-0412 · bug · new
     *     Something is broken
     *
     *     Seen 3 time(s) by 2 person/people.
     *     Where: /register/meet/42 — "Spring Invitational — Register" (page title, reporter-supplied)
     *
     *     The registration button does nothing after I select a swim group…
     *
     *     https://club.example.org/feedback/triage/view/412
     *
     *     #openswimclub
     */
    public static function message(EntityInterface $report): string
    {
        $head = sprintf(
            '[%s] %s · %s · %s',
            self::appName(),
            (string)$report->get('reference'),
            // An automatic report says which kind of failure it was. `bug` is true of all three
            // of them and so tells a reader nothing they did not already know.
            (string)($report->get('auto_class') ?: $report->get('kind')),
            (string)$report->get('status'),
        ) . "\n" . trim((string)$report->get('title'));

        $context = [];
        $seen = (int)$report->get('occurrence_count');
        $people = (int)$report->get('affected_users');
        if ($seen > 1 || $people > 1) {
            // AgentBrief's own condition, and the triage queue's own ordering: a failure forty
            // people hit is not the same news as one person's suggestion.
            $context[] = sprintf('Seen %d time(s) by %d person/people.', $seen, $people);
        }
        if (trim((string)$report->get('page_url')) !== '') {
            // The title is labelled for the same reason AgentBrief labels it: it arrived in the
            // trigger link's query string, so it is what the reporter's browser said the page was
            // called, not what the application knows. Only `page_route` is observed.
            $context[] = sprintf(
                'Where: %s%s',
                (string)$report->get('page_url'),
                trim((string)$report->get('page_title')) !== ''
                    ? ' — "' . (string)$report->get('page_title') . '" (page title, reporter-supplied)'
                    : '',
            );
        }

        $link = self::link($report);
        $links = [];
        if ($link !== null) {
            $links[] = $link;
            // The full brief, for the detail a notification has no business carrying: the stack
            // trace, the likely files, everything the reporter wrote. Offered only when there is
            // more there than what is above, so it does not read as a second copy of the link.
            if (self::hasMoreDetail($report)) {
                $links[] = 'Full brief: ' . $link . '?format=md';
            }
        }

        // Everything except the body is known now, so the body gets what is left of the 4096 —
        // less a couple of characters for the blank line it sits on and the ellipsis.
        $fixed = [$head, implode("\n", $context), implode("\n", $links), self::hashtag()];
        $spent = mb_strlen(implode("\n\n", array_filter($fixed, fn(string $s): bool => $s !== '')));
        $excerpt = self::excerpt($report, max(min(self::MAX_EXCERPT, self::MAX_MESSAGE - $spent - 8), 0));

        $sections = [$head, implode("\n", $context), $excerpt, implode("\n", $links), self::hashtag()];

        return implode("\n\n", array_filter($sections, fn(string $section): bool => $section !== ''));
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    /** What this application calls itself, trimmed; '' when the host has not said. */
    private static function appName(): string
    {
        return trim((string)Configure::read('Feedback.appName', ''));
    }

    /**
     * `#openswimclub`.
     *
     * Reduced to what Telegram will actually treat as a hashtag — letters, digits and underscores
     * — because a name with a space or a hyphen in it would tag the first word and leave the rest
     * as prose, which is the sort of thing nobody notices until the search comes back empty.
     */
    private static function hashtag(): string
    {
        $slug = (string)preg_replace('/[^0-9A-Za-z_]/', '', self::appName());

        return $slug === '' ? '' : '#' . $slug;
    }

    /**
     * The reporter's own words, or the exception's, cut to fit.
     */
    private static function excerpt(EntityInterface $report, int $budget): string
    {
        $summary = trim((string)$report->get('summary'));
        $exception = trim((string)$report->get('exception_message'));

        // For a crash the summary is boilerplate the capture wrote — "the application stopped
        // with an error on /x" — and the exception message is the only sentence that says
        // anything. Everywhere else the summary is a person talking, which always wins.
        $body = $report->get('auto_class') === 'crash' && $exception !== ''
            ? $exception
            : ($summary !== '' ? $summary : $exception);

        if ($body === '' || $budget <= 0) {
            return '';
        }
        if (mb_strlen($body) <= $budget) {
            return $body;
        }

        $cut = mb_substr($body, 0, $budget);
        $lastSpace = mb_strrpos($cut, ' ');
        if ($lastSpace !== false && $lastSpace > (int)($budget * 0.6)) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        return rtrim($cut) . '…';
    }

    /**
     * The triage page for this report, or null when nobody has said where this application lives.
     *
     * A console command has no request to derive a base URL from, so `Feedback.telegram.baseUrl`
     * answers, falling back to whatever the host configured application-wide.
     */
    private static function link(EntityInterface $report): ?string
    {
        $config = (array)Configure::read('Feedback.telegram');
        $base = trim((string)($config['baseUrl'] ?? '')) ?: trim((string)Configure::read('App.fullBaseUrl', ''));

        if ($base === '') {
            return null;
        }

        return rtrim($base, '/') . '/feedback/triage/view/' . (int)$report->get('id');
    }

    /** Whether the brief holds anything the message above does not. */
    private static function hasMoreDetail(EntityInterface $report): bool
    {
        $fields = [
            'stack_trace', 'exception_class',
            'expected', 'steps', 'current_text', 'suggested_text', 'benefit',
        ];

        foreach ($fields as $field) {
            if (trim((string)$report->get($field)) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * How long Telegram wants us to wait.
     *
     * It says so twice and not always both times: `parameters.retry_after` in the JSON body, and
     * the `Retry-After` header. Neither present is not a reason to carry on regardless — a 429 is
     * a 429 — so the fallback is a pause long enough to matter.
     */
    private static function retryAfterFrom(Response $response): int
    {
        $body = $response->getJson();
        if (is_array($body) && isset($body['parameters']['retry_after'])) {
            $seconds = (int)$body['parameters']['retry_after'];
            if ($seconds > 0) {
                return $seconds;
            }
        }

        $header = (int)$response->getHeaderLine('Retry-After');

        return $header > 0 ? $header : 30;
    }
}
