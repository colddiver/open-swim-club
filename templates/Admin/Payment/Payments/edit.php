<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Payment $payment
 * @var array $paymentTypes
 * @var array $seasons
 * @var array $users
 * @var array $memberships
 * @var array $sales
 */
$this->assign('title', __('Edit Payment') . ' #' . $payment->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/payment/payments/view/' . $payment->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($payment, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Payment Details') ?></div>
            <div class="card-body">
                <?= $this->element('user_autocomplete', ['name' => 'user_id', 'users' => $users, 'selId' => $payment->user_id ?? '', 'label' => __('Payer'), 'required' => true]) ?>
                <?= $this->Form->control('payment_type_id', ['options' => $paymentTypes, 'empty' => __('-- Select Type --'), 'label' => __('Payment Type'), 'required' => true]) ?>
                <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'required' => true]) ?>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('amount', ['type' => 'number', 'label' => __('Amount ($)'), 'min' => 0, 'step' => '0.01', 'required' => true]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('fee', ['type' => 'number', 'label' => __('Fee ($)'), 'min' => 0, 'step' => '0.01']) ?>
                    </div>
                </div>
                <?= $this->Form->control('membership_id', ['options' => $memberships, 'empty' => __('-- None --'), 'label' => __('Membership (optional)')]) ?>
                <?= $this->Form->control('sale_id', ['options' => $sales, 'empty' => __('-- None --'), 'label' => __('Sale (optional)')]) ?>
                <?= $this->Form->control('notes', ['type' => 'textarea', 'rows' => 3]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/payment/payments/view/' . $payment->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->element('user_autocomplete_script', ['users' => $users]) ?>
<?= $this->Form->end() ?>
