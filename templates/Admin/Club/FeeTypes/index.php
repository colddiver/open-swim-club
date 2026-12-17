<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubFeeType[]|\Cake\Collection\CollectionInterface $feeTypes
 */
$this->assign('title', __('Fee Types'));
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Fee Type'), '/admin/club/fee-types/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th><?= __('Description') ?></th>
                <th><?= __('Code') ?></th>
                <th><?= __('Applies To') ?></th>
                <th><?= __('Gov. Body Fee') ?></th>
                <th class="text-end"><?= __('Actions') ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($feeTypes as $feeType): ?>
            <tr>
                <td><?= $this->Html->link(hd($feeType->description ?? ''), '/admin/club/fee-types/view/' . $feeType->id, ['escapeTitle' => false]) ?></td>
                <td><code><?= h($feeType->code) ?></code></td>
                <td><?= h($feeType->applies_to) ?></td>
                <td>
                    <?php if ($feeType->is_governing_body_fee): ?>
                    <span class="badge bg-info"><?= __('Yes') ?></span>
                    <?php else: ?>
                    <span class="badge bg-secondary"><?= __('No') ?></span>
                    <?php endif; ?>
                </td>
                <td class="text-end">
                    <?= $this->Html->link('<i class="bi bi-eye"></i>', '/admin/club/fee-types/view/' . $feeType->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('View')]) ?>
                    <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/club/fee-types/edit/' . $feeType->id, ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false, 'title' => __('Edit')]) ?>
                    <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/club/fee-types/delete/' . $feeType->id, ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this fee type?'), 'title' => __('Delete')]) ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div></div>
