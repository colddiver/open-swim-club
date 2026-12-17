<?php
/**
 * Consolidated governing-body dashboard — bodies, registration years and each
 * year's fee structure, managed inline with quick-adds.
 *
 * @var \App\View\AppView $this
 * @var iterable $bodies
 * @var iterable $feeTypes
 * @var array $feesByYear  yearId => [feeTypeId => fee schedule]
 * @var array $configuredLocales
 */

use App\Lib\LocalDate;

$this->assign('title', __('Governing Bodies'));
$primaryLoc = $configuredLocales[0] ?? 'en';
?>
<p class="text-muted small">
    <?= __('Manage your provincial/national governing bodies, their registration years (swim years), and the registration fee structure for each year — all in one place. Club seasons that fall within a year reuse its fees automatically.') ?>
</p>
<div class="d-flex justify-content-end gap-2 mb-2">
    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#add-fee-type"><i class="bi bi-plus-lg"></i> <?= __('Add Fee Type') ?></button>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#add-body"><i class="bi bi-plus-lg"></i> <?= __('Add Governing Body') ?></button>
</div>

<?php if (!count($bodies)): ?>
<div class="alert alert-info"><?= __('No governing bodies yet. Add one to get started.') ?></div>
<?php endif; ?>

<?php foreach ($bodies as $body): ?>
<div class="card mb-3">
    <div class="card-header d-flex align-items-center gap-2">
        <span class="fw-semibold">
            <i class="bi bi-shield" aria-hidden="true"></i> <?= hd($body->name ?? '') ?>
            <?php if (!empty($body->website)): ?>
            <a href="<?= h($body->website) ?>" target="_blank" rel="noopener" class="small ms-2"><?= __('website') ?> <i class="bi bi-box-arrow-up-right"></i></a>
            <?php endif; ?>
        </span>
        <div class="d-flex gap-1 ms-auto">
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#add-year-<?= (int)$body->id ?>"><i class="bi bi-plus-lg"></i> <?= __('Add Year') ?></button>
            <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/club/governing-bodies/edit/' . $body->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Edit body')]) ?>
            <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/club/governing-bodies/delete/' . $body->id, ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'title' => __('Delete body'), 'confirm' => __('Delete this governing body and all its years?')]) ?>
        </div>
    </div>
    <div class="card-body">
        <?php if (empty($body->club_governing_body_years)): ?>
        <p class="text-muted small mb-0"><?= __('No registration years yet. Add one to set its fees.') ?></p>
        <?php else: ?>
        <div class="accordion" id="years-<?= (int)$body->id ?>">
            <?php foreach ($body->club_governing_body_years as $year): ?>
            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#year-<?= (int)$year->id ?>">
                        <strong class="me-2"><?= h($year->year_label) ?></strong>
                        <span class="text-muted small"><?= h(LocalDate::day($year->start_date)) ?> &rarr; <?= h(LocalDate::day($year->end_date)) ?></span>
                    </button>
                </h2>
                <div id="year-<?= (int)$year->id ?>" class="accordion-collapse collapse" data-bs-parent="#years-<?= (int)$body->id ?>">
                    <div class="accordion-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="fw-semibold small"><?= __('Registration Fee Structure') ?></span>
                            <span class="d-flex gap-1">
                                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#add-fee-type"><i class="bi bi-plus-lg"></i> <?= __('Quick add fee') ?></button>
                                <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/club/governing-body-years/edit/' . $year->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Edit year')]) ?>
                                <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/club/governing-body-years/delete/' . $year->id, ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'title' => __('Delete year'), 'confirm' => __('Delete this year?')]) ?>
                            </span>
                        </div>
                        <?php if (!count($feeTypes)): ?>
                        <div class="alert alert-warning small mb-0"><?= __('No governing-body fee types yet — use "Quick add fee" to create one.') ?></div>
                        <?php else: ?>
                        <?= $this->Form->create(null, ['url' => '/admin/club/governing-body-years/save-fees/' . $year->id]) ?>
                        <input type="hidden" name="redirect" value="/admin/club/governing-bodies">
                        <table class="table table-sm align-middle mb-2">
                            <thead><tr><th><?= __('Fee') ?></th><th><?= __('Applies To') ?></th><th style="width:150px"><?= __('Amount ($)') ?></th></tr></thead>
                            <tbody>
                            <?php foreach ($feeTypes as $ft): ?>
                            <?php $sched = $feesByYear[$year->id][$ft->id] ?? null; ?>
                            <tr>
                                <td>
                                    <?= $this->Html->link(hd($ft->description ?? $ft->code ?? ''), '/admin/club/fee-types/view/' . $ft->id, ['escapeTitle' => false, 'class' => 'text-decoration-none', 'title' => __('View fee type')]) ?>
                                    <code class="small text-muted"><?= h($ft->code) ?></code>
                                </td>
                                <td><span class="badge text-bg-secondary text-capitalize"><?= h($ft->applies_to) ?></span></td>
                                <td><input type="number" step="0.01" min="0" class="form-control form-control-sm" name="fee[<?= (int)$ft->id ?>][amount]" value="<?= $sched ? h(number_format((float)$sched->amount, 2, '.', '')) : '' ?>" placeholder="<?= __('— not set —') ?>"></td>
                            </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <div class="text-end"><button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i><?= __('Save Fees') ?></button></div>
                        <?= $this->Form->end() ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php /* Add-Year modal for this body */ ?>
