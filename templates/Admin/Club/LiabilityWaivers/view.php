<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubLiabilityWaiver $liabilityWaiver
 */
$this->assign('title', __('Liability Waiver') . ' #' . $liabilityWaiver->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/liability-waivers', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/club/liability-waivers/edit/' . $liabilityWaiver->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/club/liability-waivers/delete/' . $liabilityWaiver->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this liability waiver?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Waiver Body') ?> <span class="badge bg-secondary">EN</span></div>
            <div class="card-body">
                <div><?= html_entity_decode($liabilityWaiver->translation('en')->waiver_body ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></div>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Waiver Body') ?> <span class="badge bg-secondary">FR</span></div>
            <div class="card-body">
                <div><?= html_entity_decode($liabilityWaiver->translation('fr')->waiver_body ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></div>
            </div>
        </div>
    </div>
    <?php if (!empty($liabilityWaiver->seasons)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Seasons Using This Waiver') ?></div>
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th><?= __('Season') ?></th>
                            <th><?= __('Start Date') ?></th>
                            <th><?= __('End Date') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($liabilityWaiver->seasons as $season): ?>
                        <tr>
                            <td><?= hd($season->name ?? '') ?></td>
                            <td><?= h($season->start_date?->format('Y-m-d') ?? '') ?></td>
                            <td><?= h($season->end_date?->format('Y-m-d') ?? '') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
