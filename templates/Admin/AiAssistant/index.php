<?php
/**
 * The person's conversations with the assistant.
 *
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\AiConversation> $conversations
 * @var bool $enabled
 * @var bool|null $canAccessAdmin
 */
use App\Model\Table\AiConversationsTable;

$this->assign('title', $title ?? '');
?>
<?php if (empty($canAccessAdmin)): // The club site's layout prints no title of its own. ?>
<h1 class="h2 mb-3"><?= h($title ?? '') ?></h1>
<?php endif; ?>
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Ask the assistant') ?></div>
            <div class="card-body" style="min-height: 28rem">
                <?php if ($enabled): ?>
                <?= $this->element('ai_assistant/chat', ['id' => 'ai-assistant-page', 'listLink' => false]) ?>
                <?php else: ?>
                <p class="text-muted mb-0"><?= __('No model is connected for the assistant. Choose one in AI assistance.') ?>
                    <?= $this->Html->link(__('AI assistance'), ['prefix' => 'Admin', 'controller' => 'Ai', 'action' => 'index']) ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Earlier conversations') ?></div>
            <div class="list-group list-group-flush">
                <?php $any = false; ?>
                <?php foreach ($conversations as $conversation): $any = true; ?>
                <div class="list-group-item d-flex align-items-center gap-2">
                    <div class="flex-grow-1">
                        <?= $this->Html->link($conversation->title !== '' ? $conversation->title : __('(untitled)'), ['action' => 'view', $conversation->id]) ?>
                        <div class="small text-muted"><?= h($conversation->modified?->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT])) ?></div>
                    </div>
                    <?= $this->Form->postLink('<i class="bi bi-trash" aria-hidden="true"></i>', ['action' => 'delete', $conversation->id], [
                        'class' => 'btn btn-sm btn-outline-danger',
                        'escapeTitle' => false,
                        'title' => __('Delete'),
                        'confirm' => __('Delete this conversation?'),
                    ]) ?>
                </div>
                <?php endforeach; ?>
                <?php if (!$any): ?>
                <div class="list-group-item text-muted small"><?= __('None yet.') ?></div>
                <?php endif; ?>
            </div>
            <div class="card-footer small text-muted">
                <?= __('Conversations are deleted {0} days after their last question. Only you see yours.', AiConversationsTable::KEEP_DAYS) ?>
            </div>
        </div>
    </div>
</div>
