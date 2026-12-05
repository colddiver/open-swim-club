<?php
declare(strict_types=1);

namespace App\Service\Cms\Builder;

use App\Service\Cms\AbstractBlockBuilder;

/**
 * The schema of a menu, for the visual editor.
 *
 * Not a block: a menu is rows in `cms_menu_items`, rendered per request, and App\Service\Cms\
 * MenuEditor reads and writes those rows. This only tells the editor what a menu item is made of,
 * so the navigation bar and the footer links are edited exactly as a carousel's slides are.
 */
class MenuBuilder extends AbstractBlockBuilder
{
    public const SLUG = 'menu';

    /**
     * @param array<int|string, string> $pages published CMS pages, id => title, for "link to a page"
     */
    public function __construct(private array $pages = [])
    {
    }

    public function slug(): string
    {
        return self::SLUG;
    }

    public function label(): string
    {
        return __('Menu');
    }

    public function schema(): array
    {
        $fields = [
            self::text('label', __('Label'), ['required' => true]),
            self::select('link_type', __('Links to'), [
                'url'      => __('An address'),
                'cms_page' => __('A page of this site'),
            ], 'url'),
            self::url('url', __('Address'), [
                'placeholder' => __('/meets or https://…'),
                'help'        => __(
                    'Used when it links to an address. A link with links under it is a heading (footer) '
                    . 'or a drop-down (navigation bar), and its own address is not used.',
                ),
            ]),
            self::select('cms_page_id', __('Page'), ['' => '—'] + array_map('strval', $this->pages), '', [
                'help' => __('Used when it links to a page. The link follows the page if its address changes.'),
            ]),
            self::bool('opens_new_tab', __('Open in a new tab'), false),
            self::bool('is_visible', __('Visible'), true),
        ];

        return [
            'settings' => [],
            'elements' => [
                'item' => [
                    'label'    => __('Link'),
                    'add'      => __('Add a link'),
                    'icon'     => 'bi-link-45deg',
                    'summary'  => 'label',
                    'fields'   => $fields,
                    'children' => ['item'],
                ],
            ],
            'root'     => ['item'],
            'maxDepth' => 2,
        ];
    }

    public function defaults(array $context = []): array
    {
        return ['settings' => [], 'items' => []];
    }

    public function render(array $config, array $context = []): string
    {
        return '';
    }

    public function import(string $html): ?array
    {
        return null;
    }
}
