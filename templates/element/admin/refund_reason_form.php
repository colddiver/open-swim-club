<?php
/**
 * Shared body of the add and edit forms.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\PaymentRefundReason $refundReason
 */
?>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Reason Details') ?></div>
            <div class="card-body">
                <?php if ($refundReason->is_system_type): ?>
                <p class="small text-muted">
                    <?= __('Code') ?>: <code><?= h($refundReason->code) ?></code><br>
                    <?= __('This reason is built in — other parts of the app look it up by this code, so it cannot be changed or deleted. Its name, wording and Stripe mapping are yours to edit.') ?>
                </p>
                <?php else: ?>
                <?= $this->Form->control('code', [
                    'label'     => __('Code'),
                    'required'  => true,
                    'maxlength' => 50,
                ]) ?>
                <div class="form-text mb-3"><?= __('Lower-case identifier, e.g. volunteer. Not shown to anyone.') ?></div>
                <?php endif; ?>

                <?= $this->Form->control('provider_reason', [
                    'type'    => 'select',
                    'options' => [
                        'requested_by_customer' => __('Requested by customer'),
                        'duplicate'             => __('Duplicate'),
                        'fraudulent'            => __('Fraudulent'),
                    ],
                    'empty' => __('-- Send no reason --'),
                    'label' => __('Sent to Stripe as'),
                    'required' => false,
                ]) ?>
                <div class="form-text mb-3"><?= __('Stripe accepts only these three. Pick the closest; the club’s own wording is kept separately. Most reasons are “requested by customer”.') ?></div>

                <?= $this->Form->control('sort_order', [
                    'type'  => 'number',
                    'label' => __('Sort order'),
                    'required' => false,
                ]) ?>
                <div class="form-text mb-3"><?= __('Lower numbers appear first in the picker.') ?></div>

                <?= $this->Form->control('is_active', [
                    'type'  => 'checkbox',
                    'label' => __('Offer this reason'),
                ]) ?>
                <div class="form-text"><?= __('Unticking hides it from the picker; refunds already using it keep it.') ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Labels') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'    => $refundReason,
                    'field'     => 'name',
                    'label'     => __('Name'),
                    'type'      => 'text',
                    'required'  => true,
                    'maxlength' => 100,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Reason') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/payment/refund-reasons', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
