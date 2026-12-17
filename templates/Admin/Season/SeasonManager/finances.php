<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var \App\Model\Entity\ClubExpense[]|\Cake\Collection\CollectionInterface $expenses
 * @var \App\Model\Entity\ClubRevenue[]|\Cake\Collection\CollectionInterface $revenues
 * @var float $expenseTotal
 * @var float $revenueManual
 * @var float $revenueMemberships
 * @var float $revenueActual
 * @var float $revenueProjected
 * @var float $surplusActual
 * @var float $surplusProjected
 * @var array $expenseTypes
 * @var array $revenueTypes
 * @var array $processorFees The processor's cut, attributed to this season and broken down by source.
 * @var float $feeTotal
 * @var array $govCosts Owed to the governing body, by head.
 * @var float $govTotal
 * @var array $meetTotals Books belonging to meets inside this season.
 * @var array $storeCosts Restocking that falls inside this season.
 * @var float $expenseWithFees
 * @var float $refundsTotal
 * @var array{count: int, amount: float} $paidUnrecorded
 * @var float $refundsCounted
 * @var float $netReceived
 * @var float $revenueGross
 * @var float $revenueStore
 * @var array{locked: bool, explicit: bool, at: ?object, reason: string} $lockState
 */
$this->assign('title', __('Finances') . ' — ' . hd($season->name));
// abs() here used to swallow the minus sign, so a deficit was displayed as though
// it were a surplus of the same size -- only the red text said otherwise. Card
// fees make that case common enough to matter.
$fmt = function (float $v, bool $sign = false): string {
    $prefix = $v < 0 ? '−' : ($sign && $v > 0 ? '+' : '');

    return $prefix . '$' . number_format(abs($v), 2);
};
$surplusActualClass    = $surplusActual >= 0 ? 'text-success' : 'text-danger';
$surplusProjectedClass = $surplusProjected >= 0 ? 'text-success' : 'text-danger';

// Where the screens this page links out to should send Back: those screens
// belong to their own index, which is not where somebody working on a season
// wants to land.
$backToManager = '/admin/season/season-manager/finances/' . $season->id;
?>
<?= $this->element('season_manager_nav', ['season' => $season, 'activeSection' => 'finances']) ?>

<?php /* ── Summary row ── */ ?>
<div class="row g-3 mb-4">
    <?php
    $summaryCards = [
        ['label' => __('Actual Revenue'),     'value' => $fmt($revenueActual),     'sub' => $refundsCounted > 0 ? __('{0} refunded, already deducted', $fmt($refundsCounted)) : __('Money received + manual'),  'class' => 'text-success'],
        ['label' => __('Reached the bank'),    'value' => $fmt($netReceived),       'sub' => __('after {0} in processing fees', $fmt($feeTotal)), 'class' => 'text-success'],
        ['label' => __('Projected Revenue'),   'value' => $fmt($revenueProjected),  'sub' => __('All active memberships + manual'), 'class' => 'text-primary'],
        ['label' => __('Total Expenses'),      'value' => $fmt($expenseWithFees),   'sub' => __('Recorded + processing fees'),      'class' => 'text-danger'],
        ['label' => __('Actual Surplus'),      'value' => $fmt($surplusActual, true), 'sub' => null, 'class' => $surplusActualClass],
        ['label' => __('Projected Surplus'),   'value' => $fmt($surplusProjected, true), 'sub' => null, 'class' => $surplusProjectedClass],
    ];
    foreach ($summaryCards as $c): ?>
    <div class="col-6 col-md">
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
<?php $isSuperuser = (bool)($isSuperuser ?? false); ?>
<div class="alert <?= $lockState['locked'] ? 'alert-secondary' : 'alert-light border' ?> d-flex justify-content-between align-items-start gap-3 mb-4">
    <span>
        <i class="bi <?= $lockState['locked'] ? 'bi-lock-fill' : 'bi-unlock' ?> me-1" aria-hidden="true"></i>
        <strong><?= $lockState['locked'] ? __('The accounts for this season are closed.') : __('The accounts for this season are open.') ?></strong>
        <?= h($lockState['reason']) ?>
        <?php if ($lockState['locked']): ?>
        <span class="d-block small text-muted mt-1">
            <?= __('Payments, refunds and cancellations are read-only across the season until they are reopened.') ?>
        </span>
        <?php endif; ?>
    </span>
    <?php if ($isSuperuser): ?>
    <?php // Deliberately visible rather than a silent superuser power: reopening
          // a settled year is recorded, and the season says so afterwards. ?>
    <?= $this->Form->postLink(
        $lockState['locked']
            ? '<i class="bi bi-unlock me-1"></i>' . __('Reopen the accounts')
            : '<i class="bi bi-lock me-1"></i>' . __('Close the accounts'),
        '/admin/season/season-manager/set-financial-lock/' . $season->id,
        [
            'class'   => 'btn btn-sm text-nowrap ' . ($lockState['locked'] ? 'btn-outline-danger' : 'btn-outline-secondary'),
            'escapeTitle'  => false,
            'data'    => ['action' => $lockState['locked'] ? 'unlock' : 'lock'],
            'confirm' => $lockState['locked']
                ? __('Reopen this season’s accounts? Its payments become editable again, and the reopening is recorded.')
                : __('Close this season’s accounts? Its payments become read-only.'),
        ]
    ) ?>
    <?php endif; ?>
