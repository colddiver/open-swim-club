<?php
/**
 * What a test meet is, and the way to end the test. Shown on the meet's admin pages.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 */
if (!$meet->is_test) {
    return;
}
?>
<div class="alert alert-warning d-flex align-items-start gap-3">
    <i class="bi bi-cone-striped fs-4" aria-hidden="true"></i>
    <div class="flex-grow-1">
        <strong><?= __('This is a test meet.') ?></strong>
        <?= __('Only the club’s executives see it on the home page and can register for it. Its card payments go to the card processor’s sandbox (test card 4242 4242 4242 4242), its emails say [TEST], its payments are left out of every money figure, and its entry file is named TEST-. Do not upload that file to the governing body.') ?>
        <?= $this->Html->link(__('How test meets work'), ['prefix' => false, 'plugin' => null, 'controller' => 'Help', 'action' => 'view', 'meet-entry-files']) ?>
        <div class="mt-2 d-flex flex-wrap gap-2">
            <?= $this->Form->postLink(
                '<i class="bi bi-check2-circle me-1" aria-hidden="true"></i>' . __('Make this the real meet'),
                ['prefix' => 'Admin/Meet', 'plugin' => null, 'controller' => 'EntryFiles', 'action' => 'goLive', $meet->id],
                [
                    'escapeTitle' => false,
                    'class' => 'btn btn-sm btn-outline-success',
                    'confirm' => __('Make this the real meet? Its test swimmers, entries, payments, volunteers and results are deleted; its sessions, events, fees and files stay. It is unpublished, and its name loses "TEST – ".'),
                ],
            ) ?>
            <?= $this->Form->postLink(
                '<i class="bi bi-trash3 me-1" aria-hidden="true"></i>' . __('End the test'),
                ['prefix' => 'Admin/Meet', 'plugin' => null, 'controller' => 'EntryFiles', 'action' => 'endTest', $meet->id],
                [
                    'escapeTitle' => false,
                    'class' => 'btn btn-sm btn-outline-danger',
                    'confirm' => __('End the test? The meet is deleted with its swimmers, entries, payments and everything else attached to it.'),
                ],
            ) ?>
        </div>
    </div>
</div>
