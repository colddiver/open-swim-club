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
    /** What the code editors' markup uses beyond a rich-text editor's, on any element. */
    private const CODE_ATTRIBUTES = [
        'id', 'role', 'aria-controls', 'aria-current', 'aria-describedby', 'aria-expanded', 'aria-hidden',
        'aria-label', 'aria-labelledby', 'aria-live', 'data-bs-dismiss', 'data-bs-interval', 'data-bs-parent',
        'data-bs-pause', 'data-bs-ride', 'data-bs-slide', 'data-bs-slide-to', 'data-bs-target', 'data-bs-theme',
        'data-bs-toggle', 'data-bs-touch', 'data-bs-wrap',
    ];

    /** The one handler the site's own blocks carry: a logo that is missing is not shown. */
    private const HIDE_IF_MISSING = 'onerror="this.style.display=\'none\'"';

    private static ?SymfonySanitizer $sanitizer = null;

    private static ?SymfonySanitizer $code = null;

    public static function clean(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return $html;
        }

        return self::keepingPlaceholders($html, fn(string $h): string => self::sanitizer()->sanitize($h));
    }

    /**
     * The same for markup written in a code editor by somebody who is not a superuser: the layout,
     * Bootstrap's carousels and menus, and embedded pages from other sites stay; nothing that runs
     * on this one does.
     */
    public static function cleanCode(string $html): string
    {
        if (trim($html) === '') {
            return $html;
        }
        $mark = 'missing' . bin2hex(random_bytes(6));
        $html = str_replace(self::HIDE_IF_MISSING, 'aria-live="' . $mark . '"', $html);
        $html = self::keepingPlaceholders($html, fn(string $h): string => self::codeSanitizer()->sanitize($h));

        // The sanitiser encodes these three for browsers long gone; the next person to open the
        // editor should find the address they typed.
        return strtr($html, [
            'aria-live="' . $mark . '"' => self::HIDE_IF_MISSING,
            '&#43;' => '+', '&#61;' => '=', '&#64;' => '@',
        ]);
    }

    /**
     * Whether two fragments render the same, ignoring entity encoding and insignificant whitespace
     * between tags -- the only things the sanitiser changes on already-safe content.
     */
    public static function sameMeaning(string $a, string $b): bool
    {
        $normalise = static function (string $html): string {
            $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // A void element self-closed by the sanitiser (`<br />`) is the same as `<br>`.
            $html = (string)preg_replace('/\s*\/>/', '>', $html);
            $html = (string)preg_replace('/>\s+</', '><', $html);

            return trim((string)preg_replace('/\s+/', ' ', $html));
        };

        return $normalise($a) === $normalise($b);
    }

    /**
     * `{{…}}` stands for wording filled in later. The sanitiser reads `href="{{club.url}}"` as a
     * broken address and drops it, so each placeholder is a plain word while it looks.
     *
     * @param callable(string): string $clean
     */
    private static function keepingPlaceholders(string $html, callable $clean): string
    {
        $word = 'token' . bin2hex(random_bytes(6));
        $kept = [];
        $html = (string)preg_replace_callback(
            '/\{\{[^{}<>"\'&]+\}\}/',
            function (array $m) use (&$kept, $word): string {
                $key = $word . 'n' . count($kept) . 'n';
                $kept[$key] = $m[0];

                return $key;
            },
            $html,
        );

        return strtr($clean($html), $kept);
    }

    private static function codeSanitizer(): SymfonySanitizer
    {
        if (self::$code !== null) {
            return self::$code;
        }
        $config = self::config()
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowElement('button', ['class', 'style', 'type', 'disabled'])
            // A map or a video from another site. `srcdoc`, a page written here, is not allowed.
            ->allowElement('iframe', ['class', 'style', 'src', 'title', 'width', 'height', 'allowfullscreen'])
            ->allowAttribute('loading', ['img', 'iframe'])
            ->allowAttribute('target', ['a']);
        foreach (self::CODE_ATTRIBUTES as $attribute) {
            $config = $config->allowAttribute($attribute, '*');
        }

        return self::$code = new SymfonySanitizer($config);
    }

    private static function sanitizer(): SymfonySanitizer
    {
        if (self::$sanitizer !== null) {
            return self::$sanitizer;
        }

        return self::$sanitizer = new SymfonySanitizer(self::config());
    }

    private static function config(): HtmlSanitizerConfig
    {
        return (new HtmlSanitizerConfig())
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
    }
}
