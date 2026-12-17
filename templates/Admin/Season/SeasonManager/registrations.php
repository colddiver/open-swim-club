<?php
/**
 * @var \App\View\AppView $this
 * @var array<string, array{kind: string, season: string|null}> $history
 * @var \App\Model\Entity\Season $season
 * @var \App\Model\Entity\SeasonMembership[]|\Cake\Collection\CollectionInterface $memberships
 * @var array $stats
 * @var array $byPackage
 * @var array $byAgeGroup
 * @var array $byPracticeGroup
 * @var array<string, float> $paidAmounts
 * @var bool $booksClosed
 * @var array<string, array<int, array{key: string, title: string, action: string}>> $memberWarnings
 */

use App\Lib\LocalDate;

$this->assign('title', __('Registrations') . ' — ' . hd($season->name));

// Where the screens this page links out to should send Back: those screens
// belong to their own index, which is not where somebody working on a season
// wants to land.
$backToManager = '/admin/season/season-manager/registrations/' . $season->id;
?>
<?= $this->element('season_manager_nav', ['season' => $season, 'activeSection' => 'registrations']) ?>

<?php /* ── Stats bar ── */ ?>
<div class="row g-3 mb-4">
    <?php
    $statCards = [
        ['value' => $stats['total'],     'label' => __('Total'),     'class' => 'text-primary'],
        ['value' => $stats['paid'],      'label' => __('Paid'),      'class' => 'text-success'],
        ['value' => $stats['complete'],  'label' => __('Complete'),  'class' => 'text-info'],
        ['value' => $stats['cancelled'], 'label' => __('Cancelled'), 'class' => 'text-secondary'],
        ['value' => $stats['returning'], 'label' => __('Returning'), 'class' => 'text-primary'],
        ['value' => $stats['new'],       'label' => __('New'),       'class' => 'text-warning'],
    ];
    foreach ($statCards as $c): ?>
    <div class="col-6 col-md-2">
        <div class="card text-center h-100">
            <div class="card-body py-2">
                <div class="fs-3 fw-bold <?= $c['class'] ?>"><?= $c['value'] ?></div>
                <div class="text-muted small"><?= $c['label'] ?></div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mb-4">
    <?php /* ── By Package ── */ ?>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('By Package') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <?php foreach ($byPackage as $pkg => $cnt): ?>
                    <tr><td><?= h($pkg) ?></td><td class="text-end fw-semibold"><?= $cnt ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (empty($byPackage)): ?><tr><td colspan="2" class="text-muted text-center py-2"><?= __('No data') ?></td></tr><?php endif; ?>
                </table>
            </div>
        </div>
    </div>
    <?php /* ── By Age Group ── */ ?>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('By Age Group') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <?php foreach ($byAgeGroup as $grp => $cnt): ?>
                    <tr><td><?= h($grp) ?></td><td class="text-end fw-semibold"><?= $cnt ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (empty($byAgeGroup)): ?><tr><td colspan="2" class="text-muted text-center py-2"><?= __('No data') ?></td></tr><?php endif; ?>
                </table>
            </div>
        </div>
    </div>
    <?php /* ── By Practice Group ── */ ?>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('By Practice Group') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <?php foreach ($byPracticeGroup as $grp => $cnt): ?>
                    <tr><td><?= h($grp) ?></td><td class="text-end fw-semibold"><?= $cnt ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (empty($byPracticeGroup)): ?><tr><td colspan="2" class="text-muted text-center py-2"><?= __('No data') ?></td></tr><?php endif; ?>
                </table>
            </div>
        </div>
    </div>
</div>

