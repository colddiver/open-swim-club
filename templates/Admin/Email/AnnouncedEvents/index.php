<?php
/**
 * @var \App\View\AppView $this
 * @var list<array<string, mixed>> $announced
 * @var bool $canScan
 * @var int $unread
 */
$this->assign('title', __('Announced but not in the calendar'));
?>
<div class="card">
    <div class="card-header d-flex align-items-center">
        <span><?= __('Club events and extra practices group emails announced, and the calendar does not have') ?></span>
        <?= $this->Html->link(__('How this works'), '/help/announcing-club-events', ['class' => 'ms-auto small', 'target' => '_blank']) ?>
    </div>
    <div class="card-body">
        <p class="text-body-secondary small">
            <?= __('An event that is only in an email is missing from the calendar, its page (where members say they are coming) and the next newsletter. Create each one, even after the day, so the club keeps the record; or say which event it is, or dismiss it.') ?>
            <?= __('An extra practice that is only in an email has no attendance and is missing from the swimmers\' schedule: add it to the practices the same way.') ?>
        </p>
        <?php if ($canScan): ?>
        <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
            <?= $this->Form->postLink(
                '<i class="bi bi-search me-1" aria-hidden="true"></i>' . h(__('Read sent emails')),
                ['action' => 'scan'],
                ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false],
            ) ?>
            <span class="small text-body-secondary">
                <?php // Zero has its own sentence: French reads 0 as singular. ?>
                <?= h($unread === 0
                    ? __('Every sent email from the last six months has been read.')
                    : __n(
                        'One sent email from the last six months has not been read yet.',
                        '{0} sent emails from the last six months have not been read yet.',
                        $unread,
                        $unread,
                    )) ?>
            </span>
        </div>
        <?php endif; ?>
        <?php if ($announced === []): ?>
        <p class="mb-0"><?= __('Nothing is waiting: every club event and extra practice an email announced is in the calendar or has been decided.') ?></p>
        <?php else: ?>
        <?= $this->element('announced_events', ['announced' => $announced]) ?>
        <?php endif; ?>
    </div>
</div>
