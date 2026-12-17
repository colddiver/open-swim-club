<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubLiabilityWaiver[]|\Cake\Collection\CollectionInterface $liabilityWaivers
 */

use App\Lib\LocalDate;

$this->assign('title', __('Liability Waivers'));
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Liability Waiver'), '/admin/club/liability-waivers/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th><?= __('ID') ?></th>
                <th><?= __('Created') ?></th>
                <th class="text-end"><?= __('Actions') ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($liabilityWaivers as $liabilityWaiver): ?>
            <tr>
                <td><?= $this->Html->link('#' . h($liabilityWaiver->id), '/admin/club/liability-waivers/view/' . $liabilityWaiver->id) ?></td>
                <td><?= h(LocalDate::day($liabilityWaiver->created)) ?></td>
                <td class="text-end">
                    <?= $this->Html->link('<i class="bi bi-eye"></i>', '/admin/club/liability-waivers/view/' . $liabilityWaiver->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('View')]) ?>
                    <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/club/liability-waivers/edit/' . $liabilityWaiver->id, ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false, 'title' => __('Edit')]) ?>
                    <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/club/liability-waivers/delete/' . $liabilityWaiver->id, ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this liability waiver?'), 'title' => __('Delete')]) ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div></div>