</div>

<?php /* ── What was charged vs what the club kept ── */ ?>
<div class="card mb-4">
    <div class="card-header fw-semibold"><?= __('From what was charged to what the club kept') ?></div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <tbody>
                <tr>
                    <td class="ps-3 text-muted"><?= __('Membership payments + manual revenue') ?></td>
                    <td class="text-end pe-3"><?= $fmt(round($revenueGross - $revenueStore - $storeCosts['revenues'] - $meetTotals['revenues'], 2)) ?></td>
                </tr>
                <tr>
                    <td class="ps-3 text-muted"><?= __('Meet revenues') ?></td>
                    <td class="text-end pe-3 <?= $meetTotals['revenues'] > 0 ? '' : 'text-muted' ?>">
                        <?= $meetTotals['revenues'] > 0 ? $fmt($meetTotals['revenues']) : '—' ?>
                    </td>
                </tr>
                <tr>
                    <td class="ps-3 text-muted"><?= __('Store purchases received') ?></td>
                    <?php $storeIn = round($revenueStore + $storeCosts['revenues'], 2); ?>
                    <td class="text-end pe-3 <?= $storeIn > 0 ? '' : 'text-muted' ?>">
                        <?= $storeIn > 0 ? $fmt($storeIn) : '—' ?>
                    </td>
                </tr>
                <tr class="table-light fw-semibold">
                    <td class="ps-3"><?= __('Charged') ?></td>
                    <td class="text-end pe-3"><?= $fmt($revenueGross) ?></td>
                </tr>
                <tr>
                    <td class="ps-3 text-muted"><?= __('Refunded to members') ?></td>
                    <td class="text-end pe-3 <?= $refundsCounted > 0 ? 'text-danger' : 'text-muted' ?>">
                        <?= $refundsCounted > 0 ? '− ' . $fmt($refundsCounted) : '—' ?>
                    </td>
                </tr>
                <tr class="table-light fw-semibold">
                    <td class="ps-3"><?= __('Actual revenue') ?></td>
                    <td class="text-end pe-3"><?= $fmt($revenueActual) ?></td>
                </tr>
                <?php if ($paidUnrecorded['count'] > 0): ?>
                    <?php /*
                     * Not subtracted, because nothing was taken away -- this is money the club
                     * never had a record of receiving in the first place. Revenue is counted from
                     * the ledger now, so a membership ticked paid with no payment behind it simply
                     * is not in the figure above, and the only wrong thing would be to let that
                     * pass unremarked.
                     */ ?>
                <tr>
                    <td class="ps-3 text-muted small" colspan="2">
                        <i class="bi bi-exclamation-triangle text-warning me-1" aria-hidden="true"></i>
                        <?= __(
                            '{0} membership(s) are marked paid with no payment recorded against them, '
                            . 'worth {1}. That money is not counted above. Either it arrived and was '
                            . 'never written down, or the membership was given away — recording a '
                            . 'payment or applying a rebate settles it either way.',
                            $paidUnrecorded['count'],
                            $fmt($paidUnrecorded['amount']),
                        ) ?>
                    </td>
                </tr>
                <?php endif; ?>
                <tr>
                    <td class="ps-3 text-muted">
                        <?= __('Online payment processing fees') ?>
                        <?php if ($feeTotal > 0): ?>
                        <small class="d-block">
                            <?= __('Memberships {0} · Store {1} · Meets {2}',
                                $fmt($processorFees['memberships']), $fmt($processorFees['store']), $fmt($processorFees['meets'])) ?>
                        </small>
                        <?php endif; ?>
                    </td>
                    <td class="text-end pe-3 <?= $feeTotal > 0 ? 'text-danger' : 'text-muted' ?>">
                        <?= $feeTotal > 0 ? '− ' . $fmt($feeTotal) : '—' ?>
                    </td>
                </tr>
                <tr class="table-light fw-semibold">
                    <td class="ps-3"><?= __('Reached the bank') ?></td>
                    <td class="text-end pe-3 text-success"><?= $fmt($netReceived) ?></td>
                </tr>
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white small text-muted">
        <?php // The fee is counted once, in the expense table. Saying so here stops
              // the two figures reading as two separate deductions. ?>
        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
        <?= __('Processing fees are listed once, as an expense — the surplus above already accounts for them. A refunded payment usually does not bring its fee back, so a refund returns the member’s money but not the club’s cost of collecting it.') ?>
        <?php if ($processorFees['uncosted_count'] > 0): ?>
        <div class="text-warning-emphasis mt-2">
            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
            <?= __('{0} online payment(s) totalling {1} have no processing fee recorded, so the figure above is lower than the truth. Where the processor can still be asked, {2} will fill them in; older payments taken through a retired processor cannot be recovered.',
                $processorFees['uncosted_count'],
                $fmt($processorFees['uncosted_amount']),
                '<code>bin/cake backfill_stripe_fees</code>') ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php /* ── The books, laid out the way the meet and store screens lay theirs out ── */ ?>
