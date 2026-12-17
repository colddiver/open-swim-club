<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\EmailTemplate[] $templates
 */
$this->assign('title', __('Email Templates'));

$categoryLabels = [
    'system'     => ['label' => __('System / Transactional'), 'class' => 'text-bg-secondary'],
    'group'      => ['label' => __('Group Broadcast'),        'class' => 'text-bg-primary'],
    'newsletter' => ['label' => __('Newsletter'),             'class' => 'text-bg-info'],
];
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div></div>
    <?= $this->Html->link(
        '<i class="bi bi-plus-lg me-1"></i>' . __('New Template'),
        ['action' => 'add'],
        ['class' => 'btn btn-primary btn-sm', 'escapeTitle' => false]
    ) ?>
</div>

<?php
$grouped = [];
foreach ($templates as $t) {
    $grouped[$t->category][] = $t;
}
?>

<?php foreach ($grouped as $cat => $items): ?>
<div class="card mb-4">
    <div class="card-header fw-semibold">
        <span class="badge <?= $categoryLabels[$cat]['class'] ?? 'text-bg-secondary' ?> me-2">
            <?= $categoryLabels[$cat]['label'] ?? h($cat) ?>
        </span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Name') ?></th>
                    <th><?= __('Slug') ?></th>
                    <th class="text-center"><?= __('Active') ?></th>
                    <th class="text-end"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $template): ?>
            <tr>
                <td><?= h($template->name) ?></td>
                <td><code><?= h($template->slug) ?></code></td>
                <td class="text-center">
                    <?= $template->is_active
                        ? '<span class="badge text-bg-success">' . __('Yes') . '</span>'
                        : '<span class="badge text-bg-secondary">' . __('No') . '</span>'
                    ?>
                </td>
                <td class="text-end">
                    <?= $this->Html->link(
                        '<i class="bi bi-pencil"></i>',
                        ['action' => 'edit', $template->id],
                        ['class' => 'btn btn-sm btn-outline-primary me-1', 'escapeTitle' => false, 'title' => __('Edit')]
                    ) ?>
                    <?= $this->Form->postLink(
                        '<i class="bi bi-trash"></i>',
                        ['action' => 'delete', $template->id],
                        ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false,
                         'confirm' => __('Delete template "{0}"?', $template->name)]
                    ) ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>

<?php if (empty($templates->toArray())): ?>
<div class="text-muted text-center py-5">
    <i class="bi bi-envelope fs-1 d-block mb-2"></i>
    <?= __('No templates yet.') ?>
    <?= $this->Html->link(__('Create the first one.'), ['action' => 'add']) ?>
</div>
<?php endif; ?>
