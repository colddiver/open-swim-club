<?php
declare(strict_types=1);

namespace App\Service\Cms;

use App\Model\Entity\CmsWidget;
use App\Service\ContentTokens;
use Cake\I18n\I18n;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\View\View;

/**
 * The visual editor's side of a block: between what the editor shows and what is stored.
 *
 * The editor works on *state* -- the block's elements with every translated field spelled out as
 * its wording in each language. What is stored is *config* -- the same elements with each
 * translated field reduced to the token that holds its wording -- plus the HTML the builder
 * renders from it. Nobody using the editor sees a token key or defines one: build() writes the
 * wording into tokens it names itself (`widget.12.k3x9.heading`), owned by the block, and sweep()
 * deletes the ones the block no longer uses.
 *
 * A translated field in state:
 *
 *     ['values' => ['en' => 'Summer finals', 'fr' => 'Finales d’été'], 'key' => 'widget.12.k3x9.heading']
 *     ['key' => 'site.name', 'linked' => true, 'values' => [...]]   shown, not written
 *
 * A key sent by the browser is honoured only when it is this block's own -- owned by it, or named
 * by the block's previous config or markup (an adopted token). Anything else gets a fresh key, so
 * a hand-made form cannot write over `site.name` by claiming it as a caption.
 */
class VisualBlocks
{
    use LocatorAwareTrait;

    private const KEY_PATTERN = '/^[A-Za-z0-9_.-]{1,100}$/';
    private const UID_PATTERN = '/^[a-z0-9]{1,12}$/';
    private const NAME_PATTERN = '/[^A-Za-z0-9._\/-]/';
    private const MAX_ITEMS = 200;
    private const MAX_TEXT = 5000;

    /** The club's own settings (`site.name`, `site.logo_alt`): always shared, never adopted. */
    private const SITE_PREFIX = 'site.';

    /** Schemes that run something rather than go somewhere. */
    private const BLOCKED_SCHEMES = '/^\s*(javascript|vbscript|data)\s*:/i';

    private ContentTokens $tokens;
    private TokenUsages $usages;

    /**
     * @var array<string>
     */
    private array $warnings = [];

    public function __construct(?ContentTokens $tokens = null, ?TokenUsages $usages = null)
    {
        $this->tokens = $tokens ?? new ContentTokens();
        $this->usages = $usages ?? new TokenUsages();
    }

    /** What normalise() or build() had to change or could not do, for a flash message. */
    public function warnings(): array
    {
        return array_values(array_unique($this->warnings));
    }

    // ── State for the editor ─────────────────────────────────────────────────

    /**
     * The editor state of a stored config.
     *
     * @param array<string, mixed> $config
     * @param array<string> $locales
     * @return array<string, mixed>
     */
    public function stateFromConfig(BlockBuilder $builder, array $config, array $locales): array
    {
        return $this->withValues($builder, $this->complete($builder, $config), $locales);
    }

    /**
     * The editor state of a block written before its builder existed, or null if the builder does
     * not recognise the markup.
     *
     * A placeholder that belongs to something else -- a computed `{{meet.name}}`, a token another
     * block also uses -- comes in *linked*: shown, and left alone. One used here alone is adopted:
     * its key is kept, and it becomes the block's own on the first save.
     *
     * @param array<string> $locales
     * @return array<string, mixed>|null
     */
    public function stateFromHtml(BlockBuilder $builder, string $html, BlockOwner $owner, array $locales): ?array
    {
        $state = $builder->import($html);
        if ($state === null) {
            return null;
        }

        $adopt = function (array $def, ?array $ref) use ($owner): ?array {
            if ($ref === null || empty($ref['key'])) {
                return $ref;
            }
            $key = (string)$ref['key'];
            if (!empty($def['share'])) {
                return ['key' => $key];
            }
            if ($this->isForeign($key, $owner)) {
                return ['key' => $key, 'linked' => true];
            }

            return ['key' => $key];
        };
        $state = $this->mapTranslated($builder, $this->complete($builder, $state), $adopt);

        return $this->withValues($builder, $state, $locales);
    }

    /**
     * The editor state of a new block.
     *
     * @param array<string, mixed> $context
     * @param array<string> $locales
     * @return array<string, mixed>
     */
    public function initialState(BlockBuilder $builder, array $locales, array $context = []): array
    {
        return $this->withValues($builder, $this->complete($builder, $builder->defaults($context)), $locales);
    }

