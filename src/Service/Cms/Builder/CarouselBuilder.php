<?php
declare(strict_types=1);

namespace App\Service\Cms\Builder;

use App\Service\Cms\AbstractBlockBuilder;
use DOMElement;

/**
 * A Bootstrap carousel: photographs in an order, each with an optional caption and link.
 *
 * Replaces the carousel wizard, which kept no record of what it built and had to recover the
 * slides from its own markup by regular expression -- keyed on the photo, so a slide could not
 * change its photo without losing its caption, nor show the same photo twice.
 *
 * The markup is the wizard's, attribute for attribute, so a carousel the wizard made is adopted
 * without a byte of its rendering changing (see import()).
 */
class CarouselBuilder extends AbstractBlockBuilder
{
    public const SLUG = 'carousel';

    /** Bootstrap's own default; written into the markup only when it is changed. */
    private const DEFAULT_INTERVAL = 5000;

    public function slug(): string
    {
        return self::SLUG;
    }

    public function label(): string
    {
        return __('Photo carousel');
    }

    public function schema(): array
    {
        return [
            'settings' => [
                self::number('interval', __('Seconds per slide'), self::DEFAULT_INTERVAL / 1000, [
                    'min' => 1,
                    'max' => 60,
                ]),
                self::bool('fade', __('Fade between slides instead of sliding'), false),
                self::bool('indicators', __('Show the dots under the slides'), true),
                self::bool('controls', __('Show the previous and next arrows'), true),
            ],
            'elements' => [
                'slide' => [
                    'label'   => __('Slide'),
                    'add'     => __('Add a slide'),
                    'icon'    => 'bi-image',
                    'summary' => 'heading',
                    'thumb'   => 'image',
                    'fields'  => [
                        self::media('image', __('Photo'), ['required' => true]),
                        self::text('heading', __('Heading'), ['help' => __('Shown over the photo on larger screens.')]),
                        self::textarea('text', __('Text'), ['placeholder' => __('One short paragraph.')]),
                        self::text('credit', __('Photo credit'), [
                            'share'       => 'credit',
                            'placeholder' => __('e.g. Photo: Jane Doe'),
                            'help'        => __('Photos sharing the same credit wording reuse one token.'),
                        ]),
                        self::text('alt', __('Description for screen readers'), [
                            'attribute' => true,
                            'help'      => __('What the photo shows. Left blank, the heading is used.'),
                        ]),
                        self::url('link', __('Link'), [
                            'help' => __('Optional. Clicking the photo opens this address.'),
                        ]),
                    ],
                    'children' => [],
                ],
            ],
            'root'    => ['slide'],
            'addMany' => ['type' => 'slide', 'field' => 'image', 'label' => __('Add several photos')],
        ];
    }

    public function defaults(array $context = []): array
    {
        return [
            'settings' => [
                'interval'   => self::DEFAULT_INTERVAL / 1000,
                'fade'       => false,
                'indicators' => true,
                'controls'   => true,
            ],
            'items'    => [],
        ];
    }

    public function render(array $config, array $context = []): string
    {
        $settings = (array)($config['settings'] ?? []);
        $domId    = (string)($config['meta']['dom_id'] ?? '');
        if ($domId === '') {
            $domId = 'carousel-w' . (int)($context['id'] ?? 0);
        }
        $seconds  = max(1, min(60, (int)($settings['interval'] ?? self::DEFAULT_INTERVAL / 1000)));

        $slides = array_values(array_filter(
            (array)($config['items'] ?? []),
            fn($item): bool => ($item['type'] ?? '') === 'slide' && (string)($item['fields']['image'] ?? '') !== '',
        ));

        return $this->element('carousel', [
            'domId'      => $domId,
            'interval'   => $seconds * 1000 === self::DEFAULT_INTERVAL ? null : $seconds * 1000,
            'fade'       => !empty($settings['fade']),
            'indicators' => !array_key_exists('indicators', $settings) || !empty($settings['indicators']),
            'controls'   => !array_key_exists('controls', $settings) || !empty($settings['controls']),
            'slides'     => $slides,
        ]);
    }

    public function import(string $html): ?array
    {
        $xp = self::parse($html);
        if ($xp === null) {
            return null;
        }
        $root = self::first($xp, '//*[' . self::cls('carousel') . ']');
        if ($root === null) {
            return null;
        }

        $items = [];
        foreach ($xp->query('.//*[' . self::cls('carousel-item') . ']', $root) ?: [] as $slide) {
            $img = self::first($xp, './/img', $slide);
            if ($img === null || !preg_match('/^\{\{\s*img\.([^}]+?)\s*\}\}$/', $img->getAttribute('src'), $m)) {
                return null;     // a picture that is not a media item: nothing here can edit it
            }
            $caption = self::first($xp, './/*[' . self::cls('carousel-caption') . ']', $slide);
            $heading = $caption ? self::field(self::inner(self::first($xp, './/h5', $caption))) : null;
            $fields = [
                'image'   => $m[1],
                'heading' => $heading,
                'text'    => $caption ? self::field(self::inner(self::first($xp, './/p', $caption))) : null,
                'credit'  => $caption ? self::field(self::inner(self::first($xp, './/small', $caption))) : null,
                'alt'     => null,
                'link'    => null,
            ];
            // The wizard used the heading as the alt text; anything else was written on purpose.
            $alt = self::field($img->getAttribute('alt'));
            if ($alt !== null && $alt !== $heading) {
                $fields['alt'] = $alt;
            }
            $anchor = $img->parentNode;
            if ($anchor instanceof DOMElement && $anchor->nodeName === 'a') {
                $fields['link'] = self::field($anchor->getAttribute('href'));
            }
            $fields  = array_filter($fields, fn($v) => $v !== null);
            $items[] = ['uid' => self::uid(), 'type' => 'slide', 'fields' => $fields];
        }

        $interval = (int)$root->getAttribute('data-bs-interval');

        return [
            'meta'     => ['dom_id' => $root->getAttribute('id')],
            'settings' => [
                'interval'   => $interval > 0 ? (int)round($interval / 1000) : self::DEFAULT_INTERVAL / 1000,
                'fade'       => str_contains(' ' . $root->getAttribute('class') . ' ', ' carousel-fade '),
                'indicators' => self::first($xp, './/*[' . self::cls('carousel-indicators') . ']', $root) !== null,
                'controls'   => self::first($xp, './/*[' . self::cls('carousel-control-prev') . ']', $root) !== null,
            ],
            'items'    => $items,
        ];
    }
}
