<?php
/**
 * The database screen: four separate jobs, one to a tab.
 *
 * These were five stacked cards, and the partial export's table of 134 rows sat in the middle of
 * them -- so reaching the SQL editor or the restore meant scrolling past every table in the
 * database. Nothing here is a step in a sequence, so nothing is gained by stacking them.
 *
 * @var \App\View\AppView $this
 * @var array<string> $tables
 */
$monacoBasePath = $this->Url->build('/monaco-editor/min/vs', ['fullBase' => false]);
$csrfToken      = $this->request->getAttribute('csrfToken');
?>
<ul class="nav nav-tabs mb-4" id="databaseTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="tab-export" data-bs-toggle="tab"
                data-bs-target="#pane-export" type="button" role="tab">
            <i class="bi bi-download me-1" aria-hidden="true"></i><?= __('Export') ?>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-script" data-bs-toggle="tab"
                data-bs-target="#pane-script" type="button" role="tab">
            <i class="bi bi-filetype-sql me-1" aria-hidden="true"></i><?= __('Run an SQL Script') ?>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-editor" data-bs-toggle="tab"
                data-bs-target="#pane-editor" type="button" role="tab">
            <i class="bi bi-terminal me-1" aria-hidden="true"></i><?= __('SQL Editor') ?>
        </button>
    </li>
    <li class="nav-item ms-auto" role="presentation">
        <button class="nav-link text-danger" id="tab-reset" data-bs-toggle="tab"
                data-bs-target="#pane-reset" type="button" role="tab">
            <i class="bi bi-exclamation-octagon me-1" aria-hidden="true"></i><?= __('Reset Site') ?>
        </button>
    </li>
</ul>

