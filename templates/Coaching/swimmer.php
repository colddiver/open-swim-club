<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $swimmer
 * @var \App\Model\Entity\Season $season
 * @var \App\Model\Entity\ClubCoach $coach
 * @var array $swimmerStats
 * @var array $orderedEvents
 * @var array $strokeOrder
 * @var array $bests
 * @var array $practiceStats
 * @var list<array<string, mixed>> $practiceTimes See PracticeTimeComparison::forSwimmer().
 * @var array $swimServiceLinks     service_identifier => UserSwimService[]
 * @var array $availableServices
 * @var bool  $isOwnProfile
 * @var string $lang
 */

use App\Lib\LocalDate;

$this->assign('title', $title ?? '');
$csrfToken   = $this->request->getAttribute('csrfToken');
$swimmerId   = h($swimmer->id);
$swimmerName = h(($swimmer->first_name ?? '') . ' ' . ($swimmer->last_name ?? ''));

$allLinked = [];
foreach ($swimServiceLinks as $links) {
    foreach ($links as $l) { $allLinked[] = $l; }
}
?>

<div class="mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left"></i> ' . __('Back to Dashboard'),
        ['controller' => 'Coaching', 'action' => 'index'],
        ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]
    ) ?>
</div>

<div class="d-flex align-items-center gap-3 mb-4">
    <?php $photoUrl = $swimmer->photo_url ?? null; ?>
    <?php if ($photoUrl): ?>
    <img src="<?= h($photoUrl) ?>" alt="<?= $swimmerName ?>"
         class="rounded-circle flex-shrink-0"
         style="width:56px;height:56px;object-fit:cover">
    <?php else: ?>
    <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center flex-shrink-0"
         style="width:56px;height:56px;font-size:1.4rem;font-weight:700">
        <?= h(mb_strtoupper(mb_substr($swimmer->first_name ?? '?', 0, 1))) ?>
    </div>
    <?php endif; ?>
    <div>
        <h1 class="h3 fw-bold mb-0"><?= $swimmerName ?></h1>
        <p class="text-muted small mb-0">
            <i class="bi bi-calendar3 me-1"></i>
            <?= __('Season') ?>: <?= h(LocalDate::parts($season->start_date, 'yMMMd')) ?> – <?= h(LocalDate::parts($season->end_date, 'yMMMd')) ?>
        </p>
    </div>
</div>

<!-- ── External Swim Services ─────────────────────────────────────────────── -->
<div class="card shadow-sm mb-4">
    <div class="card-header fw-semibold d-flex align-items-center">
        <span><i class="bi bi-link-45deg me-1"></i><?= __('External Swim Services') ?></span>
        <span class="text-muted small fw-normal ms-auto"><?= __('e.g. Masters Swimming Ontario') ?></span>
    </div>
    <div class="card-body">

        <!-- Linked identities -->
        <div id="coach-swim-identities" class="list-group mb-3">
        <?php foreach ($swimServiceLinks as $svcId => $links): ?>
            <?php foreach ($links as $link): ?>
            <div class="list-group-item px-2 py-2 d-flex align-items-center gap-2 flex-wrap"
                 id="csi-<?= h($svcId) ?>-<?= h($link->external_id) ?>">
                <i class="bi bi-person-check-fill text-success"></i>
                <span class="small fw-semibold"><?= h($link->display_name ?? $link->external_id) ?></span>
                <span class="badge bg-secondary"><?= h(strtoupper($svcId)) ?></span>
                <span class="text-muted font-monospace" style="font-size:.75rem"><?= h($link->external_id) ?></span>
                <div class="ms-auto d-flex gap-1">
                    <button type="button" class="btn btn-sm btn-outline-primary coach-svc-fetch-btn"
                            data-service="<?= h($svcId) ?>" data-external-id="<?= h($link->external_id) ?>"
                            title="<?= h(__('Fetch times from service')) ?>">
                        <i class="bi bi-cloud-download"></i>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endforeach; ?>
        <?php if (empty($allLinked)): ?>
        <p class="text-muted small mb-0 p-2"><?= __('No external service linked yet for this swimmer.') ?></p>
        <?php endif; ?>
        </div>

        <div id="coach-svc-result" class="small mb-2"></div>

        <!-- Search & link -->
        <p class="small text-muted mb-1 fw-semibold"><?= __('Link a service identity for this swimmer:') ?></p>
        <div class="input-group mb-2">
            <?php if (count($availableServices) > 1): ?>
            <select id="coach-svc-select" class="form-select form-select-sm" style="max-width:8rem">
                <?php foreach ($availableServices as $svc): ?>
                <option value="<?= h($svc->getIdentifier()) ?>"><?= h(strtoupper($svc->getIdentifier())) ?></option>
                <?php endforeach; ?>
            </select>
            <?php else: ?>
            <?php $defaultSvc = array_key_first($availableServices) ?>
            <span class="input-group-text small"><?= h(strtoupper((string)$defaultSvc)) ?></span>
            <input type="hidden" id="coach-svc-select" value="<?= h((string)$defaultSvc) ?>">
            <?php endif; ?>
            <input type="text" id="coach-svc-search" class="form-control form-control-sm"
                   placeholder="<?= h(__('Search {0} in service…', $swimmerName)) ?>" autocomplete="off">
            <button class="btn btn-outline-secondary btn-sm" type="button" id="coach-svc-search-btn">
                <i class="bi bi-search"></i>
            </button>
        </div>
        <div id="coach-svc-results" class="list-group mb-0" style="display:none"></div>

    </div>
