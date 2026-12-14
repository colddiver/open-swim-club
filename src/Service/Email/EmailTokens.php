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
}
