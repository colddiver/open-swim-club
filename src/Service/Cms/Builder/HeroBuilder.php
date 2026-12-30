<?php
declare(strict_types=1);

namespace App\Service\Cms\Builder;

use App\Service\Cms\AbstractBlockBuilder;
use App\Service\Cms\SeasonPackageList;
use DOMElement;

/**
 * A hero banner (the "jumbotron" widget type): a heading over the club's colour or a photograph,
 * a few lines under it, an optional list of details, and buttons.
 *
 * One builder for what used to be written four times over -- by the jumbotron wizard, and by hand
 * in the meet wizard, the season wizard and group orders, each a slightly different copy of the
 * same markup. Those three now describe their banner and let this render it; the computed
 * placeholders they rely on (`{{meet.name}}`, `{{season.register_url}}`) arrive as linked fields.
 */
class HeroBuilder extends AbstractBlockBuilder
{
    public const SLUG = 'hero';

    /** The club colour, deepening towards the corner: what every hero on the site used. */
    private const CLUB_BACKGROUND = 'background:linear-gradient(135deg,var(--club-primary) 0%,'
        . 'color-mix(in srgb,var(--club-primary) 60%,#000) 100%)';

    public function slug(): string
    {
        return self::SLUG;
    }

    public function label(): string
    {
        return __('Hero banner');
    }

    public function schema(): array
    {
        return [
            'settings' => [
                self::text('heading', __('Heading')),
                self::textarea('lead', __('Text under the heading'), ['help' => __('Optional.')]),
                self::text('note', __('Small print'), [
                    'help' => __('Optional. A short line in smaller type, such as a deadline.'),
                ]),
                self::select('note_icon', __('Small print icon'), self::ICONS, ''),
                self::bool('packages', __('List the membership packages on sale'), false, [
                    'help' => __('With their prices, as they are the day the page is seen.'),
                ]),
                self::media('image', __('Picture beside the text'), ['help' => __('Optional.')]),
                self::media('background', __('Background photo'), [
                    'help' => __('Optional. Without one, the club colour is used.'),
                ]),
                self::select('align', __('Text position'), [
                    'end'    => __('Bottom'),
                    'center' => __('Middle'),
                ], 'end'),
                self::number('min_height', __('Minimum height (pixels)'), 220, ['min' => 120, 'max' => 800]),
            ],
            'elements' => [
                'detail' => [
                    'label'    => __('Detail'),
                    'add'      => __('Add a detail'),
                    'icon'     => 'bi-list-ul',
                    'summary'  => 'label',
                    'fields'   => [
                        self::text('label', __('Label'), ['placeholder' => __('e.g. Registration opens')]),
                        self::text('value', __('Value')),
                    ],
                    'children' => [],
                ],
                'button' => [
                    'label'    => __('Button'),
                    'add'      => __('Add a button'),
                    'icon'     => 'bi-hand-index',
                    'summary'  => 'label',
                    'fields'   => [
                        self::text('label', __('Label')),
                        self::url('url', __('Address')),
                        self::select('style', __('Colour'), [
                            'warning'       => __('Yellow'),
                            'success'       => __('Green'),
                            'primary'       => __('Club colour'),
                            'light'         => __('White'),
                            'outline-light' => __('White outline'),
                        ], 'warning'),
                        self::select('icon', __('Icon'), self::ICONS, ''),
                    ],
                    'children' => [],
                ],
            ],
            'root' => ['detail', 'button'],
        ];
    }

    public function defaults(array $context = []): array
    {
        return [
            'settings' => [
                'heading'    => ['values' => ['en' => __('Welcome')]],
                'align'      => 'end',
                'min_height' => 220,
            ],
            'items' => [],
        ];
    }

    public function render(array $config, array $context = []): string
    {
        $s = (array)($config['settings'] ?? []);
        $items = (array)($config['items'] ?? []);
        $background = (string)($s['background'] ?? '');

        return $this->element('hero', [
            's'          => $s,
            'packages'   => !empty($s['packages']) ? '{{' . SeasonPackageList::TOKEN . '}}' : '',
            'height'     => max(120, min(800, (int)($s['min_height'] ?? 220))),
            'center'     => ($s['align'] ?? 'end') === 'center',
            'background' => $background !== ''
                ? 'background:linear-gradient(rgba(0,0,0,.45),rgba(0,0,0,.45)),'
                    . "url('{{img." . $background . "}}') center/cover"
                : self::CLUB_BACKGROUND,
            'image'      => self::imageSrc((string)($s['image'] ?? '')),
            'details'    => array_values(array_filter($items, fn($i): bool => ($i['type'] ?? '') === 'detail')),
            'buttons'    => array_values(array_filter($items, fn($i): bool => ($i['type'] ?? '') === 'button')),
        ]);
    }

