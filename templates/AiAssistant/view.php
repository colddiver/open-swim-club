<?php
/**
 * One conversation with the assistant, to read and go on with.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\AiConversation $conversation
 * @var list<array{role: string, html: string}> $turns
 * @var bool $enabled
 */
$this->assign('title', $title ?? '');
?>
<p><?= $this->Html->link('<i class="bi bi-arrow-left me-1" aria-hidden="true"></i>' . h(__('Earlier conversations')), ['action' => 'index'], ['escapeTitle' => false]) ?></p>
<div class="card">
    <div class="card-body" style="min-height: 28rem">
        <?php if ($enabled): ?>
        <?= $this->element('ai_assistant/chat', ['id' => 'ai-assistant-page', 'conversationId' => $conversation->id, 'turns' => $turns]) ?>
        <?php else: ?>
        <?php foreach ($turns as $turn): ?>
        <div class="mb-3"><div class="small fw-semibold text-muted"><?= $turn['role'] === 'user' ? h(__('You')) : h(__('Assistant')) ?></div><?= $turn['html'] ?></div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
