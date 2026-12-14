<?php
/**
 * The assistant's side panel, opened by the button the layout puts in its header. Both layouts
 * include it: administrators work in the admin panel, coaches on the club site. Not on the
 * assistant's own pages, which hold the conversation in the page.
 *
 * @var \App\View\AppView $this
 * @var bool|null $assistantPanel  AppController: may this person use it, and is a model connected
 */
if (empty($assistantPanel) || $this->request->getParam('controller') === 'AiAssistant') {
    return;
}
?>
<div class="offcanvas offcanvas-end" tabindex="-1" id="ai-assistant-panel" aria-labelledby="ai-assistant-panel-title" style="width: min(34rem, 100vw)">
    <div class="offcanvas-header">
        <h2 class="offcanvas-title h5" id="ai-assistant-panel-title"><i class="bi bi-stars me-1" aria-hidden="true"></i><?= __('Assistant') ?></h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="<?= h(__('Close')) ?>"></button>
    </div>
    <div class="offcanvas-body">
        <?= $this->element('ai_assistant/chat', ['id' => 'ai-assistant-chat', 'remember' => true]) ?>
    </div>
</div>
