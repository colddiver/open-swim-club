# Widgets, theme blocks and the visual editor

Widgets are self-contained HTML fragments rendered on the public homepage; theme blocks (the site
banner and footer) are rendered on every page. Both are edited in the **visual editor**: a block is
described as a list of elements — slides, details, buttons — each with a form, and its HTML is
generated from that description. The Monaco code editor is still there, as the secondary way in,
and the only one for a custom-HTML widget.

---

## The model in one paragraph

A block owned by a builder stores three things beside its HTML: `builder` (which builder), `config`
(the description, JSON) and `generated_hash` (sha1 of the HTML the builder last wrote). The HTML is
still what the public site renders — nothing that reads `html_content` / `block_html` changed.
Translatable wording is never written into the markup: it lives in `cms_tokens`, in tokens the
editor names and **owns** (`cms_tokens.owner = 'widget:12'`), and the markup refers to them as
`{{widget.12.k3x9pa.heading}}`. Nobody using the editor types or defines a token.

| Piece | Where |
|---|---|
| Builders (one per kind of block) | `src/Service/Cms/Builder/` — `CarouselBuilder`, `HeroBuilder` (jumbotron), `BannerBuilder`, `FooterBuilder`, and `MenuBuilder` (schema only, for menus) |
| Their markup | `templates/element/blocks/<name>.php`, rendered when the block is **saved** |
| State ⇄ config, tokens, preview | `src/Service/Cms/VisualBlocks.php` |
| Which builder owns what | `src/Service/Cms/BuilderRegistry.php` (widget type slug / theme block name → builder) |
| Editor screens | `Admin\BlockEditorController` (`/admin/block-editor/widget/<id>`, `/theme-block/<id>`), `Admin\Cms\MenusController::view()` |
| Editor UI | `webroot/js/block-editor.js` — one script for widgets, theme blocks and menus |
| Adoption of older blocks | `bin/cake cms_adopt_builders [--dry-run]` |

---

## Concepts

| Concept              | Description                                                              |
|----------------------|--------------------------------------------------------------------------|
| **Widget type**      | A named category with a `slug` (`jumbotron`, `carousel`, `custom`). `BuilderRegistry` maps a slug to its builder; `custom` has none. |
| **Widget template**  | A starting HTML skeleton belonging to one type. Still required by the schema (`cms_widget_template_id`); builder-owned widgets no longer generate from it. |
| **Widget**           | An instance: a name, `html_content`, its `builder` / `config` / `generated_hash`, an activation state, a sort order, a position, and an optional `meet_id` / `season_id` / `store_group_order_id`. |
| **Builder**          | A class implementing `App\Service\Cms\BlockBuilder`: `schema()` (settings, element types and their fields), `defaults()`, `render()`, and `import()` for adopting markup written before it. |
| **Owned token**      | A `cms_tokens` row with `owner` set. Written by a visual editor, shown in the token library with a badge naming its block, key read-only there, deleted with its element (`VisualBlocks::sweep()`). |

---

## Database schema

### `cms_widgets` and `cms_theme_blocks` (the visual editor's columns)

| Column           | Notes                                                                 |
|------------------|-----------------------------------------------------------------------|
| `builder`        | Builder slug; null when the block is edited as HTML                   |
| `config`         | JSON description (typed `json` in the table classes)                  |
| `generated_hash` | sha1 of the HTML the builder last wrote; differs from sha1(html) once someone edits the markup by hand |

The other `cms_widgets` columns are as before: `name`, `cms_widget_type_id`, `cms_widget_template_id`,
`html_content`, `is_active`, `sort_order` (1-based, 0 = inactive), `position`, `meet_id`, `season_id`,
`store_group_order_id`.

### `cms_tokens.owner`

`widget:<id>` or `block:<block_name>` for tokens a visual editor wrote; null for shared ones. Keys
are id-based (`widget.<id>.<uid>.<field>`, `block.<name>.settings.<field>`), so renaming a widget
moves nothing. Shared photo credits are keyed on their wording (`credit.photo-jane-doe`) and owned
by nobody.

