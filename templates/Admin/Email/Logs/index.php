<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\EmailLog[] $logs
 * @var array $groups
 * @var string|null $groupFilter
 * @var string|null $dateFrom
 * @var string|null $dateTo
 */

use App\Lib\LocalDate;

$this->assign('title', __('Email Log'));

$statusBadge = function (string $status): string {
    return match ($status) {
        'sent'    => '<span class="badge text-bg-success">'  . __('Sent')    . '</span>',
        'partial' => '<span class="badge text-bg-warning">'  . __('Partial') . '</span>',
        'failed'  => '<span class="badge text-bg-danger">'   . __('Failed')  . '</span>',
        default   => '<span class="badge text-bg-secondary">' . h($status) . '</span>',
    };
};
?>

<!-- Filters -->
<form class="row g-2 mb-3 align-items-end" method="get">
    <div class="col-sm-3">
        <label class="form-label small" for="group"><?= __('Group') ?></label>
        <select id="group" name="group" class="form-select form-select-sm">
            <option value=""><?= __('All groups') ?></option>
            <?php foreach ($groups as $key => $label): ?>
            <option value="<?= h($key) ?>" <?= $groupFilter === $key ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-sm-2">
        <label class="form-label small" for="date_from"><?= __('From') ?></label>
        <input id="date_from" type="date" name="date_from" class="form-control form-control-sm" value="<?= h($dateFrom ?? '') ?>">
    </div>
    <div class="col-sm-2">
        <label class="form-label small" for="date_to"><?= __('To') ?></label>
        <input id="date_to" type="date" name="date_to" class="form-control form-control-sm" value="<?= h($dateTo ?? '') ?>">
    </div>
    <div class="col-auto">
        <button type="submit" class="btn btn-outline-secondary btn-sm"><?= __('Filter') ?></button>
        <a href="?" class="btn btn-link btn-sm"><?= __('Clear') ?></a>
    </div>
    <div class="col-auto ms-auto d-flex gap-2">
        <?php if (\App\Service\Ai\AiSettings::load()->isEnabled('extraction')): ?>
        <?= $this->Html->link(
            '<i class="bi bi-calendar-x me-1"></i>' . h(__('Announced but not in the calendar')),
            ['prefix' => 'Admin/Email', 'controller' => 'AnnouncedEvents', 'action' => 'index'],
            ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]
        ) ?>
        <?php endif; ?>
        <?= $this->Html->link(
            '<i class="bi bi-send me-1"></i>' . __('Send Email'),
            ['prefix' => 'Admin/Email', 'controller' => 'Campaigns', 'action' => 'add'],
            ['class' => 'btn btn-primary btn-sm', 'escapeTitle' => false]
        ) ?>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Sent At') ?></th>
                    <th><?= __('Subject') ?></th>
                    <th><?= __('Group') ?></th>
                    <th class="text-center"><?= __('Count') ?></th>
                    <th class="text-center"><?= __('Status') ?></th>
                    <th><?= __('Sent By') ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($logs as $log): ?>
            <tr>
                <td class="text-nowrap"><?= h(LocalDate::moment($log->sent_at)) ?></td>
                <td><?= h($log->subject) ?></td>
                <td><?= h(\App\Service\Email\RecipientGroups::describe($log->recipient_group)) ?></td>
                <td class="text-center"><?= h($log->sent_to_count) ?></td>
                <td class="text-center"><?= $statusBadge($log->status) ?></td>
                <td class="text-nowrap">
                    <?= $log->has('sent_by_user')
                        ? h(($log->sent_by_user->first_name ?? '') . ' ' . ($log->sent_by_user->last_name ?? ''))
                        : h($log->sent_by)
                    ?>
                </td>
                <td>
                    <?= $this->Html->link(
                        '<i class="bi bi-eye"></i>',
                        ['action' => 'view', $log->id],
                        ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('View')]
                    ) ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (count($logs) === 0): ?>
            <tr><td colspan="7" class="text-center text-muted py-4"><?= __('No emails logged yet.') ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?= $this->element('paging') ?>
