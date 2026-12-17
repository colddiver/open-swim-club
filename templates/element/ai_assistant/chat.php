<?php
/**
 * The assistant's conversation: the turns so far, and a box to ask. Used in the admin header's
 * panel (`remember`: it goes on with the last conversation of the browser tab) and on a
 * conversation's own page. The script is webroot/js/ai-assistant.js.
 *
 * @var \App\View\AppView $this
 * @var string $id
 * @var int|null $conversationId
 * @var list<array{role: string, html: string}>|null $turns  Already sanitised (AiAssistantController::turns())
 * @var bool|null $remember
 * @var bool|null $listLink  Whether to link to the list of conversations (not on that list itself)
 */
$turns ??= [];
$remember ??= false;
$listLink ??= true;
$config = [
    'askUrl' => $this->Url->build(['prefix' => false, 'plugin' => false, 'controller' => 'AiAssistant', 'action' => 'ask']),
    'historyUrl' => $this->Url->build(['prefix' => false, 'plugin' => false, 'controller' => 'AiAssistant', 'action' => 'history']),
    'csrf' => (string)$this->request->getAttribute('csrfToken'),
    'conversationId' => $conversationId ?? null,
    'remember' => $remember,
    'text' => [
        'thinking' => __('Looking it up…'),
        'failed' => __('The assistant could not be reached ({0}). Try again.'),
        'you' => __('You'),
        'assistant' => __('Assistant'),
    ],
];
?>
<div id="<?= h($id) ?>" class="ai-assistant d-flex flex-column h-100" data-ai-assistant="<?= h((string)json_encode($config)) ?>">
    <div class="flex-grow-1 overflow-auto mb-2" data-log aria-live="polite">
        <?php foreach ($turns as $turn): ?>
        <div class="ai-turn ai-turn-<?= h($turn['role']) ?> mb-3">
            <div class="small fw-semibold text-muted"><?= $turn['role'] === 'user' ? h(__('You')) : h(__('Assistant')) ?></div>
            <div class="ai-turn-body"><?= $turn['html'] ?></div>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="small text-muted mb-1 d-none" data-status role="status"></div>
    <?= $this->Form->create(null, ['url' => ['prefix' => false, 'plugin' => false, 'controller' => 'AiAssistant', 'action' => 'ask'], 'data-ask' => true]) ?>
    <?= $this->Form->control('question', [
        'type' => 'textarea',
        'rows' => 3,
        'label' => ['text' => __('Your question'), 'class' => 'visually-hidden'],
        'placeholder' => __('Ask about the club, or how to do something…'),
        'templates' => ['inputContainer' => '<div class="mb-2">{{content}}</div>'],
    ]) ?>
    <div class="d-flex align-items-center gap-2">
        <?= $this->Form->button('<i class="bi bi-send me-1" aria-hidden="true"></i>' . h(__('Ask')), ['class' => 'btn btn-primary btn-sm', 'escapeTitle' => false]) ?>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-new><?= __('New conversation') ?></button>
        <?php if ($listLink): ?>
        <?= $this->Html->link(__('Earlier conversations'), ['prefix' => false, 'plugin' => false, 'controller' => 'AiAssistant', 'action' => 'index'], ['class' => 'small ms-auto']) ?>
        <?php endif; ?>
    </div>
    <?= $this->Form->end() ?>
    <div class="form-text"><?= __('Answers come from the help pages and the club\'s figures, and are written by a model: check them before you rely on them. The assistant only reads; it changes nothing.') ?>
        <?= $this->Html->link(__('How this works'), ['prefix' => false, 'plugin' => false, 'controller' => 'Help', 'action' => 'view', 'ai-assistant']) ?></div>
</div>
<?= $this->Html->script('ai-assistant', ['block' => true, 'once' => true]) ?>
