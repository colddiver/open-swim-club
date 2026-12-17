<?php
/**
 * Reconciling our members against the swimmers each service knows about.
 *
 * @var \App\View\AppView $this
 * @var array<int, array<string, mixed>> $rows
 * @var array<string, int> $counts
 * @var string $filter
 * @var string $season
 * @var array<int, int> $years
 * @var bool $truncated
 * @var int $rowLimit
 * @var array<string, \App\Service\Swim\SwimServiceInterface> $services
 * @var array<string, mixed> $rosters
 * @var array<int, string> $missingClubs
 */
$this->assign('title', __('Swim Time Services'));
$serviceIds = array_keys($services);
$orphanView = $filter === 'unmatched_service';
?>
<?= $this->element('swim_services/nav', ['active' => 'swimmers']) ?>

<?php if (empty($services)): ?>
    <div class="alert alert-secondary">
        <?= __('No swim-time service is turned on.') ?>
        <?= $this->Html->link(__('Services'), '/admin/swim/services') ?>
    </div>
<?php return; endif; ?>

<?php foreach ($missingClubs as $id): ?>
    <div class="alert alert-warning">
        <?= __('{0} can list our club\'s swimmers, but no club is recorded for it yet.', strtoupper($id)) ?>
        <?= $this->Html->link(__('Club Codes'), '/admin/swim/service-clubs') ?>
    </div>
<?php endforeach; ?>

<?php
$filters = [
    'suggested'         => __('Suggested matches ({0})', $counts['suggested']),
    'unmatched_service' => __('On a service, unmatched ({0})', $counts['unmatched_service']),
    'unlinked'          => __('Members with no identity ({0})', $counts['unlinked']),
    'linked'            => __('Linked members ({0})', $counts['linked']),
    'all'               => __('All members ({0})', $counts['members']),
];
?>
<div class="d-flex justify-content-between align-items-end flex-wrap gap-3 mb-3">
    <ul class="nav nav-pills">
        <?php foreach ($filters as $key => $label): ?>
        <li class="nav-item">
            <a class="nav-link py-1 px-2 small<?= $filter === $key ? ' active' : '' ?>"
               href="<?= $this->Url->build('/admin/swim/swimmers?' . http_build_query(['filter' => $key, 'year' => $season])) ?>">
                <?= $label ?>
            </a>
        </li>
        <?php endforeach; ?>
    </ul>

    <?= $this->Form->create(null, ['type' => 'get', 'class' => 'd-flex align-items-end gap-2']) ?>
        <?= $this->Form->hidden('filter', ['value' => $filter]) ?>
        <?= $this->Form->control('year', [
            'type'    => 'select',
            'label'   => __('Roster season'),
            'options' => ['all' => __('Every season')] + array_combine($years, $years),
            'value'   => $season,
            'class'   => 'form-select form-select-sm',
        ]) ?>
        <button type="submit" class="btn btn-sm btn-outline-secondary mb-3"><?= __('Show') ?></button>
    <?= $this->Form->end() ?>
</div>

<?php if ($filter === 'suggested' && $counts['suggested'] > 0): ?>
<div class="card mb-3">
    <div class="card-body d-flex align-items-center gap-3 flex-wrap py-2">
        <span class="small text-muted" style="max-width:62ch">
            <?= __('Each of these is one member and one service name that spell the same once accents and initials are set aside, with no conflicting birth year. Linking still needs the swimmer\'s id looked up by name — one request each.') ?>
        </span>
        <?= $this->Form->postLink(
            __('Link all {0}', $counts['suggested']),
            '/admin/swim/swimmers/bulk-link',
            ['class' => 'btn btn-sm btn-primary flex-shrink-0 ms-auto',
             'data' => ['year' => $season, 'filter' => $filter],
             'confirm' => __('Link all {0} suggested swimmers?', $counts['suggested'])]
        ) ?>
    </div>
</div>
<?php endif; ?>

<?php if ($focus !== '' && !empty($rows)): ?>
    <div class="alert alert-info d-flex justify-content-between align-items-center gap-2 flex-wrap">
        <span>
            <?= $seed !== ''
                ? __('Showing one member so you can finish pairing them with “{0}”.', h($seed))
                : __('Showing one member.') ?>
        </span>
        <?= $this->Html->link(__('Show everyone'),
            '/admin/swim/swimmers?' . http_build_query(['filter' => $filter, 'year' => $season]),
            ['class' => 'btn btn-sm btn-outline-secondary']) ?>
    </div>
