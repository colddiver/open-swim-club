<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSwimmer[]|\Cake\Collection\CollectionInterface $meetSwimmers
 */
$this->assign('title', __('Meet Swimmer Registrations'));
$fields = [
    'first_name'  => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'meet.name'   => ['label' => __('Meet'), 'hd' => true, 'sortable' => false],
    'club_name'   => ['label' => __('Club'), 'hd' => true],
    'created'     => ['label' => __('Registered')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Registration'), '/admin/meet/swimmers/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('MeetSwimmers', $fields, $meetSwimmers, [
            'paginate'    => true,
            'search'      => 'first_name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
