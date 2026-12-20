<?php
/**
 * A swimmer correcting the events the club entered for them, before paying.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var \Cake\Datasource\EntityInterface $swimmer
 * @var list<array{name: string, date: \Cake\I18n\Date|null, events: list<array{id: int, code: string, label: string, seed: int|null, chosen: bool, theirs: bool}>}> $sessions
 * @var array<int, array<string, string>>|null $typed
 * @var list<string> $problems
 * @var \Cake\I18n\DateTime|null $until
 * @var string $payUrl
 */
use App\Lib\LocalDate;

$this->assign('title', $title ?? '');
$name = trim($swimmer->get('first_name') . ' ' . $swimmer->get('last_name'));
?>
<div class="container py-5" style="max-width:760px">
    <h1 class="h3 fw-bold mb-1"><?= h(__('Correct the events of {0}', $name)) ?></h1>
    <p class="text-muted"><?= hd($meet->name ?? '') ?></p>

    <p>
        <?= __('Tick each event to swim and give its seed time (1:02.34, or 32.10; leave it blank or write NT for none). What you owe follows the events you keep.') ?>
        <?php if ($until !== null): ?>
        <?= h(__('You can change them until you pay, and no later than {0}.', LocalDate::moment($until))) ?>
        <?php else: ?>
        <?= __('You can change them until you pay.') ?>
        <?php endif; ?>
    </p>

    <?php if ($problems): ?>
    <div class="alert alert-danger" role="alert">
        <p class="mb-1 fw-semibold"><?= __('Nothing was saved.') ?></p>
        <ul class="mb-0">
            <?php foreach ($problems as $problem): ?>
            <li><?= h($problem) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <?= $this->Form->create(null, ['url' => $this->request->getPath()]) ?>
    <?= $this->element('meet_entries/events_form', compact('sessions', 'typed')) ?>
    <?= $this->Form->button(__('Save and go to payment'), ['class' => 'btn btn-primary']) ?>
    <?= $this->Html->link(__('Cancel'), $payUrl, ['class' => 'btn btn-link']) ?>
    <?= $this->Form->end() ?>
</div>