    // ── Cleaning what the browser sent ───────────────────────────────────────

    /**
     * The posted state, held to the builder's schema: unknown element types and fields dropped,
     * values coerced to their kind, addresses that would run script refused.
     *
     * @param array<string> $locales
     * @return array<string, mixed>
     */
    public function normalise(BlockBuilder $builder, mixed $raw, array $locales): array
    {
        $raw    = is_array($raw) ? $raw : [];
        $schema = $builder->schema();

        $meta = [];
        foreach ((array)($raw['meta'] ?? []) as $k => $v) {
            if (is_string($k) && is_scalar($v) && preg_match('/^[A-Za-z0-9_-]{0,64}$/', (string)$v)) {
                $meta[$k] = (string)$v;
            }
        }

        $settings = [];
        foreach ((array)($schema['settings'] ?? []) as $def) {
            $settings[$def['name']] = $this->cleanField($def, ($raw['settings'] ?? [])[$def['name']] ?? null, $locales);
        }

        $count = 0;
        $seen  = [];

        return [
            'meta'     => $meta,
            'settings' => $settings,
            'items'    => $this->cleanItems(
                $schema,
                (array)($raw['items'] ?? []),
                (array)($schema['root'] ?? []),
                $locales,
                $count,
                $seen,
                1,
            ),
        ];
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<mixed> $items
     * @param array<string> $allowed element types allowed at this level
     * @param array<string> $locales
     * @param array<string, bool> $seen uids already used in this block
     * @param int $depth 1 for the top level; nothing nests deeper than the schema's maxDepth
     * @return array<int, array<string, mixed>>
     */
    private function cleanItems(
        array $schema,
        array $items,
        array $allowed,
        array $locales,
        int &$count,
        array &$seen,
        int $depth,
    ): array {
        $out = [];
        foreach ($items as $item) {
            if (!is_array($item) || ++$count > self::MAX_ITEMS) {
                continue;
            }
            $type = (string)($item['type'] ?? '');
            $def  = $schema['elements'][$type] ?? null;
            if ($def === null || !in_array($type, $allowed, true)) {
                continue;
            }
            $uid = strtolower((string)($item['uid'] ?? ''));
            if (!preg_match(self::UID_PATTERN, $uid) || isset($seen[$uid])) {
                $uid = AbstractBlockBuilder::uid();
            }
            $seen[$uid] = true;

            $fields = [];
            foreach ((array)($def['fields'] ?? []) as $fieldDef) {
                $given = ($item['fields'] ?? [])[$fieldDef['name']] ?? null;
                $fields[$fieldDef['name']] = $this->cleanField($fieldDef, $given, $locales);
            }

            $clean = ['uid' => $uid, 'type' => $type, 'fields' => $fields];
            // Item ids that are database rows (the menu editor) travel with the element.
            if (isset($item['id']) && is_numeric($item['id'])) {
                $clean['id'] = (int)$item['id'];
            }
            $children = $depth < (int)($schema['maxDepth'] ?? PHP_INT_MAX) ? (array)($def['children'] ?? []) : [];
            $nested   = (array)($item['items'] ?? []);
            $clean['items'] = $children
                ? $this->cleanItems($schema, $nested, $children, $locales, $count, $seen, $depth + 1)
                : [];
            $out[] = $clean;
        }

        return $out;
    }

    /**
     * One field's value, held to its kind.
     *
     * @param array<string, mixed> $def
     * @param array<string> $locales
     */
    private function cleanField(array $def, mixed $value, array $locales): mixed
    {
        $kind = (string)$def['kind'];

        if (!empty($def['translated'])) {
            $value  = is_array($value) ? $value : [];
            $values = [];
            foreach ($locales as $locale) {
                $text = $value['values'][$locale] ?? '';
                $text = is_scalar($text) ? trim((string)$text) : '';
                $text = mb_substr($text, 0, self::MAX_TEXT);
                if (!empty($def['attribute'])) {
                    // Rendered inside an attribute: a quote would end it, a bracket has no business there.
                    $text = str_replace(['"', '<', '>'], '', $text);
                }
                if ($kind === 'url' && preg_match(self::BLOCKED_SCHEMES, $text)) {
                    $this->warnings[] = __(
                        'An address starting with “{0}” was removed: it runs code rather than opening a page.',
                        strtok($text, ':'),
                    );
                    $text = '';
                }
                $values[$locale] = $text;
            }
            $key = $value['key'] ?? null;
            $out = ['values' => $values];
            if (is_string($key) && preg_match(self::KEY_PATTERN, $key)) {
                $out['key'] = $key;
                if (!empty($value['linked'])) {
                    $out['linked'] = true;
                }
            }

            return $out;
        }

        switch ($kind) {
            case 'bool':
                return is_string($value) ? in_array($value, ['1', 'true', 'on'], true) : (bool)$value;
            case 'number':
                $n = is_numeric($value) ? (int)$value : (int)($def['default'] ?? 0);
                if (isset($def['min'])) {
                    $n = max((int)$def['min'], $n);
                }
                if (isset($def['max'])) {
                    $n = min((int)$def['max'], $n);
                }

                return $n;
            case 'select':
                $value = is_scalar($value) ? (string)$value : '';

                return array_key_exists($value, (array)$def['options']) ? $value : (string)($def['default'] ?? '');
            case 'media':
                $name = (string)preg_replace(self::NAME_PATTERN, '', is_scalar($value) ? (string)$value : '');

                return mb_substr($name, 0, 255);
            default:
                return is_scalar($value) ? mb_substr(trim((string)$value), 0, self::MAX_TEXT) : '';
        }
    }

    // ── Saving ───────────────────────────────────────────────────────────────

    /**
     * Write the block's wording into its tokens and render its HTML.
     *
     * Call inside a transaction with the save of the block itself, then sweep() with the keys this
     * returns once the block is saved.
     *
     * @param array<string, mixed> $state normalised
     * @param array<string, mixed>|null $previous the block's config before this save
     * @param array<string> $locales
     * @return array{
     *     config: array<string, mixed>, html: string, hash: string, keys: array<string>, failed: array<string>
     * }
     */
    public function build(
        BlockBuilder $builder,
        array $state,
        BlockOwner $owner,
        ?array $previous,
        string $previousHtml,
        array $locales,
    ): array {
        $allowed = array_fill_keys(array_merge(
            $this->keysOf($builder, $previous ?? [], false),
            ContentTokens::keysIn($previousHtml),
        ), true);
        $owners  = $this->tokens->ownersOf($this->keysOf($builder, $state, true));

        $keys   = [];
        $failed = [];

        $write = function (
            array $def,
            ?array $field,
            array $where,
        ) use (
            $owner,
            $allowed,
            $owners,
            $locales,
            &$keys,
            &$failed,
        ): ?array {
            $field  ??= [];
            $key    = (string)($field['key'] ?? '');
            $values = array_intersect_key((array)($field['values'] ?? []), array_flip($locales));

            if (!empty($field['linked']) && $key !== '' && $this->isLinkable($key)) {
                return ['key' => $key, 'linked' => true];
            }
            if (implode('', $values) === '') {
                return null;
            }

            if (!empty($def['share'])) {
                $shared = $this->sharedKey((string)$def['share'], $values, $locales);
                if ($shared === null) {
                    $failed[] = $def['label'];

                    return null;
                }

                return ['key' => $shared];
            }

            $mine = $key !== ''
                && !ContentTokens::isComputed($key)
                && !ContentTokens::isMediaKey($key)
                && (
                    ($owners[$key] ?? null) === $owner->tag
                    || (isset($allowed[$key]) && ($owners[$key] ?? null) === null)
                );
            if (!$mine) {
                $key = $owner->prefix . '.' . $where['uid'] . '.' . $def['name'];
            }

            $description = $where['element'] === null
                ? __('{0} — {1}', $owner->label, $def['label'])
                : __('{0} — {1} {2} — {3}', $owner->label, $where['element'], $where['position'], $def['label']);
            $ok = $this->tokens->write(
                $key,
                $values,
                $def['kind'] === 'url' ? 'url' : 'text',
                $owner->tag,
                $description,
                !$this->usages->usedOutside($key, $owner->tag),
            );
            if (!$ok) {
                $failed[] = $key;

                return null;
            }
            $keys[] = $key;

            return ['key' => $key];
        };

        $config = ['v' => 1] + $this->mapTranslated($builder, $state, $write);
        $html   = $builder->render($config, $owner->context);

        return [
            'config' => $config,
            'html'   => $html,
            'hash'   => sha1($html),
            'keys'   => array_values(array_unique($keys)),
            'failed' => $failed,
        ];
    }

    /**
     * Delete the tokens this block's editor made that it no longer uses.
     *
     * Only tokens owned by the block go: an adopted token another block still names was never
     * claimed, and a shared credit is owned by nobody.
     *
     * @param array<string> $keep
     * @return int how many were deleted
     */
    public function sweep(BlockOwner $owner, array $keep): int
    {
        $table = $this->fetchTable('CmsTokens');
        $query = $table->find()->where(['owner' => $owner->tag]);
        if ($keep) {
            $query->where(['token_key NOT IN' => $keep]);
        }
        $deleted = 0;
        foreach ($query->all() as $token) {
            // One at a time, through the ORM, so TranslateBehavior takes the translations with it.
            if ($table->delete($token)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Create a widget whose HTML a builder writes from the given state -- what the meet and season
     * wizards and group orders do when they offer a banner for the home page.
     *
     * The widget is saved first (its id names its tokens), then built, then saved again; all in
     * one transaction. Null when the widget type or its template is not installed, as the callers
     * have always tolerated.
     *
     * @param array<string, mixed> $attributes cms_widgets columns: name, is_active, meet_id, …
     * @param array<string, mixed> $state editor state for the type's builder
     * @param array<string> $locales
     */
    public function createWidget(string $typeSlug, array $attributes, array $state, array $locales): ?CmsWidget
    {
        $builder = (new BuilderRegistry())->forWidgetType($typeSlug);
        $type = $this->fetchTable('CmsWidgetTypes')->find()->where(['slug' => $typeSlug])->first();
        $template = $type !== null
            ? $this->fetchTable('CmsWidgetTemplates')->find()
                ->where(['cms_widget_type_id' => $type->get('id')])
                ->first()
            : null;
        if ($builder === null || $template === null) {
            return null;
        }

        $widgets = $this->fetchTable('CmsWidgets');
        $widget = null;
        $create = function () use (
            $widgets,
            $builder,
            $type,
            $template,
            $attributes,
            $state,
            $locales,
            &$widget,
        ): bool {
            /** @var \App\Model\Entity\CmsWidget $entity */
            $entity = $widgets->newEntity($attributes + [
                'position'               => 'top',
                'sort_order'             => 0,
                'cms_widget_type_id'     => $type->get('id'),
                'cms_widget_template_id' => $template->get('id'),
                'html_content'           => '',
            ]);
            if (!$widgets->save($entity)) {
                return false;
            }
            $result = $this->build(
                $builder,
                $this->normalise($builder, $state, $locales),
                BlockOwner::widget($entity),
                null,
                '',
                $locales,
            );
            $entity->html_content   = $result['html'];
            $entity->builder        = $builder->slug();
            $entity->config         = $result['config'];
            $entity->generated_hash = $result['hash'];
            // Its HTML, now that the id that names its tokens exists. Nothing associated to save.
            if ($widgets->save($entity, ['associated' => []]) === false) {
                return false;
            }
            $widget = $entity;

            return true;
        };
        $widgets->getConnection()->transactional($create);

        return $widget;
    }

    /**
     * The HTML a state would render as it stands -- every translated field still the placeholder
     * it was read from -- or null when any field holds wording rather than a key, since that
     * wording would be moved into a new token and the markup could not come out the same.
     *
     * This is how adoption tells a block it can take over unchanged from one it would rewrite.
     *
     * @param array<string, mixed> $state
     */
    public function renderAsIs(BlockBuilder $builder, array $state, BlockOwner $owner): ?string
    {
        $literal = false;
        $asIs = function (array $def, ?array $field) use (&$literal): ?array {
            if (!empty($field['key'])) {
                return ['key' => (string)$field['key']] + (!empty($field['linked']) ? ['linked' => true] : []);
            }
            if (implode('', array_map('strval', (array)($field['values'] ?? []))) !== '') {
                $literal = true;
            }

            return null;
        };
        $config = $this->mapTranslated($builder, $this->complete($builder, $state), $asIs);

        return $literal ? null : $builder->render(['v' => 1] + $config, $owner->context);
    }

    /** True when sha1 of the stored HTML is not what the builder last wrote: it was hand-edited. */
    public static function handEdited(?string $html, ?string $hash): bool
    {
        return $hash !== null && $hash !== '' && sha1((string)$html) !== $hash;
    }

    // ── Preview ──────────────────────────────────────────────────────────────

    /**
     * The block as it would look in one language, from unsaved state. Writes nothing.
     *
     * @param array<string, mixed> $state normalised
     * @param array<string> $locales
     */
    public function preview(
        BlockBuilder $builder,
        array $state,
        BlockOwner $owner,
        string $lang,
        array $locales,
    ): string {
        $overlay = [];
        $n = 0;
        $wording = new Wording($lang);
        $stand = function (array $def, ?array $field) use ($wording, &$overlay, &$n): ?array {
            $field ??= [];
            $key = (string)($field['key'] ?? '');
            if (!empty($field['linked']) && $key !== '') {
                return ['key' => $key, 'linked' => true];
            }
            $values = (array)($field['values'] ?? []);
            $text   = $wording->among($values);
            if (implode('', array_map('strval', $values)) === '') {
                return null;
            }
            $key = 'preview.' . ++$n;
            $overlay[$key] = $text;

            return ['key' => $key];
        };
        $config = $this->mapTranslated($builder, $state, $stand);

        $html = $builder->render(['v' => 1] + $config, $owner->context);

        $previous = I18n::getLocale();
        I18n::setLocale($lang);
        try {
            $rendered = (new MenuTree())->tokensIn($html, new View())
                + (new SeasonPackageList())->tokensIn($html, $owner->context['season_id'] ?? null);
            $map = $overlay + (new SiteTokens())->map($lang);
        } finally {
            I18n::setLocale($previous);
        }

        return SiteTokens::expand($html, $map, $rendered);
    }

    // ── Walking ──────────────────────────────────────────────────────────────

    /**
     * Fill in what a partial state or config leaves out: every setting, every element field.
     *
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private function complete(BlockBuilder $builder, array $state): array
    {
        $schema = $builder->schema();
        $settings = (array)($state['settings'] ?? []);
        foreach ((array)($schema['settings'] ?? []) as $def) {
            if (!array_key_exists($def['name'], $settings)) {
                $settings[$def['name']] = $def['default'] ?? (empty($def['translated']) ? '' : null);
            }
        }

        $fill = function (array $items) use (&$fill, $schema): array {
            $out = [];
            foreach ($items as $item) {
                $def = $schema['elements'][$item['type'] ?? ''] ?? null;
                if ($def === null) {
                    continue;
                }
                $fields = (array)($item['fields'] ?? []);
                foreach ((array)$def['fields'] as $fieldDef) {
                    if (!array_key_exists($fieldDef['name'], $fields)) {
                        $blank = empty($fieldDef['translated']) ? '' : null;
                        $fields[$fieldDef['name']] = $fieldDef['default'] ?? $blank;
                    }
                }
                $item['uid']    = (string)($item['uid'] ?? AbstractBlockBuilder::uid());
                $item['fields'] = $fields;
                $item['items']  = $fill((array)($item['items'] ?? []));
                $out[] = $item;
            }

            return $out;
        };

        return [
            'meta'     => (array)($state['meta'] ?? []),
            'settings' => $settings,
            'items'    => $fill((array)($state['items'] ?? [])),
        ];
    }

    /**
     * Rebuild the state with every translated field passed through $fn, which is given the field's
     * definition, its value, and where it is: ['uid' => …, 'element' => label|null, 'position' => n].
     *
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private function mapTranslated(BlockBuilder $builder, array $state, callable $fn): array
    {
        $schema = $builder->schema();

        $settings = (array)($state['settings'] ?? []);
        foreach ((array)($schema['settings'] ?? []) as $def) {
            if (!empty($def['translated'])) {
                $value = $settings[$def['name']] ?? null;
                $settings[$def['name']] = $fn($def, is_array($value) ? $value : null, [
                    'uid' => 'settings', 'element' => null, 'position' => 0,
                ]);
            }
        }

        $walk = function (array $items) use (&$walk, $schema, $fn): array {
            $out = [];
            foreach (array_values($items) as $i => $item) {
                $def = $schema['elements'][$item['type'] ?? ''] ?? null;
                if ($def === null) {
                    continue;
                }
                $fields = (array)($item['fields'] ?? []);
                foreach ((array)$def['fields'] as $fieldDef) {
                    if (!empty($fieldDef['translated'])) {
                        $value = $fields[$fieldDef['name']] ?? null;
                        $fields[$fieldDef['name']] = $fn($fieldDef, is_array($value) ? $value : null, [
                            'uid' => (string)$item['uid'], 'element' => (string)$def['label'], 'position' => $i + 1,
                        ]);
                    }
                }
                $item['fields'] = $fields;
                $item['items']  = $walk((array)($item['items'] ?? []));
                $out[] = $item;
            }

            return $out;
        };

        return [
            'meta'     => (array)($state['meta'] ?? []),
            'settings' => $settings,
            'items'    => $walk((array)($state['items'] ?? [])),
        ];
    }

    /**
     * Every token key a state or config names, linked ones included or not.
     *
     * @param array<string, mixed> $state
     * @return array<string>
     */
    private function keysOf(BlockBuilder $builder, array $state, bool $withLinked): array
    {
        $keys = [];
        $this->mapTranslated($builder, $state, function (array $def, ?array $ref) use (&$keys, $withLinked): ?array {
            if (!empty($ref['key']) && ($withLinked || empty($ref['linked']))) {
                $keys[] = (string)$ref['key'];
            }

            return $ref;
        });

        return array_values(array_unique($keys));
    }

    /**
     * Load each referenced token's stored values into the state, for the editor to show.
     *
     * @param array<string, mixed> $state
     * @param array<string> $locales
     * @return array<string, mixed>
     */
    private function withValues(BlockBuilder $builder, array $state, array $locales): array
    {
        $stored = $this->tokens->valuesFor($this->keysOf($builder, $state, true), $locales);
        $blank  = array_fill_keys($locales, '');

        return $this->mapTranslated($builder, $state, function (array $def, ?array $ref) use ($stored, $blank): array {
            $ref ??= [];
            $key = (string)($ref['key'] ?? '');
            $values = $blank;
            if ($key !== '' && isset($stored[$key])) {
                $values = array_merge($blank, $stored[$key]);
            }
            foreach ((array)($ref['values'] ?? []) as $locale => $text) {
                if (array_key_exists($locale, $blank) && (string)$text !== '') {
                    $values[$locale] = (string)$text;
                }
            }
            $out = ['values' => $values];
            if ($key !== '') {
                $out['key'] = $key;
                if (!empty($ref['linked'])) {
                    $out['linked'] = true;
                }
            }

            return $out;
        });
    }

    /** True when a key belongs to something other than this block. */
    private function isForeign(string $key, BlockOwner $owner): bool
    {
        if (
            ContentTokens::isComputed($key)
            || str_starts_with($key, MenuTree::TOKEN_PREFIX)
            || str_starts_with($key, self::SITE_PREFIX)
        ) {
            return true;
        }
        $tokenOwner = $this->tokens->ownersOf([$key])[$key] ?? null;
        if ($tokenOwner !== null && $tokenOwner !== $owner->tag) {
            return true;
        }

        return $this->usages->usedOutside($key, $owner->tag);
    }

    /** True when a key may be shown as linked wording: computed, a menu, or a token that exists. */
    private function isLinkable(string $key): bool
    {
        return ContentTokens::isComputed($key)
            || str_starts_with($key, MenuTree::TOKEN_PREFIX)
            || $this->tokens->ownersOf([$key]) !== [];
    }

    /**
     * The key of a shared token holding this wording, created if none does yet.
     *
     * Credits repeat (one photographer, many photographs), so they are keyed on what they say in a
     * shared namespace -- "Photo: Jane Doe" → `credit.photo-jane-doe` -- and owned by nobody. A key
     * whose existing wording disagrees gets a numeric suffix: two people must never collapse onto
     * one token.
     *
     * @param array<string, string> $values
     * @param array<string> $locales
     */
    private function sharedKey(string $namespace, array $values, array $locales): ?string
    {
        $primary = '';
        foreach ($locales as $locale) {
            if (($values[$locale] ?? '') !== '') {
                $primary = $values[$locale];
                break;
            }
        }
        $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($primary)), '-');
        $base = $namespace . '.' . ($slug !== '' ? substr($slug, 0, 85) : 'item');

        for ($suffix = 1; $suffix <= 50; $suffix++) {
            $key = $suffix === 1 ? $base : $base . '-' . $suffix;
            $stored = $this->tokens->valuesFor([$key], $locales)[$key] ?? null;
            if ($stored !== null) {
                foreach ($values as $locale => $value) {
                    $existing = (string)($stored[$locale] ?? '');
                    if ($value !== '' && $existing !== '' && $existing !== $value) {
                        continue 2;   // same slug, different wording
                    }
                }
            }
            $fill = array_filter($values, fn(string $v): bool => $v !== '');

            return $this->tokens->write($key, $fill, 'text', null, __('Photo credit')) ? $key : null;
        }

        return null;
    }
}
