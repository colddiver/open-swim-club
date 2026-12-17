<?php
declare(strict_types=1);

namespace App\View\Helper;

use App\Lib\LocalDate;
use Cake\I18n\DateTime;
use Cake\Utility\Inflector;
use Cake\View\Helper;

/**
 * ListHelper — Bootstrap 5 tables for index and related-panel templates.
 *
 * ─── index() ──────────────────────────────────────────────────────────────
 *
 *   echo $this->List->index('Pools', [
 *       'name'          => ['label' => __('Name'), 'hd' => true, 'link' => true],
 *       'location.city' => ['label' => __('City'), 'hd' => true, 'sortable' => false],
 *       'lanes'         => ['label' => __('Lanes')],
 *   ], $pools, [
 *       'paginate'    => true,
 *       'search'      => 'name',
 *       'adminPrefix' => true,
 *   ]);
 *
 * ─── relatedPanel() ───────────────────────────────────────────────────────
 *
 *   echo $this->List->relatedPanel('SeasonPractices', [
 *       'date' => ['label' => __('Date')],
 *       'pool.name' => ['label' => __('Pool'), 'hd' => true, 'sortable' => false],
 *   ], $coach->practices, [
 *       'adminPrefix' => true,
 *       'addNew'      => true,
 *   ]);
 *
 * ─── Field definition keys ────────────────────────────────────────────────
 *
 *   label       string   Column header label.
 *   hd          bool     Use hd() (HTML-entity decode) instead of h(). Default: false.
 *   bool        bool     Render as Yes/No badge. Default: false.
 *   format      string   'currency' | 'integer' | 'badge' | 'icon' | 'bool'
 *                        | 'date' | 'datetime'. Overrides hd/bool. A string is
 *                        always treated as a name, never as a callable.
 *               callable Closure or [obj, method] — receives the entity.
 *   suffix      string   String appended after the value (e.g. 'm', ' km').
 *   badgeMap    array    For format:'badge' — maps value → Bootstrap colour name.
 *                        e.g. ['active' => 'success', 'inactive' => 'secondary']
 *   link        bool     Make this cell a hyperlink to the view action. Default: false.
 *   sortable    bool     Enable Paginator sort link on this column.
 *                        Default: true for top-level fields when paginated, false for dot-notation.
 *   sortField   string   Override the field name passed to Paginator::sort() — useful for
 *                        association fields when the controller sets up the join.
 *
 * ─── index() options ──────────────────────────────────────────────────────
 *
 *   paginate    bool              Show pagination bar. Also accepted as 'paginator'. Default: false.
 *   sortable    bool              Global sortable toggle. Default: true when paginated.
 *   search      string|null       Field key whose column values power the client-side search filter.
 *   actions     true|false|array  true = ['view','edit','delete'], false/[] = no column, or subset.
 *   controller  string            Controller name (default: camelize(pluralize(entityName))).
 *   adminPrefix bool              Use /admin/… URL prefix. Default: false.
 *   tableId     string            HTML id for the <table>. Auto-generated when omitted.
 *
 * ─── relatedPanel() extra options ─────────────────────────────────────────
 *
 *   title       string            Card header title. Default: humanize(entityName).
 *   addNew      bool|string|array true = auto URL, string/array = explicit URL. Default: false.
 *   addNewLabel string            Button label. Default: 'New {Singular}'.
 *   showEmpty   bool              Show the card even when the collection is empty. Default: true.
 *
 * ─── Permissions ──────────────────────────────────────────────────────────
 *
 *   Action buttons (edit, delete, add) are automatically hidden/disabled based on the
 *   current user's identity:
 *     • Not authenticated          → all mutating buttons disabled.
 *     • Authenticated → each button asks config/permissions.php (AccessHelper) whether its
 *       URL would be allowed: an unusable Delete or Add is left out, an unusable Edit greyed.
 *
 * @property \Cake\View\Helper\HtmlHelper $Html
 * @property \Cake\View\Helper\FormHelper $Form
 * @property \Cake\View\Helper\PaginatorHelper $Paginator
 * @property \Cake\View\Helper\NumberHelper $Number
 * @property \Cake\View\Helper\UrlHelper $Url
 * @property \App\View\Helper\AccessHelper $Access
 */
