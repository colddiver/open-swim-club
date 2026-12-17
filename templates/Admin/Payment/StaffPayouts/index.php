<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Payment[]|\Cake\Collection\CollectionInterface $payments
 */

use App\Lib\LocalDate;

$this->assign('title', __('Staff Payouts'));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-people"></i> ' . __('Unpaid Practices'), '/admin/payment/staff-payouts/unpaid', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Payee') ?></th>
                    <th><?= __('Handled by') ?></th>
                    <th><?= __('Transfer ID') ?></th>
                    <th><?= __('Amount') ?></th>
                    <th><?= __('Status') ?></th>
                    <th><?= __('Date') ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($payments) === 0): ?>
                <tr><td colspan="7" class="text-center text-muted py-4"><?= __('No payouts yet.') ?></td></tr>
                <?php endif; ?>
                <?php foreach ($payments as $payment): ?>
                <tr>
                    <td><?= h($payment->user->full_name ?? '—') ?></td>
                    <td><?= $this->element('admin/payment_provider_tag', ['provider' => $payment->provider]) ?></td>
                    <td><code><?= h($payment->provider_transfer_id ?? $payment->provider_transaction_id) ?></code></td>
                    <td>$<?= number_format((float)$payment->amount, 2) ?></td>
                    <td><span class="badge <?= $payment->status === 'pending' ? 'text-bg-warning' : 'text-bg-success' ?>"><?= h($payment->status) ?></span></td>
                    <td><?= LocalDate::day($payment->created) ?></td>
                    <td class="text-end">
                        <?= $this->Html->link(__('View'), '/admin/payment/staff-payouts/view/' . $payment->id, ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->List->paginationBar() ?>
