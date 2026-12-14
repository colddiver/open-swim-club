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
            <div class="card-header fw-semibold"><?= __('The host’s files') ?></div>
            <div class="card-body">
                <p class="small mb-2">
                    <?= __('As you downloaded them, all at once: the events file (.ev3 or .hyv; some browsers add .txt), the meet package, or the zip they came in. The meet is found, or made, from the events file.') ?>
                </p>
                <?= $this->Form->create(null, ['url' => ['action' => 'start'], 'type' => 'file']) ?>
                <?= $this->Form->control('kind', [
                    'type' => 'radio',
                    'label' => __('What is this meet for?'),
                    'default' => 'real',
                    'escape' => false,
                    'options' => [
                        'real' => h(__('A real meet')) . '<span class="d-block small text-muted">'
                            . h(__('The club enters its swimmers, and the entry file goes to the governing body.')) . '</span>',
                        'test' => h(__('A test meet')) . '<span class="d-block small text-muted">'
                            . h(__('To try the whole workflow before a real meet depends on it: a new meet named TEST, which only the club’s executives see on the home page and can register for, paid by the card processor’s test card. End the test from the meet’s page and it is deleted with everything attached to it.'))
                            . '</span>',
                    ],
                ]) ?>
                <?= $this->element('meet_files/dropzone', ['id' => 'start-drop', 'submit' => false]) ?>
                <?= $this->Form->button(__('Read the package'), ['class' => 'btn btn-primary']) ?>
                <?= $this->Form->end() ?>
            </div>
        </div>
    </div>
</div>
