<?php
/**
 * Delete the sign-ups that never became members, many at once.
 *
 * Two groups, as on the cards above the users list: never confirmed, and confirmed but never
 * finished the profile. Unconfirmed accounts start ticked, since nobody can have used them;
 * stalled ones start unticked, since a real person can be among them. An account that holds
 * anything beyond its own unfinished registration is shown without a tick box -- the single
 * *Delete* on its record says what deleting it would cost.
 *
 * @var \App\View\AppView $this
 * @var array<string, list<array{user: \App\Model\Entity\User, deletable: bool, drafts: list<string>, holds: array<string,int>}>> $groups
 * @var int $days
 * @var int $minDays
 * @var array<string,string> $contentLabels
 */
use App\Service\AbandonedSignups;

$this->assign('title', __('Delete abandoned sign-ups'));

$date = fn($v) => $v ? $v->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE]) : '—';

$sections = [
    AbandonedSignups::UNCONFIRMED => [
        'title'   => __('Never confirmed their address'),
        'note'    => __('These accounts have never been switched on and have never signed in. Nobody can have used them.'),
        'checked' => true,
    ],
    AbandonedSignups::STALLED => [
        'title'   => __('Confirmed their address, never finished their profile'),
        'note'    => __('Bots confirm addresses too, but a real person can be among these. Untick anybody you recognise.'),
        'checked' => false,
    ],
];

$total = 0;
foreach ($groups as $rows) {
    foreach ($rows as $row) {
        $total += $row['deletable'] ? 1 : 0;
    }
}
?>
<div class="d-flex flex-wrap gap-2 align-items-end mb-3">
    <?= $this->Form->create(null, ['type' => 'get', 'class' => 'd-flex gap-2 align-items-end']) ?>
        <?= $this->Form->control('days', [
            'type'  => 'number',
            'min'   => $minDays,
            'value' => $days,
            'label' => __('Registered at least this many days ago'),
            'style' => 'max-width:8rem',
        ]) ?>
        <?= $this->Form->button(__('Show'), ['class' => 'btn btn-outline-secondary mb-3']) ?>
    <?= $this->Form->end() ?>
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left me-1"></i>' . __('Users'),
        ['action' => 'index'],
        ['class' => 'btn btn-outline-secondary mb-3 ms-auto', 'escapeTitle' => false],
    ) ?>
</div>

<p class="text-muted small">
    <?= __('A confirmation link lasts a week, so nothing younger than {0} days is listed. Deleting cannot be undone. An unfinished season registration the account started itself is deleted with it; an account holding anything else is listed without a tick box and must be deleted from its own record.', $minDays) ?>
    <?= $this->Html->link(__('How to recognise a bot'), '/help/sign-ups-and-bots') ?>
</p>

<?= $this->Form->create(null, ['id' => 'prune-signups-form']) ?>
<?php $this->Form->unlockField('ids'); ?>
<?= $this->Form->hidden('days', ['value' => $days]) ?>

<?php foreach ($sections as $kind => $section): ?>
<?php $rows = $groups[$kind] ?? []; ?>
<div class="card mb-4" data-prune-group="<?= h($kind) ?>">
    <div class="card-header d-flex align-items-center">
        <span class="card-title">
            <?= h($section['title']) ?>
            <span class="badge text-bg-secondary ms-1"><?= count($rows) ?></span>
        </span>
        <?php if ($rows): ?>
        <div class="form-check ms-auto mb-0">
            <input class="form-check-input prune-select-all" type="checkbox"
                   id="prune-all-<?= h($kind) ?>"<?= $section['checked'] ? ' checked' : '' ?>>
            <label class="form-check-label" for="prune-all-<?= h($kind) ?>"><?= __('Select all') ?></label>
        </div>
        <?php endif; ?>
    </div>
    <div class="card-body p-0">
        <p class="text-muted small px-3 pt-3"><?= h($section['note']) ?></p>
        <?php if (!$rows): ?>
        <p class="text-muted px-3"><?= __('None.') ?></p>
        <?php else: ?>
        <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col" style="width:2.5rem"><span class="visually-hidden"><?= __('Delete') ?></span></th>
                    <th scope="col"><?= __('Registered') ?></th>
                    <th scope="col"><?= __('Username') ?></th>
                    <th scope="col"><?= __('Email') ?></th>
                    <th scope="col"><?= __('Last signed in') ?></th>
                    <th scope="col"><?= __('Also deleted / kept because') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?php $u = $row['user']; ?>
                <tr<?= $row['deletable'] ? '' : ' class="table-light text-muted"' ?>>
                    <td>
                        <?php if ($row['deletable']): ?>
                        <input class="form-check-input prune-pick" type="checkbox" name="ids[]"
                               value="<?= h($u->id) ?>"<?= $section['checked'] ? ' checked' : '' ?>
                               aria-label="<?= h(__('Delete {0}', $u->email)) ?>">
                        <?php endif; ?>
                    </td>
                    <td class="text-nowrap"><?= h($date($u->created)) ?></td>
                    <td><?= $this->Html->link(hd($u->username), ['action' => 'view', $u->id], ['escapeTitle' => false]) ?></td>
                    <td><?= hd($u->email) ?></td>
                    <td class="text-nowrap"><?= h($date($u->last_login)) ?></td>
                    <td class="small">
                        <?php if (!$row['deletable']): ?>
                            <?php foreach ($row['holds'] as $table => $n): ?>
                                <span class="badge text-bg-warning"><?= h($contentLabels[$table] ?? $table) ?>: <?= (int)$n ?></span>
                            <?php endforeach; ?>
                        <?php elseif ($row['drafts']): ?>
                            <?= __n('One unfinished registration', '{0} unfinished registrations', count($row['drafts']), count($row['drafts'])) ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>

<?php if ($total > 0): ?>
<div class="d-flex justify-content-end mb-4">
    <?= $this->Form->button(
        '<i class="bi bi-trash me-1"></i>' . __('Delete the ticked accounts') . ' (<span id="prune-count">0</span>)',
        ['class' => 'btn btn-danger', 'escapeTitle' => false, 'id' => 'prune-submit'],
    ) ?>
</div>
<?php endif; ?>
<?= $this->Form->end() ?>

<script>
(function () {
    const form = document.getElementById('prune-signups-form');
    if (!form) return;
    const count = document.getElementById('prune-count');
    const submit = document.getElementById('prune-submit');
    const confirmText = <?= json_encode(__('Permanently delete the ticked accounts ({0})? This cannot be undone.')) ?>;

    const ticked = () => form.querySelectorAll('.prune-pick:checked').length;
    const refresh = () => {
        const n = ticked();
        if (count) count.textContent = n;
        if (submit) submit.disabled = n === 0;
    };

    form.querySelectorAll('[data-prune-group]').forEach(function (card) {
        const all = card.querySelector('.prune-select-all');
        if (!all) return;
        all.addEventListener('change', function () {
            card.querySelectorAll('.prune-pick').forEach(function (box) { box.checked = all.checked; });
            refresh();
        });
    });
    form.addEventListener('change', function (e) {
        if (e.target.classList.contains('prune-pick')) refresh();
    });
    form.addEventListener('submit', function (e) {
        if (!window.confirm(confirmText.replace('{0}', ticked()))) e.preventDefault();
    });
    refresh();
})();
</script>
