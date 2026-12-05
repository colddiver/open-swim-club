# ListHelper

`src/View/Helper/ListHelper.php`

The `ListHelper` renders Bootstrap 5 tables for index and view templates. It handles sorting, pagination, client-side search, configurable action buttons, and permission-aware rendering in a single call.

It is registered in `AppView` and available in all templates as `$this->List`.

---

## `index()` — entity listing tables

Used in `index.php` templates to display a paginated, sortable list of entities.

```php
echo $this->List->index(string $entityName, array $fields, iterable $collection, array $options);
```

### Minimal example

```php
echo $this->List->index('Pools', [
    'name'  => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'city'  => ['label' => __('City'), 'hd' => true],
    'lanes' => ['label' => __('Lanes')],
], $pools, [
    'paginate'    => true,
    'search'      => 'name',
    'adminPrefix' => true,
]);
```

### Standard index template pattern

```php
<?php
$this->assign('title', __('Pools'));
$fields = [
    'name'          => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'location.city' => ['label' => __('City'), 'hd' => true, 'sortable' => false],
    'lanes'         => ['label' => __('Lanes')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-plus-lg"></i> ' . __('New Pool'),
        '/admin/pools/add',
        ['class' => 'btn btn-primary', 'escape' => false]
    ) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('Pools', $fields, $pools, [
            'paginate'    => true,
            'search'      => 'name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
```

> The "New" button lives in the template, not in the helper. The `paging` element is no longer needed — set `'paginate' => true` and the helper renders the pagination bar inline.

---

## `relatedPanel()` — related entity panels on view pages

Used in `view.php` templates to display related entity collections inside a card panel, with an optional "New" button.

```php
echo $this->List->relatedPanel(string $entityName, array $fields, mixed $collection, array $options);
```

### Example

```php
echo $this->List->relatedPanel('Practices', [
    'date'      => ['label' => __('Date')],
    'pool.name' => ['label' => __('Pool'), 'hd' => true, 'sortable' => false],
], $coach->practices, [
    'adminPrefix' => true,
    'addNew'      => true,
]);
```

This renders a card with a header ("Practices · 3"), a table of rows, and a footer containing a "New Practice" button — all permission-gated.

---

## Field definition reference

Fields are declared as an associative array keyed by the entity property path.

| Key | Type | Description |
|-----|------|-------------|
| `label` | string | Column header text. |
| `hd` | bool | Use `hd()` (HTML-entity decode) instead of `h()`. Use for name/title fields that may contain legacy entity-encoded data. Default: `false`. |
| `bool` | bool | Render value as a Yes/No badge. Default: `false`. |
| `format` | string | `'currency'` — format via `Number::currency()`. `'badge'` — render as a Bootstrap badge; use with `badgeMap`. |
| `badgeMap` | array | Maps string values to Bootstrap colour names. e.g. `['active' => 'success', 'cancelled' => 'danger', 'pending' => 'warning']`. Unmapped values render as `secondary`. |
| `link` | bool | Make this cell a hyperlink to the entity's view page. Typically set on the first meaningful text column. Default: `false`. |
| `sortable` | bool | Show a Paginator sort link in the column header. Defaults to `true` for simple fields when the table is paginated, and `false` for dot-notation association fields. |
| `sortField` | string | Override the field name passed to `Paginator::sort()`. Use when a controller sets up a JOIN that makes an association column sortable. |

### Dot notation for associations

Use `.` to traverse associations:

```php
'season.name' => ['label' => __('Season'), 'hd' => true, 'sortable' => false],
'user.display_name' => ['label' => __('Coach'), 'hd' => true, 'sortable' => false],
```

Association fields are not sortable by default because sorting on a JOIN requires the controller to set up the query with `->contain()` and `->orderBy()` on the association column. Add `'sortField' => 'Seasons.name'` if the controller supports it.

---