<?php endif; ?>

<?php if (empty($rows)): ?>
    <div class="alert alert-secondary"><?= __('Nothing to show for this filter.') ?></div>
<?php else: ?>

<div class="card"><div class="card-body p-0">
    <table class="table table-hover align-middle mb-0">
        <thead>
            <?php if ($orphanView): ?>
            <tr>
                <th><?= __('Name on the service') ?></th>
                <th><?= __('Service') ?></th>
                <th class="text-center"><?= __('Age') ?></th>
                <th class="text-center"><?= __('Born') ?></th>
                <th class="text-end"><?= $season === 'all' ? __('Meets (total)') : __('Meets') ?></th>
                <th><?= __('Pair with a member') ?></th>
            </tr>
            <?php else: ?>
            <tr>
                <th><?= __('Member') ?></th>
                <th class="text-center"><?= __('Born') ?></th>
                <?php foreach ($serviceIds as $id): ?>
                    <th><?= hd(strtoupper($id)) ?></th>
                <?php endforeach; ?>
            </tr>
            <?php endif; ?>
        </thead>
        <tbody>
        <?php if ($orphanView): ?>
            <?php foreach ($rows as $i => $row): ?>
            <tr>
                <td>
                    <div class="fw-semibold"><?= hd($row['name']) ?></div>
                    <?php // The seasons the service says they swam for us. Useful on its own
                          // — a name that only appears in 2008 is likely a former member,
                          // where one in this season is probably a registration we have missed. ?>
                    <div class="d-flex flex-wrap gap-1 mt-1">
                        <?php foreach ($row['seasons'] as $seasonYear): ?>
                            <span class="badge text-bg-light border text-muted fw-normal"
                                  style="font-size:.68rem"><?= hd($seasonYear) ?></span>
                        <?php endforeach; ?>
                    </div>
                </td>
                <td class="small text-muted font-monospace"><?= hd(strtoupper($row['service'])) ?></td>
                <td class="text-center small"><?= hd($row['age'] ?? '—') ?></td>
                <td class="text-center small"><?= hd($row['implied_year'] ?? '—') ?></td>
                <td class="text-end small"><?= (int)$row['meets'] ?></td>
                <td style="min-width:20rem">
                    <?= $this->element('swim_services/member_picker', [
                        'id'          => 'orphan-' . $i,
                        'serviceId'   => $row['service'],
                        'serviceName' => $row['name'],
                        'impliedYear' => $row['implied_year'],
                    ]) ?>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <?php foreach ($rows as $i => $row): ?>
            <?php $born = $row['user']->date_of_birth?->format('Y'); ?>
            <tr>
                <td>
                    <span class="fw-semibold"><?= hd($row['user']->last_name . ', ' . $row['user']->first_name) ?></span>
                    <?php if (empty($row['user']->active)): ?>
                        <span class="badge text-bg-light border text-muted ms-1"><?= __('inactive') ?></span>
                    <?php endif; ?>
                </td>
                <td class="text-center small"><?= hd($born ?? '—') ?></td>
                <?php foreach ($serviceIds as $id): ?>
                <td style="min-width:19rem">
                    <?php foreach ($row['links'][$id] ?? [] as $link): ?>
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <i class="bi bi-person-check-fill text-success" aria-hidden="true"></i>
                            <span class="small"><?= hd($link->display_name ?: $link->external_id) ?></span>
                            <span class="text-muted font-monospace" style="font-size:.72rem"><?= hd($link->external_id) ?></span>
                            <?= $this->Form->postLink('<i class="bi bi-x"></i>',
                                '/admin/swim/swimmers/unlink',
                                ['class' => 'btn btn-sm btn-link text-danger p-0 ms-auto', 'escapeTitle' => false,
                                 'title' => __('Remove this identity'),
                                 'data' => ['user_id' => $row['user']->id, 'service_identifier' => $id,
                                            'external_id' => $link->external_id, 'filter' => $filter, 'year' => $season],
                                 'confirm' => __('Remove this identity? Times already imported are kept.')]) ?>
                        </div>
                    <?php endforeach; ?>

                    <?php if (isset($row['suggestions'][$id])): ?>
                        <?php $s = $row['suggestions'][$id]; ?>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="badge text-bg-warning"><?= __('suggested') ?></span>
                            <span class="small"><?= hd($s['name']) ?></span>
                            <?php if ($s['year_agrees'] === true): ?>
                                <span class="text-success small" title="<?= h(__('Birth year agrees')) ?>">
                                    <i class="bi bi-check-lg"></i><?= hd($s['implied_year']) ?>
                                </span>
                            <?php elseif ($s['implied_year'] !== null): ?>
                                <span class="text-muted small"><?= hd($s['implied_year']) ?></span>
                            <?php endif; ?>
                            <?php // Accepting one at a time, for when linking all is too broad. ?>
                            <?= $this->Form->postLink(__('Accept'),
                                '/admin/swim/swimmers/link',
                                ['class' => 'btn btn-sm btn-outline-primary py-0 px-2 ms-auto',
                                 'style' => 'font-size:.75rem',
                                 'data' => ['user_id' => $row['user']->id, 'service_identifier' => $id,
                                            'external_id' => '', 'display_name' => $s['name'],
                                            'filter' => $filter, 'year' => $season]]) ?>
                        </div>
                    <?php endif; ?>

                    <?php
                    // Always offered. A swimmer can hold more than one id on a service —
                    // One member has two, under two spellings — and hiding this once
                    // they had one meant the second could never be added. Tucked away
                    // when there is already something on the row, so a long list stays
                    // readable.
                    $picker = $this->element('swim_services/service_picker', [
                        'id'        => 'svc-' . $i . '-' . $id,
                        'serviceId' => $id,
                        'userId'    => $row['user']->id,
                        'memberName' => $row['user']->first_name . ' ' . $row['user']->last_name,
                        'birthYear' => $born,
                        // Seeded only on the row we were sent here to finish.
                        'seed'      => $focus !== '' && (string)$row['user']->id === $focus ? $seed : null,
                    ]);
                    $hasSomething = !empty($row['links'][$id]) || isset($row['suggestions'][$id]);
                    $forceOpen    = $focus !== '' && (string)$row['user']->id === $focus;
                    ?>
                    <?php if ($hasSomething && !$forceOpen): ?>
                        <details class="mt-1">
                            <summary class="small text-muted" style="font-size:.75rem; cursor:pointer">
                                <?= __('Add another identity') ?>
                            </summary>
                            <div class="mt-1"><?= $picker ?></div>
                        </details>
                    <?php else: ?>
                        <?= $picker ?>
                    <?php endif; ?>
                </td>
                <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div></div>

