<?php
declare(strict_types=1);

namespace App\Service\Cms;

use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Placeholder values for one language, the way the public site resolves them: stored tokens with
 * English as the fallback, `img.<name>` as the media item's path, and `site.year`.
 *
 * The public layout builds this map in AppController::initialize(); the editor's preview needs the
 * same thing outside a public request, so it is built here.
 */
class SiteTokens
{
    use LocatorAwareTrait;

    /** @return array<string, string> */
    public function map(string $lang): array
    {
        $map = [];
        foreach ($this->fetchTable('CmsTokens')->find('translations')->all() as $token) {
            $translations = (array)($token->get('_translations') ?? []);
            $en = (string)($translations['en']->value ?? $token->get('value') ?? '');
            $map[(string)$token->get('token_key')] = (string)($translations[$lang]->value ?? '') !== ''
                ? (string)$translations[$lang]->value
                : $en;
        }

        foreach ($this->fetchTable('CmsMediaItems')->find('translations')->all() as $item) {
            $translations = (array)($item->get('_translations') ?? []);
            $name = (string)($translations[$lang]->name ?? $translations['en']->name ?? $item->get('name') ?? '');
            if ($name !== '') {
                $map['img.' . $name] = (string)$item->get('file_path');
            }
        }

        $map['site.year'] = date('Y');

        return $map;
    }

    /**
     * Replace placeholders twice, as the public renderer does, so a value may name another
     * ("Season {{season.name}} is open"). Anything still unresolved is left as it is.
     *
     * @param array<string, string> $map
     */
    public static function expand(string $html, array $map): string
    {
        $once = fn(string $subject): string => (string)preg_replace_callback(
            '/\{\{([^}]+)\}\}/',
            fn(array $m): string => $map[trim($m[1])] ?? $m[0],
            $subject,
        );

        return $once($once($html));
    }
}