<?php /* ── Member list ── */ ?>
<div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
    <div class="small">
        <?php if ($govYear): ?>
        <span class="text-muted"><i class="bi bi-shield-check"></i>
            <?= __('Tracking registrations for the {0} season.', '<strong>' . h($govSeasonLabel ?? $govYear->year_label ?? '') . '</strong>') ?>
        </span>
        <?php else: ?>
        <span class="text-warning-emphasis"><i class="bi bi-exclamation-triangle"></i>
            <?php if (!empty($govBodyName)): ?>
            <?= __('This season does not fall within a {0} season, so registration tracking is unavailable. Add one covering these dates under Governing Bodies.', '<strong>' . h($govBodyName) . '</strong>') ?>
            <?php else: ?>
            <?= __('No governing body is configured, so registration tracking is unavailable. Add one under Governing Bodies.') ?>
            <?php endif; ?>
        </span>
        <?php endif; ?>
    </div>
    <?php // The two buttons travel together on the right; the note about which governing-body
          // season this tracks sits on the left, and `justify-content-between` was pushing one
          // button into the gap between them. ?>
    <div class="d-flex gap-2 flex-wrap">
        <?= $this->Html->link(
            '<i class="bi bi-clipboard-check2 me-1"></i>' . ($govBodyName
                ? h(__('Register with {0}', $govBodyName))
                : __('Register with the governing body')),
            ['action' => 'governingBody', $season->id],
            ['class' => 'btn btn-outline-primary btn-sm', 'escapeTitle' => false],
        ) ?>
        <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('Add Registration'), '/admin/season/memberships/add', ['class' => 'btn btn-primary btn-sm', 'escapeTitle' => false]) ?>
    </div>
</div>

<?php /*
 * Registering somebody is done on the Register with … tab, which shows everything the governing
 * body's form asks for. This column only reports the outcome, so the two screens cannot disagree
 * about who has been filed.
 */ ?>
