<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubPracticeGroup[]|\Cake\Collection\CollectionInterface $practiceGroups
 */
$this->assign('title', __('Practice Groups'));
$fields = [
    'name'       => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'color'      => ['label' => __('Color'), 'format' => 'raw'],
    'sort_order' => ['label' => __('Sort Order')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Practice Group'), '/admin/club/practice-groups/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th><?= __('Name') ?></th>
                <th><?= __('Color') ?></th>
                <th><?= __('Sort Order') ?></th>
                <th class="text-end"><?= __('Actions') ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($practiceGroups as $practiceGroup): ?>
            <tr>
                <td><?= $this->Html->link(hd($practiceGroup->name ?? ''), '/admin/club/practice-groups/view/' . $practiceGroup->id, ['escapeTitle' => false]) ?></td>
                <td>
                    <?php if (!empty($practiceGroup->color)): ?>
                    <span style="display:inline-block;width:24px;height:24px;background:<?= h($practiceGroup->color) ?>;border-radius:4px;border:1px solid #ccc;" title="<?= h($practiceGroup->color) ?>"></span>
                    <small class="text-muted ms-1"><?= h($practiceGroup->color) ?></small>
                    <?php endif; ?>
                </td>
                <td><?= h($practiceGroup->sort_order) ?></td>
                <td class="text-end">
                    <?= $this->Html->link('<i class="bi bi-eye"></i>', '/admin/club/practice-groups/view/' . $practiceGroup->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('View')]) ?>
                    <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/club/practice-groups/edit/' . $practiceGroup->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Edit')]) ?>
                    <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/club/practice-groups/delete/' . $practiceGroup->id, ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this practice group?'), 'title' => __('Delete')]) ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div></div>