class ListHelper extends Helper
{
    /** @var array<string> */
    public array $helpers = ['Html', 'Form', 'Paginator', 'Number', 'Url', 'Access'];

    /** Incrementing counter for unique table IDs on pages with multiple lists. */
    private static int $_seq = 0;

    // =========================================================================
    // Public API
    // =========================================================================

    /**
     * Render a Bootstrap 5 sortable/paginated/searchable index table.
     *
     * @param string $entityName  Plural entity name used to derive the controller name.
     * @param array<string, array<string, mixed>> $fields  Column definitions (keyed by field path).
     * @param iterable<mixed> $collection  The entity collection to display.
     * @param array<string, mixed> $options  See class-level docblock.
     */
    public function index(
        string $entityName,
        array $fields,
        iterable $collection,
        array $options = []
    ): string {
        // ── Resolve options ────────────────────────────────────────────────
        $paginate    = (bool)($options['paginate'] ?? $options['paginator'] ?? false);
        $sortable    = (bool)($options['sortable'] ?? $paginate);
        $searchField = $options['search']      ?? null;
        $adminPrefix = (bool)($options['adminPrefix'] ?? false);
        $linkField   = $options['linkField']   ?? null;   // backward-compat alias
        $tableId     = $options['tableId']     ?? ('lst-' . (++self::$_seq));

        // Normalise entity name: 'Award Recipients' → 'award_recipients' for URL/controller use.
        $entitySlug = str_replace(' ', '_', $entityName);
        $controller = $options['controller']
            ?? Inflector::camelize(Inflector::pluralize(Inflector::underscore($entitySlug)));

        // Support 'search' key inside a field definition as shorthand for the options['search'] param.
        // Agents and templates may place it there; we detect it so both forms work.
        if ($searchField === null) {
            foreach ($fields as $fieldKey => $fieldDef) {
                if (array_key_exists('search', $fieldDef)) {
                    $searchField = $fieldKey;
                    break;
                }
            }
        }

        // Actions
        $actionsOpt       = $options['actions']           ?? ['view', 'edit', 'delete'];
        $actionConditions = $options['actionConditions']  ?? [];   // [actionName => callable($entity):bool]
        $actionUrls       = $options['actionUrls']        ?? [];   // [actionName => string pattern with {id} placeholder]
        $actions          = $this->_resolveActions($actionsOpt);
        $showActions      = !empty($actions);

        // Permissions & URL base
        $perms   = $this->_permissions($adminPrefix);
        $urlBase = $adminPrefix
            ? $this->_adminUrlBase($controller)
            : null;

        // ── Search bar ─────────────────────────────────────────────────────
        $html = '';
        if ($searchField !== null) {
            $html .= '<div class="px-3 pt-2 pb-1">'
                . '<input type="text"'
                . ' class="form-control form-control-sm"'
                . ' id="' . h($tableId) . '-search"'
                . ' placeholder="' . h(__('Search…')) . '"'
                . ' autocomplete="off">'
                . '</div>';
        }

        // ── Table ──────────────────────────────────────────────────────────
        $html .= '<div class="table-responsive">'
            . '<table class="table table-sm table-hover align-middle mb-0" id="' . h($tableId) . '">'
            . '<thead class="table-light"><tr>';

        foreach ($fields as $fieldKey => $fieldDef) {
            $label       = $fieldDef['label'] ?? '';
            $isDotted    = str_contains($fieldKey, '.');
            $colSortable = $fieldDef['sortable'] ?? ($sortable && !$isDotted);
            $sortField   = $fieldDef['sortField'] ?? $fieldKey;

            $html .= '<th class="fw-semibold">';
            $html .= $colSortable
                ? $this->Paginator->sort($sortField, $label)
                : h($label);
            $html .= '</th>';
        }

        if ($showActions) {
            $html .= '<th class="text-end fw-semibold">' . h(__('Actions')) . '</th>';
        }
        $html .= '</tr></thead><tbody>';

        // ── Rows ───────────────────────────────────────────────────────────
        $count = 0;
        foreach ($collection as $entity) {
            $count++;
            $id   = $entity->id ?? null;
            $html .= '<tr>';

            foreach ($fields as $fieldKey => $fieldDef) {
                $format = $fieldDef['format'] ?? null;
                // Only genuine callbacks (Closure / [obj, method]) are invoked.
                // A plain string is always a format NAME: 'date' is also a PHP
                // built-in, so is_callable('date') was true and the helper called
                // date($entity), which fatals. Same trap for 'time', 'trim', etc.
                if (!is_string($format) && is_callable($format)) {
                    // Callable receives the full entity for custom rendering
                    $value       = null;
                    $cellContent = (string)$format($entity);
                } else {
                    $value       = $this->_nestedGet($entity, $fieldKey);
                    $cellContent = $this->_formatCell($value, $fieldDef);
                }

                // Link cell to view page
                $makeLink = ($fieldDef['link'] ?? false) || ($linkField === $fieldKey);
                if ($makeLink && $id !== null && in_array('view', $actions, true)) {
                    $viewUrl     = $urlBase
                        ? "{$urlBase}/view/{$id}"
                        : ['controller' => $controller, 'action' => 'view', $id];
                    $cellContent = $this->Html->link($cellContent, $viewUrl, ['escapeTitle' => false]);
                }

                // Add data attribute for client-side search
                $attrs = ($searchField === $fieldKey)
                    ? ' data-search-val="' . h((string)($value ?? '')) . '"'
                    : '';

                $html .= '<td' . $attrs . '>' . $cellContent . '</td>';
            }

            if ($showActions) {
                $html .= '<td class="text-end text-nowrap">'
                    . $this->_actionButtons($actions, $id, $controller, $urlBase, $perms, $actionConditions, $entity, $actionUrls)
                    . '</td>';
            }

            $html .= '</tr>';
        }

        // ── Empty state ────────────────────────────────────────────────────
        if ($count === 0) {
            $cols = count($fields) + ($showActions ? 1 : 0);
            $html .= '<tr><td colspan="' . $cols . '" class="text-muted text-center small py-3">'
                . h(__('No records found.')) . '</td></tr>';
        }

        $html .= '</tbody></table></div>';

        // ── Pagination bar ─────────────────────────────────────────────────
        if ($paginate) {
            $html .= $this->_paginationBar();
        }

        // ── Search JS ─────────────────────────────────────────────────────
        if ($searchField !== null) {
            $html .= $this->_searchScript($tableId);
        }

        return $html;
    }

