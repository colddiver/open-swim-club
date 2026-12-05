<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonMembership $membership
 * @var array $users
 * @var array $seasons
 * @var array $membershipPackages
 * @var array $rebateTypesData
 * @var float $totalPaid
 * @var string|null $stripeChargeId
 * @var string $governingBodyName
 * @var array{history: array, refundable: array} $ledger
 * @var float $amountDue
 * @var array<string, string> $paymentMethods
 * @var array<int, string> $refundReasons
 * @var array{locked: bool, explicit: bool, at: ?object, reason: string} $lockState
 * @var bool $booksClosed
 * @var array<string, string|null> $deleteBlockers
 * @var string $returnTo
 */
$this->assign('title', __('Edit Membership') . ' #' . $membership->id);

$packageFee    = (float)($membership->season_membership_package->fee ?? 0);
$rebatesTotal  = array_sum(array_column($membership->season_membership_rebates ?? [], 'amount'));
$computedTotal = max(0, round($packageFee - $rebatesTotal, 2));
$totalCost     = $membership->total_cost !== null ? (float)$membership->total_cost : $computedTotal;
$refundAmount  = $totalPaid > $totalCost ? round($totalPaid - $totalCost, 2) : 0;
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/season/memberships/view/' . $membership->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>

<?php if ($refundAmount > 0): ?>
<div class="alert alert-warning mb-3">
    <div class="d-flex align-items-center gap-2">
        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
        <span><?= __('A refund of {0} may be required — the member has already paid {1} but the current total is {2}.', $this->Number->currency($refundAmount), $this->Number->currency($totalPaid), $this->Number->currency($totalCost)) ?></span>
    </div>
    <div class="mt-2">
        <?php if (!empty($stripeChargeId)): ?>
        <?= $this->Form->postLink(
            '<i class="bi bi-cash-coin me-1"></i>' . __('Issue Stripe refund of {0}', $this->Number->currency($refundAmount)),
            '/admin/season/memberships/refund/' . $membership->id,
            [
                'class'   => 'btn btn-danger btn-sm',
                'escape'  => false,
                'confirm' => __('This will issue a REAL refund of {0} back to the member’s original payment method through Stripe. This moves money and cannot be undone. Proceed?', $this->Number->currency($refundAmount)),
            ]
        ) ?>
        <small class="text-muted d-block mt-1"><?= __('Refunds to the card charged via Stripe.') ?></small>
        <?php else: ?>
        <p class="mb-1 small"><?= __('No online (Stripe) charge is on record, so this refund must be issued manually (e.g. eTransfer or cheque).') ?></p>
        <?= $this->Form->postLink(
            '<i class="bi bi-journal-check me-1"></i>' . __('Record manual refund of {0}', $this->Number->currency($refundAmount)),
            '/admin/season/memberships/refund/' . $membership->id,
            [
                'class'   => 'btn btn-outline-danger btn-sm',
                'escape'  => false,
                'confirm' => __('Confirm you have refunded {0} to the member outside the system. This records the refund so the balance is correct — it does NOT move any money itself. Proceed?', $this->Number->currency($refundAmount)),
            ]
        ) ?>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?= $this->Form->create($membership, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">

    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Membership Details') ?></div>
            <div class="card-body">
                <?= $this->element('user_autocomplete', ['name' => 'user_id', 'users' => $users, 'selId' => $membership->user_id ?? '', 'label' => __('Member'), 'required' => true]) ?>
                <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'required' => true]) ?>
                <?= $this->Form->control('season_membership_package_id', ['options' => $membershipPackages, 'empty' => __('-- Select Package --'), 'label' => __('Package')]) ?>

                <fieldset class="border rounded p-2 mt-3">
                    <legend class="float-none w-auto px-2 fs-6 text-muted mb-0"><?= __('Club registration') ?></legend>
                    <div class="row g-2">
                        <div class="col-6"><?= $this->Form->control('is_waiver_accepted', ['type' => 'checkbox', 'label' => __('Waiver accepted')]) ?></div>
                        <div class="col-6"><?= $this->Form->control('is_paid', ['type' => 'checkbox', 'label' => __('Paid')]) ?></div>
                        <div class="col-6"><?= $this->Form->control('is_complete', ['type' => 'checkbox', 'label' => __('Complete')]) ?></div>
                        <?php // Cancelling is a workflow, not a flag: it has to face the
                              // registrar with what was paid and what should go back. Ticking
                              // a box here could cancel a paid membership and leave the member
                              // silently un-refunded, so the decision lives on its own screen. ?>
                        <div class="col-6">
                            <label class="form-label d-block"><?= __('Cancelled') ?></label>
                            <?php if ($membership->is_cancelled ?? false): ?>
                            <span class="badge text-bg-danger"><?= __('Yes') ?></span>
                            <?php if ($membership->cancelled_at): ?>
                            <small class="text-muted d-block"><?= h($membership->cancelled_at->i18nFormat(\IntlDateFormatter::MEDIUM)) ?></small>
                            <?php endif; ?>
                            <?php else: ?>
                            <?= $this->Html->link(
                                '<i class="bi bi-x-octagon me-1" aria-hidden="true"></i>' . __('Cancel this membership'),
                                '/admin/season/memberships/cancel/' . $membership->id,
                                ['class' => 'btn btn-sm btn-outline-danger', 'escape' => false]
                            ) ?>
                            <small class="text-muted d-block mt-1"><?= __('Handles the refund at the same time.') ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="border rounded p-2 mt-3">
                    <legend class="float-none w-auto px-2 fs-6 text-muted mb-0"><?= $governingBodyName
                        ? __('{0} registration', hd($governingBodyName))
                        : __('Governing body registration') ?></legend>
                    <?= $this->Form->control('is_registered_with_governing_body', ['type' => 'checkbox', 'label' => __('Registered with {0}', $governingBodyName)]) ?>
                    <p class="form-text mb-0"><?= __('Filed by an admin on the governing body’s portal after the member registers.') ?></p>
                    <?php if ($membership->is_complete && !$membership->is_registered_with_governing_body): ?>
                    <span class="badge text-bg-warning mt-1"><i class="bi bi-hourglass-split me-1"></i><?= __('Awaiting governing-body registration') ?></span>
                    <?php endif; ?>
                </fieldset>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Cost') ?></div>
            <div class="card-body">
                <table class="table table-sm mb-3">
                    <tbody>
                        <tr>
                            <td class="text-muted"><?= __('Package fee') ?></td>
                            <td class="text-end" colspan="2"><?= $this->Number->currency($packageFee) ?></td>
                        </tr>
                        <?php foreach ($membership->season_membership_rebates ?? [] as $rebate): ?>
                        <tr>
                            <td>
                                <?= hd($rebate->season_rebate_type->name ?? $rebate->season_rebate_type->code ?? '—') ?>
                                <?php if (!empty($rebate->notes)): ?>
                                <small class="text-muted d-block"><?= hd($rebate->notes) ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-success">− <?= $this->Number->currency($rebate->amount) ?></td>
                            <td class="text-end" style="width:1%">
                                <?= $this->Form->postLink(
                                    '<i class="bi bi-trash"></i>',
                                    '/admin/season/memberships/delete-rebate/' . $membership->id . '/' . $rebate->id,
                                    ['class' => 'btn btn-outline-danger btn-sm', 'escape' => false,
                                     'confirm' => __('Remove this rebate?')]
                                ) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <tr class="table-light fw-semibold">
                            <td><?= __('Computed total') ?></td>
                            <td class="text-end" colspan="2"><?= $this->Number->currency($computedTotal) ?></td>
                        </tr>
                    </tbody>
                </table>
                <div class="mb-0">
                    <label class="form-label" for="total-cost">
                        <?= __('Final Cost ($)') ?>
                        <small class="text-muted fw-normal"><?= __('Override if needed') ?></small>
                    </label>
                    <input type="number" name="total_cost" id="total-cost" class="form-control" value="<?= h($totalCost) ?>" min="0" step="0.01">
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/season/memberships/view/' . $membership->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>

<?php // After the form has closed: the refund, record and delete forms in the card
      // would be discarded by the browser as forms nested inside this one. ?>
<div class="row g-3 mt-1">
    <?= $this->element('admin/membership_payments_card', compact(
        'membership', 'ledger', 'totalPaid', 'amountDue', 'paymentMethods', 'refundReasons',
        'booksClosed', 'lockState', 'returnTo', 'deleteBlockers'
    )) ?>
</div>

<div class="row g-3 mt-1">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Add Rebate') ?></div>
            <div class="card-body">
                <?= $this->element('admin/membership_rebate_form', [
                    'membership'      => $membership,
                    'rebateTypesData' => $rebateTypesData,
                    'packageFee'      => $packageFee,
                    'rebatesTotal'    => (float)$rebatesTotal,
                    'returnTo'        => 'edit',
                ]) ?>
            </div>
        </div>
    </div>
</div>

<?= $this->element('user_autocomplete_script', ['users' => $users]) ?>
