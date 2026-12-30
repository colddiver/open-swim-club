<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Prepare;

use App\Lib\LocalPath;
use App\Service\Ai\Assistant\AssistantContext;
use App\Service\Ai\Assistant\Data\DataTool;
use App\Service\Ai\Assistant\Drafts;
use App\Service\Cms\Wording;
use Cake\ORM\TableRegistry;

/**
 * `draft_widget`: the new-widget form opened for a front-page panel (the jumbotron) the assistant
 * described: a heading, a few lines, membership packages with their prices, details and a button
 * (Docs/ai-assistance.md, 9, 6c).
 *
 * The packages are the site's own list of what is on sale (SeasonPackageList), so the model writes no
 * price: the panel follows the season. The person creates it, off, and turns it on themselves.
 */
final class WidgetDraft extends DataTool
{
    public const TYPE = 'jumbotron';

    private const POSITIONS = ['top', 'main-top', 'sidebar-top', 'sidebar-bottom'];
    private const MAX_ROWS = 20;

    public function name(): string
    {
        return 'draft_widget';
    }

    public function description(): string
    {
        return 'Draft a widget for the front page of the club\'s website: a coloured panel with a heading, a line '
            . 'or two of text, a short list and a button, in each of the club\'s languages ('
            . implode(', ', Wording::languages()) . '). To show membership packages and prices, set '
            . 'show_packages: the site lists what is on sale the day the page is seen, so never write them in '
            . 'the text or the details. A panel is brief: for a full explanation '
            . 'with tables, use draft_page, and have the button lead to that page. Returns a link. Nothing is '
            . 'created or shown: the person opens it, creates the widget, checks it and turns it on. It makes new '
            . 'widgets only; it cannot change one there is.';
    }

    public function schema(): array
    {
        $properties = [
            'name' => ['type' => 'string', 'description' => 'What the widget is called in the list of widgets'],
            'position' => [
                'type' => 'string',
                'enum' => self::POSITIONS,
                'description' => 'Where on the front page: top is the full width (default)',
            ],
            'season_id' => ['type' => 'integer', 'description' => 'The season it is about, from list_seasons'],
            'show_packages' => [
                'type' => 'boolean',
                'description' => 'List the packages on sale with their prices: those of season_id, or without one, '
                    . 'of whichever season is open for registration at the time',
            ],
            'button_address' => [
                'type' => 'string',
                'description' => 'Where the button leads: a path on this site, such as /content/<slug>. Without one, '
                    . 'the registration page',
            ],
        ];
        $detail = [];
        foreach (Wording::languages() as $locale) {
            $properties['heading_' . $locale] = ['type' => 'string', 'description' => 'The heading, in ' . $locale];
            $properties['text_' . $locale] = [
                'type' => 'string',
                'description' => 'Plain text under the heading, one or two sentences, in ' . $locale,
            ];
            $properties['note_' . $locale] = [
                'type' => 'string',
                'description' => 'A line of small print, in ' . $locale,
            ];
            $properties['button_' . $locale] = [
                'type' => 'string',
                'description' => 'What the button says, in ' . $locale,
            ];
            $detail['label_' . $locale] = ['type' => 'string'];
            $detail['value_' . $locale] = ['type' => 'string'];
        }
        $properties['details'] = [
            'type' => 'array',
            'items' => self::object($detail),
            'description' => 'Other short lines, each a label and a value, practice times, say',
        ];

        return self::object($properties, ['name', 'heading_' . Wording::mainLanguage()]);
    }

    protected function screen(array $input): array
    {
        return ['prefix' => 'Admin', 'controller' => 'Widgets', 'action' => 'create'];
    }

    protected function read(array $input, AssistantContext $context): array|string
    {
        $prepared = self::prefill($input);
        if (is_string($prepared)) {
            return $prepared;
        }

        return [
            'open' => Drafts::link($this->screen($input), $context),
            'shows_packages_on_sale' => $prepared['state']['settings']['packages'],
            'next' => 'Give the person the link. They press Next, which creates the widget switched off and opens it '
                . 'in the visual editor with a preview; they check it, save it, and turn it on in the list of '
                . 'widgets. The list of packages follows the season; everything else stays as written.',
        ];
    }

    /**
     * The new widget from what the tool was called with, or why there is none: its columns, and the
     * state VisualBlocks::createWidget() builds it from.
     *
     * @param array<string, mixed> $input
     * @return array{attributes: array<string, mixed>, state: array<string, mixed>}|string
     */
    public static function prefill(array $input): array|string
    {
        $name = trim(mb_substr((string)($input['name'] ?? ''), 0, 255));
        $heading = self::said($input, 'heading');
        if ($name === '' || !isset($heading[Wording::mainLanguage()])) {
            return 'A widget needs a name and a heading. Write them, then call this again.';
        }
        $seasonId = self::id($input, 'season_id');
        // Qualified: seasons are translated, and their translations join tables with an id too.
        $exists = $seasonId === null
            || TableRegistry::getTableLocator()->get('Seasons')->exists(['Seasons.id' => $seasonId]);
        if (!$exists) {
            return 'There is no such season. Use list_seasons.';
        }

        $items = [];
        foreach (array_slice((array)($input['details'] ?? []), 0, self::MAX_ROWS) as $detail) {
            $label = self::said((array)$detail, 'label');
            $value = self::said((array)$detail, 'value');
            if ($label !== [] || $value !== []) {
                $items[] = ['type' => 'detail', 'fields' => [
                    'label' => ['values' => $label],
                    'value' => ['values' => $value],
                ]];
            }
        }
        $button = self::said($input, 'button');
        $address = LocalPath::from($input['button_address'] ?? null);
        if ($button !== []) {
            $items[] = ['type' => 'button', 'fields' => [
                'label' => ['values' => $button],
                'url' => $address === null && $seasonId !== null
                    ? ['key' => 'season.register_url', 'linked' => true]
                    : ['values' => array_fill_keys(Wording::languages(), $address ?? '/seasons/register')],
                'style' => 'warning',
                'icon' => 'bi-arrow-right',
            ]];
        }

        $position = $input['position'] ?? null;

        return [
            'attributes' => [
                'name' => $name,
                'position' => in_array($position, self::POSITIONS, true) ? $position : 'top',
                'season_id' => $seasonId,
                'is_active' => false,
                'sort_order' => 0,
            ],
            'state' => [
                'settings' => [
                    'heading' => ['values' => $heading],
                    'lead' => ['values' => self::said($input, 'text')],
                    'note' => ['values' => self::said($input, 'note')],
                    'packages' => !empty($input['show_packages']),
                ],
                'items' => $items,
            ],
        ];
    }

    /**
     * A field's wording in each language that has it, as plain text.
     *
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    private static function said(array $input, string $field): array
    {
        $said = [];
        foreach (Wording::languages() as $locale) {
            $value = $input[$field . '_' . $locale] ?? '';
            $value = is_scalar($value) ? trim(mb_substr(strip_tags((string)$value), 0, 1000)) : '';
            if ($value !== '') {
                $said[$locale] = $value;
            }
        }

        return $said;
    }
}
