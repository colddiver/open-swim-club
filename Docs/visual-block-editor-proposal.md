# Proposal: a visual editor for widgets and theme blocks

Status: **implemented** on `feat/visual-block-editor` (2026-10-18). `Docs/Widgets.md` describes
what was built; this document is kept for the reasoning. Where the build departed from it:

- **There already was a menus admin** (`Admin/Cms/MenusController`), which this proposal missed. It
  managed the `main` menu only, one item per form. It now opens menus in the same visual editor as
  widgets, and offers both the `main` and `footer` menus.
- **Menu addresses** are not made a translated `url`: that would have redirected every existing
  writer of `url` into the translations table. The `url` column is the address for every language,
  and a translated `localized_url` overrides it for a language that needs a different one.
- **Theme block keys** are `block.<block_name>.<uid>.<field>` (a namespace rather than a bare block
  name), and tokens in the `site.` namespace are always linked, never adopted.
- **Owned tokens are shown** in the token library, badged with their block, key read-only there,
  with a *Shared wording only* filter (decision 2 below).
- **Found on the way:** the token library counted usages in theme blocks and site styles only, so a
  token used only by a widget could be deleted; and French menu labels did not fall back to English,
  so the reference club's navigation bar was blank in French. Both fixed.


## The problem

Widgets and theme blocks are stored as one string of HTML each (`cms_widgets.html_content`,
`cms_theme_blocks.block_html`). Every editing screen therefore ends up in one of two places:

- **Monaco**, which can change anything but asks a club volunteer to edit Bootstrap markup to change a
  link in the footer. It is the *only* editor for theme blocks and for custom widgets.
- **A setup wizard** (jumbotron, carousel) that writes HTML once from a form. The form keeps no
  memory of what it wrote, so getting back into it means reading the HTML back out again.

### What the code does today

**Carousel.** Editing is not in fact add-only: since 1.5.0 (62c1d9de) the pencil on the widget list
opens the wizard again, and `WidgetsController::setup()` pre-selects the images and pre-fills the
captions by parsing them back out of the generated HTML (`_mediaKeysInHtml()`,
`_captionTokensInHtml()`). It still *feels* add-only, though, and it is fragile:

| Symptom | Cause |
|---|---|
| A slide cannot be edited as a slide. The screen is a media picker with an order strip below it, and the captions are a third list behind a checkbox. To replace a photo you untick one picture and tick another. | The picker's selection *is* the model; there is no slide object. |
| Replacing a slide's photo loses its caption. The same photo cannot appear twice. | Caption tokens are keyed on the media name (`carousel.<widget-slug>.<media>.heading`). |
| Renaming the widget orphans every caption token and writes new ones. | The token prefix is the widget's name, slugified (`_captionTokenPrefix()`). |
| Saving replaces any hand edit made in Monaco. A banner warns about this, but nothing can tell whether there *are* hand edits. | The wizard regenerates from scratch and has nothing to compare against. |
| No interval, fade, controls, per-slide link or alt text (the heading doubles as alt text). No preview. | The form only asks for what the template has placeholders for. |
| Reading back depends on the markup keeping the exact shape the generator wrote. | Regex over `<div class="carousel-item`. |

**Jumbotron.** The wizard collects a title and two checkboxes, writes "Subtitle text here" and
"Click me" into the markup, and cannot read any of it back — `setup.php` says so in a warning and
sends the user to Monaco. The same hero markup is also written independently by
`MeetsController::_createMeetJumbotron()`, `SeasonsController::_createSeasonJumbotronWidget()` and
`GroupOrdersController::_createGroupOrderJumbotron()` — four copies of one design.

**Theme blocks.** Monaco only (`SettingsController::editThemeBlock()`). The footer is three columns
of heading + links, all already tokens (`footer.contact.heading`, `footer.social.facebook_url`, …),
so the HTML carries no information except *how many* columns and links there are and in which
order. Adding a fourth link means writing a `<a class="site-footer-link d-block small mb-1">` by
hand and creating two tokens in another screen. The banner is a logo and a name.

**Widget editor.** There is no preview in `Admin/Widgets/edit.php` (the theme-block editor has one).

## The proposal in one paragraph