<div class="card">
    <div class="card-body p-0">
        <table class="table table-hover table-sm mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <?php // Unheaded and narrow, on the edge the eye already runs down. ?>
                    <th style="width:28px"></th>
                    <th><?= __('Name') ?></th>
                    <th><?= __('Package') ?></th>
                    <th><?= __('Age Group') ?></th>
                    <th><?= __('Practice Group') ?></th>
                    <th><?= __('Cost') ?></th>
                    <th><?= __('Paid') ?></th>
                    <th><?= __('Complete') ?></th>
                    <?php if ($govYear): ?>
                    <th class="text-center"><?= $govBodyName
                        ? __('Registered with {0}', h($govBodyName))
                        : __('Registered with the governing body') ?></th>
                    <?php endif; ?>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($memberships) === 0): ?>
                <tr><td colspan="<?= $govYear ? 10 : 9 ?>" class="text-center text-muted py-4"><?= __('No registrations yet.') ?></td></tr>
                <?php endif; ?>
                <?php foreach ($memberships as $m): ?>
                <tr class="<?= $m->is_cancelled ? 'text-decoration-line-through text-muted' : '' ?>">
                    <td class="text-center">
                        <?= $this->element('registration_warning', [
                            'entries' => $memberWarnings[(string)$m->id] ?? [],
                        ]) ?>
                    </td>
                    <td>
                        <div><?= $this->Html->link(h($m->user->full_name ?? '—'), '/admin/season/memberships/view/' . $m->id . '?redirect=' . urlencode($backToManager), ['escapeTitle' => false]) ?></div>
                        <?php // Under the name, always. Beside it, badges of three colours and four
                              // lengths wrapped on some rows and not others, and the column of
                              // names stopped being a column. ?>
                        <?php if ($history[$m->user_id] ?? null): ?>
                        <div class="mt-1"><?= $this->element('registration_history', ['entry' => $history[$m->user_id]]) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?= h($m->season_membership_package->name ?? '—') ?></td>
                    <td><?= h($m->swim_age_group->label ?? '—') ?></td>
                    <td><?= h($m->club_practice_group->name ?? '—') ?></td>
                    <td>$<?= number_format((float)$m->total_cost, 2) ?></td>
                    <td>
                        <?php if ($m->is_paid): ?>
                        <i class="bi bi-check-circle-fill text-success" aria-label="<?= __('Paid') ?>"></i>
                        <?php elseif ($m->offline_payment_requested_at !== null): ?>
                        <?php // Not simply unpaid: the member said they are sending a cheque or
                              // e-transfer, and is waiting on the club to record it. ?>
                        <span class="badge text-bg-info" title="<?= __('Chose to pay by cheque or e-transfer on {0}', h(LocalDate::day($m->offline_payment_requested_at))) ?>">
                            <i class="bi bi-envelope-paper me-1" aria-hidden="true"></i><?= __('Cheque / e-transfer') ?>
                        </span>
                        <?php else: ?>
                        <i class="bi bi-x-circle text-danger" aria-label="<?= __('Unpaid') ?>"></i>
                        <?php endif; ?>
                    </td>
                    <td><?= $m->is_complete ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-hourglass-split text-warning"></i>' ?></td>
                    <?php if ($govYear): ?>
                    <?php
                    $reg = $govRegs[$m->user_id] ?? null;
                    // Read-only: what it says is a fact recorded on the other tab, and the number
                    // and the date it carries are worth keeping in reach, so they go in the title.
                    $regTitle = $reg
                        ? trim(implode(' · ', array_filter([
                            $reg->registration_number
                                ? __('Number {0}', $reg->registration_number)
                                : __('No number recorded'),
                            $reg->registered_on
                                ? $reg->registered_on->i18nFormat(\IntlDateFormatter::MEDIUM)
                                : null,
                        ])))
                        : __('Not registered yet');
                    ?>
                    <td class="text-center">
                        <input type="checkbox" class="form-check-input" disabled
                               <?= $reg ? 'checked' : '' ?>
                               title="<?= h($regTitle) ?>"
                               aria-label="<?= h($regTitle) ?>">
                    </td>
                    <?php endif; ?>
                    <td class="text-end text-nowrap">
                        <?php
                        // The forms that take money in and hand it back live on the
                        // membership page, where there is room to show what was paid
                        // and on which card. These jump straight to the right panel
                        // and come back here, so the registrar never loses the season
                        // they were working through.
                        $memberUrl = '/admin/season/memberships/view/' . $m->id . '?redirect=' . urlencode($backToManager);
                        $paid      = (float)($paidAmounts[$m->id] ?? 0);
                        $owing     = round((float)$m->total_cost - $paid, 2);
                        ?>
                        <div class="btn-group btn-group-sm">
                            <?php if (!$booksClosed && !$m->is_cancelled && $owing > 0): ?>
                            <?= $this->Html->link(
                                '<i class="bi bi-cash-stack"></i>',
                                $memberUrl . '#record-payment',
                                ['class' => 'btn btn-outline-success', 'escapeTitle' => false,
                                 'title' => __('Record a cash, cheque or e-transfer payment ({0} owing)', $this->Number->currency($owing))]
                            ) ?>
                            <?php endif; ?>
                            <?php if (!$booksClosed && $paid > 0): ?>
                            <?= $this->Html->link(
                                '<i class="bi bi-arrow-counterclockwise"></i>',
                                $memberUrl . '#payments',
                                ['class' => 'btn btn-outline-danger', 'escapeTitle' => false,
                                 'title' => __('Refund part or all of the {0} paid', $this->Number->currency($paid))]
                            ) ?>
                            <?php endif; ?>
                            <?php if (!$booksClosed && !$m->is_cancelled): ?>
                            <?= $this->Html->link(
                                '<i class="bi bi-x-octagon"></i>',
                                '/admin/season/memberships/cancel/' . $m->id . '?redirect=' . urlencode($backToManager),
                                ['class' => 'btn btn-outline-warning', 'escapeTitle' => false,
                                 'title' => __('Cancel this membership, settling any refund')]
                            ) ?>
                            <?php endif; ?>
                            <?= $this->Html->link(__('View'), $memberUrl, ['class' => 'btn btn-outline-secondary']) ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->element('paging') ?>
