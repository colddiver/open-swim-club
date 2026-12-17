<?php
/**
 * Volunteer Registration Confirmation
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var array $slotFilledErrors  [['session_id'=>int,'role_id'=>int], ...] — slots taken at save time
 */
$slotFilledErrors = $slotFilledErrors ?? [];
$this->assign('title', __('Volunteer Registration Confirmed — {0}', h($meet->name)));
?>

<div class="container py-4" style="max-width:640px">
    <div class="text-center mb-4">
        <i class="bi bi-check-circle-fill text-success" style="font-size:3rem"></i>
        <h1 class="h4 mt-2"><?= __('Thank You for Volunteering!') ?></h1>
        <p class="text-muted"><?= __('You have been registered as a volunteer for {0}.', '<strong>' . h($meet->name) . '</strong>') ?></p>
    </div>

    <?php if (!empty($slotFilledErrors)): ?>
    <div class="alert alert-warning small">
        <strong><?= __('Note:') ?></strong>
        <?= __('One or more of your selected roles was filled by another volunteer just before your submission. You can choose another one.') ?>
        <?= $this->Html->link(__('Choose another role'), '/meets/volunteer/' . (int)$meet->id . '/2', ['class' => 'alert-link']) ?>
    </div>
    <?php endif; ?>

    <div class="alert alert-info small">
        <?= __('The meet coordinator will be in touch with your assignment details. Thank you for your support!') ?>
    </div>

    <div class="text-center">
        <?= $this->Html->link(__('Back to Meets'), '/meets', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
