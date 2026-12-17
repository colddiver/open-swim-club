<?php
/**
 * Where somebody is in a registration: its steps, the ones done as links, and a bar.
 *
 * @var \App\View\AppView $this
 * @var array<int, string> $stepTitles
 * @var int $step
 * @var int $totalSteps
 * @var string $wizardBase
 */
$done = (int)round($step / $totalSteps * 100);
?>
<nav aria-label="<?= __('Registration steps') ?>" class="mb-3">
    <ol class="d-flex flex-wrap gap-2 list-unstyled mb-0 align-items-center">
        <?php foreach ($stepTitles as $i => $title): ?>
        <li class="d-flex align-items-center gap-1">
            <?php if ($i < $step): ?>
                <a href="<?= h($wizardBase . '/' . $i) ?>" class="d-flex align-items-center gap-1 text-decoration-none">
                    <span class="badge text-bg-success"><?= $i ?></span>
                    <span class="text-muted small"><?= h($title) ?></span>
                </a>
            <?php elseif ($i === $step): ?>
                <span class="badge text-bg-primary" aria-current="step"><?= $i ?></span>
                <strong class="small"><?= h($title) ?></strong>
            <?php else: ?>
                <span class="badge text-bg-secondary"><?= $i ?></span>
                <span class="text-muted small"><?= h($title) ?></span>
            <?php endif; ?>
            <?php if ($i < $totalSteps): ?>
                <i class="bi bi-chevron-right text-muted small"></i>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ol>
</nav>
<div class="progress mb-4" style="height:5px" role="progressbar"
     aria-valuenow="<?= $done ?>" aria-valuemin="0" aria-valuemax="100">
    <div class="progress-bar" style="width:<?= $done ?>%"></div>
</div>
