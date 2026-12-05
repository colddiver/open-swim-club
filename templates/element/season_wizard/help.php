<?php
/**
 * Collapsible "What this does" help panel for a wizard step.
 *
 * Usage:
 *   echo $this->element('season_wizard/help', [
 *       'title' => __('Practice Schedule'),
 *       'body'  => __('Set the weekly practice slots…'),
 *   ]);
 *
 * @var \App\View\AppView $this
 * @var string      $title Short heading.
 * @var string      $body  Explanation (plain text or already-safe HTML).
 */
$title = $title ?? __('What this does');
$body  = $body ?? '';
$id    = uniqid('wzhelp_');
?>
<div class="card bg-body-secondary border-0 mb-3">
    <div class="card-body py-2 px-3">
        <button class="btn btn-link btn-sm text-decoration-none p-0 d-flex align-items-center gap-1"
                type="button" data-bs-toggle="collapse" data-bs-target="#<?= $id ?>"
                aria-expanded="false" aria-controls="<?= $id ?>">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <span><?= h($title) ?></span>
            <i class="bi bi-chevron-down small" aria-hidden="true"></i>
        </button>
        <div class="collapse mt-2" id="<?= $id ?>">
            <div class="small text-muted"><?= $body ?></div>
        </div>
    </div>
</div>
