<?php
/**
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\EntityInterface|null $logo
 * @var \Cake\Datasource\EntityInterface|null $favicon
 * @var array<string,string> $defaults
 */
$this->assign('title', __('Branding'));

$logoPath    = $logo->file_path ?? $defaults['logo'];
$faviconPath = $favicon->file_path ?? $defaults['favicon'];
$logoIsDefault    = $logoPath === $defaults['logo'];
$faviconIsDefault = $faviconPath === $defaults['favicon'];
?>
<div class="row">
    <div class="col-12 mb-3">
        <p class="text-muted mb-0">
            <?= __('Replace the site logo (shown in the public banner and admin sidebar) and the favicon (browser tab icon). SVG is recommended. Your uploads are stored in the media library; “Reset to default” restores the shipped Open Swim Club artwork.') ?>
        </p>
    </div>

    <!-- Logo -->
    <div class="col-lg-6 mb-4">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center">
                <span class="card-title mb-0"><i class="bi bi-image me-2"></i><?= __('Logo') ?></span>
                <?php if ($logoIsDefault): ?>
                    <span class="badge text-bg-secondary ms-auto"><?= __('Default') ?></span>
                <?php else: ?>
                    <span class="badge text-bg-success ms-auto"><?= __('Custom') ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <div class="rounded p-3 mb-3 text-center" style="background:#e8f0f8">
                    <img src="<?= h($logoPath) ?>" alt="<?= __('Current logo') ?>" style="max-height:70px;max-width:100%">
                </div>
                <?= $this->Form->create(null, ['url' => '/admin/branding/upload', 'type' => 'file']) ?>
                    <?= $this->Form->hidden('slot', ['value' => 'logo']) ?>
                    <?= $this->Form->control('media_file', [
                        'type' => 'file',
                        'label' => __('Upload a new logo'),
                        'accept' => '.svg,.png,.jpg,.jpeg,.webp',
                        'required' => true,
                    ]) ?>
                    <div class="d-flex gap-2 mt-3">
                        <?= $this->Form->button('<i class="bi bi-upload me-1"></i>' . __('Upload'), ['type' => 'submit', 'class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
                        <?php if (!$logoIsDefault): ?>
                            <?= $this->Form->postLink(
                                '<i class="bi bi-arrow-counterclockwise me-1"></i>' . __('Reset to default'),
                                '/admin/branding/reset',
                                ['data' => ['slot' => 'logo'], 'escapeTitle' => false, 'class' => 'btn btn-outline-secondary',
                                 'confirm' => __('Reset the logo to the default?')]
                            ) ?>
                        <?php endif; ?>
                    </div>
                <?= $this->Form->end() ?>
            </div>
        </div>
    </div>

    <!-- Favicon -->
    <div class="col-lg-6 mb-4">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center">
                <span class="card-title mb-0"><i class="bi bi-window me-2"></i><?= __('Favicon') ?></span>
                <?php if ($faviconIsDefault): ?>
                    <span class="badge text-bg-secondary ms-auto"><?= __('Default') ?></span>
                <?php else: ?>
                    <span class="badge text-bg-success ms-auto"><?= __('Custom') ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <div class="rounded p-3 mb-3 d-flex align-items-end justify-content-center gap-3" style="background:#f1f3f5">
                    <img src="<?= h($faviconPath) ?>" alt="<?= __('Current favicon') ?>" width="48" height="48" style="width:48px;height:48px">
                    <img src="<?= h($faviconPath) ?>" alt="" width="32" height="32" style="width:32px;height:32px">
                    <img src="<?= h($faviconPath) ?>" alt="" width="16" height="16" style="width:16px;height:16px">
                </div>
                <?= $this->Form->create(null, ['url' => '/admin/branding/upload', 'type' => 'file']) ?>
                    <?= $this->Form->hidden('slot', ['value' => 'favicon']) ?>
                    <?= $this->Form->control('media_file', [
                        'type' => 'file',
                        'label' => __('Upload a new favicon'),
                        'accept' => '.svg,.png',
                        'required' => true,
                    ]) ?>
                    <small class="text-muted d-block mt-1"><?= __('A square SVG or PNG works best.') ?></small>
                    <div class="d-flex gap-2 mt-3">
                        <?= $this->Form->button('<i class="bi bi-upload me-1"></i>' . __('Upload'), ['type' => 'submit', 'class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
                        <?php if (!$faviconIsDefault): ?>
                            <?= $this->Form->postLink(
                                '<i class="bi bi-arrow-counterclockwise me-1"></i>' . __('Reset to default'),
                                '/admin/branding/reset',
                                ['data' => ['slot' => 'favicon'], 'escapeTitle' => false, 'class' => 'btn btn-outline-secondary',
                                 'confirm' => __('Reset the favicon to the default?')]
                            ) ?>
                        <?php endif; ?>
                    </div>
                <?= $this->Form->end() ?>
            </div>
        </div>
    </div>
</div>
