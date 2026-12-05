<nav aria-label="<?= __('Setup wizard progress') ?>">
    <div class="wizard-steps mb-4">
        <div class="wizard-step done"><small><?= __('Site Info') ?></small></div>
        <div class="wizard-step done"><small><?= __('Admin User') ?></small></div>
        <div class="wizard-step done active"><small><?= __('Complete') ?></small></div>
    </div>
</nav>

<div class="text-center py-4">
    <div class="display-1 text-success mb-3" aria-hidden="true">
        <i class="bi bi-check-circle-fill"></i>
    </div>
    <h2><?= __('Setup Complete!') ?></h2>
    <p class="lead text-muted"><?= __('Your site is now configured and ready to use.') ?></p>

    <div class="d-flex justify-content-center gap-3 mt-4">
        <a href="<?= $this->Url->build('/') ?>" class="btn btn-primary btn-lg">
            <i class="bi bi-house me-2" aria-hidden="true"></i>
            <?= __('Go to Site') ?>
        </a>
        <a href="<?= $this->Url->build(['controller' => 'Settings', 'action' => 'index']) ?>" class="btn btn-outline-secondary btn-lg">
            <i class="bi bi-gear me-2" aria-hidden="true"></i>
            <?= __('Administration') ?>
        </a>
    </div>
</div>
