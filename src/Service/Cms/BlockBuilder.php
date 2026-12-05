<?php
declare(strict_types=1);

namespace App\Service\Cms;

/**
 * One kind of block the visual editor can build: a carousel, a hero, the site banner.
 *
 * A builder is the only place that knows what its HTML looks like. It declares the elements a
 * block of its kind is made of and the fields each one has (schema()), and it turns a description
 * of those elements into markup (render()). It never reads markup back as a matter of course --
 * import() exists only to adopt a block written before the builder was, and may decline.
 *
 * The description is a plain array (stored as JSON in the block's `config`):
 *
 *     ['v' => 1, 'settings' => [field => value], 'items' => [
 *         ['uid' => 'k3x9', 'type' => 'slide', 'fields' => [field => value], 'items' => [...]],
 *     ]]
 *
 * A translated field's value is a token reference, `['key' => 'widget.4.k3x9.heading']`, plus
 * `'linked' => true` when the key belongs to somebody else (`site.name`, `meet.name`). Every other
 * field holds its value directly. VisualBlocks does the translating between this and the editor.
 *
 * Field definitions are arrays with:
 *   name, label, kind ('text'|'textarea'|'url'|'media'|'bool'|'select'|'number'),
 *   translated (text/textarea/url: true unless said otherwise), default, options (select),
 *   help, placeholder, attribute (rendered inside an HTML attribute -- quotes are refused),
 *   share ('credit': one token per distinct wording, shared between blocks, never owned).
 */
interface BlockBuilder
{
    /** Stored in the block's `builder` column. */
    public function slug(): string;

    /** What the editor calls this kind of block. */
    public function label(): string;

    /**
     * What a block of this kind is made of:
     *
     *     'settings' => [field, ...],                       fields of the block as a whole
     *     'elements' => [type => ['label', 'icon', 'summary' => field, 'thumb' => field,
     *                             'fields' => [...], 'children' => [type, ...]]],
     *     'root'     => [type, ...],                        element types allowed at the top
     *     'addMany'  => ['type' => 'slide', 'field' => 'image'] (optional: one element per
     *                   picked image, from the media picker)
     *     'links'    => [['label' => ..., 'url' => ...]]    (optional: screens that edit what the
     *                   block shows but the block itself does not hold -- the footer's menu)
     *
     * @return array<string, mixed>
     */
    public function schema(): array;

    /**
     * The editor state of a brand-new block: what a new carousel or a fresh banner starts as.
     * Translated fields may be given as ['values' => [locale => text]] or ['key' => …, 'linked' => true].
     *
     * @param array<string, mixed> $context what the block is attached to (meet_id, season_id, …)
     * @return array<string, mixed>
     */
    public function defaults(array $context = []): array;

    /**
     * The block's HTML. Translated fields come out as `{{key}}` placeholders, resolved per
     * language when the page is served.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context (dom ids and the like; 'id' is the block's own)
     */
    public function render(array $config, array $context = []): string;

    /**
     * Read a block written before this builder existed, as editor state, or null if this markup
     * is not one the builder recognises. Translated fields are returned as ['key' => …] when the
     * markup names a token, or ['values' => ['en' => …]] when the wording is written into it.
     *
     * @return array<string, mixed>|null
     */
    public function import(string $html): ?array;
}
