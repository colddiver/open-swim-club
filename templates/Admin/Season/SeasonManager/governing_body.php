<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var \Cake\Datasource\EntityInterface|null $govYear
 * @var string|null $govBodyName
 * @var array<string, \Cake\Datasource\EntityInterface> $registrations
 * @var array<string, string> $registrars
 * @var array{ready: array, waiting: array, done: array, owing: array} $swimmers
 * @var array{ready: array, done: array} $coaches
 * @var array<string, array{kind: string, season: string|null}> $history
 */
$body = $govBodyName ?: __('the governing body');
$this->assign('title', __('Register with {0}', $body) . ' — ' . hd($season->name));

$backTo = '/admin/season/season-manager/governing-body/' . $season->id;

/*
 * `$history` is swimmers only: a coach is a member of staff here, and "new swimmer" against their
 * name would be answering a question nobody asked.
 */
/** @var callable $card */
$card = fn(\App\Model\Entity\User $user, ?string $note, bool $withHistory = false)
    => $this->element('governing_body_card', [
        'user' => $user,
        'note' => $note,
        'registration' => $registrations[(string)$user->id] ?? null,
        'registrar' => $registrars[(string)($registrations[(string)$user->id]?->created_by ?? '')] ?? null,
        'history' => $withHistory ? ($history[(string)$user->id] ?? null) : null,
        'seasonId' => $season->id,
        'backTo' => $backTo,
    ]);
?>
<?= $this->element('season_manager_nav', ['season' => $season, 'activeSection' => 'governing-body']) ?>

<?php if (!$govYear): ?>
    <div class="alert alert-warning">
        <?= __('This season does not fall inside a {0} year, so there is nothing to register against yet. Add one covering these dates under Governing Bodies.', h($body)) ?>
    </div>
    <?php return; ?>
<?php endif; ?>

<div class="alert alert-info small">
    <?= __('Everything each registration needs is on the card. Fill it in on the {0} website, then mark them here — they move to the other tab, so what is left in front of you is what is left to do.', h($body)) ?>
    <?= __('Their number is optional; record it if you are given one, because it is what identifies them next year.') ?>
    <?= __('A number that arrives later can be typed on their card under the registered tabs; it saves as you type.') ?>
</div>

<?php
/*
 * The club's own registration, before anybody else's.
 *
 * A club registers itself with its governing body once a year, and until it has, it may not file a
 * single swimmer -- so this belongs above the people, not on a settings screen three menus away
 * where nobody found it. It is recorded on the **year**, so doing it here settles it for every
 * season that year covers, and the date is what moves the annual club fee out of the projection
 * and into the books.
 */
$clubRegisteredOn = $govYear->get('club_registered_on');
?>
<div class="card mb-4 <?= $clubRegisteredOn ? 'border-success-subtle' : 'border-warning' ?>">
    <div class="card-body">
        <?php if ($clubRegisteredOn): ?>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <span class="fw-semibold text-success">
                    <i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>
                    <?= __('The club is registered with {0} for {1}.', h($body), h($govYear->get('year_label'))) ?>
                </span>
                <div class="small text-muted">
                    <?= h($clubRegisteredOn->i18nFormat(\IntlDateFormatter::MEDIUM)) ?>
                    <?php if ($govYear->get('club_registration_number')): ?>
                        · <?= __('Number {0}', h($govYear->get('club_registration_number'))) ?>
                    <?php endif; ?>
                </div>
            </div>
            <?= $this->Form->postLink(
                __('Undo'),
                ['action' => 'markClubRegistration', $season->id],
                [
                    'class' => 'btn btn-sm btn-outline-secondary',
                    'data' => ['registered' => 0],
                    'confirm' => __('Record the club as not registered for {0}? The annual club fee '
                        . 'goes back to the projection as still owed.', $govYear->get('year_label')),
                ],
            ) ?>
        </div>
        <?php else: ?>
        <div class="fw-semibold text-warning-emphasis mb-1">
            <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>
            <?= __('The club itself is not registered with {0} for {1}.', h($body), h($govYear->get('year_label'))) ?>
        </div>
        <p class="small text-muted mb-3">
            <?= __('This is the first step, and the club pays an annual fee for it. Swimmers and '
                . 'coaches cannot be filed until it is done. Recording the date here also moves '
                . 'that fee out of the season\'s projection and into its books.') ?>
        </p>
        <?= $this->Form->create(null, [
            'url' => ['action' => 'markClubRegistration', $season->id],
            'class' => 'row g-2 align-items-end',
        ]) ?>
        <?= $this->Form->hidden('registered', ['value' => 1]) ?>
        <div class="col-sm-4 col-lg-3">
            <?= $this->Form->control('registered_on', [
                'type' => 'date',
                'label' => ['text' => __('Registered on'), 'class' => 'form-label small mb-1'],
                'value' => \Cake\I18n\Date::now()->format('Y-m-d'),
                'class' => 'form-control form-control-sm',
                'templates' => ['inputContainer' => '<div class="{{type}}{{required}}">{{content}}</div>'],
            ]) ?>
        </div>
        <div class="col-sm-4 col-lg-3">
            <?= $this->Form->control('number', [
                'label' => ['text' => __('Registration number'), 'class' => 'form-label small mb-1'],
                'placeholder' => __('optional'),
                'class' => 'form-control form-control-sm',
                'templates' => ['inputContainer' => '<div class="{{type}}{{required}}">{{content}}</div>'],
            ]) ?>
        </div>
        <div class="col-auto">
            <?= $this->Form->button(__('Mark the club registered'), ['class' => 'btn btn-sm btn-primary']) ?>
        </div>
        <?= $this->Form->end() ?>
        <?php endif; ?>
    </div>
