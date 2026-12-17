<?php
/**
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\EntityInterface[]|\Cake\Collection\CollectionInterface $sessions
 * @var array $meetCounts      session_id => meet count
 * @var array $entryCounts     session_id => entry count
 * @var \Cake\Datasource\EntityInterface[] $linkedServices
 * @var array $swimmerCounts   user_id => ['meets' => int, 'entries' => int]
 * @var \App\Model\Entity\User[] $allMembers
 * @var \App\Service\Swim\SwimServiceInterface[] $availableServices
 */
$this->assign('title', __('Swim Time Services'));

$statusBadge = function (string $status): string {
    return match ($status) {
        'pending_review' => '<span class="badge bg-warning text-dark">' . __('Pending Review') . '</span>',
        'approved'       => '<span class="badge bg-success">' . __('Approved') . '</span>',
        'imported'       => '<span class="badge bg-primary">' . __('Imported') . '</span>',
        'rejected'       => '<span class="badge bg-danger">' . __('Rejected') . '</span>',
        default          => '<span class="badge bg-secondary">' . h($status) . '</span>',
    };
};

$CSRF = $this->request->getAttribute('csrfToken');
?>

<?php /*
 * `times`, not `swimmers`. This controller's two views are `?view=swimmers` and `?view=queue`, and
 * the first of those names what it lists -- swimmers to fetch times for -- while the tab it belongs
 * to is called Fetch Times. Passing the query value straight through lit up the Swimmers tab, which
 * is a different screen altogether, so the tab the reader had just clicked looked unselected.
 */ ?>
<?= $this->element('swim_services/nav', ['active' => $view === 'queue' ? 'queue' : 'times']) ?>

