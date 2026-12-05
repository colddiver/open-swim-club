<?php
/**
 * Everything that ever happened to one record.
 *
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\AuditLog> $entries
 * @var string $source
 * @var string $id
 * @var string $label
 */
$this->assign('title', __('Change History'));

$typeLabels = ['create' => __('Created'), 'update' => __('Updated'), 'delete' => __('Deleted')];
$typeBadge = ['create' => 'text-bg-success', 'update' => 'text-bg-info', 'delete' => 'text-bg-danger'];
$count = 0;
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0"><?= h($label) ?> <span class="text-muted">#<?= h($id) ?></span></h5>
    <?= $this->Html->link(__('All recent changes'), '/admin/audit-logs', ['class' => 'btn btn-sm btn-outline-secondary']) ?>
</div>

<?php foreach ($entries as $entry): $count++; ?>
    <?php $meta = $entry->metadata(); ?>
    <div class="card mb-3">
        <div class="card-header py-2 d-flex align-items-center flex-wrap gap-2">
            <span class="badge <?= $typeBadge[$entry->type] ?? 'text-bg-secondary' ?> fw-normal"><?= h($typeLabels[$entry->type] ?? $entry->type) ?></span>
            <span class="fw-semibold"><?= h($entry->created?->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]) ?? '') ?></span>
            <?php if ($entry->user_name): ?>
                <span class="text-muted"><?= __('by {0}', h($entry->user_name)) ?></span>
                <?php if (!empty($meta['impersonated_by'])): ?>
                    <span class="badge text-bg-warning fw-normal"><?= __('impersonated') ?></span>
                <?php endif; ?>
            <?php else: ?>
                <span class="text-muted"><?= __('Nobody signed in') ?></span>
            <?php endif; ?>
            <?php if (!empty($entry->ip)): ?>
                <span class="text-muted small ms-auto"><code><?= h($entry->ip) ?></code></span>
            <?php endif; ?>
        </div>
        <?php $fields = $entry->differences(); ?>
        <?php if ($fields): ?>
        <div class="table-responsive">
            <table class="table table-sm mb-0 small">
                <thead>
                    <tr>
                        <th style="width: 25%"><?= __('Field') ?></th>
                        <th style="width: 37%"><?= __('Before') ?></th>
                        <th style="width: 38%"><?= __('After') ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($fields as $f): ?>
                    <tr>
                        <td><code><?= h($f['field']) ?></code></td>
                        <td><?= $this->element('Admin/AuditLogs/value', ['value' => $f['old']]) ?></td>
                        <td><?= $this->element('Admin/AuditLogs/value', ['value' => $f['new']]) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php elseif ($entry->type === 'delete'): ?>
            <div class="card-body py-2 small text-muted"><?= __('The record was deleted.') ?></div>
        <?php endif; ?>
    </div>
<?php endforeach; ?>

<?php if ($count === 0): ?>
    <div class="alert alert-secondary"><?= __('No change has been recorded for this record.') ?></div>
<?php endif; ?>
