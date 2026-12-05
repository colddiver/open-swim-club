<?php
declare(strict_types=1);

namespace App\Service\Cms\Builder;

use App\Service\Cms\AbstractBlockBuilder;
use DOMElement;

/**
 * The site footer: the `footer` menu as columns of links, then a copyright line.
 *
 * The links are not the block's. They are a menu, edited in the menu editor like the navigation
 * bar, and rendered per request through `{{menu.footer}}` -- so adding a link is a matter of
 * typing its label and address once, in each language, with no markup and no tokens to define.
 * The block itself holds only what surrounds them.
 */
class FooterBuilder extends AbstractBlockBuilder
{
    public const SLUG = 'footer';

    /** The menu whose items are the footer's links. */
    public const MENU_HANDLE = 'footer';

    public function slug(): string
    {
        return self::SLUG;
    }

    public function label(): string
    {
        return __('Site footer');
    }

    public function schema(): array
    {
        return [
            'settings' => [
                self::bool('show_menu', __('Show the footer links'), true),
                self::bool('show_copyright', __('Show the copyright line'), true),
                self::text('copyright', __('Copyright line'), [
                    'help' => __('{{site.year}} is replaced by the current year and {{site.name}} by the club’s name.'),
                ]),
            ],
            'elements' => [],
            'root'     => [],
            'links'    => [[
                'label' => __('Edit the footer links'),
                'icon'  => 'bi-list-nested',
                'url'   => ['prefix' => 'Admin/Cms', 'controller' => 'Menus', 'action' => 'open', self::MENU_HANDLE],
            ]],
        ];
    }

    public function defaults(array $context = []): array
    {
        return [
            'settings' => [
                'show_menu'      => true,
                'show_copyright' => true,
                'copyright'      => ['values' => ['en' => '© {{site.year}} {{site.name}}']],
            ],
            'items' => [],
        ];
    }

    public function render(array $config, array $context = []): string
    {
        $s = (array)($config['settings'] ?? []);

        return $this->element('footer', [
            'menu'      => !empty($s['show_menu']) ? '{{menu.' . self::MENU_HANDLE . '}}' : '',
            'copyright' => !empty($s['show_copyright']) ? ($s['copyright'] ?? null) : null,
        ]);
    }

    /**
     * The copyright line of a footer written as HTML. Its links are not read here: they move into
     * the footer menu (see legacyColumns() and App\Service\Cms\FooterAdoption).
     */
    public function import(string $html): ?array
    {
        $xp = self::parse($html);
        if ($xp === null || self::legacyColumns($html) === null) {
            return null;
        }
        $line = self::first($xp, '//p[last()]');

        return [
            'settings' => [
                'show_menu'      => true,
                'show_copyright' => $line !== null,
                'copyright'      => $line !== null ? self::field(self::inner($line)) : null,
            ],
            'items' => [],
        ];
    }

    /**
     * The columns of links in a footer written as HTML -- the shape the seeded footer has, a row of
     * columns each with a heading and links -- or null when the markup is not that shape.
     *
     * @return array<int, array{heading: array|null, links: array<int, array{text: array|null, url: array|null}>}>|null
     */
    public static function legacyColumns(string $html): ?array
    {
        $xp = self::parse($html);
        if ($xp === null) {
            return null;
        }
        $row = self::first($xp, '//*[' . self::cls('row') . ']');
        if ($row === null) {
            return null;
        }

        $columns = [];
        foreach ($row->childNodes as $col) {
            if (!$col instanceof DOMElement) {
                continue;
            }
            $heading = self::first($xp, './/strong|.//h5|.//h6', $col);
            $links = [];
            foreach ($xp->query('.//a', $col) ?: [] as $a) {
                if ($a instanceof DOMElement) {
                    $links[] = ['text' => self::field(self::inner($a)), 'url' => self::field($a->getAttribute('href'))];
                }
            }
            if ($heading === null && !$links) {
                continue;
            }
            $columns[] = [
                'heading' => $heading !== null ? self::field(self::inner($heading)) : null,
                'links'   => $links,
            ];
        }

        return $columns ?: null;
    }
}
