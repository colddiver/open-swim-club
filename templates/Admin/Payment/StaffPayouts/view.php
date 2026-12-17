<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Payment $payment
 */

use App\Lib\LocalDate;

$this->assign('title', __('{0}: {1}', __('Staff Payout'), h($payment->user->full_name ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/payment/staff-payouts'), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?php if ($payment->status === 'pending'): ?>
<div class="alert alert-warning">
    <p><?= __('The payment provider did not answer, so it is not known whether this money was sent. Its practices count as paid until it is.') ?></p>
    <p><?= __('Finishing it asks the provider again. If the money went, that is recorded. If it did not, it is sent now. It cannot be sent twice.') ?></p>
    <?= $this->Form->postLink(__('Finish this payment'), '/admin/payment/staff-payouts/finish/' . $payment->id, ['class' => 'btn btn-warning']) ?>
</div>
<?php endif; ?>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Payout Summary') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Payee') ?></dt>
                    <dd class="col-sm-7"><?= h($payment->user->full_name ?? '—') ?></dd>

                    <dt class="col-sm-5"><?= __('Handled by') ?></dt>
                    <dd class="col-sm-7"><?= $this->element('admin/payment_provider_tag', ['provider' => $payment->provider]) ?></dd>

                    <dt class="col-sm-5"><?= __('Amount') ?></dt>
                    <dd class="col-sm-7">$<?= number_format((float)$payment->amount, 2) ?></dd>

                    <dt class="col-sm-5"><?= __('Status') ?></dt>
                    <dd class="col-sm-7"><span class="badge <?= $payment->status === 'pending' ? 'text-bg-warning' : 'text-bg-success' ?>"><?= h($payment->status) ?></span></dd>

                    <dt class="col-sm-5"><?= __('Transfer ID') ?></dt>
                    <dd class="col-sm-7"><code><?= h($payment->provider_transfer_id ?? $payment->provider_transaction_id) ?></code></dd>

                    <dt class="col-sm-5"><?= __('Payout account') ?></dt>
                    <dd class="col-sm-7"><code><?= h($payment->provider_payout_account_id) ?></code></dd>

                    <dt class="col-sm-5"><?= __('Date') ?></dt>
                    <dd class="col-sm-7"><?= LocalDate::moment($payment->created) ?></dd>

                    <?php if ($payment->notes): ?>
                    <dt class="col-sm-5"><?= __('Notes') ?></dt>
                    <dd class="col-sm-7"><?= h($payment->notes) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Practices Paid') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Model') ?></th>
                            <th><?= __('Record ID') ?></th>
                            <th><?= __('Amount') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payment->payment_items as $item): ?>
                        <tr>
                            <td><?= h($item->model) ?></td>
                            <td><code><?= h($item->foreign_key) ?></code></td>
                            <td>$<?= number_format((float)$item->amount, 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($payment->payment_items)): ?>
                        <tr><td colspan="3" class="text-muted text-center py-3"><?= __('No items.') ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
