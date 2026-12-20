<?php
/**
 * Season registration confirmation / status page.
 *
 * @var \App\View\AppView $this
 * @var object      $season
 * @var object      $membership   SeasonMembership (with SeasonMembershipPackages, ClubPracticeGroups)
 * @var array       $nextPractices  Up to 3 upcoming ClubPractice entities
 * @var array       $purchases    ['regular'=>lines, 'group'=>lines, 'regularTotal', 'groupTotal', 'deadline']
 * @var float       $regularFee   Pre-rebate package fee
 * @var array       $rebates      [['label'=>string, 'amount'=>float], ...]
 * @var array       $memberships  [['membership','package','window','hasWindow','daysLeft'], ...]
 * @var array       $nextPackages Packages covering dates beyond what they hold
 * @var array       $nextWindows  [packageId => ['start'=>Date,'end'=>Date]]
 * @var bool        $awaitingOfflinePayment Member chose cheque / e-transfer, money not yet recorded
 * @var string|null $offlineInstructions    Club's payment details, when awaiting one
 */

use App\Lib\LocalDate;

$purchases  = $purchases ?? ['regular' => [], 'group' => [], 'regularTotal' => 0, 'groupTotal' => 0, 'deadline' => null];
$rebates    = $rebates ?? [];
$seasonName = hd($season->name ?? '');
$isDraft    = !($membership->is_complete ?? false);
$fee        = (float)($membership->total_cost ?? 0);
$isFree     = $fee <= 0;

$awaitingOfflinePayment = $awaitingOfflinePayment ?? false;
$offlineInstructions    = $offlineInstructions ?? null;
$memberships  = $memberships  ?? [];
$nextPackages = $nextPackages ?? [];
$nextWindows  = $nextWindows  ?? [];

// A session running out inside a month is the point at which the member needs to
// act, so it is called out rather than left to be read off a date.
$EXPIRY_NOTICE_DAYS = 30;
$fmtDay = fn($d) => $d->i18nFormat(\IntlDateFormatter::MEDIUM);

$this->assign('title', __('Registration — {0}', $seasonName));
?>

