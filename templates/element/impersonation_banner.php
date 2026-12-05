<?php
/**
 * Shown on every page while a superuser is signed in as somebody else.
 *
 * It lives in both layouts on purpose. The admin panel is not where this gets used -- the
 * questions worth answering this way are about the member-facing site, which is the one screen
 * an admin-only banner would never appear on. Somebody wandering around as another member with
 * nothing to tell them so is how a support session turns into a support incident.
 *
 * @var \App\View\AppView $this
 */
if (!($isImpersonating ?? false)) {
    return;
}
$identity = $this->request->getAttribute('identity');
$asName = $identity?->get('full_name') ?: $identity?->get('email') ?: __('somebody else');
?>
<div class="bg-danger text-white py-2 px-3 d-flex align-items-center gap-3"
     style="position:fixed;top:0;left:0;right:0;z-index:9999;" role="status">
    <i class="bi bi-person-badge-fill fs-5" aria-hidden="true"></i>
    <span><?= __('Signed in as {0}', '<strong>' . h($asName) . '</strong>') ?></span>
    <?= $this->Form->create(null, [
        'url' => '/admin/impersonate/stop',
        'method' => 'post',
        'style' => 'margin:0',
        'class' => 'ms-auto',
    ]) ?>
    <?= $this->Form->button(__('Stop'), ['class' => 'btn btn-sm btn-light']) ?>
    <?= $this->Form->end() ?>
</div>