<?php
$locked = (bool)$lockState['locked'];

// Membership money is already in the payment ledger; re-typing it as a revenue
// line would count it twice.
$revenueLines = [];
if ($revenueMemberships != 0.0) {
    $revenueLines[] = $this->Finance->computed(
        __('Memberships'),
        __('Paid through the site, net of refunds'),
        (float)$revenueMemberships,
        'success'
    );
}
if ($revenueStore > 0) {
    $revenueLines[] = $this->Finance->computed(
        __('Store'),
        __('Purchases received in this season'),
        (float)$revenueStore,
        'info'
    );
}
if ($storeCosts['revenues'] > 0) {
    $revenueLines[] = $this->Finance->computed(
        __('Store'),
        __('Recorded by hand in the store’s finances'),
        (float)$storeCosts['revenues'],
        'info',
    );
}
if ($meetTotals['revenues'] > 0) {
    $revenueLines[] = $this->Finance->computed(
        __('Meets'),
        __n('In one meet this season', 'Across {0} meets this season', $meetTotals['meets'], $meetTotals['meets']),
        (float)$meetTotals['revenues'],
        'info'
    );
}
$revenueLines = array_merge(
    $revenueLines,
    $this->Finance->ledgerLines($revenues, 'revenues', $backToManager, $locked)
);

$expenseLines = $this->Finance->ledgerLines($expenses, 'expenses', $backToManager, $locked);
// The rest are not club_expenses rows: they are sums of what the club already
// owes elsewhere, and follow their own records rather than being typed here.
if ($storeCosts['expenses'] > 0) {
    $expenseLines[] = $this->Finance->computed(
        __('Store'),
        __n('Restocking, one order', 'Restocking, across {0} orders', $storeCosts['orders'], $storeCosts['orders']),
        (float)$storeCosts['expenses'],
        'info'
    );
}
if ($meetTotals['expenses'] > 0) {
    $expenseLines[] = $this->Finance->computed(
        __('Meets'),
        __n('In one meet this season', 'Across {0} meets this season', $meetTotals['meets'], $meetTotals['meets']),
        (float)$meetTotals['expenses'],
        'info'
    );
}
// What the club owes its governing body, said the way the club would say it:
// how many, at what each. Three separate obligations, so three lines rather
// than one total nobody can take apart.
$govMoney = fn(float $rate): string => $this->Number->currency($rate);
// The body's own name where the club has recorded one: "Swimming New Brunswick"
// is what a treasurer calls this, not "governing body".
$govName  = $govCosts['body_name'] ?? null;

