<?php
/**
 * Under a photo gallery: each photograph's alt text, set or not, and the page that edits it
 * (Admin\Store\ProductPhotosController::alt()). Photos uploaded since the page loaded appear on
 * the next load.
 *
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\StoreProductPhoto> $photos
 */
$photos = is_array($photos) ? $photos : iterator_to_array($photos);
if ($photos === []) {
    return;
}
?>
<div class="mt-3 small">
    <span class="fw-semibold me-2"><?= __('Alt text') ?></span>
    <?php foreach (array_values($photos) as $i => $photo): ?>
        <?= $this->Html->link(
            ($photo->alt_text ? '<i class="bi bi-check-circle text-success me-1" aria-hidden="true"></i>' : '<i class="bi bi-circle me-1" aria-hidden="true"></i>')
                . h(__('Photo {0}', $i + 1)),
            '/admin/store/product-photos/alt/' . $photo->id,
            ['escapeTitle' => false, 'class' => 'me-3', 'title' => $photo->alt_text ?: __('No alt text yet')],
        ) ?>
    <?php endforeach; ?>
</div>