<div>

    <?php /* ── Review queue: what members submitted themselves ───────────── */ ?>
    <?php if ($view === 'queue'): ?>
    <div id="tab-sessions">
        <div class="card">
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th><?= __('User') ?></th>
                            <th><?= __('Service') ?></th>
                            <th><?= __('External ID') ?></th>
                            <th class="text-center"><?= __('Meets') ?></th>
                            <th class="text-center"><?= __('Entries') ?></th>
                            <th><?= __('Status') ?></th>
                            <th><?= __('Submitted') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sessions as $s): ?>
                        <tr>
                            <td class="text-muted small"><?= $s->id ?></td>
                            <td><?= h($s->user->full_name ?? $s->user_id) ?></td>
                            <td><span class="badge bg-secondary"><?= h(strtoupper($s->service_identifier)) ?></span></td>
                            <td class="small font-monospace"><?= h($s->external_id) ?></td>
                            <td class="text-center"><?= $meetCounts[$s->id] ?? 0 ?></td>
                            <td class="text-center"><?= $entryCounts[$s->id] ?? 0 ?></td>
                            <td><?= $statusBadge($s->status) ?></td>
                            <td class="small text-muted"><?= h($s->created?->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE])) ?></td>
                            <td class="text-end text-nowrap">
                                <?php if ($s->status === 'pending_review'): ?>
                                    <?= $this->Html->link('<i class="bi bi-eye"></i> ' . __('Review'),
                                        '/admin/swim/import-review/review/' . $s->id,
                                        ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false]) ?>
                                    <?= $this->Form->postLink('<i class="bi bi-x-circle"></i>',
                                        '/admin/swim/import-review/reject/' . $s->id,
                                        ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false,
                                         'confirm' => __('Reject this import session?')]) ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if ($sessions->count() === 0): ?>
                        <tr><td colspan="9" class="text-center text-muted py-3"><?= __('No import sessions.') ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php endif; ?>

    <?php /* ── Swimmers: linked identities, and fetching their times ───────── */ ?>
    <?php if ($view === 'swimmers'): ?>
    <div id="tab-services">

        <div class="row g-4">

            <?php /* Linking moved to the Swimmers tab: it can search both sides,
                 show who is already linked, and pair names the two spell
                 differently — none of which a plain member dropdown could do. */ ?>
            <?php /* Card: Linked swimmers */ ?>
            <div class="col-12">
                <div class="card shadow-sm">
                    <div class="card-header d-flex align-items-center">
                        <span class="fw-semibold"><?= __('Linked Swimmers') ?></span>
                        <button class="btn btn-sm btn-primary ms-auto" id="fetch-all-btn" <?= empty($linkedServices) ? 'disabled' : '' ?>>
                            <i class="bi bi-cloud-download me-1"></i><?= __('Fetch All') ?>
                        </button>
                    </div>
                    <div id="fetch-all-progress" class="px-3 pt-2" style="display:none">
                        <div class="progress mb-2" style="height:6px">
                            <div class="progress-bar" id="fetch-all-bar" role="progressbar" style="width:0%"></div>
                        </div>
                        <p class="small text-muted mb-2" id="fetch-all-status"></p>
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-sm mb-0" id="linked-table">
                            <thead class="table-light">
                                <tr>
                                    <th><?= __('Swimmer') ?></th>
                                    <th><?= __('Identity') ?></th>
                                    <th class="text-center"><?= __('Meets') ?></th>
                                    <th class="text-center"><?= __('Entries') ?></th>
                                    <th class="text-end"></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($linkedServices)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-3"><?= __('No linked swimmers yet.') ?></td></tr>
                            <?php else: ?>
                                <?php
                                $grouped = [];
                                foreach ($linkedServices as $svc) {
                                    $grouped[$svc->user_id][] = $svc;
                                }
                                foreach ($grouped as $userId => $svcs):
                                    $firstSvc = $svcs[0];
                                    $lastName  = $firstSvc->user->last_name  ?? '';
                                    $firstName = $firstSvc->user->first_name ?? '';
                                    $formattedName = $lastName !== '' ? $lastName . ', ' . $firstName : ($firstSvc->user->full_name ?? '—');
                                ?>
                                <tr id="header-<?= h($userId) ?>" data-type="header" data-user-id="<?= h($userId) ?>" class="table-light">
                                    <td class="fw-semibold small"><?= h($formattedName) ?></td>
                                    <td></td>
                                    <td class="text-center" id="meets-<?= h($userId) ?>"><?= $swimmerCounts[$userId]['meets'] ?? 0 ?></td>
                                    <td class="text-center" id="entries-<?= h($userId) ?>"><?= $swimmerCounts[$userId]['entries'] ?? 0 ?></td>
                                    <td class="text-end text-nowrap">
                                        <button class="btn btn-sm btn-outline-success fetch-one-btn"
                                                data-user-id="<?= h($userId) ?>"
                                                data-name="<?= h($formattedName) ?>">
                                            <i class="bi bi-cloud-download"></i>
                                        </button>
                                        <span class="fetch-status ms-1 small" id="status-<?= h($userId) ?>"></span>
                                    </td>
                                </tr>
                                <?php foreach ($svcs as $svc): ?>
                                <tr id="row-<?= h($svc->user_id) ?>-<?= h($svc->external_id) ?>" data-type="identity" data-user-id="<?= h($svc->user_id) ?>">
                                    <td class="ps-3 text-muted small"><?= h($svc->display_name ?: $svc->external_id) ?></td>
                                    <td>
                                        <span class="badge bg-secondary"><?= h(strtoupper($svc->service_identifier)) ?></span>
                                        <span class="text-muted font-monospace ms-1" style="font-size:.75rem"><?= h($svc->external_id) ?></span>
                                    </td>
                                    <td class="text-center text-muted small" id="identity-meets-<?= h($svc->user_id) ?>-<?= h($svc->external_id) ?>">
                                        <?= $identityCounts[$svc->user_id][$svc->service_identifier]['meets'] ?? 0 ?>
                                    </td>
                                    <td class="text-center text-muted small" id="identity-entries-<?= h($svc->user_id) ?>-<?= h($svc->external_id) ?>">
                                        <?= $identityCounts[$svc->user_id][$svc->service_identifier]['entries'] ?? 0 ?>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <button class="btn btn-sm btn-outline-danger unlink-btn"
                                                data-user-id="<?= h($svc->user_id) ?>"
                                                data-name="<?= h($formattedName) ?>"
                                                data-service="<?= h($svc->service_identifier) ?>"
                                                data-external-id="<?= h($svc->external_id) ?>"
                                                title="<?= h(__('Remove link and delete imported times')) ?>">
                                            <i class="bi bi-x-circle"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div><!-- /row -->
    </div><!-- /tab-services -->
    <?php endif; ?>

</div>

