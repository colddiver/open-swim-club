<?php
/**
 * Enter a meet in a hurry, from the host's package alone.
 *
 * @var \App\View\AppView $this
 */
$this->assign('title', $title ?? '');
?>
<div class="row">
    <div class="col-lg-8">
        <p class="text-muted">
            <?= __('For a meet the club has to enter soon and never set up, or set up without the host’s events. Choose the package, and the next page offers the meet already here on its dates, or makes a new one from the file. Either way you land on its entry file.') ?>
            <?= $this->Html->link(__('How entry files work'), ['prefix' => false, 'plugin' => null, 'controller' => 'Help', 'action' => 'view', 'meet-entry-files']) ?>
        </p>
        <div class="alert alert-warning small">
            <i class="bi bi-cash-coin me-1" aria-hidden="true"></i>
            <?= __('In a hurry, the club often enters swimmers before they have paid. Once the entry file is submitted, the club owes the host for each of them whether they pay or not. Entry Files shows who still owes before you download the file.') ?>
        </div>
        <div class="card">
            <div class="card-header fw-semibold"><?= __('The host’s meet package') ?></div>
            <div class="card-body">
                <p class="small mb-2">
                    <?= __('As you downloaded it: the zip, or the file ending in .ev3 or .hyv (some browsers add .txt). Only the events file and the meet’s document are kept from it.') ?>
                </p>
                <?= $this->Form->create(null, ['url' => ['action' => 'start'], 'type' => 'file']) ?>
                <div class="row g-2 align-items-end">
                    <div class="col-sm-8">
                        <?= $this->Form->control('meet_package', [
                            'type' => 'file',
                            'label' => __('Meet package'),
                            'accept' => '.zip,.ev3,.hyv,.txt',
                            'required' => true,
                        ]) ?>
                    </div>
                    <div class="col-sm-4">
                        <?= $this->Form->button(__('Read the package'), ['class' => 'btn btn-primary mb-3']) ?>
                    </div>
                </div>
                <?= $this->Form->end() ?>
            </div>
        </div>
    </div>
</div>
