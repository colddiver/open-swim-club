<?php
/**
 * Hero banner markup, written by App\Service\Cms\Builder\HeroBuilder when the block is saved.
 * Translated fields are {{key}} placeholders, resolved per language (and per meet or season, for
 * a widget attached to one) on every page.
 *
 * @var array<string, mixed> $s settings
 * @var int $height
 * @var string $packages The placeholder of the packages on sale, or ''
 * @var bool $center
 * @var string $background CSS background
 * @var string $image src of the picture beside the text, or ''
 * @var array<int, array<string, mixed>> $details
 * @var array<int, array<string, mixed>> $buttons
 * @var \Closure $tok
 */
$icon = fn(string $class): string => $class !== '' ? '<i class="bi ' . h($class) . ' me-1" aria-hidden="true"></i>' : '';
?>
<div class="rounded-3 overflow-hidden mb-4 site-hero position-relative text-white d-flex <?= $center ? 'align-items-center' : 'align-items-end' ?>"
  style="min-height:<?= $height ?>px; <?= $background ?>">
  <div class="p-4<?= $image !== '' ? ' d-flex align-items-center gap-4 flex-wrap' : '' ?>">
<?php if ($image !== ''): ?>
    <img src="<?= h($image) ?>" alt="" style="max-height:150px;width:auto;border-radius:8px" class="flex-shrink-0">
    <div>
<?php endif; ?>
    <h1 class="display-6 fw-bold mb-1"><?= $tok($s['heading'] ?? null) ?></h1>
<?php if ($tok($s['lead'] ?? null) !== ''): ?>
    <p class="lead mb-1"><?= $tok($s['lead']) ?></p>
<?php endif; ?>
<?php if ($details): ?>
    <dl class="row mb-0 lead" style="max-width:32rem">
<?php foreach ($details as $i => $d): ?>
      <dt class="col-sm-5 fw-normal opacity-75"><?= $tok($d['fields']['label'] ?? null) ?></dt>
      <dd class="col-sm-7 <?= $i === count($details) - 1 ? 'mb-0' : 'mb-1' ?>"><?= $tok($d['fields']['value'] ?? null) ?></dd>
<?php endforeach; ?>
    </dl>
<?php endif; ?>
<?php if ($packages !== ''): ?>
    <div class="mt-2" style="max-width:40rem"><?= $packages ?></div>
<?php endif; ?>
<?php if ($tok($s['note'] ?? null) !== ''): ?>
    <p class="small mb-3"><?= $icon((string)($s['note_icon'] ?? '')) ?><?= $tok($s['note']) ?></p>
<?php endif; ?>
<?php if ($buttons): ?>
    <div class="d-flex gap-2 flex-wrap<?= $tok($s['note'] ?? null) === '' ? ' mt-3' : '' ?>">
<?php foreach ($buttons as $b):
    $f = (array)($b['fields'] ?? []);
    $href = $tok($f['url'] ?? null) ?: '#';
?>
      <a class="btn btn-<?= h((string)($f['style'] ?? 'warning')) ?> fw-semibold" href="<?= $href ?>" role="button">
        <?= $icon((string)($f['icon'] ?? '')) ?><?= $tok($f['label'] ?? null) ?>

      </a>
<?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if ($image !== ''): ?>
    </div>
<?php endif; ?>
  </div>
</div>
