<?php
/**
 * Carousel markup, written by App\Service\Cms\Builder\CarouselBuilder.
 *
 * Stored, not served: this runs when the block is saved, and its output is resolved per language
 * on every page. Translated fields therefore come out as {{key}} placeholders ($tok), and nothing
 * here may depend on who is looking. The shape is the old wizard's exactly -- adoption compares
 * the two -- so change it knowing every carousel will be rewritten on its next save.
 *
 * @var string $domId
 * @var int|null $interval milliseconds, null for Bootstrap's default
 * @var bool $fade
 * @var bool $indicators
 * @var bool $controls
 * @var array<int, array<string, mixed>> $slides
 * @var \Closure $tok
 */
$target = '#' . h($domId);
?>
<div id="<?= h($domId) ?>" class="carousel slide<?= $fade ? ' carousel-fade' : '' ?> mb-4" data-bs-ride="carousel"<?= $interval ? ' data-bs-interval="' . (int)$interval . '"' : '' ?>>
<?php if ($indicators): ?>
  <div class="carousel-indicators">
<?php foreach ($slides as $i => $slide): ?>
    <button type="button" data-bs-target="<?= $target ?>" data-bs-slide-to="<?= $i ?>"<?= $i === 0 ? ' class="active" aria-current="true"' : '' ?> aria-label="Slide <?= $i + 1 ?>"></button>
<?php endforeach; ?>
  </div>
<?php endif; ?>
  <div class="carousel-inner">
<?php foreach ($slides as $i => $slide):
    $f       = (array)($slide['fields'] ?? []);
    $alt     = $tok($f['alt'] ?? null) ?: $tok($f['heading'] ?? null);
    $img     = '<img src="{{img.' . h((string)$f['image']) . '}}" class="d-block w-100" alt="' . $alt . '">';
    $link    = $tok($f['link'] ?? null);
    $caption = $tok($f['heading'] ?? null) !== '' || $tok($f['text'] ?? null) !== '' || $tok($f['credit'] ?? null) !== '';
?>
    <div class="carousel-item<?= $i === 0 ? ' active' : '' ?>">
      <?= $link !== '' ? '<a href="' . $link . '">' . $img . '</a>' : $img ?>

<?php if ($caption): ?>
      <div class="carousel-caption d-none d-md-block bg-dark bg-opacity-50">
<?php if ($tok($f['heading'] ?? null) !== ''): ?>
        <h5 class="opacity-100"><?= $tok($f['heading']) ?></h5>
<?php endif; ?>
<?php if ($tok($f['text'] ?? null) !== ''): ?>
        <p><?= $tok($f['text']) ?></p>
<?php endif; ?>
<?php if ($tok($f['credit'] ?? null) !== ''): ?>
        <span><small><?= $tok($f['credit']) ?></small></span>
<?php endif; ?>
      </div>
<?php endif; ?>
    </div>
<?php endforeach; ?>
  </div>
<?php if ($controls): ?>
  <button class="carousel-control-prev" type="button" data-bs-target="<?= $target ?>" data-bs-slide="prev">
    <span class="carousel-control-prev-icon" aria-hidden="true"></span>
    <span class="visually-hidden">Previous</span>
  </button>
  <button class="carousel-control-next" type="button" data-bs-target="<?= $target ?>" data-bs-slide="next">
    <span class="carousel-control-next-icon" aria-hidden="true"></span>
    <span class="visually-hidden">Next</span>
  </button>
<?php endif; ?>
</div>
