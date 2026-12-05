<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetEventCombo $meetEventCombo
 */
$this->assign('title', hd($meetEventCombo->name));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/event-combos', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/meet/event-combos/edit/' . $meetEventCombo->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/meet/event-combos/delete/' . $meetEventCombo->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this combo?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Meet Event Combo Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4"><?= __('Meet') ?></dt>
                    <dd class="col-sm-8"><?= ($meetEventCombo->meet_session->meet ?? null)
                        ? $this->Html->link(hd($meetEventCombo->meet_session->meet->name ?? ''), '/admin/meet/meets/view/' . $meetEventCombo->meet_session->meet->id, ['escape' => false])
                        : '—' ?></dd>
                    <dt class="col-sm-4"><?= __('Name') ?></dt>
                    <dd class="col-sm-8"><?= hd($meetEventCombo->name) ?></dd>
                    <dt class="col-sm-4"><?= __('Description') ?></dt>
                    <dd class="col-sm-8"><?= hd($meetEventCombo->description ?? '—') ?></dd>
                    <dt class="col-sm-4"><?= __('Fee') ?></dt>
                    <dd class="col-sm-8"><?= $meetEventCombo->fee !== null ? h($meetEventCombo->fee) : '—' ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <?php if (!empty($meetEventCombo->meet_event_combo_items)): ?>
    <div class="col-md-7">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Combo Items') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Session Event') ?></th>
                            <th class="text-end"><?= __('Actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($meetEventCombo->meet_event_combo_items as $item): ?>
                        <tr>
                            <td><?= h($item->meet_session_event->name ?? '#' . $item->meet_session_event_id) ?></td>
                            <td class="text-end text-nowrap">
                                <?= $this->Html->link('<i class="bi bi-eye"></i>', '/admin/meet/event-combo-items/view/' . $item->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false, 'title' => __('View')]) ?>
                                <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/meet/event-combo-items/edit/' . $item->id, ['class' => 'btn btn-sm btn-outline-primary', 'escape' => false, 'title' => __('Edit')]) ?>
                                <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/meet/event-combo-items/delete/' . $item->id, ['class' => 'btn btn-sm btn-outline-danger', 'escape' => false, 'title' => __('Delete'), 'confirm' => __('Delete this combo item?')]) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
