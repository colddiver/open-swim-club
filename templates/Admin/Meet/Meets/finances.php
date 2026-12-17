<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var array $summary
 * @var iterable $expenses
 * @var iterable $revenues
 * @var \App\Model\Entity\Season|null $season
 * @var array{locked: bool, reason: string, source: string} $lockState
 */
$this->assign('title', $title ?? '');

$fmt = function (float $v, bool $sign = false): string {
    $prefix = $v < 0 ? '−' : ($sign && $v > 0 ? '+' : '');

    return $prefix . '$' . number_format(abs($v), 2);
};
$backHere = '/admin/meet/meets/finances/' . $meet->id;
$netClass    = $summary['net'] >= 0 ? 'text-success' : 'text-danger';
$booksClosed = (bool)$lockState['locked'];
$isSuperuser = (bool)($isSuperuser ?? false);
?>
<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'finances']) ?>

<?php /* ── Summary ── */ ?>
<div class="row g-3 mb-4">
    <?php
    $cards = [
        ['label' => __('Money in'),   'value' => $fmt($summary['revenues']), 'sub' => __('Entries + manual'), 'class' => 'text-success'],
        ['label' => __('Money out'),  'value' => $fmt($summary['expenses']), 'sub' => __('Recorded + per-swimmer fees'), 'class' => 'text-danger'],
        ['label' => __('Net'),        'value' => $fmt($summary['net'], true), 'sub' => null, 'class' => $netClass],
        ['label' => __('Entries'),    'value' => (string)$summary['swimmers'], 'sub' => __('Not cancelled'), 'class' => 'text-primary'],
    ];
    foreach ($cards as $c): ?>
    <div class="col-6 col-md-3">
        <div class="card text-center h-100">
            <div class="card-body py-2">
                <div class="fs-4 fw-bold <?= $c['class'] ?>"><?= $c['value'] ?></div>
                <div class="small fw-semibold"><?= $c['label'] ?></div>
                <?php if ($c['sub']): ?><div class="text-muted" style="font-size:.75rem"><?= $c['sub'] ?></div><?php endif; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<?php /* ── Whether these books can still be changed ── */ ?>
<div class="alert <?= $booksClosed ? 'alert-secondary' : 'alert-light border' ?> d-flex justify-content-between align-items-start gap-3 mb-3">
    <span>
        <i class="bi <?= $booksClosed ? 'bi-lock-fill' : 'bi-unlock' ?> me-1" aria-hidden="true"></i>
        <strong><?= $booksClosed ? __('This meet’s accounts are closed.') : __('This meet’s accounts are open.') ?></strong>
        <?= h($lockState['reason']) ?>
        <?php if ($booksClosed && $lockState['source'] === 'season'): ?>
        <span class="d-block small text-muted mt-1">
            <?= __('The lock comes from the season, so it is reopened there rather than here.') ?>
        </span>
        <?php endif; ?>
    </span>
    <?php if ($isSuperuser && $lockState['source'] !== 'season'): ?>
    <?= $this->Form->postLink(
        $booksClosed
            ? '<i class="bi bi-unlock me-1"></i>' . __('Reopen the accounts')
            : '<i class="bi bi-lock me-1"></i>' . __('Mark financially complete'),
        '/admin/meet/meets/set-financial-lock/' . $meet->id,
        [
            'class'   => 'btn btn-sm text-nowrap ' . ($booksClosed ? 'btn-outline-danger' : 'btn-outline-secondary'),
            'escapeTitle'  => false,
            'data'    => ['action' => $booksClosed ? 'unlock' : 'lock'],
            'confirm' => $booksClosed
                ? __('Reopen this meet’s accounts? Its money becomes editable again, and the reopening is recorded.')
                : __('Mark this meet financially complete? Its money becomes read-only, even while the season continues.'),
        ]
    ) ?>
    <?php endif; ?>
</div>

<?php /* ── Where this lands in the club's books ── */ ?>
<div class="alert <?= $season ? 'alert-light border' : 'alert-warning' ?> d-flex align-items-start gap-2 mb-4">
    <i class="bi <?= $season ? 'bi-calendar-check' : 'bi-calendar-x' ?> fs-5" aria-hidden="true"></i>
    <span>
        <?php if ($season): ?>
        <?= __('These figures are reported in the {0} season’s finances, because the meet falls inside its dates.',
            '<strong>' . hd($season->name) . '</strong>') ?>
        <?php else: ?>
        <?= __('This meet falls outside every season, so its money is tracked here and rolls up nowhere. That is expected for a one-off meet; create a season covering these dates if it should count toward one.') ?>
        <?php endif; ?>
    </span>
</div>

<?php /* ── The books, laid out the way the season and store screens lay theirs out ── */ ?>
<?php
$revenueLines = [];
// Entry money is already in the payment ledger; re-typing it here would count
// it twice.
if ($summary['registrations'] != 0.0) {
    $revenueLines[] = $this->Finance->computed(
        __('Entries'),
        __('Paid through the site, net of refunds'),
        (float)$summary['registrations'],
        'success'
    );
}
$revenueLines = array_merge(
    $revenueLines,
    $this->Finance->ledgerLines($revenues, 'revenues', $backHere, $booksClosed)
);

$expenseLines = $this->Finance->ledgerLines($expenses, 'expenses', $backHere, $booksClosed);
// Not a club_expenses row: the club owes a fee for every swimmer it enters, so
// the amount follows the headcount.
if ($summary['per_swimmer'] > 0) {
    $expenseLines[] = $this->Finance->computed(
        $govBodyName ?: __('Governing body'),
        __n('{0} entry × {1}', '{0} entries × {1}', $summary['swimmers'],
            $summary['swimmers'], $this->Number->currency((float)$meet->per_swimmer_fee)),
        (float)$summary['per_swimmer'],
        'warning'
    );
}
?>
<?= $this->element('admin/finance_report', [
    'revenues'      => $revenueLines,
    'expenses'      => $expenseLines,
    'revenueTotal'  => (float)$summary['revenues'],
    'expenseTotal'  => (float)$summary['expenses'],
    'addRevenueUrl' => '/admin/season/revenues/add?model=Meets&foreign_key=' . $meet->id . '&redirect=' . urlencode($backHere),
    'addExpenseUrl' => '/admin/season/expenses/add?model=Meets&foreign_key=' . $meet->id . '&redirect=' . urlencode($backHere),
    'locked'        => $booksClosed,
    'netLabel'      => __('Net for this meet'),
]) ?>
