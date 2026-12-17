<?php
declare(strict_types=1);

namespace App\Service;

use App\Service\Cms\Wording;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;

/**
 * The tokens a stored piece of HTML refers to, and the editing of their values.
 *
 * Widget and theme-block markup is written in one editor and *read* in another language: the
 * `{{token.key}}` placeholders in it stand for values that live in `cms_tokens`, one per locale.
 * Until now the only way to change one of those values was to leave the markup, find the key in
 * Admin > Settings > Tokens and edit it there -- which is why the widget editor could be said to
 * have no way of editing the words it displays at all.
 *
 * This class is the bridge. It reads the keys out of a piece of markup, says what each one is
 * (a stored token, a media reference, or something the renderer computes), hands back the values
 * for every configured locale, and writes edited values back.
 *
 * Four kinds of key can appear between the braces, and only the first is editable here:
 *
 *   - a stored token   `site.tagline`, `color.primary` -- a `cms_tokens` row, translated per locale
 *   - a media item     `img.hero-banner`               -- a `cms_media_items` row; its *value* is a
 *                                                         file path, so the thing to change is which
 *                                                         image the markup names, not the path
 *   - a computed token `meet.start_date`, `site.year`  -- built at render time by AppController from
 *                                                         the record the widget is attached to
 *   - an undefined key `whatever.i.typed`              -- no row anywhere; renders as its own braces.
 *                                                         Editable, and saving one defines it
 */
class ContentTokens
{
    /**
     * Namespaces AppController fills in at render time; nothing is stored for them.
     * `menu.<handle>` is a whole menu, rendered as columns of links (the footer).
     */
    private const COMPUTED_PREFIXES = ['meet.', 'season.', 'menu.'];

    /** Individual keys AppController fills in at render time. */
    private const COMPUTED_KEYS = ['site.year'];

    /** The namespace a media item's token key lives in. */
    public const MEDIA_PREFIX = 'img.';

    /** What one upsert() did. */
    private const WROTE = 'wrote';
    private const UNCHANGED = 'unchanged';
    private const FAILED = 'failed';

    private ?Wording $main = null;

    /**
     * The token keys a piece of markup refers to, in order of first appearance.
     *
     * The pattern is the one the renderer itself uses (AppController, Docs/Tokens.md), so a key
     * that resolves on the public site is a key that shows up here -- including the ones that do
     * not resolve, which is the whole point of listing them.
     *
     * @return array<string>
     */
    public static function keysIn(?string $html): array
    {
        preg_match_all('/\{\{([^}]+)\}\}/', (string)$html, $matches);

        $keys = [];
        foreach ($matches[1] as $raw) {
            $key = trim($raw);
            if ($key !== '') {
                $keys[$key] = true;
            }
        }

        return array_keys($keys);
    }