if ($govCosts['season'] > 0 || $govCosts['meets'] > 0) {
    $parts = [];
    if ($govCosts['season_swimmers'] > 0) {
        $n = $govCosts['season_swimmers'];
        $parts[] = $govCosts['season_rate'] !== null
            ? __n('{0} registration × {1}', '{0} registrations × {1}', $n, $n, $govMoney($govCosts['season_rate']))
            : __n('{0} registration', '{0} registrations', $n, $n);
    }
    if ($govCosts['meet_swimmers'] > 0) {
        $n = $govCosts['meet_swimmers'];
        $parts[] = $govCosts['meet_rate'] !== null
            ? __n('{0} meet entry × {1}', '{0} meet entries × {1}', $n, $n, $govMoney($govCosts['meet_rate']))
            : __n('{0} meet entry', '{0} meet entries', $n, $n);
    }

    $expenseLines[] = $this->Finance->computed(
        $govName ? __('{0} — swimmers', $govName) : __('Governing body — swimmers'),
        implode(' · ', $parts),
        round((float)$govCosts['season'] + (float)$govCosts['meets'], 2),
        'warning',
        __('Owed for every swimmer the club registers, so the amount follows the headcount.')
    );
}

if ($govCosts['coaches'] > 0) {
    $n = $govCosts['coach_count'];
    $expenseLines[] = $this->Finance->computed(
        $govName ? __('{0} — coaches', $govName) : __('Governing body — coaches'),
        $govCosts['coach_rate'] !== null
            ? __n('{0} coach × {1}', '{0} coaches × {1}', $n, $n, $govMoney($govCosts['coach_rate']))
            : __n('{0} coach', '{0} coaches', $n, $n),
        (float)$govCosts['coaches'],
        'warning',
        __('Owed for every coach the club registers for the year.')
    );
}

if ($govCosts['club'] > 0) {
    $expenseLines[] = $this->Finance->computed(
        $govName ? __('{0} — club', $govName) : __('Governing body — club'),
        $govCosts['club_year']
            ? __('Annual club registration, {0}', $govCosts['club_year'])
            : __('Annual club registration'),
        (float)$govCosts['club'],
        'warning',
        __('A flat fee owed once for the governing-body year, counted from the day the club’s own registration was recorded.')
    );
}

if ($feeTotal > 0 || $processorFees['uncosted_count'] > 0) {
    $expenseLines[] = $this->Finance->computed(
        __('Processing fees'),
        __('Online payment processing'),
        (float)$feeTotal,
        'warning',
        __('Memberships {0} · Store {1} · Meets {2}',
            $fmt($processorFees['memberships']), $fmt($processorFees['store']), $fmt($processorFees['meets']))
    );
}

// Coaching and pool time the club can see coming: worked out from the practice
// schedule for months that have ended, and dropped the moment the real invoice
// is recorded against that month.
$projectionLines = [];

/**
 * One line per coach, or per pool: who or where, how many practices, at what.
 * A rate is named only when every practice in that group carries it.
 */
$breakdown = function (array $groups, string $kind) use ($fmt): array {
    $lines = [];
    foreach ($groups as $group) {
        $count = (int)$group['practices'];
        $who   = $group['who'];
        $at    = $group['rate'] !== null ? $fmt((float)$group['rate']) : null;

        if ($who === null) {
            // Nobody assigned yet, so nobody to name.
            $lines[] = $at !== null
                ? __n('{0} practice not yet assigned, at about {1}', '{0} practices not yet assigned, at about {1}',
                      $count, $count, $at)
                : __n('{0} practice not yet assigned', '{0} practices not yet assigned', $count, $count);
            continue;
        }

        if ($kind === 'pool') {
            $lines[] = $at !== null
                ? __n('{0} practice at {1}, {2} an hour', '{0} practices at {1}, {2} an hour',
                      $count, $count, $who, $at)
                : __n('{0} practice at {1}', '{0} practices at {1}', $count, $count, $who);
            continue;
        }

        $lines[] = $at !== null
            ? __n('{0}: {1} practice at {2}', '{0}: {1} practices at {2}', $count, $who, $count, $at)
            : __n('{0}: {1} practice', '{0}: {1} practices', $count, $who, $count);
    }

    return $lines;
};

