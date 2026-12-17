<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubEventType $eventType
 */
$this->assign('title', hd($eventType->name ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/event-types'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/club/event-types/edit/' . $eventType->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/club/event-types/delete/' . $eventType->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this event type?')]) ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-4">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Event Type') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($eventType->name ?? '') ?></dd>
                    <dt class="col-sm-5"><?= __('Icon') ?></dt>
                    <dd class="col-sm-7">
                        <?php if ($eventType->icon): ?>
                        <i class="bi bi-<?= h($eventType->icon) ?>" style="font-size:1.4rem"></i>
                        <code class="ms-2 small"><?= h($eventType->icon) ?></code>
                        <?php else: ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </dd>
                </dl>
            </div>
        </div>
    </div>

    <?php if (!empty($eventType->club_events)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Events ({0})', count($eventType->club_events)) ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light"><tr>
                        <th><?= __('Name') ?></th>
                        <th><?= __('Date') ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($eventType->club_events as $ev): ?>
                    <tr>
                        <td><?= $this->Html->link(hd($ev->name ?? ''), '/admin/club/events/view/' . $ev->id, ['escapeTitle' => false]) ?></td>
                        <td><?= h($ev->date?->i18nFormat(\IntlDateFormatter::MEDIUM)) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
