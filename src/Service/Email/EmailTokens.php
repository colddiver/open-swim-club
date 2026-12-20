<?php
declare(strict_types=1);

namespace App\Service\Email;

/**
 * The tokens an email template or campaign can use, by group, with what each stands for.
 *
 * The template form lists them for the person writing; the writing aids (Docs/ai-assistance.md,
 * section 8) offer them to a model and refuse a draft that uses any other. CMS tokens, which the
 * club defines itself, are added by the caller.
 */
final class EmailTokens
{
    /**
     * The tokens whose value is HTML that the site built. Every other value is text, some of it typed by
     * whoever signed up, and is escaped in the message (AppMailer::_resolveEmailTokens()).
     */
    private const HTML = [
        'membership.order_recap', 'membership.next_practices', 'membership.link_note',
        'order.items', 'order.notes', 'registration.cta', 'registration.event_list', 'request.changes',
    ];

    /** The newsletter's lists, HTML too, each with a variant for every language. */
    private const HTML_LISTS = '/^period\.(events|news|practice_changes)(\.|$)/';

    public static function isHtml(string $token): bool
    {
        return in_array($token, self::HTML, true) || preg_match(self::HTML_LISTS, $token) === 1;
    }

    /**
     * @param list<string> $locales The configured languages, for the per-language newsletter lists.
     * @return array{system: array<string, string>, user: array<string, string>, meet: array<string, string>,
     *   newsletter: array<string, string>}
     */
    public static function groups(array $locales): array
    {
        $newsletter = [
            'period.start_date' => __('Period start date'),
            'period.end_date' => __('Period end date'),
            'period.events' => __('Events (first configured language — for single-language templates)'),
            'period.news' => __('News (first configured language — for single-language templates)'),
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            'period.practice_changes' => __('Practice changes (first configured language — for single-language templates)'),
        ];
        // Locale-specific variants, so a bilingual template can place each language in its section.
        foreach ($locales as $locale) {
            $tag = strtoupper($locale);
            $newsletter['period.start_date.' . $locale] = __('Period start date [{0}]', $tag);
            $newsletter['period.end_date.' . $locale] = __('Period end date [{0}]', $tag);
            $newsletter['period.events.' . $locale] = __('Events list [{0}]', $tag);
            $newsletter['period.news.' . $locale] = __('News list [{0}]', $tag);
            $newsletter['period.practice_changes.' . $locale] = __('Practice changes [{0}]', $tag);
        }

        return [
            'system' => [
                'site.name' => __('Club name'),
                'site.url' => __('Site URL'),
                'site.year' => __('Current year'),
                'body' => __('Message body (REQUIRED in shell)'),
            ],
            'user' => [
                'user.first_name' => __('Recipient first name'),
                'user.last_name' => __('Recipient last name'),
                'user.email' => __('Recipient email'),
            ],
            'meet' => [
                'meet.name' => __('Meet name'),
                'meet.start_date' => __('Meet start date'),
                'meet.end_date' => __('Meet end date'),
                'meet.registration_deadline' => __('Registration deadline'),
                'meet.location' => __('Meet location'),
                'meet.register_url' => __('Swimmer registration URL'),
                'meet.volunteer_url' => __('Volunteer sign-up URL'),
            ],
            'newsletter' => $newsletter,
        ];
    }

    /**
     * The recipient tokens ({{user.first_name}} and the rest of the `user` group) in some text.
     *
     * A group email or newsletter goes out once, to everyone in BCC, so nothing can fill a token
     * that is different for each person: it would reach every member as it is written. The
     * composer refuses to send one, and this is how it finds them.
     *
     * @return list<string> Each token found, once, as written: `{{user.first_name}}`.
     */
    public static function recipientTokensIn(string ...$texts): array
    {
        preg_match_all('/\{\{\s*user\.[A-Za-z0-9_.]+\s*\}\}/', implode("\n", $texts), $found);

        return array_values(array_unique($found[0]));
    }

    /**
     * Why a group email with recipient tokens is not sent, naming them.
     *
     * @param list<string> $tokens As recipientTokensIn() found them.
     */
    public static function recipientTokensMessage(array $tokens): string
    {
        // phpcs:ignore Generic.Files.LineLength.TooLong
        $message = __('This email cannot be sent as it is: {0} would reach every member as written. A group email goes to everyone at once, so it cannot be filled in for each person. Remove it from the subject and the message (or from the template), then send again.', implode(', ', $tokens));

        return $message;
    }
}