<div class="modal fade" id="add-year-<?= (int)$body->id ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <?= $this->Form->create(null, ['url' => '/admin/club/governing-body-years/quick-add']) ?>
            <input type="hidden" name="club_governing_body_id" value="<?= (int)$body->id ?>">
            <div class="modal-header">
                <h5 class="modal-title"><?= __('Add Registration Year') ?> — <?= hd($body->name ?? '') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <?= $this->Form->control('year_label', [
                    'type' => 'text',
                    'label' => __('Year Label'),
                    'id' => 'yl-' . (int)$body->id,
                    'maxlength' => '20',
                    'placeholder' => '2025-2026',
                    'required' => true,
                ]) ?>
                <div class="row">
                    <div class="col-6 mb-2">
                        <?= $this->Form->control('start_date', [
                            'type' => 'date',
                            'label' => __('Start Date'),
                            'id' => 'ys-' . (int)$body->id,
                            'required' => true,
                        ]) ?>
                    </div>
                    <div class="col-6 mb-2">
                        <?= $this->Form->control('end_date', [
                            'type' => 'date',
                            'label' => __('End Date'),
                            'id' => 'ye-' . (int)$body->id,
                            'required' => true,
                        ]) ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= __('Add Year') ?></button>
            </div>
            <?= $this->Form->end() ?>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php /* Add-Body modal */ ?>
<div class="modal fade" id="add-body" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <?= $this->Form->create(null, ['url' => '/admin/club/governing-bodies/quick-add']) ?>
            <div class="modal-header">
                <h5 class="modal-title"><?= __('Add Governing Body') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <?php foreach ($configuredLocales as $loc): ?>
                <div class="mb-2">
                    <label class="form-label" for="translations-<?= h($loc) ?>-name"><?= __('Name') ?> <span class="badge bg-secondary"><?= strtoupper(h($loc)) ?></span></label>
                    <input id="translations-<?= h($loc) ?>-name" type="text" class="form-control" name="_translations[<?= h($loc) ?>][name]" maxlength="100" <?= $loc === $primaryLoc ? 'required' : '' ?>>
                </div>
                <?= $this->Form->control('_translations.' . $loc . '.website', [
                    'type' => 'url',
                    'label' => ['text' => __('Website') . ' <span class="badge bg-secondary">' . strtoupper(h($loc)) . '</span>', 'escape' => false],
                    'placeholder' => 'https://',
                ]) ?>
                <?php endforeach; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= __('Add Governing Body') ?></button>
            </div>
            <?= $this->Form->end() ?>
        </div>
    </div>
</div>

<?php /* Add-Fee-Type modal (shared) */ ?>
<div class="modal fade" id="add-fee-type" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <?= $this->Form->create(null, ['url' => '/admin/club/fee-types/quick-add']) ?>
            <input type="hidden" name="redirect" value="/admin/club/governing-bodies">
            <div class="modal-header">
                <h5 class="modal-title"><?= __('Add Governing-Body Fee') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small"><?= __('Creates a new governing-body fee type. It will appear under every year where you can set its amount.') ?></p>
                <?php foreach ($configuredLocales as $loc): ?>
                <div class="mb-3">
                    <label class="form-label" for="translations-<?= h($loc) ?>-description"><?= __('Description') ?> <span class="badge bg-secondary"><?= strtoupper(h($loc)) ?></span></label>
                    <input id="translations-<?= h($loc) ?>-description" type="text" class="form-control" name="_translations[<?= h($loc) ?>][description]" maxlength="100" <?= $loc === $primaryLoc ? 'required' : '' ?>>
                </div>
                <?php endforeach; ?>
                <div>
                    <label class="form-label" for="qa-applies-to"><?= __('Applies To') ?></label>
                    <select class="form-select" name="applies_to" id="qa-applies-to">
                        <option value="swimmer"><?= __('Swimmer') ?></option>
                        <option value="coach"><?= __('Coach') ?></option>
                        <option value="club"><?= __('Club') ?></option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= __('Add Fee Type') ?></button>
            </div>
            <?= $this->Form->end() ?>
        </div>
    </div>
</div>