Give each widget and theme block a **structured description** — a small JSON document listing its
elements (slides, footer columns, links, buttons) and their settings — and make HTML something
generated from it, never parsed back out of it. A generic **element editor** edits that description:
a list of cards you add, reorder, duplicate and delete, each opening a form for its own fields, with
a live preview beside it. One PHP class per kind of block declares the elements and renders the
HTML. Monaco stays, as an explicit *"switch to HTML"* that takes the block out of the visual editor's
hands, rather than as the place every edit ends up.

## Design

### 1. Storage: description beside the HTML, not instead of it

Migration adding to both `cms_widgets` and `cms_theme_blocks`:

| Column | Type | Purpose |
|---|---|---|
| `builder` | `varchar(50)` null | Which builder owns this block (`carousel`, `hero`, `footer`, `banner`). Null = code-only. |
| `config` | `json` null | The structured description (below). |
| `generated_hash` | `char(40)` null | sha1 of the HTML the builder last wrote. |

`html_content` / `block_html` remain **the rendered output** and remain what the public site reads.
`AppController`, token resolution, the widget zone and the layout do not change at all, so this
cannot break a page that renders today, and rolling back is dropping three columns.

`generated_hash` answers the question the current warning banner cannot: *has somebody hand-edited
this since the builder wrote it?* If `sha1(html) !== generated_hash`, the HTML is ahead of the
description and the visual editor says so before it overwrites anything (see §6).

A `config` for a carousel:

```json
{
  "v": 1,
  "settings": { "interval": 5000, "fade": false, "indicators": true, "controls": true },
  "items": [
    { "uid": "s7k2", "type": "slide", "image": "pool-finals", "link": "/meets/12",
      "fields": { "heading": "widget.4.s7k2.heading", "text": "widget.4.s7k2.text",
                  "credit": "credit.photo-jane-doe", "alt": "widget.4.s7k2.alt" } }
  ]
}
```

and, to show the nested shape, a footer with columns of links (§8 decides to keep the footer's links
in a menu instead, but other nested builders, such as a card grid, take this form):

```json
{
  "v": 1,
  "settings": { "show_copyright": true },
  "items": [
    { "uid": "c1", "type": "column", "fields": { "heading": "footer.contact.heading" },
      "items": [
        { "uid": "l1", "type": "link", "fields": { "text": "footer.contact.link_text",
                                                   "url":  "footer.contact.link_url" } } ] }
  ]
}
```

### 2. Nobody defines a token

Today's real cost is not Monaco on its own. It is Monaco **plus** creating tokens as you go: one
bilingual link in the footer is two tokens (`…link_text` and `…link_url`), each created in a modal
or the token library, each given a key someone had to invent, and then wired into the markup by
typing `{{…}}` into an `href` and into the link text. The visual editor removes that step completely:

- **A link is one element.** Its form has *Label* and *URL*, each with EN/FR tabs. The URL has a
  *"Same address in every language"* switch, on by default. When it is on, only the English value is
  stored, and the existing fallback (a blank locale renders the English value) does the rest.
- **The editor writes the tokens on Save, with keys it chooses.** Users never see a key, never open
  the token library and never type `{{`. Typing the words is the whole job.
- **Tokens the editor creates are *owned*.** A nullable `cms_tokens.owner` column (`widget:4`,
  `block:site_banner`) marks them. *(Decided.)* The token library **shows** them, clearly marked: a
  badge naming the owner ("Carousel *Front page*, slide 2") that links to that element in the
  visual editor, and a note that the wording is edited there. Their key is not editable from the
  library, and a filter lets the list be narrowed to shared tokens only. Deleting the element or
  the block deletes its owned tokens.
- **Keys are id-based** — `widget.<id>.<uid>.<field>` — and therefore meaningless to read.
  *(Decided.)* What makes that acceptable is the owner badge above and the existing
  **Usages** view (`SettingsController::tokenUsages()`). That view today searches theme blocks and
  site styles only — **not widgets** — so it has to be extended to `cms_widgets.html_content` (and
  to report the owning element from `config`, not just the block) before id-based keys ship.
- **Shared tokens are still available where they belong.** A text field can be switched from
  *"Type it here"* to *"Use shared wording"* and pointed at an existing token (`site.name`), for the
  few cases where the same words must change everywhere at once.

