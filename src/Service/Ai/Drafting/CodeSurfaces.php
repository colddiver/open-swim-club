<?php
declare(strict_types=1);

namespace App\Service\Ai\Drafting;

use App\Model\Entity\CmsThemeBlock;
use App\Model\Entity\CmsWidget;
use App\Service\Cms\BlockOwner;
use App\Service\Cms\Wording;
use App\Service\Email\EmailTokens;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * The code editors with an *Edit with AI* panel (Docs/ai-assistance.md, section 8). The SQL console
 * is not one: it is a superuser's, and what it runs is not reviewed by looking at a page.
 */
final class CodeSurfaces
{
    use LocatorAwareTrait;

    public const WIDGET = 'widget';
    public const WIDGET_TEMPLATE = 'widget_template';
    public const THEME_BLOCK = 'theme_block';
    public const SITE_STYLES = 'site_styles';
    public const EMAIL_SHELL = 'email_shell';

    /** How much of a token's value is told, enough to know it by. */
    private const VALUE_LENGTH = 80;

    /**
     * What AppController fills in for a widget attached to a meet or a season.
     */
    private const MEET_TOKENS = [
        'meet.name' => 'The meet\'s name',
        'meet.description' => 'The meet\'s description',
        'meet.start_date' => 'The day it starts',
        'meet.end_date' => 'The day it ends',
        'meet.registration_deadline' => 'The last day to register',
        'meet.register_url' => 'Address of the registration page',
        'meet.register_label' => 'What the registration button says',
        'meet.register_by_label' => 'The words "Register by:"',
        'meet.volunteer_url' => 'Address of the volunteer sign-up page',
        'meet.volunteer_label' => 'What the volunteer button says',
    ];
    private const SEASON_TOKENS = [
        'season.name' => 'The season\'s name',
        'season.description' => 'The season\'s description',
        'season.start_date' => 'The day it starts',
        'season.end_date' => 'The day it ends',
        'season.register_url' => 'Address of the membership registration page',
        'season.packages' => 'A table of the packages on sale today with their prices; stands alone, in a div',
    ];

    /**
     * @param list<string> $locales The configured languages.
     */
    public function __construct(private readonly array $locales)
    {
    }

    /**
     * A surface, or null when there is no such editor or no such record.
     */
    public function get(string $name, ?int $record): ?CodeSurface
    {
        return match ($name) {
            self::WIDGET => $this->widget($record),
            self::THEME_BLOCK => $this->themeBlock($record),
            self::WIDGET_TEMPLATE => new CodeSurface(
                self::WIDGET_TEMPLATE,
                'The HTML a new widget starts from on a swim club\'s website. Each widget made from it is then '
                . 'edited on its own, so its text is an example to replace. The site uses Bootstrap 5.3 and '
                . 'Bootstrap Icons.',
                $this->siteTokens(),
                cleaned: true,
            ),
            self::SITE_STYLES => new CodeSurface(
                self::SITE_STYLES,
                'The stylesheet a swim club adds to its website, loaded on every public page after Bootstrap 5.3 '
                . 'and the site\'s own stylesheet, which is in <background>. Prefer the club\'s colour tokens to '
                . 'colours of your own. Text must stay easy to read on its background.',
                $this->siteTokens(['color']),
                language: 'css',
                background: (string)file_get_contents(WWW_ROOT . 'css' . DS . 'site.css'),
            ),
            self::EMAIL_SHELL => new CodeSurface(
                self::EMAIL_SHELL,
                'The HTML around every message a swim club emails with this template: header, footer and '
                . 'styling. {{body}} is where the message goes. A mail program shows it, so lay it out with '
                . 'tables and inline styles; Bootstrap is not there. Everybody gets the same shell whatever '
                . 'their language, so text written in it is given in each of the languages.',
                $this->emailTokens(),
                required: ['body'],
            ),
            default => null,
        };
    }

    private function widget(?int $id): ?CodeSurface
    {
        $widget = $id === null
            ? null
            : $this->fetchTable('CmsWidgets')->find()->where(['CmsWidgets.id' => $id])->first();
        if (!$widget instanceof CmsWidget) {
            return null;
        }

        return new CodeSurface(
            self::WIDGET,
            'The HTML of a widget, a block on the public pages of a swim club\'s website. The site uses '
            . 'Bootstrap 5.3 and Bootstrap Icons; use their classes rather than styles of your own.',
            ($widget->meet_id ? self::MEET_TOKENS : [])
                + ($widget->season_id ? self::SEASON_TOKENS : [])
                + $this->siteTokens(),
            owner: BlockOwner::widget($widget),
            cleaned: true,
        );
    }

    private function themeBlock(?int $id): ?CodeSurface
    {
        $block = $id === null
            ? null
            : $this->fetchTable('CmsThemeBlocks')->find()->where(['CmsThemeBlocks.id' => $id])->first();
        if (!$block instanceof CmsThemeBlock) {
            return null;
        }

        return new CodeSurface(
            self::THEME_BLOCK,
            'The HTML of the block "' . $block->block_name . '", shown on every page of a swim club\'s website. '
            . 'The site uses Bootstrap 5.3 and Bootstrap Icons; use their classes rather than styles of your '
            . 'own. A {{menu.…}} token is a whole menu, drawn by the site.',
            $this->siteTokens(),
            owner: BlockOwner::themeBlock($block),
            cleaned: true,
        );
    }

    /**
     * The site's shared tokens and pictures. A token a block owns is that block's wording, and is not
     * offered; the block's own are known from its code.
     *
     * @param list<string> $types Only these types of token; every type when empty.
     * @return array<string, string>
     */
    private function siteTokens(array $types = []): array
    {
        $out = [];
        $wording = new Wording();
        $query = $this->fetchTable('CmsTokens')->find('translations')
            ->where(['CmsTokens.owner IS' => null])
            ->orderBy(['CmsTokens.token_key' => 'ASC']);
        if ($types !== []) {
            $query->where(['CmsTokens.type IN' => $types]);
        }
        foreach ($query->all() as $token) {
            $says = trim(strip_tags($wording->of($token, 'value')));
            $out[(string)$token->get('token_key')] = $token->get('type') . ': '
                . mb_substr($says, 0, self::VALUE_LENGTH);
        }
        foreach ($this->fetchTable('CmsMediaItems')->find('translations')->all() as $item) {
            $name = $wording->of($item, 'name');
            if ($name !== '') {
                $out['img.' . $name] = 'address of a picture: '
                    . mb_substr($wording->of($item, 'alt_text'), 0, self::VALUE_LENGTH);
            }
        }

        return $types === [] ? $out + ['site.year' => 'The current year'] : $out;
    }

    /**
     * @return array<string, string>
     */
    private function emailTokens(): array
    {
        $groups = EmailTokens::groups($this->locales);

        return $groups['system'] + $groups['user'] + $groups['meet'] + $groups['newsletter'] + $this->siteTokens();
    }
}
