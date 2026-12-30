# Tokens

Tokens are named, multilingual placeholders stored in the database and referenced in HTML content using the `{{token.key}}` syntax. They allow site administrators to manage text, colors, URLs, and images from the admin UI without touching code.

---

## Token types

| Type    | Purpose                                      | Example value          |
|---------|----------------------------------------------|------------------------|
| `text`  | Any localizable string                        | `"Welcome to our club"` |
| `color` | CSS color value (hex, rgb, CSS variable, …)  | `"#003366"`             |
| `url`   | Internal or external URL                      | `"https://swimming.ca"` |
| `media` | Web path to an uploaded image                | `"/img/abc123.jpg"`     |

Token keys follow a `namespace.name` convention (e.g. `site.tagline`, `club.primary`, `footer.facebook`).

---

## Database schema

### `cms_tokens`

| Column       | Type        | Notes                                  |
|--------------|-------------|----------------------------------------|
| `id`         | int PK      |                                        |
| `token_key`  | varchar(100)| Unique; used as the placeholder key    |
| `type`       | varchar(10) | `text` / `color` / `url` / `media`     |
| `description`| varchar(255)| Optional human-readable description    |
| `created`    | datetime    | Managed by TimestampBehavior            |
| `modified`   | datetime    | Managed by TimestampBehavior            |

The `value` field is **not stored on the base table**. It is a translated field managed by CakePHP's `TranslateBehavior` (EAV strategy) and lives in the shared `content_translations` table:

```
content_translations
  model       = 'CmsTokens'
  foreign_key = <token id>
  field       = 'value'
  locale      = 'en' | 'fr' | …
  content     = <the actual string>
```

This means every token can carry a different value per configured locale with no schema changes.

### `cms_media_items`

Media tokens are a special case. The image file itself is stored in `cms_media_items`:

| Column                  | Notes                                        |
|-------------------------|----------------------------------------------|
| `file_name`             | UUID-based filename on disk                  |
| `file_path`             | Web-accessible path (e.g. `/img/abc123.jpg`) |
| `name` *(translated)*   | Human-readable name, also the token key suffix |
| `mime_type`             |                                              |

When a media token exists for an image, it is referenced as `{{img.<name>}}` (e.g. `{{img.hero-banner}}`). The `name` field is translated via the same `content_translations` EAV table.

---

## How tokens are resolved

Token resolution happens once per request in `AppController::initialize()`, before any controller action runs.

### 1. Build `$siteStringMap`

```php
// All locales loaded in one query
$siteStrings = $this->fetchTable('CmsTokens')->find('translations')->all();
foreach ($siteStrings as $s) {
    $allTrans = $s->get('_translations') ?? [];
    $enVal    = $allTrans['en']->value ?? $s->value ?? '';
    foreach ($configuredLocales as $loc) {
        $siteStringMap[$loc][$s->token_key] = $allTrans[$loc]->value ?? $enVal;
    }
}
```

`$siteStringMap` is a two-dimensional array: `[locale][token_key] => value`. `'en'` is always populated as a universal fallback.

### 2. Inject media items into the map

```php
foreach ($mediaItems as $m) {
    $siteStringMap[$loc]['img.' . $name] = $m->file_path;
}
```

Media tokens share the same `{{…}}` resolution path; they just produce a file path as their value.

### 3. Resolve theme blocks

`CmsThemeBlocks` store HTML fragments (header, footer, nav, etc.) that may themselves contain `{{…}}` placeholders. These are resolved against `$siteStringMap[$this->lang]` before being passed to the view as `$themeBlockMap`.

### 4. Dynamic tokens

A few tokens are added programmatically at request time and are never stored in the database:

| Token key   | Value                        |
|-------------|------------------------------|
| `site.year` | Current four-digit year      |

### 5. Placeholder substitution

Wherever resolved HTML is needed (theme blocks, widgets), substitution uses:

```php
preg_replace_callback('/\{\{([^}]+)\}\}/', function ($m) use ($tokenMap) {
    return $tokenMap[trim($m[1])] ?? $m[0]; // leave unresolved tokens as-is
}, $html);
```

