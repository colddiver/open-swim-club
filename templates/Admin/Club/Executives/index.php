<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubExecutive[]|\Cake\Collection\CollectionInterface $clubExecutives
 */
$this->assign('title', __('Club Executives'));
$fields = [
    'user.full_name'       => ['label' => __('Member'), 'hd' => true, 'sortable' => false],
    'club_executive_role.name' => ['label' => __('Role'), 'hd' => true, 'sortable' => false],
    'season.name'          => ['label' => __('Season'), 'hd' => true, 'sortable' => false],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Executive'), '/admin/club/executives/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubExecutives', $fields, $clubExecutives, [
            'paginate'    => true,
            'adminPrefix' => true,
            'actions'     => ['edit', 'delete'],
        ]) ?>
    </div>
</div>
