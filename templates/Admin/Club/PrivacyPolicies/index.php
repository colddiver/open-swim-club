<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubPrivacyPolicy[]|\Cake\Collection\CollectionInterface $privacyPolicies
 */
$this->assign('title', __('Privacy Policies'));
$fields = [
    'id'      => ['label' => __('Version'), 'hd' => false],
    'created' => ['label' => __('Published'), 'hd' => false],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Version'), '/admin/club/privacy-policies/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubPrivacyPolicies', $fields, $privacyPolicies, [
            'paginate'    => true,
            'adminPrefix' => true,
            'actions'     => ['view', 'edit', 'delete'],
        ]) ?>
    </div>
</div>