    /** `{{img.name}}` for a media item, or an address as it is (a group order's product photo). */
    private static function imageSrc(string $image): string
    {
        if ($image === '') {
            return '';
        }

        return str_starts_with($image, '/') ? $image : '{{img.' . $image . '}}';
    }

    public function import(string $html): ?array
    {
        $xp = self::parse($html);
        if ($xp === null) {
            return null;
        }
        $root = self::first($xp, '/html/body/*[1]');
        $h1 = self::first($xp, '//h1');
        if ($root === null || $h1 === null) {
            return null;
        }

        $lead = self::first($xp, '//p[' . self::cls('lead') . ']');
        $note = self::first($xp, '//p[' . self::cls('small') . ']');
        $noteIcon = '';
        if ($note !== null) {
            $i = self::first($xp, './/i', $note);
            if ($i !== null && preg_match('/\b(bi-[a-z0-9-]+)\b/', $i->getAttribute('class'), $m) && $m[1] !== 'bi') {
                $noteIcon = array_key_exists($m[1], self::ICONS) ? $m[1] : '';
                $i->parentNode?->removeChild($i);
            }
        }

        $items = [];
        $terms = $xp->query('//dl/dt') ?: [];
        foreach ($terms as $dt) {
            $dd = $dt->nextSibling;
            while ($dd !== null && !($dd instanceof DOMElement)) {
                $dd = $dd->nextSibling;
            }
            $items[] = ['uid' => self::uid(), 'type' => 'detail', 'fields' => [
                'label' => self::field(self::inner($dt instanceof DOMElement ? $dt : null)),
                'value' => $dd instanceof DOMElement && $dd->nodeName === 'dd' ? self::field(self::inner($dd)) : null,
            ]];
        }
        foreach ($xp->query('//a[' . self::cls('btn') . ']') ?: [] as $a) {
            if (!$a instanceof DOMElement) {
                continue;
            }
            $style = 'warning';
            if (preg_match('/\bbtn-(outline-light|warning|success|primary|light)\b/', $a->getAttribute('class'), $m)) {
                $style = $m[1];
            }
            $icon = '';
            $i = self::first($xp, './/i', $a);
            if ($i !== null) {
                $found = preg_match('/\b(bi-[a-z0-9-]+)\b/', $i->getAttribute('class'), $m);
                if ($found && array_key_exists($m[1], self::ICONS)) {
                    $icon = $m[1];
                }
                $i->parentNode?->removeChild($i);
            }
            $href = $a->getAttribute('href');
            $items[] = ['uid' => self::uid(), 'type' => 'button', 'fields' => [
                'label' => self::field(self::inner($a)),
                'url'   => $href !== '' && $href !== '#' ? self::field($href) : null,
                'style' => $style,
                'icon'  => $icon,
            ]];
        }

        $image = '';
        $img = self::first($xp, '//img');
        if ($img !== null) {
            $src = $img->getAttribute('src');
            $path  = str_starts_with($src, '/') ? $src : '';
            $image = preg_match('/^\{\{\s*img\.([^}]+?)\s*\}\}$/', $src, $m) ? $m[1] : $path;
        }
        $style = $root->getAttribute('style');
        $minHeight = preg_match('/min-height:\s*(\d+)px/', $style, $m) ? (int)$m[1] : 220;
        $background = preg_match("/url\\('\\{\\{img\\.([^}]+)\\}\\}'\\)/", $style, $m) ? $m[1] : '';

        return [
            'settings' => [
                'heading'    => self::field(self::inner($h1)),
                'lead'       => $lead !== null ? self::field(self::inner($lead)) : null,
                'note'       => $note !== null ? self::field(self::inner($note)) : null,
                'note_icon'  => $noteIcon,
                'packages'   => str_contains($html, '{{' . SeasonPackageList::TOKEN . '}}'),
                'image'      => $image,
                'background' => $background,
                'align'      => str_contains($root->getAttribute('class'), 'align-items-center') ? 'center' : 'end',
                'min_height' => $minHeight,
            ],
            'items' => $items,
        ];
    }
}
