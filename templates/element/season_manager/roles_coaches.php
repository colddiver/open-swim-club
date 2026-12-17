<?php
/**
 * The coaches section of the season manager's Roles tab. Was the Coaches tab.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var \App\Model\Entity\ClubCoach[]|\Cake\Collection\CollectionInterface $coaches
 * @var array $practiceCounts  [coach_id => int]
 * @var array $paidCounts
 * @var array $payableCounts      [coach_id => int]
 * @var array $coachRoles
 * @var array $users
 * @var object|null $govYear     The governing-body year this season falls in
 * @var array $govRegs           user_id => registration, for that year
 * @var string|null $govBodyName
 */
$base = '/admin/season/season-manager';
?>

<?php if ($govYear): ?>
<?= $this->Form->create(null, [
    'url' => $base . '/mark-governing-body-registration/' . $season->id,
    'id'  => 'coach-gov-form',
]) ?>
<?= $this->Form->hidden('back', ['value' => $base . '/roles/' . $season->id . '#coaches']) ?>
<?= $this->Form->end() ?>
<?php endif; ?>

<?php /*
 * The table gets the whole width, and the two small forms go underneath it.
 *
 * They were beside it, which meant nine columns competing with a form for the same row: the table
 * scrolled inside its own card on anything narrower than a very wide desktop, and a coach's pay
 * state -- the reason anybody opens this tab -- was the part that scrolled out of sight. Neither
 * card needs half a screen to hold a two-field form.
 */ ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <?php /* The table has up to eight columns and cannot shrink below their content. Without
                     a scroller of its own it pushed past the card, and past the column beside it,
                     so narrowing the window slid the Add Coach card over the top of this one. */ ?>
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Coach') ?></th>
                            <th><?= __('Role') ?></th>
                            <th><?= __('Seasonal Fee') ?></th>
                            <?php if ($govYear): ?>
                            <th class="text-center" title="<?= h(__('The club owes a registration fee for every coach it files.')) ?>">
                                <?= $govBodyName ? hd($govBodyName) : __('Registered') ?>
                            </th>
                            <?php endif; ?>
                            <th class="text-center"><?= __('Practices') ?></th>
                            <th class="text-center"><?= __('Paid') ?></th>
                            <th class="text-center"><?= __('Stripe') ?></th>
                            <th class="text-center"><?= __('Bio') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($coaches->isEmpty()): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4"><?= __('No coaches assigned this season.') ?></td></tr>
                        <?php endif; ?>
                        <?php foreach ($coaches as $coach):
                            $user        = $coach->user;
                            $onboarded   = !empty($user->provider_payout_account_id) && $user->provider_payout_onboarding_complete;
                            // biography_en / biography_fr are not properties — the
                            // translated values live under _translations, so those
                            // reads were always empty and the column always warned,
                            // however complete the bios were.
                            $bios        = $coach->get('_translations') ?? [];
                            $hasBioEn    = trim(strip_tags((string)($bios['en']->biography ?? ''))) !== '';
                            $hasBioFr    = trim(strip_tags((string)($bios['fr']->biography ?? ''))) !== '';
                            $practiced   = $practiceCounts[$coach->id] ?? 0;
                            $paid        = $paidCounts[$coach->id] ?? 0;
                            $unpaid      = $practiced - $paid;
                            // Unpaid is everything on the schedule that has not been paid, most of
                            // which has not happened yet. Payable is what the club actually owes.
                            $payable     = $payableCounts[$coach->id] ?? 0;
                        ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= h($user->full_name ?? '—') ?></div>
                                <div class="text-muted small"><?= h($user->email ?? '') ?></div>
                            </td>
                            <td class="small"><?= h($coach->club_coach_role->name ?? '—') ?></td>
                            <td class="small">$<?= number_format((float)$coach->fee, 2) ?></td>
                            <?php if ($govYear): ?>
                            <td class="text-center">
                                <?php // What the box said when the page was opened, so that only one that was
                                      // changed is acted on. ?>
                                <input type="hidden" name="reg[<?= h($coach->user_id) ?>][was]" value="<?= isset($govRegs[$coach->user_id]) ? 1 : 0 ?>" form="coach-gov-form">
                                <input type="hidden" name="reg[<?= h($coach->user_id) ?>][registered]" value="0" form="coach-gov-form">
                                <input type="checkbox" class="form-check-input" form="coach-gov-form"
                                       name="reg[<?= h($coach->user_id) ?>][registered]" value="1"
                                       <?= isset($govRegs[$coach->user_id]) ? 'checked' : '' ?>>
                            </td>
                            <?php endif; ?>
                            <td class="text-center">
                                <span class="badge bg-secondary"><?= $practiced ?></span>
                            </td>
                            <td class="text-center">
                                <?php if ($practiced > 0): ?>
                                <span class="badge <?= $unpaid > 0 ? 'bg-warning text-dark' : 'bg-success' ?>">
                                    <?= $paid ?>/<?= $practiced ?>
                                </span>
                                <?php if ($payable > 0): ?>
                                <?= $this->Html->link(
                                    __('Pay'),
                                    $this->Back->from('/admin/payment/staff-payouts/pay/' . $coach->id, '#coaches'),
                                    ['class' => 'btn btn-xs btn-outline-success ms-1'],
                                ) ?>
                                <?php else: ?>
                                <?php /* Shown, not hidden: a coach with nothing owing and a coach
                                         with a button that does nothing look the same otherwise. */ ?>
                                <button type="button" class="btn btn-xs btn-outline-secondary ms-1" disabled>
                                    <?= __('Pay') ?>
                                </button>
                                <?php endif; ?>

                                    <?php /*
                                     * Why the button is what it is, in words, under the button.
                                     *
                                     * The reason used to live in a tooltip, which is no use to
                                     * somebody scanning a list of coaches wondering which of them
                                     * the club owes: you cannot hover a whole table. The number
                                     * that decides the button is the number to print.
                                     */ ?>
                                <div class="small mt-1">
                                    <?php if ($payable > 0): ?>
                                    <span class="text-success-emphasis">
                                        <?= __('{0} payable', $payable) ?>
                                    </span>
                                    <?php elseif ($unpaid > 0): ?>
                                    <span class="text-muted"><?= __('none yet coached') ?></span>
                                    <?php else: ?>
                                    <span class="text-muted"><?= __('nothing owing') ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php $paidOn = $lastPaid[$coach->id] ?? null; ?>
                                <?php if ($paidOn !== null): ?>
                                <div class="text-muted small">
                                    <?= __('last paid {0}', $paidOn->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE])) ?>
                                </div>
                                <?php endif; ?>
                                <?php else: ?>
                                <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($onboarded): ?>
                                <i class="bi bi-check-circle-fill text-success" title="<?= __('Stripe Connect ready') ?>"></i>
                                <?php elseif (!empty($user->provider_payout_account_id)): ?>
                                <i class="bi bi-hourglass-split text-warning" title="<?= __('Onboarding started but not finished') ?>"></i>
                                <?php else: ?>
                                <i class="bi bi-dash-circle text-muted" title="<?= __('Not set up — offered when you pay this coach') ?>"></i>
                                <?php endif; ?>
                                <?php /* Setting up card payouts is a decision about how to pay
                                         somebody, so it is offered where that decision is made
                                         rather than as a bare button in a status column that
                                         explained nothing about what it would do. */ ?>
                            </td>
                            <td class="text-center">
                                <?php if ($hasBioEn && $hasBioFr): ?>
                                <i class="bi bi-check-circle-fill text-success" title="<?= __('Bio complete (EN + FR)') ?>"></i>
                                <?php else: ?>
                                <i class="bi bi-exclamation-circle text-warning"
                                   title="<?= __('Missing: ') . (!$hasBioEn ? 'EN ' : '') . (!$hasBioFr ? 'FR' : '') ?>"></i>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?= $this->Html->link('<i class="bi bi-pencil"></i>', $this->Back->from('/admin/club/coaches/edit/' . $coach->id, '#coaches'), ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]) ?>
                                <?= $this->Form->postLink('<i class="bi bi-trash"></i>', $base . '/delete-coach/' . $season->id . '/' . $coach->id, ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Remove this coach from the season?')]) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ($govYear): ?>
                <div class="d-flex justify-content-end p-2 border-top">
                    <button type="submit" form="coach-gov-form" class="btn btn-primary btn-sm">
                        <i class="bi bi-save me-1"></i><?= __('Save governing-body registrations') ?>
                    </button>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card mb-3">
            <div class="card-header fw-semibold"><?= __('Add Coach') ?></div>
            <div class="card-body">
                <?= $this->Form->create(null, ['url' => $this->Back->from('/admin/club/coaches/add', '#coaches')]) ?>
                <input type="hidden" name="season_id" value="<?= $season->id ?>">
                <?= $this->element('user_autocomplete', ['name' => 'user_id', 'users' => $users, 'label' => __('User'), 'required' => true]) ?>
                <?= $this->Form->control('club_coach_role_id', ['options' => $coachRoles, 'empty' => __('-- Role --'), 'label' => __('Role')]) ?>
                <div class="row g-2">
                    <div class="col-7">
                        <?= $this->Form->control('fee', ['type' => 'number', 'label' => __('Fee ($)'), 'min' => 0, 'step' => '0.01', 'placeholder' => '0.00', 'required' => true]) ?>
                    </div>
                    <div class="col-5">
                        <?= $this->Form->control('fee_type', ['type' => 'select', 'options' => ['hourly' => __('Hourly'), 'per_practice' => __('Per Practice')], 'label' => __('Fee Type')]) ?>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary w-100 mt-1"><?= __('Add Coach') ?></button>
                <?= $this->Form->end() ?>
            </div>
        </div>

    </div>

    <div class="col-md-6">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Coach Roles') ?></span>
                <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('Add Role'), $this->Back->from('/admin/club/coach-roles/add', '#coaches'), ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'escapeTitle' => false]) ?>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <?php foreach ($coachRoles as $rid => $rname): ?>
                    <tr>
                        <td><?= h($rname) ?></td>
                        <td class="text-end">
                            <?= $this->Html->link('<i class="bi bi-pencil"></i>', $this->Back->from('/admin/club/coach-roles/edit/' . $rid, '#coaches'), ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($coachRoles)): ?>
                    <tr><td class="text-muted text-center py-2"><?= __('No roles defined.') ?></td></tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
</div>

