<?php
declare(strict_types=1);

namespace App\Service\Ai;

use App\Lib\WebAddress;
use Cake\Core\Configure;
use Dom\HTMLDocument;

/**
 * Checks on code a model changed, by comparing it with the code it was given: what was there may
 * stay, since a superuser may have written it; what is new may not run, may not load from a site
 * nobody named, and may not leave the markup open.
 *
 * The model reads wording that any executive can write, so a change a superuser asks for is held to
 * the same rules as everybody's.
 */
final class CodeGuards
{
    /** Elements that run, load or post something, or hide what is in them from the checks. */
    private const ACTIVE = 'script, form, object, embed, applet, base, link, meta[http-equiv], animate, '
        . 'animatemotion, animatetransform, set, math, template, noscript, noembed, noframes, xmp, plaintext';

    /** Attributes a browser follows or loads. */
    private const ADDRESSES = [
        'href', 'src', 'action', 'formaction', 'xlink:href', 'data', 'poster', 'background', 'ping', 'cite',
    ];

    private const VOID = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr',
    ];

    /** Names of one site. */
    private const SAME_SITE = ['youtu.be' => 'youtube.com', 'youtube-nocookie.com' => 'youtube.com'];

    /**
     * What runs in the new markup and did not in the old, or null.
     */
    public static function nothingNewRuns(string $before, string $after): ?string
    {
        $new = self::added(self::active($before), self::active($after));

        return $new === [] ? null : mb_substr($new[0], 0, 80);
    }

    /**
     * The same for a stylesheet.
     */
    public static function nothingNewRunsInCss(string $before, string $after): ?string
    {
        $find = function (string $css): array {
            $pattern = '/@import\b|expression\s*\(|(?<![\w-])behaviou?r\s*:|-moz-binding|javascript:|<\/?[a-z!]/i';
            preg_match_all($pattern, self::plain($css), $m);

            return array_map('strtolower', $m[0]);
        };
        $new = self::added($find($before), $find($after));

        return $new === [] ? null : $new[0];
    }

    /**
     * An outside site the new code names that neither the old code nor the request does, or null.
     */
    public static function noNewSite(string $before, string $after, string $request): ?string
    {
        $known = self::sites($before);
        $asked = strtolower($request);
        foreach (self::sites($after) as $site) {
            if (in_array($site, $known, true) || $site === 'w3.org' || $site === self::ownSite()) {
                continue;
            }
            // `player.vimeo.com` is an answer to "the video at vimeo.com/123".
            $parts = explode('.', $site);
            $named = false;
            $last = max(1, count($parts) - 1);
            for ($i = 0; $i < $last; $i++) {
                $parent = implode('.', array_slice($parts, $i));
                $names = [$parent, ...array_keys(self::SAME_SITE, $parent, true)];
                foreach ($names as $name) {
                    $pattern = '/(?<![a-z0-9-])' . preg_quote((string)$name, '/') . '(?![a-z0-9-]|\.[a-z0-9])/';
                    $named = $named || preg_match($pattern, $asked) === 1;
                }
            }
            if (!$named) {
                return $site;
            }
        }

        return null;
    }

    /**
     * Whether every element of some markup is closed, in order.
     */
    public static function closed(string $html): bool
    {
        $html = (string)preg_replace('/<!--.*?-->|<(script|style)\b.*?<\/\1\s*>/is', '', $html);
        preg_match_all('/<(\/?)([a-z][a-z0-9:-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/i', $html, $tags, PREG_SET_ORDER);
        $open = [];
        foreach ($tags as [, $slash, $name, $rest]) {
            $name = strtolower($name);
            if (in_array($name, self::VOID, true) || str_ends_with(rtrim($rest), '/')) {
                continue;
            }
            if ($slash === '') {
                $open[] = $name;
            } elseif (array_pop($open) !== $name) {
                return false;
            }
        }

        return $open === [] && !preg_match('/<[a-z][^>]*$/i', $html);
    }

    /**
     * Whether every brace, comment and quote of a stylesheet is closed.
     */
    public static function closedCss(string $css): bool
    {
        // Tokens are braces too.
        $css = (string)preg_replace('/\{\{[^{}]*\}\}/', 'token', $css);
        $css = (string)preg_replace('/\/\*.*?\*\/|"(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\\n]|\\\\.)*\'/s', '', $css);
        if (str_contains($css, '/*') || str_contains($css, '"') || str_contains($css, "'")) {
            return false;
        }
        $depth = 0;
        foreach (str_split((string)preg_replace('/[^{}]/', '', $css)) as $brace) {
            $depth += ['{' => 1, '}' => -1][$brace] ?? 0;
            if ($depth < 0) {
                return false;
            }
        }

        return $depth === 0;
    }

    /**
     * @return list<string>
     */
    private static function active(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }
        $out = [];
        // A piece of a page is read as the body of one, where it goes.
        $html = preg_match('/<(html|body)\b/i', $html) ? $html : '<body>' . $html;
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        foreach ($document->querySelectorAll(self::ACTIVE) as $element) {
            $out[] = '<' . strtolower($element->localName) . '> ' . $element->outerHTML;
        }
        foreach ($document->querySelectorAll('*') as $element) {
            foreach ($element->attributes as $attribute) {
                $name = strtolower($attribute->name);
                $runs = str_starts_with($name, 'on') || $name === 'srcdoc'
                    || (in_array($name, self::ADDRESSES, true) && !WebAddress::allowed($attribute->value));
                if ($runs) {
                    $out[] = $name . '="' . $attribute->value . '"';
                }
            }
        }

        return $out;
    }

    /**
     * What is in the second list more often than in the first.
     *
     * @param list<string> $before
     * @param list<string> $after
     * @return list<string>
     */
    private static function added(array $before, array $after): array
    {
        foreach ($before as $item) {
            $at = array_search($item, $after, true);
            if ($at !== false) {
                unset($after[$at]);
            }
        }

        return array_values($after);
    }

    /**
     * The outside sites named in some code, without `www.`.
     *
     * @return list<string>
     */
    private static function sites(string $code): array
    {
        preg_match_all('~(?:https?:/*|//)(?:[^/?#\s"\'()<>@]*@)?([^/?#\s"\'()<>:@,;]+)~i', self::plain($code), $m);
        $out = [];
        foreach ($m[1] as $host) {
            $host = (string)preg_replace('/^www\./', '', strtolower($host));
            // `{{site.url}}` is filled in by the site; a `//` in a comment is not an address.
            if (str_contains($host, '{') || !preg_match('/^[a-z0-9.\[-]+$/', $host)) {
                continue;
            }
            $out[] = self::SAME_SITE[$host] ?? $host;
        }

        return array_values(array_unique($out));
    }

    /** Code as a browser reads an address in it: entities and CSS escapes decoded, no line breaks, `\` as `/`. */
    private static function plain(string $code): string
    {
        $code = html_entity_decode($code, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $code = (string)preg_replace_callback(
            '/\\\\([0-9a-f]{1,6})\s?/i',
            fn(array $m): string => (string)mb_chr((int)hexdec($m[1]), 'UTF-8'),
            $code,
        );

        return str_replace('\\', '/', (string)preg_replace('/[\t\r\n]+/', '', $code));
    }

    private static function ownSite(): string
    {
        $host = parse_url((string)Configure::read('App.fullBaseUrl'), PHP_URL_HOST);

        return (string)preg_replace('/^www\./', '', strtolower((string)$host));
    }
}