### `config`

```json
{
  "v": 1,
  "meta": { "dom_id": "carousel-front-page" },
  "settings": { "interval": 5, "fade": false, "indicators": true, "controls": true },
  "items": [
    { "uid": "k3x9pa", "type": "slide",
      "fields": { "image": "pool-finals",
                  "heading": { "key": "widget.12.k3x9pa.heading" },
                  "credit":  { "key": "credit.photo-jane-doe" } },
      "items": [] }
  ]
}
```

A translated field is `{"key": …}`, plus `"linked": true` when the key belongs to something else
(`site.name`, a computed `meet.name`): shown in the editor, never written.

---

## Editing

### The visual editor

- **GET** builds editor *state* (every translated field spelled out as its wording per locale) from
  `config`, or — for a block with no `config` — by `import()`ing its HTML, or from `defaults()`.
  A banner says when the HTML was hand-edited since the last build, when the block is currently
  edited as HTML, when it is being adopted, or when the HTML could not be read.
- **POST** sends the whole state as JSON in `state`. `VisualBlocks::normalise()` holds it to the
  schema (unknown types dropped, values coerced, `javascript:`/`data:` addresses refused, quotes
  stripped from attribute fields); `build()` writes the tokens and renders; the block is saved;
  `sweep()` deletes owned tokens no longer referenced. One transaction.
- A key sent by the browser is honoured only if it is this block's own (owned by it, or named by its
  previous config/markup and unowned). Anything else gets a fresh key — a hand-made form cannot
  write over `site.name`.
- **Preview** (`/admin/block-editor/preview`) renders unsaved state through the builder, resolves
  every placeholder for one language (`SiteTokens`, `MenuTree`), and shows it in an iframe with the
  public stylesheets (`templates/layout/block_preview.php`). It writes nothing.

### The code editor and the hand-over

`Widgets::edit` and `Settings::editThemeBlock` are unchanged in what they do, plus **Insert link**
(`BlockEditor::insertLink()`: a label and an address per language become two owned tokens and a
finished `<a>`) and, for widgets, a live preview (`BlockEditor::previewHtml()`). With a model connected
for writing they also have **Edit with AI** (`Docs/ai-assistance.md`, section 8), whose new wording
becomes owned tokens named `<prefix>.a<id>.<n>-<name>`.

What somebody who is not a superuser saves is cleaned first (`CodeEditorTrait`,
`HtmlSanitizer::cleanCode()`), unless they changed nothing. Wording is dealt with when it is filled in,
whoever wrote it: `SiteTokens::expand()` cleans it in the text, escapes it in an attribute, and puts
`#` for an address that is a script.

Saving HTML whose sha1 differs from `generated_hash` sets `builder = null`: the block is now the code
editor's, marked *Edited as HTML* in the lists. `config` is kept, and the visual editor offers it
back; saving there rebuilds the HTML and replaces the hand edits. Both screens say which state a
block is in.

### Creating widgets

`/admin/widgets/create` saves a draft and opens it in its editor: the visual editor for a type with
a builder (via the old `setup` action, kept so links still work), the code editor for `custom`.
The meet and season wizards and group orders create jumbotrons through
`VisualBlocks::createWidget()`, describing them with linked `{{meet.*}}` / `{{season.*}}` fields, so
the banners they make are ordinary visual-editor widgets.

### Activation and ordering

From the index page (`/admin/widgets`), widgets can be:

- **Activated / deactivated** via `WidgetsController::toggle()`. Activating appends the widget at the end of the sort order.
- **Reordered** via a drag-and-drop list that POSTs to `WidgetsController::reorder()`. Sort order is 1-based.

Deleting a widget deletes the tokens it owns.

---

## Theme blocks and menus