foreach ($projected['months'] as $month) {
    $monthEnd = \Cake\I18n\Date::parseDate($month['month'] . '-01', 'yyyy-MM-dd')->lastOfMonth();
    $label    = $monthEnd->i18nFormat('MMMM yyyy');

    if ($month['coaching'] > 0) {
        // Say when part of it is a guess: a practice with nobody assigned is
        // costed at what the season's coaches average, which is a different
        // kind of number from a fee somebody agreed to.
        $estimated = (float)($month['estimated'] ?? 0);
        $projectionLines[] = $this->Finance->computed(
            __('Coaching'),
            $estimated > 0
                ? __('{0} — {1} of it estimated', $label, $fmt($estimated))
                : $label,
            (float)$month['coaching'],
            null,
            $estimated > 0
                ? __('Each practice at the assigned coach’s rate. Practices with nobody assigned are counted as one coach at what the season’s coaches average.')
                : __('Every practice a coach was assigned to that month, at the fee agreed for it.'),
            $monthEnd,
            $breakdown($month['coaching_groups'] ?? [], 'coaching')
        );
    }
    if ($month['pool'] > 0) {
        $projectionLines[] = $this->Finance->computed(
            __('Pool rental'),
            $label,
            (float)$month['pool'],
            null,
            __('The hours booked that month, at what the place charges for an hour.'),
            $monthEnd,
            $breakdown($month['pool_groups'] ?? [], 'pool')
        );
    }
}

// Fees the governing body will charge for everybody the club has not filed yet.
// They are not monthly -- a registration is filed once -- so they arrive as
// their own lines rather than beside the practice months.
$govBody = $projectedGov['body'] ?: __('Governing body');
if ($projectedGov['swimmers']['total'] > 0) {
    $n = $projectedGov['swimmers']['count'];
    $projectionLines[] = $this->Finance->computed(
        __('{0} — swimmers', $govBody),
        $projectedGov['swimmers']['rate'] !== null
            ? __n('{0} not yet registered × {1}', '{0} not yet registered × {1}', $n, $n,
                  $fmt($projectedGov['swimmers']['rate']))
            : __n('{0} not yet registered', '{0} not yet registered', $n, $n),
        (float)$projectedGov['swimmers']['total'],
        'warning',
        __('Owed once the club files them. Filing one on its membership takes it off this list and onto the expenses above.')
    );
}
if ($projectedGov['coaches']['total'] > 0) {
    $n = $projectedGov['coaches']['count'];
    $projectionLines[] = $this->Finance->computed(
        __('{0} — coaches', $govBody),
        $projectedGov['coaches']['rate'] !== null
            ? __n('{0} not yet registered × {1}', '{0} not yet registered × {1}', $n, $n,
                  $fmt($projectedGov['coaches']['rate']))
            : __n('{0} not yet registered', '{0} not yet registered', $n, $n),
        (float)$projectedGov['coaches']['total'],
        'warning',
        __('Owed once the club files them. Coaches are marked on the season’s Coaches tab.')
    );
}
if ($projectedGov['club']['total'] > 0) {
    $projectionLines[] = $this->Finance->computed(
        __('{0} — club', $govBody),
        $projectedGov['club']['year']
            ? __('Annual club registration, {0}', $projectedGov['club']['year'])
            : __('Annual club registration'),
        (float)$projectedGov['club']['total'],
        'warning',
        __('Owed once the club records its own registration on the governing-body year.')
    );
}
?>
<?= $this->element('admin/finance_report', [
    'revenues'      => $revenueLines,
    'expenses'      => $expenseLines,
    'revenueTotal'  => (float)$revenueActual,
    'expenseTotal'  => (float)$expenseWithFees,
    'addRevenueUrl' => '/admin/season/revenues/add?season_id=' . $season->id . '&redirect=' . urlencode($backToManager),
    'addExpenseUrl' => '/admin/season/expenses/add?season_id=' . $season->id . '&redirect=' . urlencode($backToManager),
    'locked'          => $locked,
    'revenueNote'     => __('Projected revenue, counting memberships that are active but not yet paid, is {0}.', $fmt($revenueProjected)),
    'projections'     => $projectionLines,
    'projectionNote'  => __('Worked out month by month from the practice schedule — the coach assigned to each practice, and the hours booked at what the place charges. Nothing here is recorded in the books: enter the real expense and the month it covers disappears from this list.'),
    'netLabel'        => __('Actual surplus'),
]) ?>
