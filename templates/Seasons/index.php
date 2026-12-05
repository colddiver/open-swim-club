<?php
/**
 * /seasons — landing page for a logged-in user.
 *
 * Open-for-registration seasons (with Register / Continue / Registered CTA) at
 * the top, then seasons the user was previously a member of (each links to
 * /seasons/view/{id} for the detail page).
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season[] $openSeasons
 * @var \App\Model\Entity\Season[] $pastSeasons
 * @var array<int, \App\Model\Entity\SeasonMembership> $membershipBySeason
 */
$this->assign('title', __('Seasons'));
?>

<div class="container py-4" style="max-width:720px">

    <h1 class="h3 fw-bold mb-4"><?= __('Seasons') ?></h1>

    <div class="card shadow-sm mb-4">
        <div class="card-header fw-semibold">
            <?= __('Open for registration') ?>
        </div>

        <?php if (empty($openSeasons)): ?>
        <div class="card-body text-muted small">
            <?= __('There are currently no open seasons. Please check back later.') ?>
        </div>
        <?php else: ?>
        <div class="list-group list-group-flush">
            <?php foreach ($openSeasons as $season):
                $m = $membershipBySeason[$season->id] ?? null;
                $isComplete   = $m && ($m->is_complete ?? false) && !($m->is_cancelled ?? false);
                $isInProgress = $m && !($m->is_complete ?? false) && !($m->is_cancelled ?? false);

                if ($isComplete) {
                    $ctaLabel = __('Registered');
                    $ctaClass = 'btn-outline-success disabled';
                } elseif ($isInProgress) {
                    $ctaLabel = __('Continue registration');
                    $ctaClass = 'btn-warning';
                } else {
                    $ctaLabel = __('Register');
                    $ctaClass = 'btn-primary';
                }
            ?>
            <div class="list-group-item d-flex gap-3 align-items-center py-3">
                <div class="bg-primary bg-opacity-10 rounded p-2 flex-shrink-0 text-primary">
                    <i class="bi bi-water fs-4"></i>
                </div>
                <div class="flex-grow-1">
                    <div class="fw-semibold"><?= h($season->name ?? '') ?></div>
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
                <a href="/seasons/register/<?= (int)$season->id ?>"
                   class="btn btn-sm <?= $ctaClass ?> flex-shrink-0"
                   <?= $isComplete ? 'aria-disabled="true" tabindex="-1"' : '' ?>>
                    <?= $ctaLabel ?>
                </a>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <?php if (!empty($pastSeasons)): ?>
    <div class="card shadow-sm">
        <div class="card-header fw-semibold d-flex align-items-center">
            <span><?= __('Your past seasons') ?></span>
            <span class="badge text-bg-secondary ms-auto"><?= count($pastSeasons) ?></span>
        </div>
        <div class="list-group list-group-flush">
            <?php foreach ($pastSeasons as $season): ?>
            <a href="/seasons/view/<?= (int)$season->id ?>"
               class="list-group-item list-group-item-action d-flex gap-3 align-items-center py-3 text-reset text-decoration-none">
                <div class="bg-secondary bg-opacity-10 rounded p-2 flex-shrink-0 text-secondary">
                    <i class="bi bi-water fs-4"></i>
                </div>
                <div class="flex-grow-1">
                    <div class="fw-semibold"><?= h($season->name ?? '') ?></div>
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
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

</div>
