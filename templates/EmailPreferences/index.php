<?php
/**
 * @var \App\View\AppView $this
 * @var string|null $address Null for a visitor the page does not know yet.
 * @var bool $isOut
 */
?>
<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
        <div class="card shadow-sm">
            <div class="card-header">
                <h1 class="h5 mb-0"><?= __('Newsletters and announcements') ?></h1>
            </div>
            <div class="card-body">
                <?php if ($address === null): ?>
                    <p><?= __('Type your email address. We send it a link to choose which emails it gets.') ?></p>
                    <?= $this->Form->create(null, ['url' => ['action' => 'index']]) ?>
                        <?= $this->Form->control('email', [
                            'type' => 'email', 'label' => __('Email'), 'required' => true, 'autocomplete' => 'email',
                        ]) ?>
                        <?= $this->Form->button(__('Send me the link'), ['class' => 'btn btn-primary']) ?>
                    <?= $this->Form->end() ?>
                <?php else: ?>
                    <p>
                        <?= $isOut
                            ? __('{0} does not get the club’s newsletters and announcements.', '<strong>' . h($address) . '</strong>')
                            : __('{0} gets the club’s newsletters and announcements.', '<strong>' . h($address) . '</strong>') ?>
                    </p>
                    <p class="text-muted small">
                        <?= __('Messages about you are always sent: your registrations, orders, payments and account.') ?>
                    </p>
                    <?= $this->Form->create(null) ?>
                        <?= $this->Form->hidden('newsletters', ['value' => $isOut ? '1' : '0']) ?>
                        <?= $this->Form->button(
                            $isOut ? __('Get them again') : __('Stop sending them'),
                            ['class' => 'btn btn-primary'],
                        ) ?>
                    <?= $this->Form->end() ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
