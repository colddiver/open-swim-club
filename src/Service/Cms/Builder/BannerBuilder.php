<?php
declare(strict_types=1);

namespace App\Service\Cms\Builder;

use App\Service\Cms\AbstractBlockBuilder;

/**
 * The site banner: the club's logo and name across the top of every public page.
 *
 * The name and the logo's description start out linked to `site.name` and `site.logo_alt`, which
 * the settings screens keep up to date, so a banner nobody has touched follows the club's name
 * when it changes.
 */
class BannerBuilder extends AbstractBlockBuilder
{
    public const SLUG = 'banner';

    public function slug(): string
    {
        return self::SLUG;
    }

    public function label(): string
    {
        return __('Site banner');
    }

    public function schema(): array
    {
        return [
            'settings' => [
                self::bool('show_logo', __('Show the logo'), true),
                self::media('logo', __('Logo')),
                self::text('alt', __('Description of the logo for screen readers'), ['attribute' => true]),
                self::text('name', __('Club name')),
                self::text('tagline', __('Tagline'), ['help' => __('Optional. A short line under the name.')]),
                self::select('align', __('Alignment'), [
                    'start'  => __('Left'),
                    'center' => __('Centred'),
                ], 'start'),
            ],
            'elements' => [],
            'root'     => [],
        ];
    }

    public function defaults(array $context = []): array
    {
        return [
            'settings' => [
                'show_logo' => true,
                'logo'      => 'logo',
                'alt'       => ['key' => 'site.logo_alt', 'linked' => true],
                'name'      => ['key' => 'site.name', 'linked' => true],
                'tagline'   => null,
                'align'     => 'start',
            ],
            'items' => [],
        ];
    }

    public function render(array $config, array $context = []): string
    {
        $s = (array)($config['settings'] ?? []);

        return $this->element('banner', [
            'showLogo' => !empty($s['show_logo']) && (string)($s['logo'] ?? '') !== '',
            'logo'     => (string)($s['logo'] ?? ''),
            'alt'      => $s['alt'] ?? null,
            'name'     => $s['name'] ?? null,
            'tagline'  => $s['tagline'] ?? null,
            'center'   => ($s['align'] ?? 'start') === 'center',
        ]);
    }

    public function import(string $html): ?array
    {
        $xp = self::parse($html);
        if ($xp === null) {
            return null;
        }
        $name = self::first($xp, '//*[' . self::cls('site-name') . ']');
        if ($name === null) {
            return null;
        }
        $img = self::first($xp, '//img');
        $logo = '';
        if ($img !== null && preg_match('/^\{\{\s*img\.([^}]+?)\s*\}\}$/', $img->getAttribute('src'), $m)) {
            $logo = $m[1];
        }
        $tagline = self::first($xp, '//*[' . self::cls('site-tagline') . ']');
        $link = self::first($xp, '//a');
        $centred = $link !== null && str_contains($link->getAttribute('class'), 'justify-content-center');

        return [
            'settings' => [
                'show_logo' => $img !== null,
                'logo'      => $logo,
                'alt'       => $img !== null ? self::field($img->getAttribute('alt')) : null,
                'name'      => self::field(self::inner($name)),
                'tagline'   => $tagline !== null ? self::field(self::inner($tagline)) : null,
                'align'     => $centred ? 'center' : 'start',
            ],
            'items' => [],
        ];
    }
}
