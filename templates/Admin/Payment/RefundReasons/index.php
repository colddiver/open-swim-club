<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\PaymentRefundReason> $refundReasons
 * @var array<int, int> $usage
 */
$this->assign('title', __('Refund Reasons'));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted mb-0 small">
        <?= __('Why the club issued a refund. Stripe only accepts three reasons of its own, so each of these says which one to send with the card refund while the club’s wording is what the ledger keeps.') ?>
    </p>
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Reason'), '/admin/payment/refund-reasons/add', ['class' => 'btn btn-primary btn-sm ms-3 text-nowrap', 'escapeTitle' => false]) ?>
</div>

<div class="card">
    <div class="card-body p-0">
        <table class="table table-hover table-sm mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th><?= __('Name') ?></th>
                    <th><?= __('Code') ?></th>
                    <th><?= __('Sent to Stripe as') ?></th>
                    <th class="text-end"><?= __('Times used') ?></th>
                    <th><?= __('Offered') ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($refundReasons as $reason): ?>
                <tr>
                    <td>
                        <?= hd($reason->name ?? $reason->code) ?>
                        <?php if ($reason->is_system_type): ?>
                        <span class="badge text-bg-secondary ms-1" title="<?= __('Built in — used by name elsewhere in the app, so it cannot be deleted.') ?>"><?= __('built-in') ?></span>
                        <?php endif; ?>
                    </td>
                    <td><code class="small"><?= h($reason->code) ?></code></td>
                    <td class="small text-muted"><?= $reason->provider_reason ? h($reason->provider_reason) : __('nothing') ?></td>
                    <td class="text-end"><?= (int)($usage[$reason->id] ?? 0) ?></td>
                    <td>
                        <?= $reason->is_active
                            ? '<span class="badge text-bg-success">' . __('Yes') . '</span>'
                            : '<span class="badge text-bg-secondary">' . __('Hidden') . '</span>' ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?= $this->Html->link(__('Edit'), '/admin/payment/refund-reasons/edit/' . $reason->id, ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                        <?php if (!$reason->is_system_type && (int)($usage[$reason->id] ?? 0) === 0): ?>
                        <?= $this->Form->postLink(
                            '<i class="bi bi-trash"></i>',
                            '/admin/payment/refund-reasons/delete/' . $reason->id,
                            ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false,
                             'confirm' => __('Delete the “{0}” reason?', $reason->name ?? $reason->code)]
                        ) ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->element('paging') ?>
