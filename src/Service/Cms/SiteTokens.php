<?php
declare(strict_types=1);

namespace App\Service\Cms;

use App\Lib\WebAddress;
use App\Service\HtmlSanitizer;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Placeholder values for one language, the way the public site resolves them: stored tokens (see
 * Wording for what stands in for a missing language), `img.<name>` as the media item's path, and `site.year`.
 *
 * The public layout builds this map in AppController::initialize(); the editor's preview needs the
 * same thing outside a public request, so it is built here.
 */
class SiteTokens
{
    use LocatorAwareTrait;

    /** How many values deep a placeholder is followed: one may name another, but not loop. */
    private const DEPTH = 2;

    private const PLACEHOLDER = '/\{\{([^}]+)\}\}/';

    /** Attributes a browser follows or loads. */
    private const ADDRESSES = ['href', 'src', 'action', 'formaction', 'xlink:href', 'data', 'poster', 'background'];

    /** @return array<string, string> */
    public function map(string $lang): array
    {
        $map = [];
        $wording = new Wording($lang);
        foreach ($this->fetchTable('CmsTokens')->find('translations')->all() as $token) {
            $map[(string)$token->get('token_key')] = $wording->of($token, 'value');
        }

        foreach ($this->fetchTable('CmsMediaItems')->find('translations')->all() as $item) {
            $name = $wording->of($item, 'name');
            if ($name !== '') {
                $map['img.' . $name] = (string)$item->get('file_path');
            }
        }

        $map['site.year'] = date('Y');

        return $map;
    }

    /**
     * Fill in the placeholders, and those a value names itself ("Season {{season.name}} is open").
     * Anything still unresolved is left as it is.
     *
     * The markup was written in a code editor; a value is wording any executive can change, so it is
     * put in as what its place calls for. In the text it may carry formatting and is cleaned; in an
     * attribute it is escaped; as an address it has to be one to follow (WebAddress); and it never
     * writes a handler. $trusted are placeholders the site itself renders (`menu.<handle>`).
     *
     * @param array<string, string> $map
     * @param array<string, string> $trusted
     */
    public static function expand(string $html, array $map, array $trusted = []): string
    {
        return self::inText($html, $map, $trusted, self::DEPTH);
    }

    /**
     * @param array<string, string> $map
     * @param array<string, string> $trusted
     */
    private static function inText(string $html, array $map, array $trusted, int $depth): string
    {
        if ($depth === 0 || !str_contains($html, '{{')) {
            return $html;
        }
        $pieces = (array)preg_split(
            '/(<!--.*?-->|<\/?[a-z](?:[^>"\']|"[^"]*"|\'[^\']*\')*>)/is',
            $html,
            -1,
            PREG_SPLIT_DELIM_CAPTURE,
        );
        foreach ($pieces as $i => $piece) {
            $pieces[$i] = $i % 2 === 1
                ? self::inTag((string)$piece, $map, $depth)
                : (string)preg_replace_callback(
                    self::PLACEHOLDER,
                    function (array $m) use ($map, $trusted, $depth): string {
                        $key = trim($m[1]);
                        if (isset($trusted[$key])) {
                            return $trusted[$key];
                        }
                        if (!isset($map[$key])) {
                            return $m[0];
                        }
                        $value = str_contains($map[$key], '<')
                            ? HtmlSanitizer::cleanCode($map[$key])
                            : str_replace('"', '&quot;', $map[$key]);

                        return self::inText($value, $map, $trusted, $depth - 1);
                    },
                    (string)$piece,
                );
        }

        return implode('', $pieces);
    }

    /** @param array<string, string> $map */
    private static function inTag(string $tag, array $map, int $depth): string
    {
        if (!str_contains($tag, '{{')) {
            return $tag;
        }
        $tag = (string)preg_replace_callback(
            '/([^\s"\'<>\/=]+)(\s*=\s*)("[^"]*"|\'[^\']*\')/',
            function (array $m) use ($map, $depth): string {
                if (!str_contains($m[3], '{{')) {
                    return $m[0];
                }
                $name = strtolower($m[1]);
                $written = html_entity_decode(substr($m[3], 1, -1), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $value = self::plain($written, $map, $depth);
                if (str_starts_with($name, 'on') || $name === 'srcdoc') {
                    $value = $written;
                } elseif (in_array($name, self::ADDRESSES, true) && !WebAddress::allowed($value)) {
                    $value = '#';
                }

                return $m[1] . $m[2] . '"' . htmlspecialchars($value, ENT_QUOTES | ENT_HTML5) . '"';
            },
            $tag,
        );

        // What is left stands outside quotes, where a space is enough to begin another attribute.
        return (string)preg_replace_callback(
            '/(?:"[^"]*"|\'[^\']*\')(*SKIP)(*FAIL)|' . substr(self::PLACEHOLDER, 1),
            function (array $m) use ($map, $depth): string {
                $value = self::plain($m[0], $map, $depth);

                return $value === $m[0] || preg_match('/^[\w.\/#-]*$/', $value) ? $value : '';
            },
            $tag,
        );
    }

    /**
     * A value as characters, for an attribute.
     *
     * @param array<string, string> $map
     */
    private static function plain(string $text, array $map, int $depth): string
    {
        while ($depth-- > 0) {
            $text = (string)preg_replace_callback(
                self::PLACEHOLDER,
                fn(array $m): string => html_entity_decode(
                    $map[trim($m[1])] ?? $m[0],
                    ENT_QUOTES | ENT_HTML5,
                    'UTF-8',
                ),
                $text,
            );
        }

        return $text;
    }
}
