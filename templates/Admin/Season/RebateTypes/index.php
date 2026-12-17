<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonRebateType[]|\Cake\Collection\CollectionInterface $rebateTypes
 */
$this->assign('title', __('Rebate Types'));
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Rebate Type'), '/admin/season/rebate-types/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th><?= __('Description') ?></th>
                <th><?= __('Code') ?></th>
                <th><?= __('Amount') ?></th>
                <th><?= __('Percentage') ?></th>
                <th class="text-end"><?= __('Actions') ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rebateTypes as $rebateType): ?>
            <tr>
                <td><?= $this->Html->link(hd($rebateType->description ?? ''), '/admin/season/rebate-types/view/' . $rebateType->id, ['escapeTitle' => false]) ?></td>
                <td><code><?= h($rebateType->code) ?></code></td>
                <td><?= h($rebateType->amount) ?></td>
                <td>
                    <?php if ($rebateType->is_percentage): ?>
                    <span class="badge bg-info"><?= __('Percentage') ?></span>
                    <?php else: ?>
                    <span class="badge bg-secondary"><?= __('Fixed') ?></span>
                    <?php endif; ?>
                </td>
                <td class="text-end">
                    <?= $this->Html->link('<i class="bi bi-eye"></i>', '/admin/season/rebate-types/view/' . $rebateType->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('View')]) ?>
                    <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/season/rebate-types/edit/' . $rebateType->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Edit')]) ?>
                    <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/season/rebate-types/delete/' . $rebateType->id, ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this rebate type?'), 'title' => __('Delete')]) ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div></div>