    /**
     * Render a card panel containing a related-records table, for use on view pages.
     *
     * @param string $entityName  Entity name (plural or singular); drives title + controller.
     * @param array<string, array<string, mixed>> $fields  Column definitions.
     * @param mixed $collection  Related entity collection (array, ResultSet, or null).
     * @param array<string, mixed> $options  See class-level docblock.
     */
    public function relatedPanel(
        string $entityName,
        array $fields,
        mixed $collection,
        array $options = []
    ): string {
        // Normalise entity name for URL/controller derivation ('Award Recipients' → 'award_recipients').
        $entitySlug  = str_replace(' ', '_', $entityName);
        $title       = $options['title']       ?? Inflector::humanize(Inflector::tableize($entitySlug));
        $controller  = $options['controller']  ?? Inflector::camelize(Inflector::pluralize(Inflector::underscore($entitySlug)));
        $adminPrefix = (bool)($options['adminPrefix'] ?? false);
        $showEmpty   = (bool)($options['showEmpty']   ?? true);
        $addNew      = $options['addNew']      ?? false;
        $addNewLabel = $options['addNewLabel'] ?? null;

        $perms   = $this->_permissions($adminPrefix);
        $isEmpty = $this->_isEmpty($collection);

        if ($isEmpty && !$showEmpty) {
            return '';
        }

        // ── Card header ────────────────────────────────────────────────────
        $count = $isEmpty ? 0 : (is_countable($collection) ? count($collection) : null);
        $badge = ($count !== null && $count > 0)
            ? ' <span class="badge text-bg-secondary ms-1 fw-normal">' . $count . '</span>'
            : '';

        // ── New button (header, right side) ────────────────────────────────
        $newButtonHtml = '';
        if ($addNew !== false && $perms['add']) {
            $urlBase = $adminPrefix
                ? $this->_adminUrlBase($controller)
                : null;

            if ($addNew === true) {
                $newUrl = $urlBase
                    ? "{$urlBase}/add"
                    : ['controller' => $controller, 'action' => 'add'];
            } else {
                $newUrl = $addNew; // explicit string or array URL
            }

            $singular = Inflector::singularize(
                Inflector::humanize(Inflector::tableize($entitySlug))
            );
            $label = $addNewLabel ?? __('New {0}', $singular);

            $newButtonHtml = $this->Access->can($newUrl) ? $this->Html->link(
                '<i class="bi bi-plus-lg"></i> ' . h($label),
                $newUrl,
                ['class' => 'btn btn-sm btn-outline-secondary ms-auto', 'escapeTitle' => false],
            ) : '';
        }

        $html = '<div class="card h-100">'
            . '<div class="card-header fw-semibold d-flex justify-content-between align-items-center">'
            . '<span>' . h($title) . $badge . '</span>'
            . ($newButtonHtml !== '' ? $newButtonHtml : '')
            . '</div>';

        // ── Body ───────────────────────────────────────────────────────────
        if ($isEmpty) {
            $html .= '<div class="card-body text-muted small py-2">'
                . h(__('No records found.')) . '</div>';
        } else {
            $html .= '<div class="card-body p-0">'
                . $this->index($entityName, $fields, $collection, array_merge($options, [
                    'paginate'   => false,
                    'controller' => $controller,
                ]))
                . '</div>';
        }

        $html .= '</div>';
        return $html;
    }