The same relief can reach the HTML editor cheaply, independently of the rest of this proposal:
an **"Insert link"** button above Monaco that asks for label and URL (EN/FR) in one dialog, creates
both tokens with generated keys, and inserts the finished `<a href="{{…}}">{{…}}</a>`. Today that
takes two modals and some typing. See phase 0 below.

### 3. Under the hood, words stay in tokens and keys stop moving

Translatable text keeps living in `cms_tokens` / `content_translations`, written through
`ContentTokens::save()` exactly as the HTML editor's value panel does now — so the token library,
"make a token", Change History and the French catalogue all keep working. What changes is the
**key**: `widget.<id>.<uid>.<field>` (theme blocks: `<block_name>.<uid>.<field>`), where `uid` is a
short random id minted when the element is added.

- Renaming the widget no longer moves anything.
- Replacing a slide's photo keeps its caption; the same photo can be used twice.
- Existing keys are kept verbatim on import (the footer's `footer.contact.heading` stays exactly
  that), so nothing already translated has to be retyped.
- Shared credit tokens (`_reuseOrCreateCreditToken()`) keep their current behaviour.
- Deleting an element deletes its own `widget.<id>.<uid>.*` tokens, which ends the slow build-up of
  orphaned caption tokens the current wizard documents ("Tokens from a previous run are never
  deleted here").

URLs are tokens too where they are today (the footer); a slide link is a plain path in `config`,
since it is not translated.

### 4. Builders: one PHP class per kind of block

```php
namespace App\Service\Cms\Builder;

interface BlockBuilder
{
    public function slug(): string;                 // 'carousel'
    public function label(): string;                // __('Photo carousel')
    /** Element types, their fields and allowed children — drives the editor. */
    public function schema(): array;
    public function defaults(): array;              // config for a new block
    public function render(array $config, RenderContext $ctx): string;   // → HTML with {{tokens}}
    /** Best-effort reading of a legacy block; null if it cannot be understood. */
    public function import(string $html): ?array;
}
```

Registered in one `BuilderRegistry`. Field kinds map onto what `token_value_editor.php` already
knows how to edit: `text` (per locale), `textarea`, `url`, `media`, `color`, `bool`, `select`,
`number`, plus `computed` for `{{meet.*}}`/`{{season.*}}` values that are shown but not editable.

Rendering uses PHP view elements (`templates/element/blocks/carousel.php`, …) through a
`View` instance, not string concatenation in a controller — so the markup is readable, reviewable
and shaped like the rest of `templates/`.

Initial builders:

| Builder | Replaces | Elements |
|---|---|---|
| `carousel` | carousel wizard + `_generateWidgetHtml()` branch + the caption helpers in `WidgetsController` | slide (image, heading, text, credit, alt, link) · settings: interval, fade, indicators, controls |
| `hero` | jumbotron wizard **and** the three copies in Meets, Seasons, GroupOrders | heading, lead, detail rows, buttons (label, url, style) · settings: background (club colour / image), height. Meet and season heroes become `hero` configs whose fields are `computed` tokens. |
| `footer` | Monaco for `site_footer` | *Superseded by the menu editor, §8.* The footer builder only places the menu `footer` and the copyright line. |
| `banner` | Monaco for `site_banner` | logo, name, alignment |

Later candidates, each a class plus an element template: card grid (news/events teasers),
call-out/alert, button row, two-column text + image.

`WidgetTemplates` (`helper_html` with `__PLACEHOLDER__`s) become unnecessary for builder-owned
types. Leave the screens for custom HTML starting points; stop using them for generation.

### 5. The element editor (one screen, every builder)

```
┌ Front-page carousel ─────────────────────────── [ Visual | HTML ] ─ [Save] ┐
│ Settings ▸ interval 5 s · fade off · arrows on · dots on                    │
│ ┌──────────────────────────────┐  ┌───────────────────────────────────────┐ │
│ │ ⠿ [img] 1  Summer finals   ✎ ⧉ ✕│  │                                       │ │
│ │ ⠿ [img] 2  Masters relay   ✎ ⧉ ✕│  │      live preview (iframe, EN|FR)     │ │
│ │ ⠿ [img] 3  (no caption)    ✎ ⧉ ✕│  │                                       │ │
│ │ [+ Add slide]  [+ Add several] │  │                                       │ │
│ └──────────────────────────────┘  └───────────────────────────────────────┘ │
└─────────────────────────────────────────────────────────────────────────────┘
   ✎ opens an offcanvas:  Image [pick/replace]  ·  EN | FR tabs: Heading, Text,
                          Credit, Alt text  ·  Link
```

- **List of cards**, one per element, with a thumbnail or summary line. Drag (and up/down buttons
  for keyboard users, as the slide strip has today) to reorder; ✎ edit, ⧉ duplicate, ✕ remove.
  Nested builders (footer) show children indented inside their parent card, draggable between
  parents.
- **Edit in an offcanvas form**, generated from `schema()`. Locale tabs per text field, as the
  caption rows do now. *Add several* on the carousel opens the existing media picker in selection
  mode and makes one slide per picked photo — the current fast path is kept.
- **Live preview**: on change (debounced), POST the config to
  `Admin/Blocks::preview` which renders through the builder *and* the public token resolution, and
  shows it in an iframe styled with the public CSS. EN/FR toggle. This also gives the HTML editor a
  preview, which it lacks.
- **One Save** writes tokens, `config`, the rendered HTML and `generated_hash` in one transaction.

Implementation stays in the house style: no front-end framework. The offcanvas form for each
element type is rendered server-side with `$this->Form->control()` inside a `<template>` element,
and one `webroot/js/block-editor.js` (~400 lines) clones it, fills it, and serialises the list to a
hidden `config` field. The new JS only handles the list and the preview — field markup stays PHP,
so `config/form_templates.php` and the convention about `Form->control()` both still apply.
Strings for the JS go through `json_encode(__('…'))`.

### 6. Monaco becomes the advanced path

- The widget list's pencil and the theme-block list's *Edit* open the visual editor whenever
  `builder` is set. "Edit HTML" stays one click away, as now.
- **Switching to HTML** (the toggle, or opening `edit`) shows the generated markup in Monaco. Saving
  there sets `builder = null`: the block is now code-owned and says so on the list ("Edited as HTML").
  `config` is kept, not deleted.
- **Switching back** offers: *"Rebuild from the visual editor? Changes made in HTML since
  <modified> will be lost."* — shown only when `sha1(html) !== generated_hash`; if nothing was hand
  edited, it just switches.
- Custom HTML widgets have no builder and keep using Monaco, unchanged.

This replaces today's two warning banners in `setup.php` with a state the system actually knows.

### 7. Moving existing content across

`bin/cake cms_adopt_builders [--dry-run]`:

- **Carousel**: `import()` reuses the current read-back logic (images in order, caption tokens per
  slide) and keeps the existing token keys. Any widget whose re-render is not equivalent to its
  current HTML (compared after normalising whitespace) is left code-owned and listed.
- **Footer**: becomes a `footer` menu (§8). Each column heading becomes a top-level item, each link
  a child. Labels are copied from the `footer.*` text tokens into the menu items' translations, and
  URLs from the `footer.*_url` tokens. The old tokens are then unused (Usages shows zero) and left
  for the club to delete. Adopt only when the parsed structure re-renders to the same links.
- **Banner**: parse with `DOMDocument`; adopt only when the re-render matches.
- **Jumbotron, meet/season/group-order heroes**: adopt where the markup matches the generated shape;
  the meet and season ones should, since they come from code.
- Anything else stays as it is, editable in Monaco. Nobody's homepage changes on upgrade.

Per CONTRIBUTING.md, the reference data needs revisiting in the same change: add `builder`/`config`/
`generated_hash` to the `cms_theme_blocks` and `cms_widgets` rows in
`riverbend-reference-data.sql` and the `ThemeBlocksSeed`, prove it by import + `smoke_test --debug`.

### 8. A menu editor, and the footer as a menu *(decided)*

The footer is a list of headed groups of links, and that is what a menu is. The model already
exists: `CmsMenus` (by `handle`) → `CmsMenuItems` with `parent_id` for nesting, `sort_order`,
`link_type` (URL or a `cms_page_id`), `opens_new_tab`, `is_visible`, and a translated `label`. What
is missing is any admin screen at all. The main navigation is seeded (`cms_menus_seed.php`) and
cannot be changed by the club.

**The menu editor** (`Admin/Menus`) is the element editor of §5 with menu items as its elements.
It reads and writes `CmsMenuItems` rows directly: no JSON `config`, no tokens and no generated HTML,
because menus are already rendered from rows.

- One screen per menu (`main`, `footer`), with a tree of cards: drag to reorder, and drag in or out
  to nest. Nesting is one level deep, because Bootstrap dropdowns and footer columns are each one
  level.
- An item's form has the label (EN/FR), *link to* (a page, chosen with a search because the page
  list grows past 50; or an address), the address (EN/FR, with "same address in every language"
  on), *open in a new tab* and *visible*.
