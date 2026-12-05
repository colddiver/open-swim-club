<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\View\Helper;

/**
 * Where to send somebody who is about to edit markup by hand.
 *
 * The club's site is built on Bootstrap, so the honest answer to "what classes can I use here?" is
 * Bootstrap's own documentation. Handing over a homepage to search from is not much of an answer,
 * though, so this maps what is being edited to the page about that thing.
 *
 * Kept in one place because these are outward links that rot: a framework reorganises its
 * documentation and every screen quoting it is wrong at once. One list is one thing to re-check.
 *
 * Verified against the 5.3 documentation on 2026-09-11. The jumbotron entry points at an example
 * rather than a component on purpose -- Bootstrap dropped the component in 5.0 and its own
 * migration note sends readers to that example instead.
 */
class BootstrapDocsHelper extends Helper
{
    private const BASE = 'https://getbootstrap.com/docs/5.3/';

    /**
     * @return array{url: string, label: string}|null Null where the framework does not apply.
     */
    public function forWidgetType(?string $slug): ?array
    {
        return match ($slug) {
            'carousel' => [
                'url'   => self::BASE . 'components/carousel/',
                'label' => __('Bootstrap: the carousel component'),
            ],
            'jumbotron' => [
                'url'   => self::BASE . 'examples/jumbotron/',
                'label' => __('Bootstrap: building a jumbotron from utilities'),
            ],
            default => [
                'url'   => self::BASE . 'components/',
                'label' => __('Bootstrap: the components you can use'),
            ],
        };
    }

    /** For a stylesheet rather than a block of markup. */
    public function forStyles(): array
    {
        return [
            'url'   => self::BASE . 'customize/css-variables/',
            'label' => __('Bootstrap: the variables that set colours and spacing'),
        ];
    }

    /** For a block of markup that is not a widget -- a theme block, a template. */
    public function forMarkup(): array
    {
        return [
            'url'   => self::BASE . 'utilities/spacing/',
            'label' => __('Bootstrap: layout and spacing utilities'),
        ];
    }
}
