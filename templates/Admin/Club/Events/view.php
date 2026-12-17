<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubEvent $event
 * @var list<\App\Model\Entity\EmailLog> $announcements Group emails that announced it, newest first.
 */
$this->assign('title', hd($event->name ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/events'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link(
            '<i class="bi bi-envelope"></i> ' . __('Email about this event'),
            ['prefix' => 'Admin/Email', 'controller' => 'Campaigns', 'action' => 'add', '?' => ['club_event_id' => $event->id]],
            ['class' => 'btn btn-outline-primary', 'escapeTitle' => false],
        ) ?>
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/club/events/edit/' . $event->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/club/events/delete/' . $event->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this event?')]) ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Event Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4"><?= __('Name') ?></dt>
                    <dd class="col-sm-8"><?= hd($event->name ?? '') ?></dd>
                    <dt class="col-sm-4"><?= __('Season') ?></dt>
                    <dd class="col-sm-8">
                        <?= $event->has('season')
                            ? $this->Html->link(hd($event->season->name), '/admin/season/seasons/view/' . $event->season->id, ['escapeTitle' => false])
                            : '—' ?>
                    </dd>
                    <dt class="col-sm-4"><?= __('Type') ?></dt>
                    <dd class="col-sm-8"><?= hd($event->club_event_type->name ?? '—') ?></dd>
                    <dt class="col-sm-4"><?= __('Date') ?></dt>
                    <dd class="col-sm-8"><?= h($event->date) ?></dd>
                    <dt class="col-sm-4"><?= __('Time') ?></dt>
                    <dd class="col-sm-8"><?= h($event->start_time) ?> – <?= h($event->end_time) ?></dd>
                    <dt class="col-sm-4"><?= __('Location') ?></dt>
                    <dd class="col-sm-8"><?= hd($event->place->name ?? ($event->legacy_location ?: '—')) ?></dd>
                    <?php if ($event->url): ?>
                    <dt class="col-sm-4"><?= __('URL') ?></dt>
                    <dd class="col-sm-8"><a href="<?= hd(\App\Lib\WebAddress::safe($event->url)) ?>" target="_blank"><?= hd($event->url) ?></a></dd>
                    <?php endif; ?>
                    <?php if ((float)$event->cost): ?>
                    <dt class="col-sm-4"><?= __('Cost') ?></dt>
                    <dd class="col-sm-8"><?= $this->Number->currency($event->cost) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Status & Flags') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-6"><?= __('Requires Travel') ?></dt>
                    <dd class="col-sm-6"><?= ($event->requires_travel ?? false) ? '<span class="badge text-bg-warning">' . __('Yes') . '</span>' : __('No') ?></dd>
                    <dt class="col-sm-6"><?= __('Tentative') ?></dt>
                    <dd class="col-sm-6"><?= ($event->is_tentative ?? false) ? '<span class="badge text-bg-warning">' . __('Yes') . '</span>' : __('No') ?></dd>
                    <dt class="col-sm-6"><?= __('Submitted') ?></dt>
                    <dd class="col-sm-6"><?= ($event->is_submitted ?? false) ? '<span class="badge text-bg-info">' . __('Yes') . '</span>' : __('No') ?></dd>
                    <dt class="col-sm-6"><?= __('Approved') ?></dt>
                    <dd class="col-sm-6"><?= ($event->is_approved ?? false) ? '<span class="badge text-bg-success">' . __('Yes') . '</span>' : __('No') ?></dd>
                    <?php if ($event->club_committee): ?>
                    <dt class="col-sm-6"><?= __('Committee') ?></dt>
                    <dd class="col-sm-6"><?= hd($event->club_committee->name) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>

    <?php if ($event->description): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->RichText->html($event->description) ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><i class="bi bi-envelope-check me-1"></i><?= __('Announced by email') ?></span>
                <?= $this->Html->link(__('How this works'), '/help/announcing-club-events', ['class' => 'ms-auto small']) ?>
            </div>
            <div class="card-body">
                <?php if (empty($announcements)): ?>
                    <p class="text-muted mb-0"><?= __('No group email has announced this event yet. Use Email about this event to write one from it, with the link members use to say they are coming.') ?></p>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                    <?php foreach ($announcements as $log): ?>
                        <li>
                            <?= $this->Html->link(h($log->subject), ['prefix' => 'Admin/Email', 'controller' => 'Logs', 'action' => 'view', $log->id], ['escapeTitle' => false]) ?>
                            <span class="text-muted">— <?= h($log->sent_at->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT])) ?>,
                            <?= __n('{0} recipient', '{0} recipients', (int)$log->sent_to_count, (int)$log->sent_to_count) ?></span>
                        </li>
                    <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if (!empty($locationEntity)): ?>
    <div class="col-12">
        <?= $this->element('location_map', ['location' => $locationEntity, 'zoom' => 15, 'height' => '300px']) ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($event->club_event_participants)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Participants ({0})', count($event->club_event_participants)) ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light"><tr>
                        <th><?= __('User') ?></th>
                        <th><?= __('Needs Transport') ?></th>
                        <th><?= __('Provides Transport') ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($event->club_event_participants as $ep): ?>
                    <tr>
                        <td><?= $ep->user ? h(trim($ep->user->first_name . ' ' . $ep->user->last_name)) : '—' ?></td>
                        <td><?= $ep->is_needing_transportation ? __('Yes') : __('No') ?></td>
                        <td><?= $ep->is_providing_transportation ? __('Yes') : __('No') ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