    // =========================================================================
    // Private helpers
    // =========================================================================

    /**
     * Normalise the 'actions' option to an array of action names (or empty).
     *
     * @param mixed $opt
     * @return array<string>
     */
    private function _resolveActions(mixed $opt): array
    {
        if ($opt === true) {
            return ['view', 'edit', 'delete'];
        }
        if ($opt === false || $opt === []) {
            return [];
        }
        return array_values((array)$opt);
    }

    /**
     * Format a cell value according to the field definition.
     */
    private function _formatCell(mixed $value, array $fieldDef): string
    {
        $useHd  = (bool)($fieldDef['hd']   ?? false);
        $isBool = (bool)($fieldDef['bool'] ?? false);
        $format = $fieldDef['format'] ?? null;

        // Boolean
        if ($isBool || $format === 'bool') {
            return $value
                ? '<span class="badge text-bg-success">' . h(__('Yes')) . '</span>'
                : '<span class="badge text-bg-secondary">' . h(__('No')) . '</span>';
        }

        // Currency
        if ($format === 'currency') {
            if ($value === null || $value === '') {
                return '<span class="text-muted">—</span>';
            }
            return h($this->Number->currency((float)$value));
        }

        // Integer (strip decimal places)
        if ($format === 'integer') {
            if ($value === null || $value === '') {
                return '<span class="text-muted">—</span>';
            }
            return h((string)(int)$value);
        }

        // Badge with colour map
        if ($format === 'badge') {
            $badgeMap = $fieldDef['badgeMap'] ?? [];
            $key      = (string)($value ?? '');
            if ($key === '') {
                return '<span class="text-muted">—</span>';
            }
            $class = $badgeMap[$key] ?? 'secondary';
            return '<span class="badge text-bg-' . h($class) . '">' . h($key) . '</span>';
        }

        // Payment provider: rendered from the one shared rule, so a new provider
        // plugin does not need a badgeMap adding here.
        if ($format === 'provider') {
            $tag = \App\Lib\PaymentProvider::describe($value === null ? null : (string)$value);

            return '<span class="badge ' . h($tag['class']) . '" title="' . h($tag['title']) . '">'
                 . h($tag['label']) . '</span>';
        }

        // Bootstrap icon
        if ($format === 'icon') {
            $name = (string)($value ?? '');
            if ($name === '') {
                return '<span class="text-muted">—</span>';
            }
            return '<i class="bi bi-' . h($name) . '" title="' . h($name) . '"></i>'
                 . ' <code class="small ms-1">' . h($name) . '</code>';
        }

        // Dates go through i18nFormat so they follow the request locale, never
        // PHP's date()/format().
        if ($format === 'date' || $format === 'datetime') {
            if ($value === null || $value === '') {
                return '<span class="text-muted">—</span>';
            }
            if ($value instanceof \Cake\I18n\DateTime || $value instanceof \Cake\I18n\Date) {
                return h($format === 'datetime' && $value instanceof DateTime
                    ? LocalDate::moment($value)
                    : LocalDate::day($value));
            }

            return h((string)$value);
        }

        // Null / empty fallback
        if ($value === null || $value === '') {
            return '<span class="text-muted">—</span>';
        }

        $rendered = $useHd ? hd((string)$value) : h((string)$value);

        if (isset($fieldDef['suffix'])) {
            $rendered .= h($fieldDef['suffix']);
        }

        return $rendered;
    }

