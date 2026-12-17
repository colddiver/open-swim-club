<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonMembership $membership
 * @var float $totalPaid
 * @var float $amountDue
 * @var array $rebateTypesData
 * @var array{history: array, refundable: array} $ledger
 * @var array<string, string> $paymentMethods
 * @var array<int, string> $refundReasons
 * @var array{locked: bool, explicit: bool, at: ?object, reason: string} $lockState
 * @var array<string, string|null> $deleteBlockers
 * @var array<int, array{key: string, title: string, action: string}> $warnings
 */

use App\Lib\LocalDate;

$this->assign('title', __('Membership') . ' #' . $membership->id);

$packageFee   = (float)($membership->season_membership_package->fee ?? 0);
$rebatesTotal = array_sum(array_column($membership->season_membership_rebates ?? [], 'amount'));
$refundAmount = $totalPaid > (float)($membership->total_cost ?? 0)
    ? round($totalPaid - (float)$membership->total_cost, 2)
    : 0;
$isAdminCreated = (bool)($membership->is_admin_created ?? false);
$incomplete     = !($membership->is_complete ?? false) && !($membership->is_cancelled ?? false);

$booksClosed = (bool)($lockState['locked'] ?? false);

// Where the season manager wants to be sent back to, when it linked us here.
$returnTo = (string)$this->getRequest()->getQuery('redirect');
$returnTo = str_starts_with($returnTo, '/') && !str_starts_with($returnTo, '//') ? $returnTo : '';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->element('admin/back_button', ['default' => '/admin/season/memberships', 'class' => 'btn btn-outline-secondary']) ?>
    <div class="d-flex gap-2">
        <?php if ($isAdminCreated && $incomplete): ?>
        <?= $this->Form->postLink(
            '<i class="bi bi-send me-1" aria-hidden="true"></i>' . ($membership->invitation_sent_at ? __('Resend Invitation') : __('Send Invitation')),
            '/admin/season/memberships/send-invitation/' . $membership->id,
            ['class' => 'btn ' . ($membership->invitation_sent_at ? 'btn-outline-primary' : 'btn-success'), 'escapeTitle' => false,
             'confirm' => __('Email {0} the invitation to complete their registration?', $membership->user->email ?? __('this member'))]
        ) ?>
        <?php elseif (!($membership->is_complete ?? false) && !($membership->is_cancelled ?? false)): ?>
        <?= $this->Form->postLink(
            '<i class="bi bi-envelope me-1" aria-hidden="true"></i>' . __('Resend Notification'),
            '/admin/season/memberships/resend-notification/' . $membership->id,
            ['class' => 'btn btn-outline-warning', 'escapeTitle' => false,
             'confirm' => __('Resend the incomplete-membership notification to {0}?', $membership->user->email ?? __('this member'))]
        ) ?>
        <?php endif; ?>
        <?php if (!($membership->is_cancelled ?? false) && !$booksClosed): ?>
        <?= $this->Html->link(
            '<i class="bi bi-x-octagon me-1" aria-hidden="true"></i>' . __('Cancel Membership'),
            '/admin/season/memberships/cancel/' . $membership->id . ($returnTo !== '' ? '?redirect=' . urlencode($returnTo) : ''),
            ['class' => 'btn btn-outline-danger', 'escapeTitle' => false]
        ) ?>
        <?php endif; ?>
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/season/memberships/edit/' . $membership->id, ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/season/memberships/delete/' . $membership->id, ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this membership?')]) ?>
    </div>
</div>

<?php // First thing on the page: this is where the season Overview sends whoever it warned. ?>
<?= $this->element('registration_warning', [
    'entries' => $warnings,
    'spellOut' => true,
    'membership' => $membership,
]) ?>

<?php if ($membership->is_cancelled ?? false): ?>
<div class="alert alert-secondary d-flex align-items-center gap-2 mb-3">
    <i class="bi bi-x-octagon-fill fs-5" aria-hidden="true"></i>
    <span>
        <?= $membership->cancelled_at
            ? __('Cancelled on {0}.', h(LocalDate::day($membership->cancelled_at)))
            : __('This membership is cancelled.') ?>
        <?php if (!empty($membership->cancellation_notes)): ?>
        <span class="text-muted"><?= hd($membership->cancellation_notes) ?></span>
        <?php endif; ?>
    </span>
</div>
<?php endif; ?>

<?php if ($refundAmount > 0): ?>
<div class="alert alert-warning d-flex align-items-center gap-2 mb-3">
    <i class="bi bi-exclamation-triangle-fill fs-5"></i>
    <span>
        <?= __('A refund of {0} may be required — the member paid {1} but the current total is {2}.', $this->Number->currency($refundAmount), $this->Number->currency($totalPaid), $this->Number->currency((float)$membership->total_cost)) ?>
        <?= $this->Html->link(__('Issue it below.'), '#payments', ['class' => 'alert-link']) ?>
    </span>
