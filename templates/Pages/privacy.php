<?php
/**
 * Public Privacy Policy page
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubPrivacyPolicy|null $policy
 * @var string $lang
 */
$this->assign('title', __('Privacy Policy'));
?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <h1 class="h3 fw-bold mb-1"><?= __('Privacy Policy') ?></h1>

        <?php if (empty($policy)): ?>
        <p class="text-muted"><?= __('No privacy policy has been published yet.') ?></p>
        <?php else: ?>

        <p class="text-muted small mb-4">
            <i class="bi bi-clock me-1"></i>
            <?php if (!empty($policy->modified)): ?>
                <?= __('Last updated:') ?> <?= $policy->modified->i18nFormat($lang === 'fr' ? 'd MMMM y' : 'MMMM d, y') ?>
            <?php endif; ?>
        </p>

        <div class="privacy-policy-content lh-lg">
            <?= $this->Policy->body($policy->description) ?>
        </div>

        <?php endif; ?>
    </div>
</div>
