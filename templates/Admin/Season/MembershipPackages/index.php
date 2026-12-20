<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonMembershipPackage[]|\Cake\Collection\CollectionInterface $membershipPackages
 */
$this->assign('title', __('Membership Packages'));
$fields = [
    'labelled_name'        => ['label' => __('Name'), 'hd' => true, 'link' => true, 'sortable' => false],
    'season.name'          => ['label' => __('Season'), 'hd' => true, 'sortable' => false],
    'fee'                  => ['label' => __('Fee'), 'format' => 'currency'],
    'available_start_date' => ['label' => __('Available From')],
    'available_end_date'   => ['label' => __('Available To')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Package'), '/admin/season/membership-packages/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('SeasonMembershipPackages', $fields, $membershipPackages, [
            'paginate'    => true,
            'search'      => 'labelled_name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