<div class="container py-4" style="max-width:720px">

    <!-- Header -->
    <div class="mb-4 d-flex align-items-center gap-3">
        <?php if ($awaitingOfflinePayment): ?>
        <span class="badge text-bg-info fs-6 px-3 py-2">
            <i class="bi bi-hourglass-split me-1"></i><?= __('Awaiting payment') ?>
        </span>
        <?php elseif ($isDraft): ?>
        <span class="badge text-bg-warning fs-6 px-3 py-2">
            <i class="bi bi-hourglass-split me-1"></i><?= __('Incomplete') ?>
        </span>
        <?php else: ?>
        <span class="badge text-bg-success fs-6 px-3 py-2">
            <i class="bi bi-check-circle-fill me-1"></i><?= __('Confirmed') ?>
        </span>
        <?php endif; ?>
        <div>
            <h1 class="h4 fw-bold mb-0"><?= h($seasonName) ?></h1>
            <div class="text-muted small">
                <i class="bi bi-calendar3 me-1"></i>
                <?= h($season->start_date?->i18nFormat(\IntlDateFormatter::LONG) ?? '') ?>
                <?php if ($season->end_date): ?>
                — <?= h($season->end_date->i18nFormat(\IntlDateFormatter::LONG)) ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($awaitingOfflinePayment): ?>
    <div class="alert alert-info d-flex gap-2 mb-4">
        <i class="bi bi-hourglass-split flex-shrink-0 mt-1" aria-hidden="true"></i>
        <div>
            <strong><?= __('We are waiting for your payment.') ?></strong><br>
            <?= __('You have finished registering. A club volunteer records cheques and e-transfers by hand, so your registration will be marked complete a few days after your payment arrives — there is nothing further you need to do.') ?>
            <?php if ($offlineInstructions !== null): ?>
            <div class="mt-3"><?= $this->RichText->html($offlineInstructions) ?></div>
            <?php endif; ?>
            <div class="mt-3">
                <a href="/seasons/register/<?= (int)$season->id ?>" class="btn btn-primary btn-sm">
                    <i class="bi bi-credit-card me-1" aria-hidden="true"></i><?= __('Pay by card instead') ?>
                </a>
            </div>
        </div>
    </div>
    <?php elseif ($isDraft): ?>
    <div class="alert alert-warning d-flex gap-2 mb-4">
        <i class="bi bi-exclamation-triangle-fill flex-shrink-0 mt-1"></i>
        <div>
            <strong><?= __('Your registration is not yet complete.') ?></strong><br>
            <?= __('Return to the registration wizard to finish and confirm your spot for this season.') ?>
            <div class="mt-2">
                <a href="/seasons/register/<?= (int)$season->id ?>" class="btn btn-warning btn-sm">
                    <i class="bi bi-pencil me-1"></i><?= __('Complete Registration') ?>
                </a>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="alert alert-success d-flex gap-2 mb-4">
        <i class="bi bi-check-circle-fill flex-shrink-0 mt-1"></i>
        <div>
            <?= __('Your registration for this season is confirmed. We look forward to seeing you in the water!') ?>
        </div>
    </div>
    <?php endif; ?>

    <?php
    // The soonest expiry among everything still running. Shown up top because a
    // member whose session ends in three weeks needs to know before they scroll.
    $expiringSoon = null;
    foreach ($memberships as $row) {
        if (!$row['hasWindow'] || $row['daysLeft'] < 0 || $row['daysLeft'] > $EXPIRY_NOTICE_DAYS) {
            continue;
        }
        if ($expiringSoon === null || $row['daysLeft'] < $expiringSoon['daysLeft']) {
            $expiringSoon = $row;
        }
    }
    ?>
    <?php if ($expiringSoon !== null): ?>
    <div class="alert alert-warning d-flex gap-2 mb-4">
        <i class="bi bi-clock-history flex-shrink-0 mt-1" aria-hidden="true"></i>
        <div>
            <strong>
                <?= $expiringSoon['daysLeft'] === 0
                    ? __('Your {0} ends today.', hd($expiringSoon['package']->name ?? __('membership')))
                    : __('Your {0} ends on {1}.',
                        hd($expiringSoon['package']->name ?? __('membership')),
                        h($fmtDay($expiringSoon['window']['end']))) ?>
            </strong>
            <?php if (!empty($nextPackages)): ?>
            <br><?= __('You can register for the next session below to keep swimming without a break.') ?>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Membership summary -->
    <div class="card shadow-sm mb-4">
        <div class="card-header fw-semibold bg-white">
            <i class="bi bi-person-badge me-2"></i><?= __('Membership Summary') ?>
        </div>
        <div class="card-body p-0">
            <table class="table table-sm table-borderless mb-0">
                <tbody>
                    <tr>
                        <th class="col-5 fw-normal text-muted ps-3"><?= __('Package') ?></th>
                        <td><?= hd($membership->season_membership_package->labelled_name ?? '—') ?></td>
                    </tr>
                    <?php
                    // Coverage dates for the membership this summary describes.
                    $summaryRow = null;
                    foreach ($memberships as $row) {
                        if ((string)$row['membership']->id === (string)$membership->id) { $summaryRow = $row; break; }
                    }
                    ?>
                    <?php if ($summaryRow !== null && $summaryRow['hasWindow']): ?>
                    <tr>
                        <th class="fw-normal text-muted ps-3"><?= __('Covers') ?></th>
                        <td>
                            <?= h($fmtDay($summaryRow['window']['start'])) ?>
                            &ndash;
                            <?= h($fmtDay($summaryRow['window']['end'])) ?>
                            <?php if ($summaryRow['daysLeft'] < 0): ?>
                            <span class="badge text-bg-secondary ms-1"><?= __('Ended') ?></span>
                            <?php elseif ($summaryRow['daysLeft'] <= $EXPIRY_NOTICE_DAYS): ?>
                            <span class="badge text-bg-warning ms-1">
                                <i class="bi bi-clock-history me-1" aria-hidden="true"></i>
                                <?= $summaryRow['daysLeft'] === 0
                                    ? __('Ends today')
                                    : __n('Ends in {0} day', 'Ends in {0} days', $summaryRow['daysLeft'], $summaryRow['daysLeft']) ?>
                            </span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <?php if ($membership->club_practice_group): ?>
                    <tr>
                        <th class="fw-normal text-muted ps-3"><?= __('Practice Group') ?></th>
                        <td><?= hd($membership->club_practice_group->name ?? '') ?></td>
                    </tr>
                    <?php endif; ?>
                    <?php if (!empty($rebates)): ?>
                    <tr>
                        <th class="fw-normal text-muted ps-3"><?= __('Membership fee') ?></th>
                        <td>$<?= number_format((float)($regularFee ?? $fee), 2) ?></td>
                    </tr>
                    <?php foreach ($rebates as $rebate): ?>
                    <tr>
                        <th class="fw-normal text-success ps-3">
                            <?= hd($rebate['label']) ?>
                            <?php if (!empty($rebate['notes'])): ?>
                            <small class="text-muted d-block"><?= hd($rebate['notes']) ?></small>
                            <?php endif; ?>
                        </th>
                        <td class="text-success">&minus; $<?= number_format((float)$rebate['amount'], 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    <tr>
                        <th class="fw-normal text-muted ps-3"><?= empty($rebates) ? __('Fee') : __('Total') ?></th>
                        <td class="fw-semibold<?= $isFree ? ' text-success' : '' ?>">
                            <?= $isFree ? __('Free') : ('$' . number_format($fee, 2)) ?>
                        </td>
                    </tr>
                    <?php if (!$isFree): ?>
                    <tr>
                        <th class="fw-normal text-muted ps-3"><?= __('Payment') ?></th>
                        <td>
                            <?php if ($membership->is_paid): ?>
                            <span class="badge text-bg-success"><?= __('Paid') ?></span>
                            <?php else: ?>
                            <span class="badge text-bg-warning"><?= __('Pending') ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if (count($memberships) > 1): ?>
    <!-- Every session held for this season -->
    <div class="card shadow-sm mb-4">
        <div class="card-header fw-semibold bg-white">
            <i class="bi bi-calendar2-check me-2"></i><?= __('Your Sessions This Season') ?>
        </div>
        <div class="card-body p-0">
            <table class="table table-sm mb-0 align-middle">
                <tbody>
                    <?php foreach ($memberships as $row): ?>
                    <tr>
                        <td class="ps-3">
                            <?= hd($row['package']->labelled_name ?? '—') ?>
                            <?php if (!($row['membership']->is_complete ?? false)): ?>
                            <span class="badge text-bg-warning ms-1"><?= __('Incomplete') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-muted small">
                            <?php if ($row['hasWindow']): ?>
                            <?= h($fmtDay($row['window']['start'])) ?> &ndash; <?= h($fmtDay($row['window']['end'])) ?>
                            <?php else: ?>
                            <?= __('Full season') ?>
                            <?php endif; ?>
                        </td>
                        <td class="text-end pe-3">
                            <?php if ($row['daysLeft'] < 0): ?>
                            <span class="badge text-bg-secondary"><?= __('Ended') ?></span>
                            <?php elseif ($row['hasWindow'] && $row['daysLeft'] <= $EXPIRY_NOTICE_DAYS): ?>
                            <span class="badge text-bg-warning">
                                <?= $row['daysLeft'] === 0 ? __('Ends today') : __n('Ends in {0} day', 'Ends in {0} days', $row['daysLeft'], $row['daysLeft']) ?>
                            </span>
                            <?php else: ?>
                            <span class="badge text-bg-success"><?= __('Active') ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($nextPackages)): ?>
    <!-- Sessions that start after everything currently held runs out -->
    <div class="card shadow-sm mb-4 border-primary">
        <div class="card-header fw-semibold bg-white">
            <i class="bi bi-plus-circle me-2"></i><?= __('Register for the Next Session') ?>
        </div>
        <div class="card-body">
            <p class="text-muted small">
                <?= __('These packages cover dates beyond your current registration. Registering for one adds a session — it does not change or replace what you already have.') ?>
            </p>
            <div class="list-group">
                <?php foreach ($nextPackages as $pkg): ?>
                <?php $w = $nextWindows[(int)$pkg->id] ?? null; ?>
                <div class="list-group-item d-flex justify-content-between align-items-center gap-3 flex-wrap">
                    <div>
                        <div class="fw-semibold"><?= hd($pkg->name ?? '') ?><?= $this->element('package_audience', ['package' => $pkg]) ?></div>
                        <?php if ($w !== null): ?>
                        <div class="small text-muted">
                            <i class="bi bi-calendar-range me-1" aria-hidden="true"></i>
                            <?= __('Covers {0} to {1}', h($fmtDay($w['start'])), h($fmtDay($w['end']))) ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($pkg->weekly_practice_limit !== null): ?>
                        <div class="small text-muted">
                            <i class="bi bi-calendar-check me-1" aria-hidden="true"></i>
                            <?= __('Practices included: {0} a week', rtrim(rtrim(number_format((float)$pkg->weekly_practice_limit, 2), '0'), '.')) ?>
                            <?php if ($pkg->total_practice_limit !== null): ?>
                            &middot; <?= __('{0} total', rtrim(rtrim(number_format((float)$pkg->total_practice_limit, 2), '0'), '.')) ?>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="text-end">
                        <div class="fw-bold text-primary mb-1">
                            <?= ($pkg->fee !== null && $pkg->fee > 0)
                                ? '$' . number_format((float)$pkg->fee, 2)
                                : __('Free') ?>
                        </div>
                        <a class="btn btn-sm btn-primary"
                           href="/seasons/register-session/<?= (int)$season->id ?>/<?= (int)$pkg->id ?>">
                            <i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i><?= __('Register') ?>
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Store purchases -->
    <?php if (!empty($purchases['regular']) || !empty($purchases['group'])): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header fw-semibold bg-white">
            <i class="bi bi-bag-check me-2"></i><?= __('Store Purchases') ?>
        </div>
        <div class="card-body p-0">
            <table class="table table-sm mb-0 align-middle">
                <tbody>
                    <?php foreach ($purchases['regular'] as $line): ?>
                    <tr>
                        <td class="ps-3">
                            <?= hd($line['name']) ?><?= !empty($line['size']) ? ' <span class="text-muted">(' . hd($line['size']) . ')</span>' : '' ?>
                            <?php if ((int)$line['qty'] > 1): ?><span class="text-muted">&times; <?= (int)$line['qty'] ?></span><?php endif; ?>
                        </td>
                        <td class="text-end pe-3"><?= $this->Number->currency($line['line_total']) ?></td>
                    </tr>
                    <?php endforeach; ?>

                    <?php if (!empty($purchases['group'])): ?>
                    <tr class="table-light">
                        <td colspan="2" class="ps-3 small text-muted">
                            <i class="bi bi-people me-1"></i><?= __('Group order') ?>
                            <?php if (!empty($purchases['deadline'])): ?>
                            — <?= __('fulfilled together by the club (collected until {0})', h($purchases['deadline'])) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php foreach ($purchases['group'] as $line): ?>
                    <tr>
                        <td class="ps-3">
                            <?= hd($line['name']) ?><?= !empty($line['size']) ? ' <span class="text-muted">(' . hd($line['size']) . ')</span>' : '' ?>
                            <?php if ((int)$line['qty'] > 1): ?><span class="text-muted">&times; <?= (int)$line['qty'] ?></span><?php endif; ?>
                        </td>
                        <td class="text-end pe-3"><?= $this->Number->currency($line['line_total']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>

                    <tr class="border-top">
                        <th class="ps-3 fw-normal text-muted"><?= __('Store total') ?></th>
                        <td class="text-end pe-3 fw-semibold"><?= $this->Number->currency($purchases['regularTotal'] + $purchases['groupTotal']) ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Upcoming practices -->
    <?php if (!empty($nextPractices)): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header fw-semibold bg-white">
            <i class="bi bi-calendar-week me-2"></i><?= __('Upcoming Practices') ?>
        </div>
        <div class="list-group list-group-flush">
            <?php foreach ($nextPractices as $practice): ?>
            <div class="list-group-item d-flex gap-3 align-items-start py-3">
                <div class="text-center bg-light border rounded px-3 py-2 flex-shrink-0" style="min-width:60px">
                    <div class="fw-bold text-primary" style="font-size:1.1rem">
                        <?= h($practice->date?->format('j') ?? '') ?>
                    </div>
                    <div class="text-muted small text-uppercase">
                        <?= h($practice->date?->i18nFormat('MMM') ?? '') ?>
                    </div>
                </div>
                <div>
                    <div class="fw-semibold">
                        <?= h($practice->date?->i18nFormat('EEEE') ?? '') ?>
                    </div>
                    <div class="text-muted small">
                        <i class="bi bi-clock me-1"></i>
                        <?= h(LocalDate::time($practice->start_time)) ?>
                        <?php if ($practice->end_time): ?>
                        – <?= h(LocalDate::time($practice->end_time)) ?>
                        <?php endif; ?>
                    </div>
                    <?php if ($practice->place): ?>
                    <div class="text-muted small">
                        <i class="bi bi-geo-alt me-1"></i>
                        <?= hd($practice->place->name ?? '') ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Actions -->
    <div class="d-flex flex-wrap gap-2">
        <a href="/seasons/view/<?= (int)$season->id ?>" class="btn btn-outline-secondary">
            <i class="bi bi-calendar3 me-1"></i><?= __('View Season') ?>
        </a>
        <?php if ($isDraft): ?>
        <a href="/seasons/register/<?= (int)$season->id ?>" class="btn btn-primary">
            <i class="bi bi-pencil me-1"></i><?= __('Complete Registration') ?>
        </a>
        <?php else: ?>
        <a href="/" class="btn btn-primary">
            <i class="bi bi-house me-1"></i><?= __('Home') ?>
        </a>
        <?php endif; ?>
    </div>

</div>