</div>

<ul class="nav nav-tabs mb-4" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#pane-swimmers-ready"
                type="button" role="tab">
            <?= __('Swimmers to register') ?>
            <span class="badge text-bg-primary ms-1"><?= count($swimmers['ready']) ?></span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#pane-swimmers-done"
                type="button" role="tab">
            <?= __('Swimmers registered') ?>
            <span class="badge text-bg-success ms-1"><?= count($swimmers['done']) ?></span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#pane-coaches-ready"
                type="button" role="tab">
            <?= __('Coaches to register') ?>
            <span class="badge text-bg-primary ms-1"><?= count($coaches['ready']) ?></span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#pane-coaches-done"
                type="button" role="tab">
            <?= __('Coaches registered') ?>
            <span class="badge text-bg-success ms-1"><?= count($coaches['done']) ?></span>
        </button>
    </li>
    <?php
    /*
     * The two money tabs, pushed right, away from the four that are about filing.
     *
     * This one is a warning colour and the other is not, and that is the whole difference between
     * them: "Not paid yet" is the club holding back, which costs nothing. This is the club already
     * committed to a fee for somebody who has not paid it -- money it is out unless somebody
     * chases. FB-0037.
     */
    ?>
    <?php if ($swimmers['owing']): ?>
    <li class="nav-item ms-auto" role="presentation">
        <button class="nav-link text-warning-emphasis" data-bs-toggle="tab" data-bs-target="#pane-owing"
                type="button" role="tab">
            <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i><?= __('Registered, not paid') ?>
            <span class="badge text-bg-warning ms-1"><?= count($swimmers['owing']) ?></span>
        </button>
    </li>
    <?php endif; ?>
    <?php if ($swimmers['waiting']): ?>
    <li class="nav-item <?= $swimmers['owing'] ? '' : 'ms-auto' ?>" role="presentation">
        <button class="nav-link text-muted" data-bs-toggle="tab" data-bs-target="#pane-waiting"
                type="button" role="tab">
            <?= __('Not paid yet') ?>
            <span class="badge text-bg-secondary ms-1"><?= count($swimmers['waiting']) ?></span>
        </button>
    </li>
    <?php endif; ?>
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="pane-swimmers-ready" role="tabpanel">
        <?php if (!$swimmers['ready']): ?>
            <div class="card"><div class="card-body text-center text-muted py-5">
                <i class="bi bi-check2-circle fs-1 d-block mb-2" aria-hidden="true"></i>
                <?= __('Every swimmer who has paid is registered.') ?>
            </div></div>
        <?php endif; ?>
        <div class="row g-3">
            <?php foreach ($swimmers['ready'] as $row): ?>
                <?= $card($row['membership']->user, $row['membership']->season_membership_package->name ?? null, true) ?>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="tab-pane fade" id="pane-swimmers-done" role="tabpanel">
        <div class="row g-3">
            <?php foreach ($swimmers['done'] as $row): ?>
                <?= $card($row['membership']->user, $row['membership']->season_membership_package->name ?? null, true) ?>
            <?php endforeach; ?>
        </div>
        <?php if (!$swimmers['done']): ?>
            <p class="text-muted"><?= __('Nobody has been registered yet.') ?></p>
        <?php endif; ?>
    </div>

    <div class="tab-pane fade" id="pane-coaches-ready" role="tabpanel">
        <div class="row g-3">
            <?php foreach ($coaches['ready'] as $coach): ?>
                <?= $card($coach->user, __('Coach')) ?>
            <?php endforeach; ?>
        </div>
        <?php if (!$coaches['ready']): ?>
            <p class="text-muted"><?= __('Every coach is registered.') ?></p>
        <?php endif; ?>
    </div>

    <div class="tab-pane fade" id="pane-coaches-done" role="tabpanel">
        <div class="row g-3">
            <?php foreach ($coaches['done'] as $coach): ?>
                <?= $card($coach->user, __('Coach')) ?>
            <?php endforeach; ?>
        </div>
        <?php if (!$coaches['done']): ?>
            <p class="text-muted"><?= __('No coach has been registered yet.') ?></p>
        <?php endif; ?>
    </div>

    <?php if ($swimmers['owing']): ?>
    <div class="tab-pane fade" id="pane-owing" role="tabpanel">
        <p class="text-muted small">
            <?= __('Already filed with {0}, and still owing the club. The fee for them is committed '
                . 'whether or not the money ever arrives, so these are the ones to chase.', h($body)) ?>
        </p>
        <div class="card border-warning"><div class="card-body p-0">
            <table class="table table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th><?= __('Name') ?></th>
                        <th class="text-end"><?= __('Owed') ?></th>
                        <th class="text-end"><?= __('Paid') ?></th>
                        <th class="text-end"><?= __('Still owing') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php $shortfall = 0.0; ?>
                    <?php foreach ($swimmers['owing'] as $row): ?>
                    <?php $shortfall += (float)$row['short']; ?>
                    <tr>
                        <td>
                            <?php // Straight to the membership, because the point of the tab is to do
                                  // something about it -- the same link the registrations tab uses. ?>
                            <?= $this->Html->link(
                                h($row['membership']->user->full_name ?? '—'),
                                '/admin/season/memberships/view/' . $row['membership']->id
                                    . '?redirect=' . urlencode($backTo),
                                ['escapeTitle' => false],
                            ) ?>
                        </td>
                        <td class="text-end"><?= $this->Number->currency($row['owed']) ?></td>
                        <td class="text-end"><?= $this->Number->currency($row['paid']) ?></td>
                        <td class="text-end fw-semibold text-warning-emphasis">
                            <?= $this->Number->currency($row['short']) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-light">
                    <tr>
                        <th colspan="3" class="text-end fw-normal">
                            <?= __('Owed to the club by swimmers it has already registered') ?>
                        </th>
                        <th class="text-end"><?= $this->Number->currency($shortfall) ?></th>
                    </tr>
                </tfoot>
            </table>
        </div></div>
    </div>
    <?php endif; ?>

    <?php if ($swimmers['waiting']): ?>
    <div class="tab-pane fade" id="pane-waiting" role="tabpanel">
        <p class="text-muted small">
            <?= __('Signed up, but the club has not been paid in full. Registering somebody commits the club to a fee whether or not it collects theirs, so they are kept here until the money is in.') ?>
        </p>
        <div class="card"><div class="card-body p-0">
            <table class="table table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th><?= __('Name') ?></th>
                        <th class="text-end"><?= __('Owed') ?></th>
                        <th class="text-end"><?= __('Paid') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($swimmers['waiting'] as $row): ?>
                    <tr>
                        <td><?= h($row['membership']->user->full_name) ?></td>
                        <td class="text-end"><?= $this->Number->currency($row['membership']->total_cost) ?></td>
                        <td class="text-end"><?= $this->Number->currency($row['paid']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div></div>
    </div>
    <?php endif; ?>
</div>

<script>
/*
 * Registration numbers on the "registered" cards save themselves. FB-0049.
 *
 * The numbers tend to arrive in a batch, after the filing, and the registrar types them down the
 * list; a Save button per card would be a hundred clicks. A pause in typing, leaving the field or
 * Enter saves it. Without this script the form still posts and the page comes back.
 */
(function () {
    var SAVING = <?= json_encode(__('Saving…')) ?>;
    var SAVED  = <?= json_encode(__('Saved.')) ?>;
    var FAILED = <?= json_encode(__('Not saved. Check the connection and try again.')) ?>;

    document.querySelectorAll('.gb-number-form').forEach(function (form) {
        var input  = form.querySelector('input[name="number"]');
        var status = form.querySelector('.gb-number-status');
        var saved  = input.value;
        var timer  = null;
        var busy   = false;

        function show(text, cls) {
            status.textContent = text;
            status.className = 'gb-number-status small mt-1 ' + cls;
        }

        function save() {
            clearTimeout(timer);
            if (busy || input.value.trim() === saved.trim()) {
                return;
            }
            busy = true;
            var sent = input.value;
            show(SAVING, 'text-muted');
            fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            })
            .then(function (r) { return r.ok ? r.json() : Promise.reject(); })
            .then(function (d) {
                if (!d.ok) {
                    show(d.message || FAILED, 'text-danger');
                    return;
                }
                saved = sent;
                show(SAVED, 'text-success');
            })
            .catch(function () { show(FAILED, 'text-danger'); })
            .finally(function () {
                busy = false;
                // Typed into while the last save was on its way: save again.
                if (input.value.trim() !== saved.trim() && status.classList.contains('text-success')) {
                    save();
                }
            });
        }

        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(save, 800);
        });
        input.addEventListener('change', save);
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            save();
        });
    });
}());
</script>