</div>

<!-- ── Stats, PBs ─────────────────────────────────────────────────────────── -->
<?= $this->element('swimmer_profile', compact(
    'swimmerStats', 'orderedEvents', 'strokeOrder', 'bests', 'practiceStats'
)) ?>

<!-- ── Practice times ─────────────────────────────────────────────────────── -->
<div class="card shadow-sm mt-4 mb-4">
    <div class="card-header fw-semibold d-flex align-items-center">
        <span><?= __('Practice times') ?></span>
        <span class="text-muted small fw-normal ms-auto"><?= __('Not official: never a personal best or a record') ?></span>
    </div>
    <?= $this->element('practice_times/list', ['practiceTimes' => $practiceTimes]) ?>
</div>

<script>
(function () {
    var SWIMMER_ID = <?= json_encode($swimmer->id) ?>;
    var CSRF       = <?= json_encode($csrfToken) ?>;

    function apiPost(url, data) {
        data['_csrfToken'] = CSRF;
        return fetch(url, {
            method:  'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
            body:    Object.entries(data).map(([k,v]) => encodeURIComponent(k) + '=' + encodeURIComponent(v)).join('&')
        }).then(function (r) { return r.json(); });
    }

    var resultEl     = document.getElementById('coach-svc-result');
    var identityList = document.getElementById('coach-swim-identities');
    var svcSelect    = document.getElementById('coach-svc-select');
    var searchInput  = document.getElementById('coach-svc-search');
    var searchBtn    = document.getElementById('coach-svc-search-btn');
    var resultsEl    = document.getElementById('coach-svc-results');

    function selectedService() { return svcSelect ? svcSelect.value : ''; }

    var NOT_READ = <?= json_encode(__('The service did not give these meets. Try again later: {0}')) ?>;

    // Wire fetch buttons
    function wireFetchBtn(btn) {
        btn.addEventListener('click', function () {
            var service    = this.dataset.service;
            var externalId = this.dataset.externalId;
            btn.disabled   = true;
            btn.innerHTML  = '<span class="spinner-border spinner-border-sm"></span>';
            resultEl.innerHTML = '';
            apiPost('/coaching/swimmer-service-fetch', {
                swimmer_user_id:    SWIMMER_ID,
                service_identifier: service,
                external_id:        externalId
            }).then(function (d) {
                btn.disabled  = false;
                btn.innerHTML = '<i class="bi bi-cloud-download"></i>';
                if (d.error) {
                    resultEl.innerHTML = '<span class="text-danger">' + escHtml(d.error) + '</span>';
                } else {
                    resultEl.innerHTML = '<span class="text-success">' + <?= json_encode(h(__('Done: {0} entries imported, {1} skipped.'))) ?>
                        .replace('{0}', d.created).replace('{1}', d.skipped) + '</span>';
                    if (d.not_read && d.not_read.length) {
                        resultEl.innerHTML += ' <span class="text-warning">'
                            + escHtml(NOT_READ.replace('{0}', d.not_read.join(', '))) + '</span>';
                    }
                }
            }).catch(function (e) {
                btn.disabled  = false;
                btn.innerHTML = '<i class="bi bi-cloud-download"></i>';
                resultEl.innerHTML = '<span class="text-danger">' + escHtml(e.message || <?= json_encode(__('Request failed.')) ?>) + '</span>';
            });
        });
    }
    document.querySelectorAll('.coach-svc-fetch-btn').forEach(wireFetchBtn);

    // Search
    function doSearch() {
        var q   = searchInput.value.trim();
        var svc = selectedService();
        if (q.length < 2 || !svc) return;
        resultsEl.style.display = 'none';
        resultsEl.innerHTML = '';
        fetch('/coaching/swimmer-search?service=' + encodeURIComponent(svc) + '&q=' + encodeURIComponent(q))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                resultsEl.innerHTML = '';
                if (!data.length) {
                    resultsEl.innerHTML = '<span class="list-group-item text-muted small">' + <?= json_encode(h(__('No results.'))) ?> + '</span>';
                }
                data.forEach(function (s) {
                    var a = document.createElement('a');
                    a.href      = '#';
                    a.className = 'list-group-item list-group-item-action small py-1';
                    a.innerHTML = '<strong>' + escHtml(s.display_name) + '</strong>' +
                        (s.club_code ? ' <span class="text-muted">(' + escHtml(s.club_code) + ')</span>' : '') +
                        ' <span class="text-muted float-end" style="font-size:.75em">' + escHtml(s.id) + '</span>';
                    a.addEventListener('click', function (e) {
                        e.preventDefault();
                        linkIdentity(svc, s.id, s.display_name);
                    });
                    resultsEl.appendChild(a);
                });
                resultsEl.style.display = 'block';
            }).catch(function () {
                resultsEl.innerHTML = '<span class="list-group-item text-danger small">' + <?= json_encode(h(__('Search failed.'))) ?> + '</span>';
                resultsEl.style.display = 'block';
            });
    }

    // Link identity
    function linkIdentity(service, id, name) {
        resultsEl.style.display = 'none';
        searchInput.value       = '';
        resultEl.innerHTML      = '<span class="text-muted">' + <?= json_encode(h(__('Linking…'))) ?> + '</span>';
        apiPost('/coaching/swimmer-service-link', {
            swimmer_user_id:    SWIMMER_ID,
            service_identifier: service,
            external_id:        id,
            display_name:       name
        }).then(function (d) {
            if (!d.success) {
                resultEl.innerHTML = '<span class="text-danger">' + escHtml(d.error || <?= json_encode(__('Could not save link.')) ?>) + '</span>';
                return;
            }
            resultEl.innerHTML = '<span class="text-success">' + <?= json_encode(h(__('Linked!'))) ?> + '</span>';
            var rowId = 'csi-' + service + '-' + id;
            // Remove "no service linked" placeholder if present
            var placeholder = identityList.querySelector('p.text-muted');
            if (placeholder) placeholder.remove();
            if (!document.getElementById(rowId)) {
                var div = document.createElement('div');
                div.className = 'list-group-item px-2 py-2 d-flex align-items-center gap-2 flex-wrap';
                div.id = rowId;
                div.innerHTML =
                    '<i class="bi bi-person-check-fill text-success"></i>' +
                    '<span class="small fw-semibold">' + escHtml(name) + '</span>' +
                    '<span class="badge bg-secondary">' + escHtml(service.toUpperCase()) + '</span>' +
                    '<span class="text-muted font-monospace" style="font-size:.75rem">' + escHtml(id) + '</span>' +
                    '<div class="ms-auto d-flex gap-1">' +
                        '<button type="button" class="btn btn-sm btn-outline-primary coach-svc-fetch-btn"' +
                            ' data-service="' + escHtml(service) + '" data-external-id="' + escHtml(id) + '"' +
                            ' title="<?= h(__('Fetch times from service')) ?>">' +
                            '<i class="bi bi-cloud-download"></i>' +
                        '</button>' +
                    '</div>';
                identityList.appendChild(div);
                wireFetchBtn(div.querySelector('.coach-svc-fetch-btn'));
            }
        }).catch(function (e) {
            resultEl.innerHTML = '<span class="text-danger">' + escHtml(e.message) + '</span>';
        });
    }

    searchBtn.addEventListener('click', doSearch);
    searchInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); doSearch(); }
    });
}());
</script>
