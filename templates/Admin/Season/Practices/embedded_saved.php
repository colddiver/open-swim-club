<?php
/**
 * The practice form, saved inside another screen's modal: tell that screen, which closes the modal.
 *
 * @var \App\View\AppView $this
 * @var array{id: int, name: string, page: string, suggestion: int} $created
 */
$this->assign('title', __('Practice saved'));
?>
<div class="alert alert-success"><?= h(__('The practice is saved.')) ?></div>
<script>
window.parent.postMessage(<?= json_encode(['type' => 'practice-created'] + $created) ?>, window.location.origin);
</script>