    /**
     * Render the action button group for a single row.
     *
     * @param array<string> $actions
     * @param mixed $id
     * @param string $controller
     * @param string|null $urlBase
     * @param array<string, bool> $perms
     */
    private function _actionButtons(
        array $actions,
        mixed $id,
        string $controller,
        ?string $urlBase,
        array $perms,
        array $actionConditions = [],
        mixed $entity = null,
        array $actionUrls = []
    ): string {
        if ($id === null || empty($actions)) {
            return '';
        }

        $parts = [];

        if (in_array('results', $actions, true)) {
            $url = isset($actionUrls['results'])
                ? str_replace('{id}', (string)$id, $actionUrls['results'])
                : ($urlBase ? "{$urlBase}/results/{$id}" : ['controller' => $controller, 'action' => 'results', $id]);
            $parts[] = $this->Html->link(
                '<i class="bi bi-clock-history"></i>', $url,
                ['class' => 'btn btn-sm btn-outline-success', 'escapeTitle' => false, 'title' => __('Results')],
            );
        }

        if (in_array('manage', $actions, true)) {
            $url     = $urlBase
                ? "{$urlBase}/manage/{$id}"
                : ['controller' => $controller, 'action' => 'manage', $id];
            $allowed = !isset($actionConditions['manage'])
                || (bool)($actionConditions['manage'])($entity);

            $parts[] = $allowed
                ? $this->Html->link(
                    '<i class="bi bi-sliders"></i>', $url,
                    ['class' => 'btn btn-sm btn-outline-info', 'escapeTitle' => false, 'title' => __('Manage')],
                )
                : '<button class="btn btn-sm btn-outline-info" disabled title="'
                    . h(__('Not available for this meet type')) . '"><i class="bi bi-sliders"></i></button>';
        }

        if (in_array('view', $actions, true)) {
            $url = isset($actionUrls['view'])
                ? str_replace('{id}', (string)$id, $actionUrls['view'])
                : ($urlBase ? "{$urlBase}/view/{$id}" : ['controller' => $controller, 'action' => 'view', $id]);

            $parts[] = $perms['view']
                ? $this->Html->link(
                    '<i class="bi bi-eye"></i>', $url,
                    ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('View')],
                )
                : '<button class="btn btn-sm btn-outline-secondary" disabled title="'
                    . h(__('View')) . '"><i class="bi bi-eye"></i></button>';
        }

