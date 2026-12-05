<?php
/**
 * The two things a reader needs after the QR code itself: a way in without a camera, and warning
 * that the code on screen keeps changing, which otherwise reads as the app misbehaving.
 *
 * @var \App\View\AppView $this
 * @var string|null $secret
 */
$secret = $secret ?? null;
?>
<?php if (!empty($secret)): ?>
    <p class="text-center small text-muted mb-3">
        <?= __('No camera, or it will not scan? Choose to enter a key by hand in the app, and type this:') ?><br>
        <code class="user-select-all"><?= h($secret) ?></code>
    </p>
<?php endif; ?>
<p class="text-muted small mb-3">
    <?= __('The code changes every thirty seconds. That is normal — use whichever one the app is showing when you type it.') ?>
</p>
