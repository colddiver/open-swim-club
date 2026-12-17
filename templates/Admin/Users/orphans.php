<?php
/**
 * Records that still name a deleted account, and the clean-up offered for each kind.
 *
 * One line per column, not per row: there can be thousands of rows, and the decision is about the
 * kind of record, not the individual one. What each action does is said on the line, because
 * "clean up" means three different things here.
 *
 * @var \App\View\AppView $this
 * @var list<array{key: string, table: string, column: string, action: string, rows: int, accounts: int, actionable: int}> $found
 * @var array<string,string> $contentLabels
 */
use App\Service\OrphanedUserReferences as Orphans;

$this->assign('title', __('Records of deleted accounts'));

$actions = [
    Orphans::CLEAR  => ['badge' => 'text-bg-info', 'label' => __('Clear the reference'), 'note' => __('The record stays; it no longer names anybody.')],
    Orphans::DELETE => ['badge' => 'text-bg-danger', 'label' => __('Delete'), 'note' => __('Only meant something for the person.')],
    Orphans::DRAFTS => ['badge' => 'text-bg-danger', 'label' => __('Delete the unfinished ones'), 'note' => __('Registrations never paid or completed go; any other is kept.')],
    Orphans::KEEP   => ['badge' => 'text-bg-secondary', 'label' => __('Kept'), 'note' => __('Money, history or a club record: change it from its own screen if it needs changing.')],
];

$stamps = [
    'created_by' => __('who created it'),
    'modified_by' => __('who last changed it'),
    'sent_by' => __('who sent it'),
    'changed_by' => __('who changed it'),
    'fulfilled_by' => __('who fulfilled it'),
];

$describe = function (array $row) use ($contentLabels, $stamps): string {
    $what = $contentLabels[$row['table']] ?? null;
    $column = $stamps[$row['column']] ?? null;
    $code = '<code class="small">' . h($row['key']) . '</code>';
    if ($column !== null) {
        return h(__('{0}: {1}', $what ?? $row['table'], $column)) . '<br>' . $code;
    }

    return ($what !== null ? h($what) . '<br>' : '') . $code;
};

$actionable = array_values(array_filter($found, fn($r) => $r['actionable'] > 0));
$kept = array_values(array_filter($found, fn($r) => $r['actionable'] < $r['rows']));
?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <p class="text-muted small mb-0 flex-grow-1" style="max-width:60rem">
        <?= __('Deleting an account leaves the records it touched pointing at somebody who no longer exists. Each line below is one kind of record that does. Nothing changes until you tick it and press the button, and what is money or history is listed but never touched.') ?>
    </p>
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left me-1"></i>' . __('Users'),
        ['action' => 'index'],
        ['class' => 'btn btn-outline-secondary ms-auto', 'escapeTitle' => false],
    ) ?>
</div>

<?php if (!$found): ?>
<div class="alert alert-success">
    <i class="bi bi-check-circle me-1" aria-hidden="true"></i>
    <?= __('Nothing in the database names a deleted account.') ?>
</div>
<?php endif; ?>

<?php if ($actionable): ?>
<?= $this->Form->create(null, ['id' => 'orphans-form']) ?>
<?php $this->Form->unlockField('columns'); ?>
<div class="card mb-4">
    <div class="card-header d-flex align-items-center">
        <span class="card-title"><?= __('Can be cleaned up') ?></span>
        <div class="form-check ms-auto mb-0">
            <input class="form-check-input" type="checkbox" id="orphans-all" checked>
            <label class="form-check-label" for="orphans-all"><?= __('Select all') ?></label>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col" style="width:2.5rem"><span class="visually-hidden"><?= __('Clean up') ?></span></th>
                    <th scope="col"><?= __('Record') ?></th>
                    <th scope="col" class="text-end"><?= __('Number of records') ?></th>
                    <th scope="col" class="text-end"><?= __('Deleted accounts') ?></th>
                    <th scope="col"><?= __('What happens') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($actionable as $row): ?>
                <?php $a = $actions[$row['action']]; ?>
                <tr>
                    <td>
                        <input class="form-check-input orphans-pick" type="checkbox" name="columns[]"
                               value="<?= h($row['key']) ?>" checked aria-label="<?= h(__('Clean up {0}', $row['key'])) ?>">
                    </td>
                    <td><?= $describe($row) ?></td>
                    <td class="text-end"><?= $this->Number->format($row['actionable']) ?></td>
                    <td class="text-end"><?= $this->Number->format($row['accounts']) ?></td>
                    <td>
                        <span class="badge <?= $a['badge'] ?>"><?= h($a['label']) ?></span>
                        <span class="small text-muted d-block"><?= h($a['note']) ?></span>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
    <div class="card-footer d-flex">
        <?= $this->Form->button(
            '<i class="bi bi-eraser me-1"></i>' . __('Clean up the ticked records'),
            ['class' => 'btn btn-danger ms-auto', 'escapeTitle' => false, 'id' => 'orphans-submit'],
        ) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?php endif; ?>

<?php if ($kept): ?>
<div class="card mb-4">
    <div class="card-header">
        <span class="card-title"><?= __('Kept') ?></span>
    </div>
    <div class="card-body p-0">
        <p class="text-muted small px-3 pt-3"><?= h($actions[Orphans::KEEP]['note']) ?></p>
        <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col"><?= __('Record') ?></th>
                    <th scope="col" class="text-end"><?= __('Number of records') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($kept as $row): ?>
                <tr>
                    <td><?= $describe($row) ?></td>
                    <td class="text-end"><?= $this->Number->format($row['rows'] - $row['actionable']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    const form = document.getElementById('orphans-form');
    if (!form) return;
    const all = document.getElementById('orphans-all');
    const submit = document.getElementById('orphans-submit');
    const picks = () => form.querySelectorAll('.orphans-pick');
    const refresh = () => {
        submit.disabled = form.querySelectorAll('.orphans-pick:checked').length === 0;
    };
    all.addEventListener('change', function () {
        picks().forEach(function (box) { box.checked = all.checked; });
        refresh();
    });
    form.addEventListener('change', function (e) {
        if (e.target.classList.contains('orphans-pick')) refresh();
    });
    form.addEventListener('submit', function (e) {
        if (!window.confirm(<?= json_encode(__('Clean up the ticked records? This cannot be undone.')) ?>)) e.preventDefault();
    });
})();
</script>
