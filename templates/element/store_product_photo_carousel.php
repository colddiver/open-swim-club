<?php
/**
 * Store product photo carousel.
 *
 * Renders a Bootstrap 5 carousel when there are multiple photos,
 * or a plain <img> when there is exactly one.
 * Falls back to $fallbackUrl when the entity has no photos.
 *
 * Parameters:
 *   $photos      — iterable of StoreProductPhoto entities (ordered by display_order)
 *   $altText     — string, alt text for a photo that has none of its own (default '')
 *   $fallbackUrl — string|null, URL to show when $photos is empty (default null)
 *   $imgStyle    — string, inline style applied to each <img> (default 'max-height:350px;object-fit:contain;width:100%')
 *   $carouselId  — string, unique HTML id for the carousel (default: auto-generated)
 *
 * @var \App\View\AppView $this
 * @var iterable $photos
 * @var string $altText
 * @var string|null $fallbackUrl
 * @var string $imgStyle
 * @var string|null $carouselId
 */

$photos      ??= [];
$altText     ??= '';
$fallbackUrl ??= null;
$imgStyle    ??= 'max-height:350px; object-fit:contain; width:100%;';
$carouselId  ??= 'carousel-' . substr(md5(uniqid('', true)), 0, 8);

$photoList = is_array($photos) ? $photos : iterator_to_array($photos);
$count     = count($photoList);
?>
<?php if ($count === 0 && $fallbackUrl): ?>
    <img src="<?= h($fallbackUrl) ?>" alt="<?= h($altText) ?>" style="<?= h($imgStyle) ?>">
<?php elseif ($count === 1): ?>
    <img src="<?= h($photoList[0]->file_path) ?>" alt="<?= h($photoList[0]->alt_text ?: $altText) ?>" style="<?= h($imgStyle) ?>">
<?php elseif ($count > 1): ?>
    <div id="<?= h($carouselId) ?>" class="carousel slide" data-bs-ride="false">
        <!-- Indicators -->
        <div class="carousel-indicators">
            <?php foreach ($photoList as $i => $ph): ?>
            <button type="button"
                    data-bs-target="#<?= h($carouselId) ?>"
                    data-bs-slide-to="<?= $i ?>"
                    <?= $i === 0 ? 'class="active" aria-current="true"' : '' ?>
                    aria-label="<?= h(__('Photo {0}', $i + 1)) ?>">
            </button>
            <?php endforeach; ?>
        </div>
        <!-- Slides -->
        <div class="carousel-inner">
            <?php foreach ($photoList as $i => $ph): ?>
            <div class="carousel-item<?= $i === 0 ? ' active' : '' ?>">
                <img src="<?= h($ph->file_path) ?>"
                     class="d-block mx-auto"
                     alt="<?= h($ph->alt_text ?: $altText) ?>"
                     style="<?= h($imgStyle) ?>"
                     loading="<?= $i === 0 ? 'eager' : 'lazy' ?>">
            </div>
            <?php endforeach; ?>
        </div>
        <!-- Controls -->
        <button class="carousel-control-prev" type="button"
                data-bs-target="#<?= h($carouselId) ?>" data-bs-slide="prev">
            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
            <span class="visually-hidden"><?= __('Previous') ?></span>
        </button>
        <button class="carousel-control-next" type="button"
                data-bs-target="#<?= h($carouselId) ?>" data-bs-slide="next">
            <span class="carousel-control-next-icon" aria-hidden="true"></span>
            <span class="visually-hidden"><?= __('Next') ?></span>
        </button>
    </div>
<?php endif; ?>
