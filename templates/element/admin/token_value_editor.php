<?php
/**
 * The values of the tokens a piece of markup uses, edited beside the markup itself.
 *
 * The code editor above is for the shape of a widget; this is for the words in it. Every
 * `{{token.key}}` the markup names gets one row, with the control its kind calls for: a box per
 * language for text and URLs, a swatch for a colour, a picker for an image, and a plain statement
 * for the ones the renderer computes and nobody can edit.
 *
 * Rows for tokens the markup does *not* name are rendered too, hidden and with their inputs
 * disabled, so that inserting one from the picker gives you somewhere to type immediately. The
 * editor's own contents decide which rows are live, and the same contents decide on the server
 * which values may be written — see App\Service\ContentTokens::save().
 *
 * Params:
 *   $rows          array    ContentTokens::rowsFor() — the tokens the saved markup uses, in order
 *   $library       array    ContentTokens::library() — every token there is
 *   $locales       string[] Configured locales
 *   $mediaItems    array    CmsMediaItem entities
 *
 * The page wires the panel to its editor once Monaco has loaded:
 * `window.mhTokenValueEditor.attach(theEditor)`.
 *
 * @var \App\View\AppView $this
 */
$rows       = $rows ?? [];
$library    = $library ?? [];
$locales    = $locales ?? ['en'];
$mediaItems = $mediaItems ?? [];

// Used first, in the order the markup names them; then everything else, hidden.
$usedKeys = array_column($rows, 'key');
$hidden   = array_values(array_filter($library, fn(array $r): bool => !in_array($r['key'], $usedKeys, true)));

// What the client side needs to tell a placeholder that resolves from one that does not.
$kinds = [];
foreach ($library as $entry) {
    $kinds[$entry['key']] = $entry['kind'];
}
?>

<div class="card mt-3" id="token-values-card">
    <div class="card-header d-flex align-items-center">
        <h3 class="card-title mb-0">
            <i class="bi bi-braces me-1" aria-hidden="true"></i><?= __('Token Values') ?>
        </h3>
        <span class="badge text-bg-secondary ms-auto" id="token-values-count"><?= count($rows) ?></span>
    </div>
    <div class="card-body p-0">
        <p class="text-muted small px-3 pt-3 mb-0">
            <?= __('The placeholders used above, and what they say. Saving the widget saves these too.') ?>
        </p>

        <div class="alert alert-warning small mx-3 mt-3 mb-0 d-none" id="token-values-new">
            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
            <span id="token-values-new-text"></span>
        </div>

        <p class="text-muted text-center py-4 mb-0<?= $rows ? ' d-none' : '' ?>" id="token-values-empty">
            <?= __('This widget uses no placeholders yet. Insert one from the pickers, or select some wording above and press "Make a token".') ?>
        </p>

        <div id="token-value-rows">
            <?php foreach ($rows as $row): ?>
            <?= $this->element('admin/token_value_row', [
                'row'        => $row,
                'locales'    => $locales,
                'mediaItems' => $mediaItems,
                'active'     => true,
            ]) ?>
            <?php endforeach; ?>
            <?php foreach ($hidden as $row): ?>
            <?= $this->element('admin/token_value_row', [
                'row'        => $row,
                'locales'    => $locales,
                'mediaItems' => $mediaItems,
                'active'     => false,
            ]) ?>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<style>
/*
 * Yellow means the placeholder resolves to something; red means it does not and the braces
 * themselves will appear on the public page. Monaco applies these inside its own editor, over
 * the HTML colouring, so only the background is set and the syntax colours are left alone.
 */