`site_banner` → `BannerBuilder` (logo, name, alt text, tagline; name and alt start linked to
`site.name` / `site.logo_alt`). `site_footer` → `FooterBuilder`: the HTML is the container,
`{{menu.footer}}` and a copyright line. `{{menu.<handle>}}` is a computed token, rendered per
request by `MenuTree::tokensIn()` through `templates/element/menus/columns.php`, so the footer's links
are the `footer` menu's, in the reader's language.

Menus (`main`, `footer`) are edited in the same editor (`MenusController::view()`), with
`MenuEditor` reading and writing `cms_menu_items` rows directly — no config, no tokens. A label is
translated; an address is the `url` column for every language plus a translated `localized_url`
for a language whose address differs. `MenuTree::items()` falls back to the main language's label when a
language has none (the EAV strategy does not, with `defaultLocale => ''`).

The first visual save of a footer still written as HTML creates the `footer` menu from the links in
that HTML (`MenuEditor::legacyFooterState()`). `Restore` on a theme block clears its builder
columns, so it is adopted again from the default.

---

## Adoption: `bin/cake cms_adopt_builders`

Adopts every widget and theme block with no `builder`/`config` whose builder can read its markup
**and write it back unchanged** (whitespace aside) — carousels made by the old wizard, and the
shipped banner, do. Anything else is listed and left as HTML; it is adopted when somebody opens and
saves it in the visual editor. The footer is the exception and is reported as such: its links move
into the `footer` menu. `--dry-run` reports only. Idempotent.

---

## Token resolution at render time

Active widgets are loaded and resolved by `AppController::initialize()` on every public request:

```php
$widgets = $this->fetchTable('CmsWidgets')
    ->find()
    ->where(['is_active' => true])
    ->orderBy(['sort_order' => 'ASC'])
    ->all();
```

For each widget, `{{…}}` placeholders are replaced using the global token map (`$siteStringMap[$lang]`). If the widget has a `meet_id`, a second per-meet token map is merged on top:

```php
$tokenMap = !empty($widget->meet_id) && isset($meetTokenMaps[$widget->meet_id])
    ? array_merge($baseTokenMap, $meetTokenMaps[$widget->meet_id])
    : $baseTokenMap;

$html = preg_replace_callback('/\{\{([^}]+)\}\}/', function ($m) use ($tokenMap) {
    return $tokenMap[trim($m[1])] ?? $m[0];
}, $html);
```

All meet data needed for `{{meet.*}}` tokens is pre-loaded in a single query (one query for all meet IDs referenced by active widgets — no N+1). See `Docs/Tokens.md` for the full list of `{{meet.*}}` tokens.

---

## Widget zone

Resolved widget HTML is passed to the view as `$activeWidgets` (an array of HTML strings). The public layout (`templates/layout/default.php`) renders the widget zone:

```php
<main class="container py-4">
    <?php if (!empty($activeWidgets) && $this->request->getPath() === '/'): ?>
    <div class="widget-zone mb-4">
        <?php foreach ($activeWidgets as $widgetHtml): ?>
            <?= $widgetHtml ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    …
</main>
```

Widgets are **only rendered on the homepage** (`/`). They appear inside `<main>` so they respect the container width.

---

## Adding a builder

1. A class in `src/Service/Cms/Builder/` extending `AbstractBlockBuilder`: `schema()` with its
   settings and element types (fields declared with `text()`, `textarea()`, `url()`, `media()`,
   `bool()`, `select()`, `number()`), `defaults()`, `render()` (calling `$this->element('<name>', …)`),
   and `import()` (return null if you have nothing to adopt).
2. Its markup in `templates/element/blocks/<name>.php`. Translated fields come out through `$tok()`
   as `{{key}}` placeholders; nothing in it may depend on who is looking — it runs at save time.
3. Register it in `BuilderRegistry` (and map a widget type slug or theme block name to it).
4. Strings into the French catalogue; tests for `render()` and, if it adopts, the
   `import()` → `renderAsIs()` round trip (see `tests/TestCase/Service/Cms/VisualBlocksTest.php`).

The editor needs nothing: it is driven by `schema()`.
