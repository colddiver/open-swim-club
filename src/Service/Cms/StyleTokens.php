<?php
declare(strict_types=1);

namespace App\Service\Cms;

use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Placeholders resolved into the site's stylesheet when it is deployed to webroot/css/custom.css.
 *
 * CSS is language-neutral, so every value is the English one. The Site Styles editor and the
 * `deploy_styles` command (run at every container start) each carried a copy of this.
 */
class StyleTokens
{
    use LocatorAwareTrait;

    /**
     * The stored stylesheet with its placeholders filled in.
     */
    public function resolve(string $css): string
    {
        return self::expand($css, $this->map());
    }

    /**
     * Fill placeholders from the map.
     *
     * An image the club has not uploaded leaves `url({{img.banner}})` behind, which the browser
     * fetched relative to the stylesheet -- /css/{{img.banner}}, a 404 routed to a `Css`
     * controller that does not exist, on every page, logged each time. The seeded stylesheet
     * calls the banner optional, so that was every club without one. It becomes `none`, which
     * fetches nothing; any other unresolved placeholder is left as written, as before.
     *
     * @param array<string, string> $map
     */
    public static function expand(string $css, array $map): string
    {
        $css = (string)preg_replace_callback(
            '/url\(\s*([\'"]?)\{\{\s*(img\.[^}]+?)\s*\}\}\1\s*\)/',
            fn(array $m): string => isset($map[$m[2]]) && $map[$m[2]] !== ''
                ? 'url(' . $m[1] . $map[$m[2]] . $m[1] . ')'
                : 'none',
            $css,
        );

        return (string)preg_replace_callback(
            '/\{\{([^}]+)\}\}/',
            fn(array $m): string => $map[trim($m[1])] ?? $m[0],
            $css,
        );
    }

    /**
     * @return array<string, string>
     */
    private function map(): array
    {
        $map = [];
        foreach ($this->fetchTable('CmsTokens')->find('translations')->all() as $token) {
            $translations = (array)($token->get('_translations') ?? []);
            $map[(string)$token->get('token_key')] = (string)($translations['en']->value ?? $token->get('value') ?? '');
        }
        foreach ($this->fetchTable('CmsMediaItems')->find('translations')->all() as $item) {
            $translations = (array)($item->get('_translations') ?? []);
            $name = $translations['en']->name ?? $item->get('name');
            if ($name !== null && $name !== '') {
                $map['img.' . $name] = (string)$item->get('file_path');
            }
        }

        return $map;
    }
}
