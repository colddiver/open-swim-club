<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\PaymentType[]|\Cake\Collection\CollectionInterface $paymentTypes
 */
$this->assign('title', __('Payment Types'));
$fields = [
    'name' => ['label' => __('Name'), 'hd' => true, 'link' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Payment Type'), '/admin/payment/payment-types/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('PaymentTypes', $fields, $paymentTypes, [
            'paginate'    => true,
            'search'      => 'name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
