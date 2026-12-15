<?php
declare(strict_types=1);

namespace App\Service\Ai\Drafting;

use App\Service\Email\EmailTokens;
use Cake\ORM\Locator\LocatorAwareTrait;
use Throwable;

/**
 * The screens that offer a writing aid, and what each one drafts (Docs/ai-assistance.md, section 8).
 */
final class Surfaces
{
    use LocatorAwareTrait;

    public const CAMPAIGN = 'campaign';
    public const EMAIL_TEMPLATE = 'email_template';
    public const NEWS = 'news';
    public const PAGE = 'page';
    public const MEET = 'meet';
    public const PRODUCT = 'product';
    public const MEDIA_ALT = 'media_alt';
    public const PHOTO_ALT = 'photo_alt';

    private const ALT_PURPOSE = 'The alt text of a picture on the swim club\'s website, read aloud to '
        . 'a person who cannot see it: what the picture shows that matters on the page, in one or two '
        . 'short sentences, at most 250 characters. Do not start with "image of" or "photo of". Name '
        . 'no person, even one you think you recognise; say "a swimmer" or "a coach". Read any words '
        . 'that are part of the picture (a sign, a banner) and say them when they matter.';

    /**
     * @param list<string> $locales The configured languages.
     */
    public function __construct(private readonly array $locales)
    {
    }

    public function get(string $name): ?Surface
    {
        return match ($name) {
            self::CAMPAIGN => new Surface(
                self::CAMPAIGN,
                'An email the swim club sends to its members: a subject line, and the message. The '
                . 'message is placed inside the club\'s email template, which already has the greeting '
                . 'banner, the logo and the footer, so write only the message itself. It goes to everyone at '
                . 'once, so it cannot name the person reading it: greet them all ("Hello everyone").',
                [
                    'subject' => ['type' => 'text', 'maxlength' => 300, 'label' => 'Subject line'],
                    'body' => ['type' => 'rich', 'maxlength' => null, 'label' => 'Message'],
                ],
                $this->campaignTokens(),
            ),
            self::EMAIL_TEMPLATE => new Surface(
                self::EMAIL_TEMPLATE,
                'An email template of the swim club: its subject line, and the default message used when '
                . 'an email is sent without one of its own (sign-up confirmations, reminders and the '
                . 'like). Reword it: clearer, plainer and friendlier, with the same meaning and the same '
                . 'facts. Every {{token}} in the current text must stay, in each language.',
                [
                    'subject' => ['type' => 'text', 'maxlength' => 300, 'label' => 'Subject line'],
                    'default_body' => ['type' => 'rich', 'maxlength' => null, 'label' => 'Default message'],
                ],
                $this->allEmailTokens(),
                keepTokens: true,
            ),
            self::NEWS => new Surface(
                self::NEWS,
                'A news article of the swim club, shown on its website and in its newsletter: a short '
                . 'title, and the article.',
                [
                    'title' => ['type' => 'text', 'maxlength' => 200, 'label' => 'Title'],
                    'message' => ['type' => 'rich', 'maxlength' => null, 'label' => 'Article'],
                ],
            ),
            self::PAGE => new Surface(
                self::PAGE,
                'A page of the swim club\'s website: its title, and its content. Any {{token}} in the '
                . 'current text is a piece of the site placed in the page; keep each one where it is.',
                [
                    'title' => ['type' => 'text', 'maxlength' => 255, 'label' => 'Title'],
                    'content' => ['type' => 'rich', 'maxlength' => null, 'label' => 'Content'],
                ],
                $this->cmsTokens(),
                keepTokens: true,
            ),
            self::MEET => new Surface(
                self::MEET,
                'The public announcement of a swim meet, shown on its page to swimmers and their '
                . 'families: what it is, when and where, its sessions, what it costs and by when to '
                . 'register. Take every date, time, place and amount from the facts, written as '
                . 'people read them, never from anywhere else.',
                ['description' => ['type' => 'rich', 'maxlength' => null, 'label' => 'Announcement']],
            ),
            self::PRODUCT => new Surface(
                self::PRODUCT,
                'The description of an item in the swim club\'s store, shown to members beside its '
                . 'photo and price: what it is, what it is for, and the sizes or colours it comes in '
                . 'when the facts list them. Do not repeat the price.',
                ['description' => ['type' => 'rich', 'maxlength' => null, 'label' => 'Description']],
            ),
            self::MEDIA_ALT => new Surface(
                self::MEDIA_ALT,
                self::ALT_PURPOSE . ' The notes, if any, say where the picture is used.',
                ['alt_text' => ['type' => 'textarea', 'maxlength' => 250, 'label' => 'Alt text']],
                image: true,
            ),
            self::PHOTO_ALT => new Surface(
                self::PHOTO_ALT,
                self::ALT_PURPOSE . ' It is a photograph of an item in the club\'s store: say what the '
                . 'item looks like (its colour, its logo, how it is shown), for a member choosing it.',
                ['alt_text' => ['type' => 'textarea', 'maxlength' => 250, 'label' => 'Alt text']],
                image: true,
            ),
            default => null,
        };
    }

    /**
     * The picture a surface describes, read from its saved record; empty when it has none.
     *
     * @return list<array{media_type: string, data: string}>
     */
    public function images(string $name, ?int $record): array
    {
        if ($record === null) {
            return [];
        }
        $picture = match ($name) {
            self::MEDIA_ALT => (new RecordImages())->mediaItem($record),
            self::PHOTO_ALT => (new RecordImages())->productPhoto($record),
            default => null,
        };

        return $picture !== null ? [$picture] : [];
    }

    /**
     * What a surface's text must say, read from its own record: the meet's dates, sessions, fees
     * and deadlines; the product's name and variants. Nothing else of either, and nobody's name.
     *
     * @return array<string, mixed>
     */
    public function facts(string $name, ?int $record): array
    {
        if ($record === null) {
            return [];
        }

        return match ($name) {
            self::MEET => (new RecordFacts())->meet($record),
            self::PRODUCT => (new RecordFacts())->product($record),
            default => [],
        };
    }

    /**
     * What a campaign's message can hold: the site's, the newsletter period's, and the club's own
     * CMS tokens. Not {{body}}, which is where the message goes, and not the recipient's
     * ({{user.first_name}}): a campaign goes to everyone at once in BCC, so nothing can fill them,
     * and the composer refuses to send one (EmailTokens::recipientTokensIn()).
     *
     * @return array<string, string>
     */
    private function campaignTokens(): array
    {
        $groups = EmailTokens::groups($this->locales);
        unset($groups['system']['body']);

        return $groups['system'] + $groups['newsletter'] + $this->cmsTokens();
    }

    /**
     * @return array<string, string>
     */
    private function allEmailTokens(): array
    {
        $groups = EmailTokens::groups($this->locales);

        return $groups['system'] + $groups['user'] + $groups['meet'] + $groups['newsletter'] + $this->cmsTokens();
    }

    /**
     * The club's own tokens, by key.
     *
     * @return array<string, string>
     */
    private function cmsTokens(): array
    {
        try {
            // A token a visual editor owns is part of its block (Docs/Widgets.md), not for prose.
            $keys = $this->fetchTable('CmsTokens')->find()->select(['token_key'])
                ->where(['CmsTokens.owner IS' => null])->all()
                ->map(fn($t): string => (string)$t->token_key)->toList();
        } catch (Throwable) {
            return [];
        }

        return array_fill_keys($keys, 'A text of the club\'s own');
    }
}
