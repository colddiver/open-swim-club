<?php
/**
 * Configuration gaps that would otherwise fail silently.
 *
 * Deliberately not dismissible: each one means a feature is discarding input, and a
 * banner that can be waved away is one that gets waved away. It disappears when the
 * setting is in place.
 *
 * @var \App\View\AppView $this
 * @var array<int, array{id: string, title: string, detail: string, url: string, action: string}> $issues
 */
if (empty($issues)) {
    return;
}
?>
<?php foreach ($issues as $issue): ?>
<?php if ($this->request->getPath() === $issue['url']) {
    continue; // On the screen it points to, the screen says it better.
} ?>
<div class="alert alert-warning d-flex align-items-start gap-3 flex-wrap" role="alert"
     data-setup-issue="<?= h($issue['id']) ?>">
    <i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0" aria-hidden="true"></i>
    <div class="flex-grow-1" style="min-width: 16rem">
        <div class="fw-semibold"><?= hd($issue['title']) ?></div>
        <div class="small"><?= hd($issue['detail']) ?></div>
    </div>
    <?= $this->Html->link(
        hd($issue['action']),
        $issue['url'],
        ['class' => 'btn btn-sm btn-warning flex-shrink-0 align-self-center', 'escapeTitle' => false]
    ) ?>
</div>
<?php endforeach; ?>
