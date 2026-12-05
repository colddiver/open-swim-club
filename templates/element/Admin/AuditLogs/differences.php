<?php
/**
 * A handful of field changes on one line each: field, before → after.
 *
 * @var \App\View\AppView $this
 * @var list<array{field: string, old: mixed, new: mixed}> $fields
 */
?>
<?php foreach ($fields as $f): ?>
    <div class="text-nowrap">
        <code><?= h($f['field']) ?></code>
        <?= $this->element('Admin/AuditLogs/value', ['value' => $f['old']]) ?>
        <span class="text-muted">→</span>
        <?= $this->element('Admin/AuditLogs/value', ['value' => $f['new']]) ?>
    </div>
<?php endforeach; ?>
