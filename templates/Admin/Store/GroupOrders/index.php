<?php

use App\Lib\LocalDate;

$this->assign('title', __('Group Orders'));
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Group Order'), '/admin/store/group-orders/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <table class="table table-sm mb-0">
        <thead class="table-light">
            <tr>
                <th><?= __('Meet') ?></th>
                <th><?= __('Deadline') ?></th>
                <th><?= __('Status') ?></th>
                <th><?= __('Created') ?></th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($storeGroupOrders as $go): ?>
            <tr>
                <td><?= h($go->meet?->name ?? '—') ?></td>
                <td><?= h(LocalDate::moment($go->deadline) ?: '—') ?></td>
                <td><?= h($go->store_order_status?->name ?? '—') ?></td>
                <td><?= h(LocalDate::day($go->created) ?: '—') ?></td>
                <td class="text-end text-nowrap">
                    <?= $this->Html->link('<i class="bi bi-eye"></i>', '/admin/store/group-orders/view/' . $go->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]) ?>
                    <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/store/group-orders/edit/' . $go->id, ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false]) ?>
                    <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/store/group-orders/delete/' . $go->id, ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this group order?')]) ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (count($storeGroupOrders) === 0): ?>
            <tr><td colspan="5" class="text-center text-muted py-3"><?= __('No group orders yet.') ?></td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div></div>
<div class="mt-3"><?= $this->element('paging') ?></div>