    /** True when the renderer computes this key and there is nothing stored to edit. */
    public static function isComputed(string $key): bool
    {
        if (in_array($key, self::COMPUTED_KEYS, true)) {
            return true;
        }
        foreach (self::COMPUTED_PREFIXES as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** True when this key names a media item rather than a stored token. */
    public static function isMediaKey(string $key): bool
    {
        return str_starts_with($key, self::MEDIA_PREFIX);
    }

    /**
     * One editable description per token referenced by this markup, in the order the markup
     * names them.
     *
     * Every row carries: key, kind ('text'|'color'|'url'|'media'|'image'|'computed'), whether
     * anything is actually defined for it, its per-locale values, and -- for an image -- the
     * media item it points at.
     *
     * @param array<string> $locales
     * @return array<int, array<string, mixed>>
     */
    public function rowsFor(?string $html, array $locales): array
    {
        $keys = self::keysIn($html);
        if (!$keys) {
            return [];
        }

        $tokens = $this->tokensByKey($keys);
        $media  = $this->mediaByName();

        $rows = [];
        foreach ($keys as $key) {
            if (self::isComputed($key)) {
                $rows[] = [
                    'key'         => $key,
                    'kind'        => 'computed',
                    'known'       => true,
                    'id'          => null,
                    'description' => '',
                    'values'      => [],
                    'fallback'    => '',
                    'media'       => null,
                ];
                continue;
            }

            if (self::isMediaKey($key)) {
                $name = substr($key, strlen(self::MEDIA_PREFIX));
                $item = $media[$name] ?? null;
                $rows[] = [
                    'key'         => $key,
                    'kind'        => 'image',
                    'known'       => $item !== null,
                    'id'          => $item?->get('id'),
                    'description' => (string)($item?->get('description') ?? ''),
                    'values'      => [],
                    'fallback'    => '',
                    'media'       => $item,
                ];
                continue;
            }

            $token = $tokens[$key] ?? null;
            $kind  = (string)($token?->get('type') ?: 'text');
            $rows[] = [
                'key'         => $key,
                'kind'        => in_array($kind, ['text', 'color', 'url', 'media'], true) ? $kind : 'text',
                'known'       => $token !== null,
                'id'          => $token?->get('id'),
                'description' => (string)($token?->get('description') ?? ''),
                'values'      => $token !== null ? $this->valuesOf($token, $locales) : array_fill_keys($locales, ''),
                'fallback'    => $token !== null ? $this->mainValue($token) : '',
                'media'       => null,
            ];
        }

        return $rows;
    }

    /**
     * Every stored token and media item, shaped for the editor's client side.
     *
     * The panel below the editor is rendered from the markup as it was *saved*, but somebody who
     * inserts a token from the picker should be able to fill it in without saving first. So the
     * page carries a row for every token there is, hidden until the markup names it, and this is
     * what those rows are built from.
     *
     * @param array<string> $locales
     * @return array<int, array<string, mixed>>
     */
    public function library(array $locales): array
    {
        $rows = [];
        foreach ($this->allTokens() as $token) {
            $key = (string)$token->get('token_key');
            // A stored token in the img. namespace is shadowed by the media item of that name
            // wherever it is rendered, so listing both would offer two rows for one placeholder.
            if (self::isMediaKey($key)) {
                continue;
            }
            $kind = (string)($token->get('type') ?: 'text');
            $rows[] = [
                'key'         => $key,
                'kind'        => in_array($kind, ['text', 'color', 'url', 'media'], true) ? $kind : 'text',
                'known'       => true,
                'id'          => $token->get('id'),
                'description' => (string)($token->get('description') ?? ''),
                'values'      => $this->valuesOf($token, $locales),
                'fallback'    => $this->mainValue($token),
                'media'       => null,
            ];
        }

        foreach ($this->mediaByName() as $name => $item) {
            $rows[] = [
                'key'         => self::MEDIA_PREFIX . $name,
                'kind'        => 'image',
                'known'       => true,
                'id'          => $item->get('id'),
                'description' => (string)($item->get('description') ?? ''),
                'values'      => [],
                'fallback'    => '',
                'media'       => $item,
            ];
        }

        return $rows;
    }

    /**
     * Write edited values back, for the keys the markup being saved actually names.
     *
     * $allowedKeys is the caller's list -- in practice the keys of the HTML in the same POST, so a
     * row for a token that has just been deleted from the markup is ignored rather than written,
     * and a key that was never on the page cannot be smuggled in through a renamed form field.
     *
     * A key with no token behind it is *created*, which is how an undefined `{{…}}` in the markup
     * becomes a real token -- but only once somebody has typed something into it. Saving the page
     * with its inputs still empty must not litter the token library with blank rows.
     *
     * @param array<string, mixed> $submitted token_values: [key => [locale => value]]
     * @param array<string> $allowedKeys
     * @param array<string> $locales
     * @return array{saved: string[], failed: string[]}
     */
    public function save(array $submitted, array $allowedKeys, array $locales): array
    {
        $saved  = [];
        $failed = [];

        foreach ($allowedKeys as $key) {
            if (!isset($submitted[$key]) || !is_array($submitted[$key])) {
                continue;
            }
            if (self::isComputed($key) || self::isMediaKey($key)) {
                continue;   // nothing of theirs is stored in cms_tokens
            }

            $values = [];
            foreach ($locales as $locale) {
                $value = $submitted[$key][$locale] ?? null;
                if (is_string($value)) {
                    $values[$locale] = trim($value);
                }
            }
            if (!$values) {
                continue;
            }

            $outcome = $this->upsert($key, $values);
            if ($outcome === self::WROTE) {
                $saved[] = $key;
            } elseif ($outcome === self::FAILED) {
                $failed[] = $key;
            }
        }

        return ['saved' => $saved, 'failed' => $failed];
    }

    /**
     * Write one token's values on behalf of a visual editor.
     *
     * The same rules as save() -- a blank locale is no translation, an unknown key with nothing to
     * say is not created -- plus the two things a generated token needs that a typed one does not:
     * its type (a link's address is a `url` token, so the library files it with the addresses) and
     * its owner. The owner is written when the token is created, or when $claim is set and nobody
     * owns it yet: that is how a token adopted from older markup comes to belong to the block.
     *
     * @param array<string, string> $values locale => value
     * @return bool false when the token could not be saved
     */
    public function write(
        string $key,
        array $values,
        string $type = 'text',
        ?string $owner = null,
        ?string $description = null,
        bool $claim = false,
    ): bool {
        $values = array_map(fn($value): string => trim((string)$value), $values);

        return $this->upsert($key, $values, $type, $owner, $description, $claim) !== self::FAILED;
    }

    /**
     * The stored values of several tokens, as [key => [locale => value]] with no English fallback.
     *
     * @param array<string> $keys
     * @param array<string> $locales
     * @return array<string, array<string, string>>
     */
    public function valuesFor(array $keys, array $locales): array
    {
        $out = [];
        foreach ($this->tokensByKey(array_values(array_unique($keys))) as $key => $token) {
            $out[$key] = $this->valuesOf($token, $locales);
        }

        return $out;
    }

    /**
     * Each token's owner, for these keys that exist, as [key => owner|null].
     *
     * @param array<string> $keys
     * @return array<string, string|null>
     */
    public function ownersOf(array $keys): array
    {
        $out = [];
        foreach ($this->tokensByKey(array_values(array_unique($keys))) as $key => $token) {
            $out[$key] = $token->get('owner');
        }

        return $out;
    }

    /**
     * Create or update one token's translations.
     *
     * A locale left blank is not an empty translation, it is *no* translation: the renderer reads
     * `$translations[$loc]->value ?? $enVal`, and an empty string is a value, so storing one would
     * make that language render blank instead of falling back to English. So blanks clear the row
     * rather than overwrite it.
     *
     * @param array<string, string> $values locale => value
     * @param string $type the type a *new* token is given; an existing token keeps its own
     * @param string|null $owner the block a new (or, with $claim, an unowned) token belongs to
     * @return self::WROTE|self::UNCHANGED|self::FAILED
     */
    private function upsert(
        string $key,
        array $values,
        string $type = 'text',
        ?string $owner = null,
        ?string $description = null,
        bool $claim = false,
    ): string {
        $table = TableRegistry::getTableLocator()->get('CmsTokens');

        /** @var \Cake\Datasource\EntityInterface|null $token */
        $token = $table->find('translations')->where(['CmsTokens.token_key' => $key])->first();

        $write = array_filter($values, fn(string $value): bool => $value !== '');
        $clear = array_keys(array_diff_key($values, $write));

        if ($token === null) {
            // An undefined key only becomes a token once it has something to say.
            if (!$write) {
                return self::UNCHANGED;
            }
            $token   = $table->newEmptyEntity();
            $payload = ['token_key' => $key, 'type' => $type, '_translations' => []];
            if ($owner !== null) {
                $payload['owner'] = $owner;
            }
            if ($description !== null) {
                $payload['description'] = mb_substr($description, 0, 255);
            }
        } else {
            $claiming = $claim && $owner !== null && $token->get('owner') === null;
            if (!$claiming && $this->valuesOf($token, array_keys($values)) === $values) {
                return self::UNCHANGED;
            }
            $payload = ['_translations' => []];
            if ($claiming) {
                $payload['owner'] = $owner;
            }
        }

        foreach ($write as $locale => $value) {
            $payload['_translations'][$locale] = ['value' => $value];
        }

        if ($write || isset($payload['owner'])) {
            $saved = $table->save($table->patchEntity($token, $payload));
            if ($saved === false) {
                return self::FAILED;
            }
            $token = $saved;
        }

        $this->clearTranslations((int)$token->get('id'), $clear);

        return self::WROTE;
    }

    /**
     * Remove a token's translation rows for these locales, so the English value is what renders.
     *
     * TranslateBehavior's EAV strategy writes translations and never withdraws one -- patching a
     * field to '' stores an empty string, which is not the same thing. The rows live in the shared
     * `content_translations` table, addressed by model, record and field.
     *
     * @param array<string> $locales
     */
    private function clearTranslations(int $tokenId, array $locales): void
    {
        if (!$locales) {
            return;
        }

        // Translations of a wording that changed, which Change History has.
        TableRegistry::getTableLocator()->get('ContentTranslations')->deleteAll([
            'model'       => 'CmsTokens',
            'foreign_key' => $tokenId,
            'field'       => 'value',
            'locale IN'   => $locales,
        ]);
    }

    /**
     * A token's value in each locale *as stored* -- no English fallback.
     *
     * The renderer falls back; this must not. A French box showing the English wording because
     * nobody has translated it yet looks exactly like a French box that has been translated, and
     * saving the page would then write the English text into French for good. Empty means
     * untranslated, and the editor shows the English as a placeholder instead.
     *
     * @param array<string> $locales
     * @return array<string, string>
     */
    private function valuesOf(EntityInterface $token, array $locales): array
    {
        $translations = $token->get('_translations') ?? [];

        $values = [];
        foreach ($locales as $locale) {
            $values[$locale] = (string)($translations[$locale]->value ?? '');
        }

        return $values;
    }

    /** The club's main language's value, which is what the others fall back to at render time. */
    private function mainValue(EntityInterface $token): string
    {
        $this->main ??= new Wording();

        return $this->main->of($token, 'value');
    }

    /**
     * @param array<string> $keys
     * @return array<string, \Cake\Datasource\EntityInterface>
     */
    private function tokensByKey(array $keys): array
    {
        $out = [];
        if (!$keys) {
            return $out;
        }
        $rows = TableRegistry::getTableLocator()->get('CmsTokens')
            ->find('translations')
            ->where(['CmsTokens.token_key IN' => $keys])
            ->all();
        foreach ($rows as $row) {
            $out[(string)$row->get('token_key')] = $row;
        }

        return $out;
    }

    /** @return iterable<\Cake\Datasource\EntityInterface> */
    private function allTokens(): iterable
    {
        return TableRegistry::getTableLocator()->get('CmsTokens')
            ->find('translations')
            ->orderBy(['CmsTokens.token_key' => 'ASC'])
            ->all();
    }

    /**
     * Media items by their name, which is the half of `{{img.name}}` after the dot.
     *
     * @return array<string, \Cake\Datasource\EntityInterface>
     */
    private function mediaByName(): array
    {
        $out = [];
        $rows = TableRegistry::getTableLocator()->get('CmsMediaItems')->find('translations')->all();
        foreach ($rows as $row) {
            $name = (string)$row->get('name');
            if ($name !== '') {
                $out[$name] = $row;
            }
        }

        return $out;
    }
}
