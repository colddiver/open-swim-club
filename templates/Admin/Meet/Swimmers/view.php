<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSwimmer $meetSwimmer
 * @var array<string, list<array{session: string, when: string, entries: list<array{code: string, label: string, time: string}>}>> $entered By registration id
 */

use App\Lib\LocalDate;
use App\Service\MeetEntries\EnteredEvents;

$this->assign('title', hd($meetSwimmer->first_name . ' ' . $meetSwimmer->last_name));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/meet/swimmers'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/meet/swimmers/edit/' . $meetSwimmer->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/meet/swimmers/delete/' . $meetSwimmer->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this swimmer registration?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Swimmer Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Meet') ?></dt>
                    <dd class="col-sm-7">
                        <?= $meetSwimmer->has('meet')
                            ? $this->Html->link(hd($meetSwimmer->meet->name), '/admin/meet/meets/view/' . $meetSwimmer->meet->id, ['escapeTitle' => false])
                            : '—' ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('First Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetSwimmer->first_name) ?></dd>
                    <dt class="col-sm-5"><?= __('Last Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetSwimmer->last_name) ?></dd>
                    <dt class="col-sm-5"><?= __('Date of Birth') ?></dt>
                    <dd class="col-sm-7"><?= h($meetSwimmer->date_of_birth ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Gender') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetSwimmer->swim_gender->name ?? $meetSwimmer->swim_gender_id ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Club') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetSwimmer->club_name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Club Code') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetSwimmer->club_code ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Email') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetSwimmer->email ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Registered') ?></dt>
                    <dd class="col-sm-7"><?= $meetSwimmer->created ? h(LocalDate::moment($meetSwimmer->created)) : '—' ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <?php foreach ($entered as $sessions): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Event Entries ({0})', EnteredEvents::count($sessions)) ?></div>
            <div class="card-body pb-0">
                <?= $this->element('meet_entries/events_list', compact('sessions')) ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
