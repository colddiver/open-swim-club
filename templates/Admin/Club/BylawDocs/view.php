<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubBylawDoc $bylawDoc
 * @var array $configuredLocales
 */

use App\Lib\LocalDate;

$this->assign('title', hd($bylawDoc->title ?? __('Bylaw Document')));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left"></i> ' . __('Back'),
        '/admin/club/bylaw-docs',
        ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]
    ) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link(
            '<i class="bi bi-pencil"></i> ' . __('Edit'),
            '/admin/club/bylaw-docs/edit/' . $bylawDoc->id,
            ['class' => 'btn btn-primary', 'escapeTitle' => false]
        ) ?>
        <?= $this->Form->postLink(
            '<i class="bi bi-trash"></i> ' . __('Delete'),
            '/admin/club/bylaw-docs/delete/' . $bylawDoc->id,
            ['class' => 'btn btn-outline-danger', 'escapeTitle' => false,
             'confirm' => __('Delete this bylaw document?')]
        ) ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-12">
        <div class="card shadow-sm">
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-2 text-muted fw-normal"><?= __('Created') ?></dt>
                    <dd class="col-sm-10"><?= h(LocalDate::moment($bylawDoc->created) ?: '—') ?></dd>
                    <dt class="col-sm-2 text-muted fw-normal"><?= __('Modified') ?></dt>
                    <dd class="col-sm-10 mb-0"><?= h(LocalDate::moment($bylawDoc->modified) ?: '—') ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <?php foreach ($configuredLocales as $locale): ?>
    <?php $trans = $bylawDoc->translation($locale); ?>
    <div class="col-12">
        <div class="card shadow-sm">
            <div class="card-header fw-semibold d-flex align-items-center">
                <span><?= __('Bylaw Document') ?></span>
                <span class="badge text-bg-secondary ms-auto"><?= strtoupper(h($locale)) ?></span>
            </div>
            <div class="card-body">
                <h5 class="fw-semibold mb-3"><?= hd($trans->title ?? '') ?></h5>
                <?php if (!empty($trans->body)): ?>
                <div class="bylaw-body">
                    <?= $this->RichText->html($trans->body) ?>
                </div>
                <?php else: ?>
                <p class="text-muted fst-italic"><?= __('No content for this language.') ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
