<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Payment[]|\Cake\Collection\CollectionInterface $payments
 */
$this->assign('title', __('Payments'));
$fields = [
    'user.full_name'   => ['label' => __('Payer'), 'hd' => true, 'sortable' => false, 'link' => true],
    'provider'            => ['label' => __('Handled by'), 'format' => 'provider'],
    'payment_type.name'   => ['label' => __('Type'), 'hd' => true, 'sortable' => false],
    'season.name'         => ['label' => __('Season'), 'hd' => true, 'sortable' => false],
    'amount'              => ['label' => __('Amount'), 'format' => 'currency'],
    'fee'                 => ['label' => __('Fee'), 'format' => 'currency'],
    'created'             => ['label' => __('Date')],
];
?>
<div class="d-flex justify-content-end gap-2 mb-3">
    <?php /* The fee sweep lives here rather than in the menu: it is something you do while looking
             at the payments, not a place you set out for. */ ?>
    <?= $this->Html->link(
        '<i class="bi bi-calculator me-1"></i>' . __('Reconcile fees'),
        '/admin/payment/payments/reconcile-fees',
        ['class' => 'btn btn-outline-secondary', 'escape' => false],
    ) ?>
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Payment'), '/admin/payment/payments/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('Payments', $fields, $payments, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
