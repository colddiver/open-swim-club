<?php
/**
 * Season picker — shown when no seasonId is specified and multiple open seasons exist.
 *
 * @var \App\View\AppView $this
 * @var iterable $openSeasons  Season entities (translated)
 */
$this->assign('title', __('Register for a Season'));
?>

<div class="container py-4" style="max-width:640px">

    <h1 class="h3 fw-bold mb-1"><?= __('Season Registration') ?></h1>
    <p class="text-muted mb-4"><?= __('Choose the season you would like to register for.') ?></p>

    <?php if (empty($openSeasons) || !count($openSeasons)): ?>
    <div class="alert alert-info d-flex gap-2">
        <i class="bi bi-info-circle-fill flex-shrink-0 mt-1"></i>
        <div>
            <?= __('There are currently no open seasons available for registration. Please check back later or contact the club.') ?>
        </div>
    </div>
    <?php else: ?>

    <div class="d-flex flex-column gap-3">
        <?php foreach ($openSeasons as $season): ?>
        <a href="/seasons/register/<?= (int)$season->id ?>"
           class="card text-decoration-none text-reset shadow-sm stretched-link-card">
            <div class="card-body d-flex gap-3 align-items-center py-3">
                <div class="bg-primary bg-opacity-10 rounded p-2 flex-shrink-0 text-primary">
                    <i class="bi bi-water fs-4"></i>
                </div>
                <div class="flex-grow-1">
                    <div class="fw-semibold"><?= hd($season->name ?? '') ?></div>
                    <?php if ($season->start_date || $season->end_date): ?>
                    <div class="text-muted small">
                        <i class="bi bi-calendar3 me-1"></i>
                        <?= h($season->start_date?->i18nFormat(\IntlDateFormatter::LONG) ?? '') ?>
                        <?php if ($season->end_date): ?>
                        — <?= h($season->end_date->i18nFormat(\IntlDateFormatter::LONG)) ?>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <i class="bi bi-chevron-right text-muted flex-shrink-0"></i>
            </div>
        </a>
        <?php endforeach; ?>
    </div>

    <?php endif; ?>

</div>
