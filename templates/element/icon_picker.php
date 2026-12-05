<?php
/**
 * Bootstrap Icons picker widget.
 *
 * Parameters:
 *   $field       string   Form field name (also used as the hidden input name). Default: 'icon'
 *   $label       string   Visible label. Default: 'Icon'
 *   $currentIcon string   Currently selected icon name (without 'bi-' prefix), e.g. 'calendar-event'
 *   $required    bool     Whether the field is required. Default: false
 *
 * Stores just the icon name (e.g. "calendar-event") — no "bi-" prefix.
 * Display with: <i class="bi bi-<?= h($entity->icon) ?>"></i>
 */
$field       = $field ?? 'icon';
$label       = $label ?? __('Icon');
$currentIcon = $currentIcon ?? '';
$required    = $required ?? false;
$uid         = 'icon-picker-' . preg_replace('/[^a-z0-9]/', '-', strtolower($field));
?>
<div class="mb-3">
    <label class="form-label<?= $required ? ' required' : '' ?>" for="<?= h($uid) ?>-display">
        <?= h($label) ?>
    </label>
    <div class="d-flex align-items-center gap-2">
        <div class="input-group" style="max-width:340px">
            <span class="input-group-text px-3">
                <i class="bi bi-<?= h($currentIcon ?: 'question-circle') ?>"
                   id="<?= h($uid) ?>-preview" style="font-size:1.2rem"></i>
            </span>
            <input type="text" id="<?= h($uid) ?>-display" class="form-control"
                   readonly value="<?= h($currentIcon) ?>"
                   placeholder="<?= __('Click Browse to choose…') ?>"
                   style="cursor:pointer"
                   data-bs-toggle="modal" data-bs-target="#<?= h($uid) ?>-modal">
            <button type="button" class="btn btn-outline-secondary"
                    data-bs-toggle="modal" data-bs-target="#<?= h($uid) ?>-modal">
                <i class="bi bi-grid-3x3-gap me-1"></i><?= __('Browse') ?>
            </button>
        </div>
        <?php if ($currentIcon): ?>
        <button type="button" class="btn btn-outline-secondary btn-sm" id="<?= h($uid) ?>-clear" title="<?= __('Clear') ?>">
            <i class="bi bi-x-lg"></i>
        </button>
        <?php endif; ?>
    </div>
    <input type="hidden" name="<?= h($field) ?>" id="<?= h($uid) ?>"
           value="<?= h($currentIcon) ?>"<?= $required ? ' required' : '' ?>>
</div>

<!-- Icon Picker Modal -->
<div class="modal fade" id="<?= h($uid) ?>-modal" tabindex="-1"
     aria-labelledby="<?= h($uid) ?>-modal-label" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="<?= h($uid) ?>-modal-label">
                    <i class="bi bi-grid-3x3-gap me-2"></i><?= __('Select a Bootstrap Icon') ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <input type="search" class="form-control mb-3" id="<?= h($uid) ?>-search"
                       placeholder="<?= __('Search icons… (e.g. person, calendar, arrow)') ?>"
                       autocomplete="off">
                <div id="<?= h($uid) ?>-count" class="text-muted small mb-2"></div>
                <div id="<?= h($uid) ?>-grid"
                     class="d-flex flex-wrap gap-1"
                     style="max-height:55vh; overflow-y:auto">
                    <div class="text-muted p-3"><?= __('Loading icons…') ?></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <?= __('Cancel') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';
    var uid      = <?= json_encode($uid) ?>;
    var hidden   = document.getElementById(uid);
    var display  = document.getElementById(uid + '-display');
    var preview  = document.getElementById(uid + '-preview');
    var clearBtn = document.getElementById(uid + '-clear');
    var modal    = document.getElementById(uid + '-modal');
    var search   = document.getElementById(uid + '-search');
    var grid     = document.getElementById(uid + '-grid');
    var counter  = document.getElementById(uid + '-count');

    var allIcons  = [];
    var loaded    = false;
    var rendering = false;

    // ── Load icon list from jsDelivr on first modal open ─────────────────
    modal.addEventListener('show.bs.modal', function () {
        if (loaded) return;
        fetch('https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.json')
            .then(function (r) { return r.json(); })
            .then(function (data) {
                allIcons = Object.keys(data).sort();
                loaded   = true;
                renderIcons(allIcons);
                search.focus();
            })
            .catch(function () {
                grid.innerHTML = '<div class="alert alert-warning"><?= addslashes(__('Could not load icon list. Please check your internet connection.')) ?></div>';
            });
    });

    // Clear search when modal opens
    modal.addEventListener('shown.bs.modal', function () {
        search.value = '';
        if (loaded) search.focus();
    });

    // ── Render icon grid ──────────────────────────────────────────────────
    function renderIcons(list) {
        if (rendering) return;
        rendering = true;

        counter.textContent = list.length + ' <?= addslashes(__('icons')) ?>';
        grid.innerHTML = '';

        if (list.length === 0) {
            grid.innerHTML = '<div class="text-muted p-3"><?= addslashes(__('No icons match your search.')) ?></div>';
            rendering = false;
            return;
        }

        var frag    = document.createDocumentFragment();
        var current = hidden.value;

        list.forEach(function (name) {
            var btn = document.createElement('button');
            btn.type      = 'button';
            btn.className = 'btn btn-sm d-flex flex-column align-items-center p-2 icon-pick-item'
                          + (name === current ? ' btn-primary' : ' btn-outline-secondary');
            btn.style.width     = '88px';
            btn.style.minHeight = '70px';
            btn.title           = name;
            btn.innerHTML = '<i class="bi bi-' + name + '" style="font-size:1.5rem;line-height:1"></i>'
                          + '<small class="mt-1 w-100 text-center text-truncate" style="font-size:0.6rem">'
                          + name + '</small>';
            btn.addEventListener('click', function () {
                selectIcon(name);
            });
            frag.appendChild(btn);
        });

        grid.appendChild(frag);
        rendering = false;
    }

    // ── Select icon ───────────────────────────────────────────────────────
    function selectIcon(name) {
        hidden.value  = name;
        display.value = name;
        preview.className = 'bi bi-' + name;
        if (clearBtn) clearBtn.style.display = '';
        bootstrap.Modal.getInstance(modal).hide();
    }

    // ── Clear button ──────────────────────────────────────────────────────
    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            hidden.value  = '';
            display.value = '';
            preview.className = 'bi bi-question-circle';
            clearBtn.style.display = 'none';
        });
    }

    // ── Search / filter ───────────────────────────────────────────────────
    var debounceTimer;
    search.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(function () {
            if (!loaded) return;
            var q = search.value.trim().toLowerCase();
            renderIcons(q ? allIcons.filter(function (n) { return n.includes(q); }) : allIcons);
        }, 150);
    });
}());
</script>