## `index()` options reference

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| `paginate` | bool | `false` | Render the Bootstrap 5 pagination bar below the table. Alias: `paginator`. |
| `sortable` | bool | same as `paginate` | Enable Paginator sort links on column headers globally. Overridable per field. |
| `search` | string\|null | `null` | Field key whose column values drive the client-side search filter. A text input appears above the table; typing filters rows in real-time without a page reload. |
| `actions` | bool\|array | `['view','edit','delete']` | `true` = all three actions. `false` or `[]` = hide the actions column entirely. Pass a subset array to show only specific buttons, e.g. `['view', 'edit']`. |
| `adminPrefix` | bool | `false` | Generate `/admin/…` string URLs instead of CakePHP array URLs. Also affects permission checks (see below). |
| `controller` | string | auto-derived | Override the controller name used for URL generation. Defaults to `Inflector::camelize(Inflector::pluralize($entityName))`. |
| `tableId` | string | auto | HTML `id` attribute for the `<table>` element. Auto-generated if omitted (e.g. `lst-1`, `lst-2`). Override when you need stable IDs. |

---

## `relatedPanel()` additional options

All `index()` options are supported. Additional options:

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| `title` | string | humanized entity name | Card header title. |
| `addNew` | bool\|string\|array | `false` | `true` = auto-generate a "New {Singular}" URL. Pass a URL string or CakePHP array URL to use a custom destination. |
| `addNewLabel` | string | `'New {Singular}'` | Custom label for the New button. |
| `showEmpty` | bool | `true` | Show the card even when the collection is empty. Set `false` to hide the panel when there are no related records. |

---

## Permission-aware rendering

Action buttons (edit, delete) and the "New" button in `relatedPanel()` are automatically shown or disabled based on the current user's identity:

| Situation | Buttons |
|-----------|---------|
| Not authenticated | All mutating buttons rendered as `disabled` HTML buttons |
| Authenticated, `adminPrefix: false` | All buttons active (matches the app's catch-all RBAC rule) |
| Authenticated, `adminPrefix: true`, role is `admin` or `superadmin` | All buttons active |
| Authenticated, `adminPrefix: true`, other role | Edit/delete/add buttons rendered as `disabled` |

Disabled buttons are visible in the UI (not hidden) so that the layout stays consistent and users understand that the action exists but is not available to them.

---

## Entity names with spaces

The helper accepts entity names in both PascalCase and human-readable form. Spaces are normalised internally before URL and controller name derivation.

```php
// Both are equivalent:
$this->List->index('ClubAssets', $fields, $clubAssets, $options);
$this->List->index('Club Assets', $fields, $clubAssets, $options);
// → controller: ClubAssets, URL base: /admin/club-assets
```

---

## Translatable fields

This app uses CakePHP's native `TranslateBehavior`. Translatable fields (name, title, description, etc.) are stored in `content_translations` and loaded transparently by the ORM based on the active locale. There is a single `name` property on the entity — not separate `name_en` / `name_fr` columns.

Always use the base field name in field definitions:

```php
// Correct
'name'  => ['label' => __('Name'), 'hd' => true, 'link' => true],
'title' => ['label' => __('Title'), 'hd' => true, 'link' => true],

// Wrong — WetKit-era pattern, do not use
'name_' . $lang  => [...],
'title_en'       => [...],
```

---

## Adding the helper to a new view

The helper is already available in all templates. No registration needed.

If you are writing a new index template, follow this checklist:

1. `$this->assign('title', __('Entity Name'))` at the top.
2. Declare `$fields` with column definitions.
3. Render a "New Entity" button above the card (permission checks are the template's responsibility here since the button predates the helper).
4. Wrap in `<div class="card"><div class="card-body p-0">` and call `$this->List->index(...)`.
5. Do **not** add `$this->element('paging')` — set `'paginate' => true` instead.

For a new `view.php` with related collections:

1. Keep the existing `<dl>` detail cards untouched.
2. Replace any inline `<table>` blocks for related entities with `$this->List->relatedPanel(...)`.
3. Pass `'addNew' => true` to get a "New" button in the card footer.