<?php if ($truncated): ?>
    <p class="form-text"><?= __('Showing the first {0}. Narrow it with a filter.', $rowLimit) ?></p>
<?php endif; ?>
<?php endif; ?>

<?= $this->Form->create(null, ['url' => '/admin/swim/swimmers/link', 'id' => 'swimmer-link-form']) ?>
    <?= $this->Form->hidden('user_id',            ['id' => 'link-user']) ?>
    <?= $this->Form->hidden('service_identifier', ['id' => 'link-service']) ?>
    <?= $this->Form->hidden('external_id',        ['id' => 'link-external']) ?>
    <?= $this->Form->hidden('display_name',       ['id' => 'link-name']) ?>
    <?= $this->Form->hidden('filter',             ['value' => $filter]) ?>
    <?= $this->Form->hidden('year',               ['value' => $season]) ?>
<?= $this->Form->end() ?>

<script>
(function () {
    var form = document.getElementById('swimmer-link-form');
    if (!form) return;
    var f = {
        user:     document.getElementById('link-user'),
        service:  document.getElementById('link-service'),
        external: document.getElementById('link-external'),
        name:     document.getElementById('link-name')
    };

    function submitLink(userId, serviceId, externalId, displayName) {
        f.user.value = userId; f.service.value = serviceId;
        f.external.value = externalId; f.name.value = displayName || '';
        form.submit();
    }

    function debounce(fn) {
        var t = null;
        return function () {
            var args = arguments;
            clearTimeout(t);
            t = setTimeout(function () { fn.apply(null, args); }, 250);
        };
    }

    function wire(box, url, buildRow) {
        var input = box.querySelector('.pick-input');
        var list  = box.querySelector('.pick-list');
        var run = debounce(function (q) {
            fetch(url + encodeURIComponent(q), {headers: {'X-Requested-With': 'XMLHttpRequest'}})
                .then(function (r) { return r.json(); })
                .then(function (rows) {
                    if (rows && rows.error) { throw new Error(rows.error); }
                    list.innerHTML = '';
                    if (!rows.length) {
                        list.innerHTML = '<span class="list-group-item small text-muted">' + <?= json_encode(h(__('No matches.'))) ?> + '</span>';
                    } else {
                        rows.forEach(function (row) { list.appendChild(buildRow(row, box)); });
                    }
                    list.style.display = 'block';
                })
                .catch(function (e) {
                    list.innerHTML = '<span class="list-group-item small text-danger">' + escHtml(e.message) + '</span>';
                    list.style.display = 'block';
                });
        });
        input.addEventListener('input', function () {
            var q = input.value.trim();
            if (q.length < 2) { list.style.display = 'none'; return; }
            run(q);
        });
        input.addEventListener('focus', function () {
            if (input.value === '' && box.dataset.seed) {
                input.value = box.dataset.seed;
                input.dispatchEvent(new Event('input', {bubbles: true}));
            }
        });
    }

    function entry(html, onClick) {
        var a = document.createElement('button');
        a.type = 'button';
        a.className = 'list-group-item list-group-item-action small py-1 d-flex justify-content-between gap-2';
        a.innerHTML = html;
        a.addEventListener('click', onClick);
        return a;
    }

    // Pair a service name with one of our members.
    document.querySelectorAll('.member-pick').forEach(function (box) {
        wire(box, '/admin/swim/swimmers/member-search?q=', function (m) {
            var implied = parseInt(box.dataset.implied || '0', 10) || null;
            var agrees  = implied && m.birth_year && Math.abs(m.birth_year - implied) <= 1;
            // A member's name is theirs to write, and it used to land in innerHTML as written --
            // so a name containing a script ran here, as the administrator. escHtml() on every
            // field that came from a record, ours or the service's.
            return entry(
                '<span>' + escHtml(m.name) + (m.active ? '' : ' <span class="text-muted">' + <?= json_encode(h(__('(inactive)'))) ?> + '</span>') +
                    (m.links ? ' <span class="badge bg-secondary">' + <?= json_encode(h(__('linked'))) ?> + ' ' + escHtml(m.links) + '</span>' : '') +
                '</span>' +
                '<span class="' + (agrees ? 'text-success fw-semibold' : 'text-muted') + '">' +
                    (m.birth_year ? (agrees ? '✓ ' : '') + escHtml(m.birth_year) + ' · ' + escHtml(m.age) : '—') +
                '</span>',
                // No id to send: a roster name has none, so the server resolves the name.
                function () { submitLink(m.id, box.dataset.service, '', box.dataset.serviceName); }
            );
        });
    });

    // Pair one of our members with a swimmer on a service.
    document.querySelectorAll('.service-pick').forEach(function (box) {
        wire(box, '/admin/swim/swimmers/service-search?service=' + encodeURIComponent(box.dataset.service) + '&q=',
            function (s) {
                return entry(
                    '<span>' + escHtml(s.name) +
                        (s.club_code ? ' <span class="text-muted">(' + escHtml(s.club_code) + ')</span>' : '') +
                        (s.is_our_club ? ' <span class="badge bg-success">' + <?= json_encode(h(__('ours'))) ?> + '</span>' : '') +
                        (s.linked_to ? ' <span class="badge bg-secondary">' + <?= json_encode(h(__('already linked'))) ?> + '</span>' : '') +
                    '</span>' +
                    '<span class="text-muted font-monospace">' + escHtml(s.external_id) + '</span>',
                    function () { submitLink(box.dataset.userId, box.dataset.service, s.external_id, s.name); }
                );
            });
    });

    document.addEventListener('click', function (e) {
        document.querySelectorAll('.pick-list').forEach(function (l) {
            if (!l.parentElement.contains(e.target)) { l.style.display = 'none'; }
        });
    });
})();
</script>
