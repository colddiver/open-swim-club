<?php
/**
 * Admin › Site › Change History.
 *
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\AuditLog> $entries
 * @var int $total
 * @var int $page
 * @var int $pageSize
 * @var int $days
 * @var list<int> $windows
 * @var string $source
 * @var string $userId
 * @var string $type
 * @var string $key
 * @var array{create: int, update: int, delete: int} $byType
 * @var array<string, string> $people
 * @var array<string, string> $sourceOptions
 */

use App\Service\AuditSourceLabels;

$this->assign('title', __('Change History'));

$windowLabels = [
    1 => __('Last 24 hours'),
    7 => __('Last 7 days'),
    30 => __('Last 30 days'),
    90 => __('Last 90 days'),
    365 => __('Last year'),
];
$typeLabels = ['create' => __('Created'), 'update' => __('Updated'), 'delete' => __('Deleted')];
$typeBadge = ['create' => 'text-bg-success', 'update' => 'text-bg-info', 'delete' => 'text-bg-danger'];
$pages = max(1, (int)ceil($total / $pageSize));
$query = array_filter(compact('days', 'source', 'type', 'key') + ['user' => $userId], fn($v) => $v !== '' && $v !== null);
$pageUrl = fn(int $p): string => $this->Url->build('/admin/audit-logs?' . http_build_query($query + ['page' => $p]));
?>
<p class="text-muted">
    <?= __('Every change made through the site, with the values before and after. Bulk imports and command-line work are not recorded; credentials are recorded as changed, never as values.') ?>
    <?= $this->Html->link(__('How to read this'), '/help/change-history') ?>
</p>

<div class="row g-3 mb-3">
    <?php
    $cards = [
        [__('Changes'), array_sum($byType), 'bi-clock-history', ''],
        [__('Created'), $byType['create'], 'bi-plus-circle', 'text-success'],
        [__('Updated'), $byType['update'], 'bi-pencil', 'text-info'],
        [__('Deleted'), $byType['delete'], 'bi-trash', 'text-danger'],
        [__('People'), count($people), 'bi-people', ''],
    ];
    foreach ($cards as [$label, $value, $icon, $colour]): ?>
    <div class="col-6 col-md">
        <div class="card h-100">
            <div class="card-body py-2 d-flex align-items-center gap-3">
                <i class="bi <?= $icon ?> fs-3 <?= $colour ?>" aria-hidden="true"></i>
                <div>
                    <div class="fs-4 fw-semibold lh-1"><?= $this->Number->format($value) ?></div>
                    <div class="small text-muted"><?= h($label) ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="card mb-3">
    <div class="card-body py-2">
        <?= $this->Form->create(null, ['type' => 'get', 'class' => 'row g-2 align-items-end']) ?>
            <div class="col-6 col-md-2">
                <?= $this->Form->control('days', [
                    'label' => __('Window'), 'options' => $windowLabels, 'value' => $days,
                ]) ?>
            </div>
            <div class="col-6 col-md-3">
                <?= $this->Form->control('source', [
                    'label' => __('Table'), 'options' => $sourceOptions, 'value' => $source, 'empty' => __('Any table'),
                ]) ?>
            </div>
            <div class="col-6 col-md-3">
                <?= $this->Form->control('user', [
                    'label' => __('Person'), 'options' => $people, 'value' => $userId, 'empty' => __('Anyone'),
                ]) ?>
            </div>
            <div class="col-6 col-md-2">
                <?= $this->Form->control('type', [
                    'label' => __('Change'), 'options' => $typeLabels, 'value' => $type, 'empty' => __('Any change'),
                ]) ?>
            </div>
            <div class="col-8 col-md-1">
                <?= $this->Form->control('key', [
                    'label' => __('Record'), 'value' => $key, 'placeholder' => __('id'),
                ]) ?>
            </div>
            <div class="col-4 col-md-1">
                <?= $this->Form->button(__('Show'), ['class' => 'btn btn-primary w-100 mb-3']) ?>
            </div>
        <?= $this->Form->end() ?>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex align-items-center">
        <span>
            <?= __('{0} changes', $this->Number->format($total)) ?>
            <?php if ($pages > 1): ?>
                <span class="text-muted small ms-1"><?= __('page {0} of {1}', $page, $pages) ?></span>
            <?php endif; ?>
        </span>
        <?php if ($pages > 1): ?>
        <div class="btn-group btn-group-sm ms-auto">
            <?= $this->Html->link(__('Newer'), $pageUrl($page - 1), [
                'class' => 'btn btn-outline-secondary' . ($page <= 1 ? ' disabled' : ''),
            ]) ?>
            <?= $this->Html->link(__('Older'), $pageUrl($page + 1), [
                'class' => 'btn btn-outline-secondary' . ($page >= $pages ? ' disabled' : ''),
            ]) ?>
        </div>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th><?= __('When') ?></th>
                    <th><?= __('Who') ?></th>
                    <th><?= __('What') ?></th>
                    <th><?= __('Changes') ?></th>
                    <th class="text-end"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($entries as $entry): ?>
                <?php
                $meta = $entry->metadata();
                $fields = $entry->differences();
                $shown = array_slice($fields, 0, 3);
                $more = count($fields) - count($shown);
                ?>
                <tr>
                    <td class="text-nowrap small">
                        <?= h($entry->created?->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]) ?? '') ?>
                    </td>
                    <td class="small">
                        <?php if ($entry->user_name): ?>
                            <?= h($entry->user_name) ?>
                            <?php if (!empty($meta['impersonated_by'])): ?>
                                <span class="badge text-bg-warning fw-normal ms-1" title="<?= h(__('An administrator was signed in as this person')) ?>"><?= __('impersonated') ?></span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-muted"><?= __('Nobody signed in') ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <span class="badge <?= $typeBadge[$entry->type] ?? 'text-bg-secondary' ?> fw-normal"><?= h($typeLabels[$entry->type] ?? $entry->type) ?></span>
                        <?= h(AuditSourceLabels::of($entry->source)) ?>
                        <span class="text-muted">#<?= h((string)$entry->primary_key) ?></span>
                    </td>
                    <td class="small">
                        <?= $this->element('Admin/AuditLogs/differences', ['fields' => $shown]) ?>
                        <?php if ($more > 0): ?>
                            <span class="text-muted"><?= __('and {0} more', $more) ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?= $this->Html->link(
                            __('History'),
                            '/admin/audit-logs/record/' . $entry->source . '/' . rawurlencode((string)$entry->primary_key),
                            ['class' => 'btn btn-sm btn-outline-secondary']
                        ) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($total === 0): ?>
                <tr><td colspan="5" class="text-muted text-center py-4"><?= __('Nothing was changed in this window.') ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
