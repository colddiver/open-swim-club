<?php
/**
 * @var \App\View\AppView $this
 * @var array $seasons
 * @var int|null $seasonId
 * @var array $coachSummaries
 */

use App\Lib\LocalDate;

$this->assign('title', __('Unpaid Practices'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/payment/staff-payouts', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>

<?= $this->Form->create(null, ['type' => 'get', 'url' => '/admin/payment/staff-payouts/unpaid']) ?>
<div class="row g-2 align-items-end mb-4">
    <div class="col-md-4">
        <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'value' => $seasonId]) ?>
    </div>
    <div class="col-auto">
        <button type="submit" class="btn btn-primary mb-3"><?= __('View') ?></button>
    </div>
</div>
<?= $this->Form->end() ?>

<?php if ($seasonId && empty($coachSummaries)): ?>
<div class="alert alert-success"><?= __('All practices are paid for this season.') ?></div>
<?php endif; ?>

<?php foreach ($coachSummaries as $coachId => $summary):
    $coach = $summary['coach'];
    $user  = $coach->user;
?>
<div class="card mb-3">
    <div class="d-flex align-items-center card-header">
        <span><?= h($user->full_name) ?> — <?= h($coach->club_coach_role->name ?? '') ?></span>
        <div class="d-flex gap-2 ms-auto">
            <?= $this->Html->link('<i class="bi bi-cash-stack"></i> ' . __('Pay Coach'), '/admin/payment/staff-payouts/pay/' . $coachId, ['class' => 'btn btn-sm btn-success', 'escapeTitle' => false]) ?>
        </div>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Practice Date') ?></th>
                    <th><?= __('Fee (default)') ?></th>
                    <th><?= __('Status') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($summary['assignments'] as $a): ?>
                <tr>
                    <td><?= LocalDate::day($a->season_practice->date) ?></td>
                    <td>$<?= number_format((float)$a->default_fee, 2) ?></td>
                    <td><span class="badge bg-warning text-dark"><?= __('Unpaid') ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>