- A link to a CMS page follows the page. Renaming its slug does not break the menu.
- Preview: the navbar or the footer, rendered with the public stylesheet.

**Schema change: a translated URL.** `CmsMenuItems.url` is one value today. Add `url` to the
Translate behaviour's `fields`. Because the strategy is EAV with `fallbackLocale`, an address left
blank in French falls back to English, which is exactly the "same address" switch. No column is
added. The existing `url` values have to be moved into `content_translations` by the migration,
the same move every translated field went through. Regenerate the entity docblocks.

**The footer** stops being free HTML. `site_footer` becomes a small builder that renders the menu
`footer`: one column per top-level item, its children as links, then the copyright line, with the
column layout as its only settings. The club edits the links in the menu editor and rarely needs
the footer block itself. Monaco remains for a footer that needs markup a menu cannot describe.

This also closes the gap noted in `cms_menus_seed.php` and `default.php`: the main navigation
becomes editable, and the hard-coded fallback list in the layout is only for a site with no
`main` menu.

## Phasing

Each phase ships on its own and leaves nothing half-done.

0. **Quick relief in the HTML editor** (small, could ship this week): an *Insert link* dialog
   (label + URL, EN/FR, "same address in every language") that creates both tokens and inserts the
   anchor; the same for *Insert text* and *Insert image*. Add the preview panel the widget editor
   lacks. None of this depends on the rest.