</div>
<?php endif; ?>

<?php if ($isAdminCreated && $incomplete): ?>
<div class="alert <?= $membership->invitation_sent_at ? 'alert-info' : 'alert-secondary' ?> d-flex align-items-center gap-2 mb-3">
    <i class="bi <?= $membership->invitation_sent_at ? 'bi-envelope-check' : 'bi-envelope-exclamation' ?> fs-5"></i>
    <span>
        <?php if ($membership->invitation_sent_at): ?>
        <?= __('Invitation sent {0}. Use “Resend Invitation” only if the member did not receive it.', LocalDate::day($membership->invitation_sent_at)) ?>
        <?php else: ?>
        <?= __('This registration is a draft — the member has not been invited yet. Review the details, then use “Send Invitation”.') ?>
        <?php endif; ?>
    </span>
</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Membership Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Member') ?></dt>
                    <dd class="col-sm-7"><?= hd($membership->user->full_name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Season') ?></dt>
                    <dd class="col-sm-7"><?= hd($membership->season->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Package') ?></dt>
                    <dd class="col-sm-7"><?= hd($membership->season_membership_package->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Age Group') ?></dt>
                    <dd class="col-sm-7"><?= h($membership->swim_age_group->label ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Waiver Accepted') ?></dt>
                    <dd class="col-sm-7"><?= ($membership->is_waiver_accepted ?? false) ? '<span class="badge text-bg-success">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Paid') ?></dt>
                    <dd class="col-sm-7"><?= ($membership->is_paid ?? false) ? '<span class="badge text-bg-success">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                    <?php // The body's own name: "Governing Body: Yes" tells a reader nothing
                          // they did not already know. FB-0026. ?>
                    <dt class="col-sm-5"><?= $govBodyName
                        ? __('Registered with {0}', hd($govBodyName))
                        : __('Registered with the governing body') ?></dt>
                    <dd class="col-sm-7"><?= ($membership->is_registered_with_governing_body ?? false) ? '<span class="badge text-bg-success">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Complete') ?></dt>
                    <dd class="col-sm-7"><?= ($membership->is_complete ?? false) ? '<span class="badge text-bg-success">' . __('Yes') . '</span>' : '<span class="badge text-bg-warning">' . __('No') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Cancelled') ?></dt>
                    <dd class="col-sm-7"><?= ($membership->is_cancelled ?? false) ? '<span class="badge text-bg-danger">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <?php
    /* The swimmer as the governing body's own form asks for them. Filing a
       registration means copying these across one at a time, and hunting them
       down on the member's account first is the part that wastes an evening. */
    $swimmer  = $membership->user;
    $birth    = $swimmer?->date_of_birth;
    $age      = $birth ? $birth->diffInYears(\Cake\I18n\Date::now()) : null;
    $location = $swimmer?->location;
    ?>
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Swimmer Details') ?></span>
                <?php if ($swimmer): ?>
                <?= $this->Html->link(
                    '<i class="bi bi-person-gear"></i>',
                    '/admin/users/edit/' . $swimmer->id,
                    ['class' => 'btn btn-sm btn-outline-secondary ms-auto', 'escapeTitle' => false,
                     'title' => __('Edit the member’s account')]
                ) ?>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Full name') ?></dt>
                    <dd class="col-sm-7"><?= hd($swimmer->full_name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Date of birth') ?></dt>
                    <dd class="col-sm-7">
                        <?= $birth ? h($birth->i18nFormat(\IntlDateFormatter::LONG)) : '—' ?>
                        <?php if ($age !== null): ?>
                            <span class="text-muted small">(<?= __('{0} years old', $age) ?>)</span>
                        <?php endif; ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Gender') ?></dt>
                    <dd class="col-sm-7"><?= hd($swimmer->swim_gender->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Email') ?></dt>
                    <dd class="col-sm-7">
                        <?php if (!empty($swimmer->email)): ?>
                            <a href="mailto:<?= h($swimmer->email) ?>"><?= h($swimmer->email) ?></a>
                        <?php else: ?>—<?php endif; ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Phone') ?></dt>
                    <dd class="col-sm-7"><?= h($swimmer->phone ?: '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Address') ?></dt>
                    <dd class="col-sm-7"><?= hd($swimmer->address_line ?? '—') ?></dd>
                    <?php if ($location): ?>
                    <dt class="col-sm-5"><?= __('Postal code') ?></dt>
                    <dd class="col-sm-7"><?= h($location->postal_code ?: '—') ?>
                        <?php if ($location->state_code): ?>
                            <span class="text-muted small"><?= h($location->state_code) ?></span>
                        <?php endif; ?>
                    </dd>
                    <?php endif; ?>
                    <?php if ($govYear): ?>
                    <dt class="col-sm-5"><?= hd($govBodyName ?: __('Governing body')) ?></dt>
                    <dd class="col-sm-7">
                        <?php if ($govRegistration): ?>
                            <span class="badge text-bg-success"><?= __('Registered') ?></span>
                            <?php if ($govRegistration->registration_number): ?>
                                <span class="ms-1"><?= h($govRegistration->registration_number) ?></span>
                            <?php endif; ?>
                            <div class="text-muted small">
                                <?= __('on {0}', h($govRegistration->registered_on?->i18nFormat(\IntlDateFormatter::MEDIUM))) ?>
                            </div>
                        <?php else: ?>
                            <span class="badge text-bg-secondary"><?= __('Not registered') ?></span>
                        <?php endif; ?>
                    </dd>
                    <?php endif; ?>
                </dl>

                <?php if ($govYear): ?>
                <hr>
                <?= $this->Form->create(null, [
                    'url' => '/admin/season/memberships/mark-governing-body/' . $membership->id,
                    'class' => 'row g-2 align-items-end',
                ]) ?>
                    <?php if (!$govRegistration): ?>
                    <div class="col-sm-7">
                        <?= $this->Form->control('registration_number', [
                            'label' => __('Registration number (optional)'),
                            'required' => false,
                            'templates' => ['inputContainer' => '<div class="{{type}}{{required}}">{{content}}</div>'],
                        ]) ?>
                    </div>
                    <div class="col-sm-5">
                        <?= $this->Form->hidden('registered', ['value' => 1]) ?>
                        <button type="submit" class="btn btn-primary btn-sm w-100">
                            <i class="bi bi-check-circle me-1"></i><?= __('Mark registered with {0}', hd($govBodyName ?: __('the governing body'))) ?>
                        </button>
                    </div>
                    <div class="col-12">
                        <div class="form-text">
                            <?= __('Records the filing for {0}, and the club’s per-swimmer fee follows it.', h($govYear->year_label)) ?>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="col-12">
                        <?= $this->Form->hidden('registered', ['value' => 0]) ?>
                        <button type="submit" class="btn btn-outline-danger btn-sm">
                            <i class="bi bi-x-circle me-1"></i><?= __('Undo this registration') ?>
                        </button>
                    </div>
                    <?php endif; ?>
                <?= $this->Form->end() ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Cost') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <tbody>
                        <tr>
                            <td class="text-muted ps-3"><?= __('Package fee') ?></td>
                            <td class="text-end pe-3"><?= $this->Number->currency($packageFee) ?></td>
                        </tr>
                        <?php foreach ($membership->season_membership_rebates ?? [] as $rebate): ?>
                        <tr>
                            <td class="ps-3">
                                <?= hd($rebate->season_rebate_type->name ?? $rebate->season_rebate_type->code ?? '—') ?>
                                <?php if (!empty($rebate->notes)): ?>
                                <small class="text-muted d-block"><?= hd($rebate->notes) ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-success pe-3">− <?= $this->Number->currency($rebate->amount) ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <tr class="table-light fw-semibold">
                            <td class="ps-3"><?= __('Total') ?></td>
                            <td class="text-end pe-3"><?= $this->Number->currency((float)($membership->total_cost ?? $packageFee - $rebatesTotal)) ?></td>
                        </tr>
                        <?php if (!($membership->is_paid ?? false)): ?>
                        <tr>
                            <td class="text-muted ps-3"><?= __('Still owing') ?></td>
                            <td class="text-end pe-3"><?= $this->Number->currency((float)($amountDue ?? 0)) ?></td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php
            // Applying a rebate is only meaningful while money is still owed —
            // reducing the fee on a settled membership creates a credit nobody
            // asked for. That case is a refund, in the Payments card below.
            $canRebate = !($membership->is_paid ?? false) && !($membership->is_cancelled ?? false) && !$booksClosed;
            ?>
            <?php if ($canRebate): ?>
            <div class="card-footer bg-white">
                <button class="btn btn-sm btn-outline-success" type="button"
                        data-bs-toggle="collapse" data-bs-target="#rebate-panel"
                        aria-expanded="false" aria-controls="rebate-panel">
                    <i class="bi bi-tag me-1" aria-hidden="true"></i><?= __('Apply a Rebate') ?>
                </button>

                <div class="collapse mt-3" id="rebate-panel">
                    <?= $this->element('admin/membership_rebate_form', [
                        'membership'      => $membership,
                        'rebateTypesData' => $rebateTypesData ?? [],
                        'packageFee'      => $packageFee,
                        'rebatesTotal'    => (float)$rebatesTotal,
                        'returnTo'        => 'view',
                    ]) ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?= $this->element('admin/membership_margin_card', compact('margin', 'govBodyName')) ?>

    <?= $this->element('admin/membership_payments_card', compact(
        'membership', 'ledger', 'totalPaid', 'amountDue', 'paymentMethods', 'refundReasons',
        'booksClosed', 'lockState', 'returnTo', 'deleteBlockers'
    )) ?>
</div>