<div class="tab-content">

    <!-- ── Export ─────────────────────────────────────────────────────────── -->
    <div class="tab-pane fade show active" id="pane-export" role="tabpanel" aria-labelledby="tab-export">

        <div class="card mb-4">
            <div class="card-body">
                <h5 class="card-title"><?= __('Full Backup') ?></h5>
                <p class="text-muted">
                    <?= __('Download a complete SQL dump of all tables including data. The file can be used to restore the database.') ?>
                </p>
                <form method="post" action="<?= $this->Url->build(['action' => 'export']) ?>">
                    <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-file-earmark-arrow-down me-1" aria-hidden="true"></i>
                        <?= __('Download Full Backup') ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <h5 class="card-title"><?= __('Partial Export') ?></h5>
                <p class="text-muted">
                    <?= __('Select the tables you want to export. For each table, choose whether to include schema only or schema and data.') ?>
                </p>

                <form method="post" action="<?= $this->Url->build(['action' => 'partialExport']) ?>" id="partial-export-form">
                    <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>

                    <div class="mb-2 d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="select-all">
                            <?= __('Select All') ?>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="deselect-all">
                            <?= __('Deselect All') ?>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-info" id="set-all-schema">
                            <?= __('All: Schema Only') ?>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-info" id="set-all-full">
                            <?= __('All: Schema + Data') ?>
                        </button>
                    </div>

                    <?php /* The table is 134 rows, so it scrolls inside the card rather than
                              pushing the button that submits it off the bottom of the screen. */ ?>
                    <div class="table-responsive border rounded mb-3" style="max-height:26rem;overflow-y:auto">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="table-light position-sticky top-0">
                                <tr>
                                    <th style="width:2rem">
                                        <input type="checkbox" id="master-check" checked
                                               aria-label="<?= h(__('Select All')) ?>">
                                    </th>
                                    <th><?= __('Table') ?></th>
                                    <th style="width:16rem"><?= __('Export Mode') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tables as $table): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="tables[]"
                                               value="<?= h($table) ?>"
                                               class="table-checkbox" checked
                                               aria-label="<?= h($table) ?>">
                                    </td>
                                    <td><code><?= h($table) ?></code></td>
                                    <td>
                                        <select name="mode[<?= h($table) ?>]" class="form-select form-select-sm mode-select">
                                            <option value="full"><?= __('Schema + Data') ?></option>
                                            <option value="schema"><?= __('Schema Only') ?></option>
                                        </select>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <button type="submit" class="btn btn-info">
                        <i class="bi bi-file-earmark-arrow-down me-1" aria-hidden="true"></i>
                        <?= __('Download Partial Backup') ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- ── Run an SQL script ──────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="pane-script" role="tabpanel" aria-labelledby="tab-script">
        <div class="card border-warning">
            <div class="card-body">
                <?php /*
                 * Renamed from "Restore Database", which described only one of the things this
                 * does and frightened people off the other. It runs whatever is in the file: a
                 * whole dump, or a season's worth of recovered records. Saying so is what makes it
                 * reachable for an import, which otherwise ends up as a migration committed to the
                 * repository with the club's data inside it.
                 */ ?>
                <div class="alert alert-warning">
                    <strong><?= __('Warning:') ?></strong>
                    <?= __('Every statement in the uploaded file is executed. A full database dump will replace what is here; a file of INSERT statements will add to it. Only upload files you trust.') ?>
                    <br>
                    <?= __('If a statement fails, the ones before it are undone, unless the file creates or drops a table: that cannot be undone, and the message says so.') ?>
                </div>
                <form method="post" action="<?= $this->Url->build(['action' => 'restore']) ?>"
                      enctype="multipart/form-data"
                      onsubmit="return confirm(<?= h(json_encode(__('Run every statement in this file? A full dump will overwrite existing data.'))) ?>)">
                    <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                    <div class="mb-3">
                        <label for="sql_file" class="form-label fw-semibold"><?= __('SQL File') ?></label>
                        <input type="file" name="sql_file" id="sql_file" class="form-control" accept=".sql" required>
                    </div>
                    <button type="submit" class="btn btn-warning">
                        <i class="bi bi-upload me-1" aria-hidden="true"></i>
                        <?= __('Run the script') ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- ── SQL editor ─────────────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="pane-editor" role="tabpanel" aria-labelledby="tab-editor">
        <div class="card border-secondary">
            <div class="card-body">
                <div class="alert alert-secondary">
                    <strong><?= __('Warning:') ?></strong>
                    <?= __('SQL statements entered here are executed directly against the live database. Incorrect queries may corrupt or delete data. Use with caution.') ?>
                </div>

                <div id="sql-editor-container" style="height:300px;border:1px solid #dee2e6;border-radius:0.375rem;overflow:hidden;" class="mb-2"></div>
                <textarea id="sql-textarea" class="d-none"></textarea>

                <div class="d-flex gap-2 mb-3">
                    <button type="button" id="run-sql" class="btn btn-secondary">
                        <i class="bi bi-play-fill me-1" aria-hidden="true"></i><?= __('Run') ?>
                    </button>
                    <button type="button" id="clear-sql" class="btn btn-outline-secondary">
                        <?= __('Clear') ?>
                    </button>
                </div>

                <div id="sql-console" class="bg-dark text-light rounded p-3" style="min-height:120px;max-height:400px;overflow-y:auto;font-family:monospace;font-size:0.85rem;white-space:pre-wrap;">
                    <span class="text-muted"><?= __('Query results will appear here.') ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Reset ──────────────────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="pane-reset" role="tabpanel" aria-labelledby="tab-reset">
        <div class="card border-danger">
            <div class="card-body">
                <div class="alert alert-danger">
                    <strong><?= __('Danger:') ?></strong>
                    <?= __('This wipes the site back to a blank, just-installed state: every table is dropped and rebuilt, and all uploaded files (photos, assets, media) are deleted — then the first-run setup wizard starts. This action cannot be undone.') ?>
                </div>
                <div class="alert alert-info d-flex align-items-center">
                    <i class="bi bi-shield-check me-2 fs-5" aria-hidden="true"></i>
                    <div><?= __('A complete backup (database + files + media) is saved automatically before anything is wiped. You can download or restore it from the Backup page after setup.') ?></div>
                </div>
                <form method="post" action="<?= $this->Url->build(['action' => 'reset']) ?>">
                    <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                    <?= $this->Form->control('confirm', [
                        'type' => 'text',
                        'label' => ['text' => __('Type {0} to confirm', '<code>RESET</code>'), 'escape' => false],
                        'id' => 'confirm',
                        'placeholder' => 'RESET',
                        'autocomplete' => 'off',
                        'style' => 'max-width:200px',
                    ]) ?>
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>
                        <?= __('Reset Site') ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

</div><!-- /.tab-content -->