.monaco-editor .mh-token-resolves   { background: #fff3a0; border-radius: 2px; }
.monaco-editor .mh-token-unresolved { background: #ffd9d9; border-radius: 2px;
                                      border-bottom: 2px dotted #dc3545; }
</style>

<script>
window.mhTokenValueEditor = (function () {
    var KINDS = <?= json_encode($kinds) ?>;
    var COMPUTED_PREFIXES = ['meet.', 'season.'];
    var COMPUTED_KEYS     = ['site.year'];
    var PENDING_MESSAGE = <?= json_encode(__('These placeholders have no boxes here yet: {0}. Save the widget and they will appear.')) ?>;

    /** Built by the renderer from the record the widget is attached to; nothing is stored. */
    function isComputed(key) {
        if (COMPUTED_KEYS.indexOf(key) !== -1) { return true; }
        return COMPUTED_PREFIXES.some(function (p) { return key.indexOf(p) === 0; });
    }

    /** Whether this placeholder turns into something on the public page. */
    function resolves(key) {
        return isComputed(key) || Object.prototype.hasOwnProperty.call(KINDS, key);
    }

    /**
     * Note a token created while this page was open -- from the picker's "add" modal -- so the
     * editor stops colouring it as undefined. Its row arrives with the next save.
     */
    function remember(key, kind) {
        KINDS[key] = kind || 'text';
    }

    /** Every {{key}} in the editor, in order, without repeats. */
    function keysIn(text) {
        var out = [], seen = {}, re = /\{\{([^}]+)\}\}/g, m;
        while ((m = re.exec(text)) !== null) {
            var key = m[1].trim();
            if (key && !seen[key]) { seen[key] = true; out.push(key); }
        }
        return out;
    }

    /** Set by attach(); lets the page ask for a redraw after it has changed something. */
    var refreshFn = function () {};

    function setRowActive(row, active) {
        row.classList.toggle('d-none', !active);
        row.querySelectorAll('input, textarea, select').forEach(function (el) {
            el.disabled = !active;
        });
    }

    function attach(editor) {
        var container = document.getElementById('token-value-rows');
        if (!editor || !container) { return; }

        var rowsByKey = {};
        container.querySelectorAll('.token-value-row').forEach(function (row) {
            rowsByKey[row.dataset.tokenKey] = row;
        });

        var decorations = editor.createDecorationsCollection([]);
        var countBadge  = document.getElementById('token-values-count');
        var emptyNote   = document.getElementById('token-values-empty');
        var newNote     = document.getElementById('token-values-new');
        var newNoteText = document.getElementById('token-values-new-text');

        function refresh() {
            var model = editor.getModel();
            if (!model) { return; }

            // ── Highlighting ───────────────────────────────────────────────
            var matches = model.findMatches('\\{\\{[^}]+\\}\\}', false, true, false, null, true);
            decorations.set(matches.map(function (match) {
                var key = match.matches[0].slice(2, -2).trim();
                return {
                    range: match.range,
                    options: {
                        inlineClassName: resolves(key) ? 'mh-token-resolves' : 'mh-token-unresolved',
                        hoverMessage: { value: '`{{' + key + '}}` — ' + (KINDS[key] || (resolves(key) ? 'automatic' : 'not defined')) },
                    },
                };
            }));

            // ── Which rows are live ────────────────────────────────────────
            var used = keysIn(model.getValue());
            var live = {};
            var pending = [];   // used, but with no row on this page to type into
            used.forEach(function (key) {
                if (rowsByKey[key]) {
                    live[key] = true;
                } else if (!isComputed(key)) {
                    pending.push(key);
                }
            });
            Object.keys(rowsByKey).forEach(function (key) {
                setRowActive(rowsByKey[key], !!live[key]);
            });

            // Keep the visible rows in the order the markup names them.
            used.forEach(function (key) {
                if (rowsByKey[key]) { container.appendChild(rowsByKey[key]); }
            });

            var liveCount = Object.keys(live).length;
            if (countBadge) { countBadge.textContent = String(liveCount + pending.length); }
            if (emptyNote)  { emptyNote.classList.toggle('d-none', liveCount + pending.length > 0); }
            if (newNote && newNoteText) {
                newNote.classList.toggle('d-none', pending.length === 0);
                newNoteText.textContent = PENDING_MESSAGE.replace('{0}', pending.map(function (k) {
                    return '{{' + k + '}}';
                }).join(', '));
            }
        }

        refreshFn = refresh;
        editor.onDidChangeModelContent(debounce(refresh, 250));
        refresh();

        // ── Colour rows: the swatch writes into the text field, which is what saves ──
        container.addEventListener('input', function (e) {
            var swatch = e.target.closest('.token-color-swatch');
            if (swatch) {
                var value = swatch.closest('.input-group').querySelector('.token-color-value');
                if (value) { value.value = swatch.value; }
                return;
            }
            var text = e.target.closest('.token-color-value');
            if (text && /^#[0-9a-f]{6}$/i.test(text.value)) {
                var sw = text.closest('.input-group').querySelector('.token-color-swatch');
                if (sw) { sw.value = text.value; }
            }
        });

        container.addEventListener('change', function (e) {
            // ── Media token: show what was picked ──────────────────────────
            var media = e.target.closest('.token-media-select');
            if (media) {
                var preview = media.closest('.d-flex').querySelector('.token-media-preview');
                if (preview) {
                    preview.src = media.value;
                    preview.classList.toggle('d-none', media.value === '');
                }
                return;
            }

            // ── Image reference: rewrite the placeholder in the markup ─────
            var image = e.target.closest('.token-image-select');
            if (!image) { return; }
            var row = image.closest('.token-value-row');
            var oldKey = row.dataset.tokenKey;
            var newKey = 'img.' + image.value;
            if (!image.value || newKey === oldKey) { return; }

            var model = editor.getModel();
            var text  = model.getValue();
            // Braces are not regex-safe and a key may hold dots; replace the literal string.
            var replaced = text.split('{{' + oldKey + '}}').join('{{' + newKey + '}}');
            if (replaced !== text) {
                editor.executeEdits('swap-image', [{ range: model.getFullModelRange(), text: replaced }]);
            }
            delete rowsByKey[oldKey];
            row.dataset.tokenKey = newKey;
            rowsByKey[newKey] = row;
            var option  = image.options[image.selectedIndex];
            var preview = row.querySelector('.token-image-preview');
            if (preview && preview.tagName === 'IMG' && option) { preview.src = option.dataset.path || ''; }
            var code = row.querySelector('code');
            if (code) { code.textContent = '{{' + newKey + '}}'; }
            refresh();
        });
    }

    function debounce(fn, wait) {
        var timer = null;
        return function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(fn, wait);
        };
    }

    return { attach: attach, remember: remember, refresh: function () { refreshFn(); } };
}());
</script>
