<?php
/**
 * @var \App\View\AppView $this
 * @var array $regions
 * @var array $sets       keyed by "regionId_gender"
 * @var array $setCounts  keyed by record_set id
 */
$this->assign('title', $title ?? '');
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= __('Swimming Records') ?></h4>
    <span class="text-muted small"><?= __('Source: Masters Swimming Ontario') ?></span>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Region') ?></th>
                    <th><?= __('Province / Category') ?></th>
                    <th class="text-center"><?= __('Men') ?></th>
                    <th class="text-center"><?= __('Women') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($regions as $rid => $reg): ?>
            <?php
                $setM  = $sets[$rid . '_M'] ?? null;
                $setF  = $sets[$rid . '_F'] ?? null;
                $cntM  = $setM ? ($setCounts[$setM->id] ?? 0) : null;
                $cntF  = $setF ? ($setCounts[$setF->id] ?? 0) : null;
            ?>
            <tr>
                <td class="fw-semibold"><?= h($reg['name']) ?></td>
                <td class="text-muted small">
                    <?= h($reg['province'] ?? $reg['category'] ?? '') ?>
                </td>
                <td class="text-center">
                    <?php if ($setM): ?>
                    <a href="/admin/swim/records/view/<?= $rid ?>/M" class="btn btn-sm btn-outline-secondary me-1">
                        <?= __n('{0} record', '{0} records', $cntM, $cntM) ?>
                    </a>
                    <form method="post" action="/admin/swim/records/fetch" class="d-inline">
                        <?= $this->Form->hidden('region_id', ['value' => $rid]) ?>
                        <?= $this->Form->hidden('gender', ['value' => 'M']) ?>
                        <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>
                        <button type="submit" class="btn btn-sm btn-outline-primary"
                                onclick="return confirm(<?= h(json_encode(__('Re-fetch Men records for {0}?', $reg['name']))) ?>)">
                            <i class="bi bi-arrow-clockwise"></i>
                        </button>
                    </form>
                    <div class="text-muted" style="font-size:0.7rem">
                        <?= __('Updated') ?> <?= h($setM->last_fetched?->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE]) ?? '—') ?>
                    </div>
                    <?php else: ?>
                    <form method="post" action="/admin/swim/records/fetch">
                        <?= $this->Form->hidden('region_id', ['value' => $rid]) ?>
                        <?= $this->Form->hidden('gender', ['value' => 'M']) ?>
                        <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>
                        <button type="submit" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-cloud-download me-1"></i><?= __('Fetch') ?>
                        </button>
                    </form>
                    <?php endif; ?>
                </td>
                <td class="text-center">
                    <?php if ($setF): ?>
                    <a href="/admin/swim/records/view/<?= $rid ?>/F" class="btn btn-sm btn-outline-secondary me-1">
                        <?= __n('{0} record', '{0} records', $cntF, $cntF) ?>
                    </a>
                    <form method="post" action="/admin/swim/records/fetch" class="d-inline">
                        <?= $this->Form->hidden('region_id', ['value' => $rid]) ?>
                        <?= $this->Form->hidden('gender', ['value' => 'F']) ?>
                        <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>
                        <button type="submit" class="btn btn-sm btn-outline-primary"
                                onclick="return confirm(<?= h(json_encode(__('Re-fetch Women records for {0}?', $reg['name']))) ?>)">
                            <i class="bi bi-arrow-clockwise"></i>
                        </button>
                    </form>
                    <div class="text-muted" style="font-size:0.7rem">
                        <?= __('Updated') ?> <?= h($setF->last_fetched?->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE]) ?? '—') ?>
                    </div>
                    <?php else: ?>
                    <form method="post" action="/admin/swim/records/fetch">
                        <?= $this->Form->hidden('region_id', ['value' => $rid]) ?>
                        <?= $this->Form->hidden('gender', ['value' => 'F']) ?>
                        <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>
                        <button type="submit" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-cloud-download me-1"></i><?= __('Fetch') ?>
                        </button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
