<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubPrivacyPolicy $privacyPolicy
 */

use App\Lib\LocalDate;

$this->assign('title', __('Privacy Policy') . ' #' . $privacyPolicy->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/privacy-policies', ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/club/privacy-policies/edit/' . $privacyPolicy->id, ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/club/privacy-policies/delete/' . $privacyPolicy->id, ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this privacy policy version?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-3">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Version') ?></dt>
                    <dd class="col-sm-7">#<?= h($privacyPolicy->id) ?></dd>
                    <dt class="col-sm-5"><?= __('Published') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::day($privacyPolicy->created)) ?></dd>
                    <dt class="col-sm-5"><?= __('Accepted by') ?></dt>
                    <dd class="col-sm-7"><?= count($privacyPolicy->users ?? []) ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-9">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Policy Text') ?></div>
            <div class="card-body">
                <?php // Tokens resolved, so this preview reads as a member will see it. ?>
                <?= $this->Policy->tokens($privacyPolicy->description) ?>
            </div>
        </div>
    </div>
    <?php if (!empty($privacyPolicy->users)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Users Who Accepted') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead><tr><th><?= __('Name') ?></th><th><?= __('Email') ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($privacyPolicy->users as $u): ?>
                        <tr>
                            <td><?= $this->Html->link(h($u->full_name), '/admin/users/view/' . $u->id, ['escapeTitle' => false]) ?></td>
                            <td><?= h($u->email) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