        if (in_array('edit', $actions, true)) {
            $url = isset($actionUrls['edit'])
                ? str_replace('{id}', (string)$id, $actionUrls['edit'])
                : ($urlBase ? "{$urlBase}/edit/{$id}" : ['controller' => $controller, 'action' => 'edit', $id]);

            $parts[] = $perms['edit'] && $this->Access->can($url)
                ? $this->Html->link(
                    '<i class="bi bi-pencil"></i>', $url,
                    ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false, 'title' => __('Edit')],
                )
                : '<button class="btn btn-sm btn-outline-primary" disabled title="'
                    . h(__('Edit')) . '"><i class="bi bi-pencil"></i></button>';
        }

        if (in_array('delete', $actions, true)) {
            $url = isset($actionUrls['delete'])
                ? str_replace('{id}', (string)$id, $actionUrls['delete'])
                : ($urlBase ? "{$urlBase}/delete/{$id}" : ['controller' => $controller, 'action' => 'delete', $id]);

            // Left out, not greyed, when the rules refuse it: for most people it never works.
            $parts[] = !$this->Access->can($url) ? '' : ($perms['delete']
                ? $this->Form->postLink(
                    '<i class="bi bi-trash"></i>', $url,
                    ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false,
                     'title' => __('Delete'), 'confirm' => __('Are you sure?')]
                )
                : '<button class="btn btn-sm btn-outline-danger" disabled title="'
                    . h(__('Delete')) . '"><i class="bi bi-trash"></i></button>');
        }

        return implode(' ', $parts);
    }

    /**
     * Render the Bootstrap 5 pagination bar (matches the paging element style).
     */
    /**
     * Public entry point for the same pagination bar table() renders, for
     * templates that build their own table but still want the shared control.
     */
    public function paginationBar(): string
    {
        return $this->_paginationBar();
    }

    private function _paginationBar(): string
    {
        $this->Paginator->setTemplates([
            'prevActive'   => '<li class="page-item"><a class="page-link" rel="prev" href="{{url}}">{{text}}</a></li>',
            'prevDisabled' => '<li class="page-item disabled"><span class="page-link" aria-hidden="true">{{text}}</span></li>',
            'nextActive'   => '<li class="page-item"><a class="page-link" rel="next" href="{{url}}">{{text}}</a></li>',
            'nextDisabled' => '<li class="page-item disabled"><span class="page-link" aria-hidden="true">{{text}}</span></li>',
            'number'       => '<li class="page-item"><a class="page-link" href="{{url}}">{{text}}</a></li>',
            'current'      => '<li class="page-item active" aria-current="page"><span class="page-link">{{text}}</span></li>',
            'ellipsis'     => '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>',
            'first'        => '<li class="page-item"><a class="page-link" href="{{url}}">{{text}}</a></li>',
            'last'         => '<li class="page-item"><a class="page-link" href="{{url}}">{{text}}</a></li>',
        ]);

        $hasPrev = $this->Paginator->hasPrev();
        $hasNext = $this->Paginator->hasNext();

        $html = '<div class="d-flex justify-content-between align-items-center px-3 py-2 border-top flex-wrap gap-2">'
            . '<p class="text-muted small mb-0">'
            . $this->Paginator->counter(
                ($hasPrev || $hasNext)
                    ? __('Page {{page}} of {{pages}}, showing {{current}} of {{count}} records')
                    : __('{{count}} records')
            )
            . '</p>';

        if ($hasPrev || $hasNext) {
            $html .= '<nav aria-label="' . h(__('Pagination')) . '">'
                . '<ul class="pagination pagination-sm mb-0">'
                . $this->Paginator->prev('<span aria-hidden="true">&laquo;</span>', ['escape' => false])
                . $this->Paginator->numbers()
                . $this->Paginator->next('<span aria-hidden="true">&raquo;</span>', ['escape' => false])
                . '</ul></nav>';
        }

        $html .= '</div>';
        return $html;
    }

    /**
     * Output an inline <script> that filters table rows as the user types.
     */
    private function _searchScript(string $tableId): string
    {
        $safeId = h($tableId);
        return '<script>'
            . '(function(){'
            . 'var inp=document.getElementById("' . $safeId . '-search");'
            . 'var tbl=document.getElementById("' . $safeId . '");'
            . 'if(!inp||!tbl)return;'
            . 'inp.addEventListener("input",function(){'
            . 'var v=this.value.toLowerCase();'
            . 'Array.from(tbl.querySelectorAll("tbody tr")).forEach(function(r){'
            . 'var c=r.querySelector("[data-search-val]");'
            . 'var match=!v||(c&&c.getAttribute("data-search-val").toLowerCase().indexOf(v)!==-1);'
            . 'r.style.display=match?"":"none";'
            . '});'
            . '});'
            . '})();'
            . '</script>';
    }

    /**
     * Determine what the current user is allowed to do.
     *
     * @return array{view: bool, edit: bool, delete: bool, add: bool}
     */
    private function _permissions(bool $adminPrefix): array
    {
        $identity = $this->getView()->getRequest()->getAttribute('identity');
        $isAuth   = $identity !== null;
        // Signed in is the start; each button then asks the rules about its own URL (AccessHelper).
        // This used to require the admin role here, spelt 'superadmin' for the superuser, so
        // executives -- who may edit everything in the admin area -- saw every Edit greyed out.
        $can = $isAuth;

        return [
            'view'   => $isAuth,
            'edit'   => $can,
            'delete' => $can,
            'add'    => $can,
        ];
    }

    /**
     * Derive the /admin/... base URL from a controller name.
     *
     * Domain-prefixed controllers live at /admin/{domain}/{controller-slug}.
     * The controller slug is the class name with the domain prefix stripped, then dasherized.
     * Flat admin controllers (Facilities, Places, etc.) live at /admin/{slug}.
     *
     * Domains: Club, Season, Store, Meet, Swim, Cms, Payment.
     * Payment sub-types (Paypal*) have no matching domain prefix but belong to payment/.
     */
    private function _adminUrlBase(string $controller): string
    {
        static $domains = ['Club', 'Season', 'Store', 'Meet', 'Swim', 'Cms', 'Payment'];

        foreach ($domains as $domain) {
            if (str_starts_with($controller, $domain)) {
                $domainLower = strtolower($domain);
                $rest = substr($controller, strlen($domain));

                // Payment controllers keep their full class name (PaymentTypesController,
                // PaymentItemsController, etc.) so the slug is the full controller name.
                // Same for any domain where stripping the prefix leaves < 2 chars (e.g. Meets→s).
                if ($domain === 'Payment' || strlen($rest) < 2) {
                    $slug = strtolower(Inflector::dasherize($controller));
                } else {
                    $slug = strtolower(Inflector::dasherize($rest));
                }

                return '/admin/' . $domainLower . '/' . $slug;
            }
        }

        // Any 'Paypal' prefixed controller → payment domain. The PaypalPayments
        // model this was written for is gone; the rule is kept for anything else
        // a processor-named controller might be called.
        if (str_starts_with($controller, 'Paypal')) {
            return '/admin/payment/' . strtolower(Inflector::dasherize($controller));
        }

        // Flat admin controllers (Facilities, Users, Settings, Widgets, Database)
        return '/admin/' . strtolower(Inflector::dasherize($controller));
    }

    /**
     * Check whether a collection is empty.
     */
    private function _isEmpty(mixed $collection): bool
    {
        if ($collection === null) {
            return true;
        }
        if (is_array($collection)) {
            return empty($collection);
        }
        if (is_object($collection) && method_exists($collection, 'count')) {
            return $collection->count() === 0;
        }
        return false;
    }

    /**
     * Read a possibly-nested property from an entity using dot notation.
     *
     * 'season.name' → $entity->season->name
     */
    private function _nestedGet(mixed $entity, string $path): mixed
    {
        foreach (explode('.', $path) as $part) {
            if ($entity === null) {
                return null;
            }
            $entity = is_object($entity)
                ? ($entity->$part ?? null)
                : (is_array($entity) ? ($entity[$part] ?? null) : null);
        }
        return $entity;
    }
}