<!-- ===== SCRIPTS ===== -->
<script>
var require = { paths: { vs: <?= json_encode($monacoBasePath) ?> } };
</script>
<script src="<?= h($monacoBasePath) ?>/loader.js"></script>
<script>
(function () {
    // ── Which tab you were on ──────────────────────────────────────────────
    //
    // Every action on this screen posts and redirects back here, so without this a failed
    // restore drops you on the Export tab with a flash message about a tab you can no longer
    // see. The choice is remembered for this browser tab only; it is not a preference.
    var KEY = 'osc.database.tab';

    // Deferred until the document is parsed, because this runs inside the page body and the
    // layout loads Bootstrap's bundle further down it -- `bootstrap` is not defined yet here.
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('#databaseTabs [data-bs-toggle="tab"]').forEach(function (tab) {
            tab.addEventListener('shown.bs.tab', function (event) {
                try {
                    sessionStorage.setItem(KEY, event.target.getAttribute('data-bs-target'));
                } catch (e) { /* nothing to remember with, which costs nothing */ }
            });
        });

        try {
            var saved = sessionStorage.getItem(KEY);
            if (!saved) { return; }
            var target = document.querySelector('#databaseTabs [data-bs-target="' + saved + '"]');
            if (target) { bootstrap.Tab.getOrCreateInstance(target).show(); }
        } catch (e) { /* private browsing: the first tab is a fine place to land */ }
    });

    // ── Partial export helpers ─────────────────────────────────────────────
    function each(selector, fn) { document.querySelectorAll(selector).forEach(fn); }

    document.getElementById('select-all').addEventListener('click', function () {
        each('.table-checkbox', function (cb) { cb.checked = true; });
        document.getElementById('master-check').checked = true;
    });
    document.getElementById('deselect-all').addEventListener('click', function () {
        each('.table-checkbox', function (cb) { cb.checked = false; });
        document.getElementById('master-check').checked = false;
    });
    document.getElementById('set-all-schema').addEventListener('click', function () {
        each('.mode-select', function (s) { s.value = 'schema'; });
    });
    document.getElementById('set-all-full').addEventListener('click', function () {
        each('.mode-select', function (s) { s.value = 'full'; });
    });
    document.getElementById('master-check').addEventListener('change', function () {
        var checked = this.checked;
        each('.table-checkbox', function (cb) { cb.checked = checked; });
    });

    // ── SQL editor ─────────────────────────────────────────────────────────
    require(['vs/editor/editor.main'], function () {
        var editor = monaco.editor.create(document.getElementById('sql-editor-container'), {
            value: <?= json_encode('-- ' . __('Enter your SQL here') . "\n") ?>,
            language: 'sql',
            theme: 'vs',
            automaticLayout: true,
            minimap: { enabled: false },
            scrollBeyondLastLine: false,
            wordWrap: 'off',
            lineNumbers: 'on',
            tabSize: 2,
        });

        // Monaco measures its container when it is created, and in a hidden tab that is zero by
        // zero. It is told to lay out again the moment the tab is actually shown, or the editor
        // is an empty box until something else happens to resize the window.
        var editorTab = document.getElementById('tab-editor');
        editorTab.addEventListener('shown.bs.tab', function () { editor.layout(); });
        if (editorTab.classList.contains('active')) { editor.layout(); }

        var consolePane = document.getElementById('sql-console');
        var csrfToken   = <?= json_encode($csrfToken) ?>;
        var executeUrl  = <?= json_encode($this->Url->build(['action' => 'executeSql'])) ?>;

        function logToConsole(text, cls) {
            var span = document.createElement('span');
            span.className = cls || '';
            span.textContent = text + '\n';
            consolePane.appendChild(span);
            consolePane.scrollTop = consolePane.scrollHeight;
        }

        function renderTable(rows) {
            if (!rows.length) return '(0 rows)';
            var cols = Object.keys(rows[0]);
            var widths = {};
            cols.forEach(function (c) { widths[c] = c.length; });
            rows.forEach(function (r) {
                cols.forEach(function (c) {
                    var len = String(r[c] ?? 'NULL').length;
                    if (len > widths[c]) widths[c] = len;
                });
            });
            function pad(s, w) { s = String(s ?? 'NULL'); while (s.length < w) s += ' '; return s; }
            var sep = '+' + cols.map(function (c) { return '-'.repeat(widths[c] + 2); }).join('+') + '+';
            var header = '| ' + cols.map(function (c) { return pad(c, widths[c]); }).join(' | ') + ' |';
            var out = [sep, header, sep];
            rows.forEach(function (r) {
                out.push('| ' + cols.map(function (c) { return pad(r[c], widths[c]); }).join(' | ') + ' |');
            });
            out.push(sep);
            out.push(<?= json_encode(__('(rows: {0})')) ?>.replace('{0}', rows.length));
            return out.join('\n');
        }

        document.getElementById('run-sql').addEventListener('click', function () {
            var sql = editor.getValue().trim();
            if (!sql) return;

            logToConsole('> ' + sql, 'text-info');

            fetch(executeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: '_csrfToken=' + encodeURIComponent(csrfToken) + '&sql=' + encodeURIComponent(sql),
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.error) {
                    logToConsole('ERROR: ' + data.error, 'text-danger');
                } else if (data.rows) {
                    logToConsole(renderTable(data.rows), 'text-light');
                } else {
                    logToConsole(data.message, 'text-success');
                }
            })
            .catch(function (e) { logToConsole('Network error: ' + e.message, 'text-danger'); });
        });

        document.getElementById('clear-sql').addEventListener('click', function () {
            editor.setValue('');
        });
    });
})();
</script>
