<?php
/**
 * After a workout read off a board photograph is saved: offer to delete the photograph
 * (CoachingController::_offerToDeleteBoardPhoto). webroot/js/board-photo-cleanup.js posts the delete.
 *
 * @var \App\View\AppView $this
 * @var array{photoId: int, thumbnail: string, deleteUrl: string} $params
 * @var string $message
 */
$config = [
    'url' => $params['deleteUrl'],
    'photoId' => (int)$params['photoId'],
    'csrf' => (string)$this->getRequest()->getAttribute('csrfToken'),
    'strings' => [
        'deleted' => __('The photo of the board was deleted.'),
        'failed' => __('The photo could not be deleted.'),
    ],
];
?>
<div class="alert alert-info d-flex flex-wrap align-items-center gap-3 board-photo-cleanup" role="alert">
    <img src="<?= h($params['thumbnail']) ?>" alt="<?= __('Photograph of the board') ?>"
         style="height:64px;width:auto" class="rounded border">
    <span class="flex-grow-1"><?= h($message) ?></span>
    <span class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-danger board-photo-delete">
            <i class="bi bi-trash me-1" aria-hidden="true"></i><?= __('Delete the photo') ?>
        </button>
        <button type="button" class="btn btn-sm btn-outline-secondary board-photo-keep"><?= __('Keep it') ?></button>
    </span>
    <script type="application/json"><?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</div>
<?php $this->Html->script('board-photo-cleanup', ['block' => 'script']); ?>