Unrecognized keys are left as `{{key}}` in the output, making missing tokens easy to spot.

---

## Meet tokens

When a widget is linked to a meet (via `cms_widgets.meet_id`), a second token layer — the **meet token map** — is merged on top of `$siteStringMap` for that widget only. These tokens are ephemeral: computed at render time from the meet record, never stored in `cms_tokens`.

| Token key                    | Source                                  |
|------------------------------|-----------------------------------------|
| `meet.name`                  | Translated meet name for current locale |
| `meet.description`           | Translated description                  |
| `meet.start_date`            | `start_datetime` formatted as "F j, Y"  |
| `meet.end_date`              | `end_datetime` formatted as "F j, Y"    |
| `meet.registration_deadline` | Formatted deadline                      |
| `meet.register_url`          | `/meets/register/<id>`                  |
| `meet.volunteer_url`         | `/meets/volunteer/<id>`                 |
| `meet.register_by_label`     | Locale-aware label ("Register by:" / "Inscription avant le :") |
| `meet.register_label`        | Locale-aware CTA label                  |
| `meet.volunteer_label`       | Locale-aware volunteer label            |

`{{season.packages}}` is a list rather than a value: the membership packages on sale the day the page is
seen, with their prices (`App\Service\Cms\SeasonPackageList`). It works in a widget, where it is the
widget's season or, without one, every season open for registration, and in a content page.

Meet IDs for all active widgets are collected in a single query (no N+1):

```php
$meetIds = array_unique(array_filter(
    array_map(fn($w) => $w->meet_id, $widgets->toList())
));
// One query for all meets, then build $meetTokenMaps[$meetId][…]
```

---

## Admin UI

**Path:** `Admin > Settings > Tokens` → `/admin/tokens`

- **Add**: tabs for Text / Color / URL / Media. Color tokens use a Pickr color-picker widget.
- **Edit**: `/admin/tokens/edit-token/<id>` — edit value per locale.
- **Delete**: blocked if the token has any recorded usages.
- **Usage count**: links to `/admin/tokens/token-usages/<id>` which shows every place that references the token (`TokenUsages`): widgets, their templates, theme blocks, styles, emails, the privacy policy, other tokens.

### Token picker element

`templates/element/token_picker.php` is a reusable card component used in the widget editor and wherever inline token insertion is needed. It accepts:

| Param               | Values                         | Effect                                      |
|---------------------|--------------------------------|---------------------------------------------|
| `tokenType`         | `'text'`, `'color'`, `'url'`, `'media'` | Filters the token list            |
| `tokens`            | array of `CmsToken` entities   | Full token list (element filters internally)|
| `mediaItems`        | array of `CmsMediaItem` entities | Only used when `tokenType = 'media'`      |
| `editorVar`         | JS variable name (string)      | Monaco editor instance to insert into       |
| `panelId`           | HTML id string                 | Makes the card collapsible/unique           |
| `configuredLocales` | array of locale strings        | For multilingual value display              |
| `showCreate`        | bool                           | Show inline "upload media" form             |

Color tokens display a 14×14 px swatch next to their value. Clicking a token in the list calls `insertIntoEditor(editorVar, '{{token.key}}')`.

Creating a token through one of these cards dispatches a `token-picker:created` DOM event carrying
`{key, kind}`, so anything else on the page showing that token can react without waiting for a
reload.

### Token value editor element

`templates/element/admin/token_value_editor.php` is the other half: a panel that lists the tokens a
piece of markup *uses* and lets their values be edited in place, one row per token and one box per
language. It is built from `App\Service\ContentTokens`, which reads the keys out of the markup,
classifies each one (stored token / media reference / computed / undefined) and writes edited
values back. The widget editor is its first host — see Docs/Widgets.md § *Step 3*.

---

## Adding a new token programmatically

Tokens can be seeded via `config/Seeds/` or created through the admin UI. There is no code-level registration step — any key saved in `cms_tokens` becomes immediately available to all `{{…}}` substitution contexts.

To add a token that should always exist (e.g. a theme color), add it to a seed file and reference it in `{{club.primary}}` style in your HTML or CSS template.
