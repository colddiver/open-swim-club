<?php
/**
 * The event form, saved inside another screen's modal: tell that screen, which closes the modal.
 *
 * @var \App\View\AppView $this
 * @var array{id: int, name: string, page: string, suggestion: int} $created
 */
$this->assign('title', __('Event saved'));
?>
<div class="alert alert-success"><?= h(__('The event is saved.')) ?></div>
<script>
window.parent.postMessage(<?= json_encode(['type' => 'club-event-created'] + $created) ?>, window.location.origin);
</script>
