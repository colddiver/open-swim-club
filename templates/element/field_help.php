<?php
/**
 * Inline "?" help popover trigger for an individual field/control.
 *
 * Usage:  echo $this->element('field_help', ['text' => __('Explain this field.')]);
 *
 * Popovers are initialised once per page by the wizard chrome (and any other
 * page that calls window.initFieldHelpPopovers()).
 *
 * @var \App\View\AppView $this
 * @var string      $text  Popover body text.
 * @var string|null $title Optional popover title.
 */
$text  = $text ?? '';
$title = $title ?? '';
?>
<button type="button" class="btn btn-link p-0 align-baseline text-secondary lh-1"
        tabindex="0" data-bs-toggle="popover" data-bs-trigger="focus"
        <?= $title !== '' ? 'data-bs-title="' . h($title) . '"' : '' ?>
        data-bs-content="<?= h($text) ?>" aria-label="<?= __('Help') ?>">
    <i class="bi bi-question-circle" aria-hidden="true"></i>
</button>
