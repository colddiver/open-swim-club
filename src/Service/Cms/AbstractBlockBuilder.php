<?php
declare(strict_types=1);

namespace App\Service\Cms;

use Cake\View\View;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * What every builder shares: field declarations, rendering through a view element, and the
 * reading of older markup for import().
 */
abstract class AbstractBlockBuilder implements BlockBuilder
{
    /** Bootstrap Icons a button or a note may carry. Short on purpose: a picker, not a catalogue. */
    protected const ICONS = [
        ''                    => '—',
        'bi-arrow-right'      => 'arrow-right',
        'bi-calendar-check'   => 'calendar-check',
        'bi-calendar-event'   => 'calendar-event',
        'bi-cart-plus'        => 'cart-plus',
        'bi-clock'            => 'clock',
        'bi-envelope'         => 'envelope',
        'bi-hand-thumbs-up'   => 'hand-thumbs-up',
        'bi-info-circle'      => 'info-circle',
        'bi-megaphone'        => 'megaphone',
        'bi-pencil-square'    => 'pencil-square',
        'bi-people'           => 'people',
        'bi-trophy'           => 'trophy',
    ];

    // ── Field declarations ───────────────────────────────────────────────────

    /** @return array<string, mixed> */
    protected static function text(string $name, string $label, array $extra = []): array
    {
        return ['name' => $name, 'label' => $label, 'kind' => 'text', 'translated' => true] + $extra;
    }

    /** @return array<string, mixed> */
    protected static function textarea(string $name, string $label, array $extra = []): array
    {
        return ['name' => $name, 'label' => $label, 'kind' => 'textarea', 'translated' => true] + $extra;
    }

    /** @return array<string, mixed> */
    protected static function url(string $name, string $label, array $extra = []): array
    {
        return ['name' => $name, 'label' => $label, 'kind' => 'url', 'translated' => true, 'attribute' => true]
            + $extra;
    }

    /** @return array<string, mixed> */
    protected static function media(string $name, string $label, array $extra = []): array
    {
        return ['name' => $name, 'label' => $label, 'kind' => 'media', 'translated' => false] + $extra;
    }

    /** @return array<string, mixed> */
    protected static function bool(string $name, string $label, bool $default, array $extra = []): array
    {
        return ['name' => $name, 'label' => $label, 'kind' => 'bool', 'translated' => false, 'default' => $default]
            + $extra;
    }

    /**
     * @param array<string, string> $options value => label
     * @return array<string, mixed>
     */
    protected static function select(
        string $name,
        string $label,
        array $options,
        string $default,
        array $extra = [],
    ): array {
        return [
            'name' => $name, 'label' => $label, 'kind' => 'select', 'translated' => false,
            'options' => $options, 'default' => $default,
        ] + $extra;
    }

    /** @return array<string, mixed> */
    protected static function number(string $name, string $label, int $default, array $extra = []): array
    {
        return ['name' => $name, 'label' => $label, 'kind' => 'number', 'translated' => false, 'default' => $default]
            + $extra;
    }

    // ── Rendering ────────────────────────────────────────────────────────────

    /**
     * Render templates/element/blocks/<name>.php with the config and a helper for placeholders.
     *
     * A plain View rather than AppView: the elements use no helper, and a block rendered from a
     * command or from inside another controller's action must not depend on that action's view.
     *
     * @param array<string, mixed> $vars
     */
    protected function element(string $name, array $vars): string
    {
        $vars['tok'] = static fn(mixed $ref): string => self::placeholder($ref);
        $html = (new View())->element('blocks/' . $name, $vars);

        // Elements end on a newline and indent by habit; stored markup should not carry blank lines.
        return trim((string)preg_replace("/\n\\s*\n/", "\n", $html)) . "\n";
    }

    /** `{{key}}` for a translated field's reference, or '' when the field is empty. */
    public static function placeholder(mixed $ref): string
    {
        $key = is_array($ref) ? (string)($ref['key'] ?? '') : '';

        return $key === '' ? '' : '{{' . $key . '}}';
    }

    /** True when a translated field has something to show. */
    protected static function has(mixed $ref): bool
    {
        return self::placeholder($ref) !== '';
    }

    // ── Reading older markup ─────────────────────────────────────────────────

    /** Parse an HTML fragment; the root of what was given is the <body>'s children. */
    protected static function parse(string $html): ?DOMXPath
    {
        if (trim($html) === '') {
            return null;
        }
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $doc->loadHTML(
            '<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>',
            LIBXML_NOERROR | LIBXML_NOWARNING,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded ? new DOMXPath($doc) : null;
    }

    /** First element matching an XPath, relative to $context when given. */
    protected static function first(DOMXPath $xp, string $query, ?DOMNode $context = null): ?DOMElement
    {
        $nodes = $context ? $xp->query($query, $context) : $xp->query($query);
        $node = $nodes !== false ? $nodes->item(0) : null;

        return $node instanceof DOMElement ? $node : null;
    }

    /** XPath for "has this class". */
    protected static function cls(string $class): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
    }

    /** An element's inner HTML, trimmed. */
    protected static function inner(?DOMElement $el): string
    {
        if ($el === null) {
            return '';
        }
        $html = '';
        foreach ($el->childNodes as $child) {
            $html .= (string)$el->ownerDocument?->saveHTML($child);
        }

        return trim($html);
    }

    /**
     * A translated field read from older markup: a token reference when the wording is exactly one
     * placeholder, otherwise the wording itself as the English value.
     *
     * @return array<string, mixed>|null null when there is nothing there
     */
    protected static function field(string $content): ?array
    {
        $content = trim(html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($content === '') {
            return null;
        }
        if (preg_match('/^\{\{\s*([^{}]+?)\s*\}\}$/', $content, $m)) {
            return ['key' => $m[1]];
        }

        return ['values' => ['en' => $content]];
    }

    /** Collapse whitespace so two renderings of the same markup compare equal. */
    public static function normalise(string $html): string
    {
        $html = (string)preg_replace('/\s+/', ' ', $html);
        $html = (string)preg_replace('/>\s+</', '><', $html);
        $html = (string)preg_replace('/\s+>/', '>', $html);

        return trim($html);
    }

    /** A fresh element id: short, lower-case, unique enough within one block. */
    public static function uid(): string
    {
        return substr(bin2hex(random_bytes(4)), 0, 6);
    }
}
