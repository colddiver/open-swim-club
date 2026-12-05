<?php
declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer as SymfonySanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Clean rich-text HTML on the way into the database (audit finding F7).
 *
 * The meet, season, package and product descriptions and the CMS pages are written in a rich-text
 * editor (Quill) and printed to the page without escaping, because they are meant to carry
 * formatting. That is safe only if what is stored cannot carry a script -- and nothing checked. A
 * compromised admin account (which F1 made a live concern) could have planted `<script>`, an
 * `onerror` handler, or a `javascript:` link in any of them.
 *
 * This runs each value through Symfony's HTML sanitiser, which rebuilds the HTML from an allow-list
 * -- so script, event handlers and dangerous URL schemes simply do not survive -- while keeping the
 * exact vocabulary Quill emits: its lists (`data-list` on `<li>`), its alignment and indent classes,
 * and the inline colours it sets. An allow-list rather than a hand-written blocklist, because the
 * blocklist is the thing that is famously easy to get subtly wrong; and Symfony's sanitiser is the
 * maintained one whose per-attribute control is granular enough not to mangle the editor's output.
 */
final class HtmlSanitizer
{
    private static ?SymfonySanitizer $sanitizer = null;

    public static function clean(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return $html;
        }

        return self::sanitizer()->sanitize($html);
    }

    private static function sanitizer(): SymfonySanitizer
    {
        if (self::$sanitizer !== null) {
            return self::$sanitizer;
        }

        $config = (new HtmlSanitizerConfig())
            // The safe formatting tags -- headings, lists, tables, links, images, emphasis,
            // blockquote, code -- with script, iframe, object, form and the like excluded.
            ->allowSafeElements()
            // Quill carries formatting in classes and inline styles, and marks a list item's kind
            // with data-list; the editor also leaves behind contenteditable chrome spans. Keeping
            // these means a saved-and-resaved document is not silently reformatted.
            ->allowAttribute('class', '*')
            ->allowAttribute('style', '*')
            ->allowAttribute('data-list', ['li'])
            ->allowAttribute('contenteditable', ['span'])
            // Links and images may be same-site (a page, an uploaded image) or absolute; a
            // javascript: or other unlisted scheme is dropped.
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['http', 'https', 'data'])
            ->allowRelativeMedias()
            // No length ceiling: a CMS page is legitimately long, and the cap would truncate it.
            ->withMaxInputLength(-1);

        return self::$sanitizer = new SymfonySanitizer($config);
    }
}