1. **Foundation + carousel** — migration, `BlockBuilder`/registry, `ContentTokens` reuse, the
   element editor, preview endpoint, `carousel` builder, adoption command for carousels, Monaco
   toggle and hash check. Retires the carousel branch of `setup()` and its helpers. This is the
   phase that fixes the carousel editing complaint and proves the editor.
2. **Menus, footer, banner** — the menu editor (§8), translated menu URLs, the `footer` menu adopted
   from today's footer, the `footer` and `banner` builders, and the theme-block list opening the
   visual editor. The main navigation becomes editable in the same phase.
3. **Hero** — one `hero` builder; the jumbotron wizard and the three controller copies call it.
   Meet/season heroes become editable without touching their `{{meet.*}}` tokens.
4. **More builders** as needs appear (card grid, call-out). Each is a class and an element template.

Phase 1 is the largest: roughly a migration, ~6 PHP classes, one editor template, one JS file,
tests for each builder's `render()`/`import()` round trip, and the French strings.

## Decisions

Taken (2026-10-18):

1. **Token keys are id-based**: `widget.<id>.<uid>.<field>`. The Usages view is how somebody finds
   where a key is used, and it is extended to widgets for this purpose (§2).
2. **Owned tokens are shown in the token library**, clearly marked with their owner and a link to
   the editor that owns them. They are not hidden (§2).
3. **The footer is a menu**, edited in a new menu editor that also makes the main navigation
   editable (§8).

Still open:

4. **Delete an element's tokens with it?** Proposed yes for owned tokens, and never for adopted
   legacy keys or shared `credit.*` keys.
5. **Order of phases 1 and 2.** Proposed carousel first, since it is the reported pain and it
   builds the editor that the menu screen reuses. Phase 2 could go first if the footer and
   navigation matter more to the club right now.

## Risks

- **Two sources of truth.** `config` and `html` can disagree; `generated_hash` makes the
  disagreement visible and the HTML always wins on the public site.
- **Preview fidelity.** The admin runs AdminLTE, the site Bootstrap + `custom.css`; the preview must
  render in an iframe with the public stylesheet or it will mislead.
- **JSON columns on MariaDB** are `LONGTEXT` with a check; use the `json` column type so CakePHP
  hands back arrays, and type it in the entity docblocks (they are generated — regenerate them).
- **The Feedback plugin's long-list check.** A `select` of all media items in the slide form would
  trip it; use the existing picker, not a dropdown.
