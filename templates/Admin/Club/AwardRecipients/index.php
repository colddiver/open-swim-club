<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubAwardRecipient[]|\Cake\Collection\CollectionInterface $awardRecipients
 */
$this->assign('title', __('Award Recipients'));
$fields = [
    'user.full_name' => ['label' => __('Recipient'), 'hd' => true, 'link' => true, 'sortable' => false],
    'club_award.name'        => ['label' => __('Award'), 'hd' => true, 'sortable' => false],
    'season.name'       => ['label' => __('Season'), 'hd' => true, 'sortable' => false],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Recipient'), '/admin/club/award-recipients/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubAwardRecipients', $fields, $awardRecipients, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