<script>
(function () {
    'use strict';
    var CSRF = <?= json_encode($CSRF) ?>;

    function post(url, data) {
        data['_csrfToken'] = CSRF;
        return fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
            body: Object.entries(data).map(([k, v]) => encodeURIComponent(k) + '=' + encodeURIComponent(v)).join('&')
        }).then(function (r) { return r.json(); });
    }

    // The link-search block that lived here moved to the Swimmers tab, which
    // searches our members and the services in both directions. What is left is
    // fetching times for identities that are already linked.

    // ── Import Sessions tab: dynamic row insertion ───────────────────────────
    function addSessionRow(d, swimmerName) {
        var tbody = document.querySelector('#tab-sessions table tbody');
        if (!tbody) return;

        // Remove empty-state row if present
        var empty = tbody.querySelector('td[colspan]');
        if (empty) empty.closest('tr').remove();

        var today = new Date().toLocaleDateString('en', {year: 'numeric', month: 'short', day: 'numeric'});
        var tr = document.createElement('tr');
        // The name is ours, the rest is the service's; none of it is trusted in HTML.
        tr.innerHTML =
            '<td class="text-muted small">' + escHtml(d.session_id) + '</td>' +
            '<td>' + escHtml(swimmerName) + '</td>' +
            '<td><span class="badge bg-secondary">' + escHtml(d.service) + '</span></td>' +
            '<td class="small font-monospace">' + escHtml(d.external_id) + '</td>' +
            '<td class="text-center">' + escHtml(d.staged_meets) + '</td>' +
            '<td class="text-center">' + escHtml(d.staged_entries || 0) + '</td>' +
            '<td><span class="badge bg-warning text-dark">' + <?= json_encode(h(__('Pending Review'))) ?> + '</span></td>' +
            '<td class="small text-muted">' + escHtml(today) + '</td>' +
            '<td class="text-end text-nowrap">' +
                '<a href="/admin/swim/import-review/review/' + encodeURIComponent(d.session_id) + '" class="btn btn-sm btn-outline-primary">' +
                    '<i class="bi bi-eye"></i> ' + <?= json_encode(h(__('Review'))) ?> +
                '</a>' +
            '</td>';
        tbody.insertBefore(tr, tbody.firstChild);

        // The pending count now lives on the workflow tab strip, which is rendered
        // server-side; nudge it if it happens to be on screen.
        var badge = document.querySelector('a[href*="view=queue"] .badge');
        if (badge) {
            badge.textContent = parseInt(badge.textContent || '0') + 1;
        }
    }

    // ── Fetch one swimmer ────────────────────────────────────────────────────
    function fetchOne(userId, nameLabel, statusEl, btn) {
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>'; }
        if (statusEl) statusEl.innerHTML = '<span class="text-muted">' + <?= json_encode(h(__('Fetching…'))) ?> + '</span>';
        return post('/admin/swim/import-review/fetch-swimmer-times', {user_id: userId})
            .then(function (d) {
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-cloud-download"></i>'; }
                if (d.error) {
                    if (statusEl) statusEl.innerHTML = '<span class="text-danger" title="' + escHtml(d.error) + '"><i class="bi bi-x-circle"></i></span>';
                    return {ok: false};
                }
                var tip = '+' + d.created + ' ' + <?= json_encode(__('new')) ?> + ', ' + d.skipped + ' ' + <?= json_encode(__('skipped')) ?>;
                if (d.staged_meets) tip += ', ' + d.staged_meets + ' ' + <?= json_encode(__('meets staged for review')) ?>;
                if (d.fetch_errors && d.fetch_errors.length) tip += '\n' + <?= json_encode(__('Errors')) ?> + ':\n' + d.fetch_errors.join('\n');
                var icon = d.fetch_errors && d.fetch_errors.length
                    ? 'bi-exclamation-triangle text-danger'
                    : (d.staged_meets ? 'bi-exclamation-circle text-warning' : 'bi-check-circle text-success');
                if (statusEl) statusEl.innerHTML = '<span title="' + escHtml(tip) + '"><i class="bi ' + icon + '"></i></span>';
                if (d.session_id) addSessionRow(d, nameLabel);
                // Update counts in the table
                var meetsEl   = document.getElementById('meets-' + userId);
                var entriesEl = document.getElementById('entries-' + userId);
                if (meetsEl && d.meets !== undefined) {
                    var curMeets = parseInt(meetsEl.textContent) || 0;
                    meetsEl.textContent = Math.max(curMeets, d.meets);
                }
                if (entriesEl && d.created !== undefined) {
                    var curEntries = parseInt(entriesEl.textContent) || 0;
                    entriesEl.textContent = curEntries + d.created;
                }
                return {ok: true, created: d.created, staged_meets: d.staged_meets || 0, data: d, name: nameLabel};
            })
            .catch(function (err) {
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-cloud-download"></i>'; }
                if (statusEl) statusEl.innerHTML = '<span class="text-danger" title="' + escHtml(err.message) + '"><i class="bi bi-x-circle"></i></span>';
                return {ok: false};
            });
    }

    document.querySelectorAll('.fetch-one-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var userId = this.dataset.userId;
            var statusEl = document.getElementById('status-' + userId);
            fetchOne(userId, this.dataset.name, statusEl, this);
        });
    });

    function wireUnlinkBtn(btn) {
        btn.addEventListener('click', function () {
            var userId     = this.dataset.userId;
            var name       = this.dataset.name;
            var service    = this.dataset.service;
            var externalId = this.dataset.externalId;
            var ask = <?= json_encode(__('Remove identity {0} from {1}?') . "\n" . __('The times fetched through this identity will be deleted. Other times stay. This cannot be undone.')) ?>;
            if (!confirm(ask.replace('{0}', externalId).replace('{1}', name))) return;
            var row = document.getElementById('row-' + userId + '-' + externalId);
            btn.disabled = true;
            post('/admin/swim/import-review/unlink-swimmer', {user_id: userId, service_identifier: service, external_id: externalId})
                .then(function (d) {
                    if (d.success) {
                        if (row) row.remove();
                        // If no identity rows remain for this swimmer, remove the header row too
                        var remaining = document.querySelectorAll('[data-user-id="' + userId + '"][data-type="identity"]');
                        if (remaining.length === 0) {
                            var headerRow = document.getElementById('header-' + userId);
                            if (headerRow) headerRow.remove();
                        }
                        var badge = document.querySelector('a[href*="view=swimmers"] .badge');
                        if (badge) badge.textContent = Math.max(0, parseInt(badge.textContent || '0') - 1);
                        // Disable Fetch All if no header rows remain
                        if (fetchAllBtn) fetchAllBtn.disabled = document.querySelectorAll('.fetch-one-btn').length === 0;
                    } else {
                        btn.disabled = false;
                        alert(d.error || <?= json_encode(__('Unlink failed.')) ?>);
                    }
                })
                .catch(function (err) {
                    btn.disabled = false;
                    alert(err.message);
                });
        });
    }

    document.querySelectorAll('.unlink-btn').forEach(wireUnlinkBtn);

    // ── Fetch all ────────────────────────────────────────────────────────────
    var fetchAllBtn  = document.getElementById('fetch-all-btn');
    var progressWrap = document.getElementById('fetch-all-progress');
    var progressBar  = document.getElementById('fetch-all-bar');
    var progressText = document.getElementById('fetch-all-status');

    if (fetchAllBtn) {
        fetchAllBtn.addEventListener('click', function () {
            var btns = Array.from(document.querySelectorAll('.fetch-one-btn'));
            if (!btns.length) return;

            fetchAllBtn.disabled = true;
            progressWrap.style.display = '';
            progressBar.style.width = '0%';

            var total   = btns.length;
            var done    = 0;
            var created = 0;
            var staged  = 0;

            function next() {
                if (done >= total) {
                    var summary = <?= json_encode(__('Done: {0} new times, for {1} swimmers.')) ?>
                        .replace('{0}', created).replace('{1}', total);
                    if (staged) summary += ' ' + <?= json_encode(__('Meets waiting for review: {0}.')) ?>.replace('{0}', staged);
                    progressText.textContent = summary;
                    fetchAllBtn.disabled = false;
                    return;
                }
                var btn     = btns[done];
                var userId  = btn.dataset.userId;
                var nameLabel = btn.dataset.name;
                var statusEl  = document.getElementById('status-' + userId);
                progressText.textContent = '(' + (done + 1) + '/' + total + ') ' + nameLabel + '…';

                fetchOne(userId, nameLabel, statusEl, btn).then(function (r) {
                    done++;
                    if (r.ok && r.created) created += r.created;
                    if (r.ok && r.staged_meets) staged += r.staged_meets;
                    progressBar.style.width = Math.round(done / total * 100) + '%';
                    next();
                });
                // addSessionRow is called inside fetchOne when session_id is present
            }

            next();
        });
    }
})();
</script>
