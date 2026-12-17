<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 * @var array<int, array<string, mixed>> $heldRoles
 * @var array $membershipStats
 */
$this->assign('title', hd($user->full_name ?? $user->username));

$photoUrl = $user->photo_url;

// Dates an administrator reads to answer "when did this person join, and are
// they still around?" -- shown in the club's timezone and the page's language.
$dt = fn($v) => $v ? $v->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]) : null;
$d  = function ($v): ?string {
    if (!$v) {
        return null;
    }
    // Date takes only a scalar format; DateTime needs the pair, because a lone
    // constant sets the time format too and the day would arrive with seconds.
    return $v instanceof \Cake\I18n\Date
        ? $v->i18nFormat(\IntlDateFormatter::MEDIUM)
        : $v->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE]);
};

$row = function (string $label, ?string $value, ?string $muted = null): string {
    $v = $value !== null && $value !== '' ? h($value) : '<span class="text-muted">—</span>';
    if ($muted) {
        $v .= '<div class="small text-muted">' . h($muted) . '</div>';
    }
    return '<dt class="col-sm-5 fw-normal text-muted">' . h($label) . '</dt>'
         . '<dd class="col-sm-7">' . $v . '</dd>';
};
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/users'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-people"></i> ' . __('Merge Duplicate'), '/admin/users/merge?a=' . $user->id, ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/users/edit/' . $user->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Html->link('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/users/delete/' . $user->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false]) ?>
    </div>
</div>

<div class="row g-4">
    <?php /* ══════ LEFT COLUMN — who they are, and their account ══════════ */ ?>
    <div class="col-lg-4">

        <div class="card shadow-sm mb-4">
            <div class="card-body text-center py-4">
                <?php if ($photoUrl): ?>
                    <img src="<?= h($photoUrl) ?>" alt="<?= hd($user->full_name) ?>"
                         class="rounded-circle mb-3 border"
                         style="width:130px;height:130px;object-fit:cover;">
                <?php else: ?>
                    <i class="bi bi-person-circle text-secondary mb-3 d-block" style="font-size:100px;line-height:1;" aria-hidden="true"></i>
                <?php endif; ?>

                <h5 class="mb-0 fw-semibold"><?= hd($user->full_name ?: $user->username) ?></h5>
                <p class="text-muted small mb-2">@<?= hd($user->username) ?></p>

                <div class="d-flex justify-content-center gap-1 flex-wrap">
                    <?php if ($user->active): ?>
                        <span class="badge text-bg-success"><?= __('Can sign in') ?></span>
                    <?php else: ?>
                        <span class="badge text-bg-warning"><?= $user->deactivated_at ? __('Switched off') : __('Not activated') ?></span>
                    <?php endif; ?>
                    <?php if ($user->is_superuser): ?>
                        <span class="badge text-bg-danger"><?= __('Superuser') ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php /* Account — the administrative facts, first because they are why
                  an administrator opened this page. */ ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header fw-semibold bg-white">
                <i class="bi bi-shield-check me-1 text-primary" aria-hidden="true"></i><?= __('Account') ?>
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <?= $row(__('Registered'), $dt($user->created)) ?>
                    <?= $row(__('Last sign-in'), $dt($user->last_login) ?: __('Never')) ?>
                    <?= $row(__('Activated on'), $dt($user->activation_date)) ?>
                    <?php if ($user->deactivated_at): ?>
                        <?= $row(__('Switched off on'), $dt($user->deactivated_at)) ?>
                    <?php endif; ?>
                    <?php if (!$user->active && $user->token): ?>
                        <?= $row(__('Validation link'), $user->token_expires && $user->token_expires->isPast()
                            ? __('Expired')
                            : __('Sent, awaiting the member')) ?>
                    <?php endif; ?>
                    <?php
                    // When the confirmation was last sent again from here, so a registrar can tell
                    // a member who says nothing arrived whether anything has in fact been sent.
                    $sentAgain = (array)$user->additional_data;
                    $sentAgain = $sentAgain['invite_sent_at'] ?? null;
                    ?>
                    <?php if ($sentAgain): ?>
                        <?= $row(__('Confirmation resent'), $dt(new \Cake\I18n\DateTime($sentAgain))) ?>
                    <?php endif; ?>
                    <?php
                    // Two-factor, always reported rather than only when it can be reset. The reset
                    // button used to be the single trace of the feature on this page, and it hides
                    // itself unless three things are true at once -- so a registrar looking for it
                    // found a page that said nothing about two-factor at all.
                    $twoFaEnabled = \Cake\Core\Configure::read('OneTimePasswordAuthenticator.login') !== false;
                    ?>
                    <?= $row(__('Two-factor'), match (true) {
                        !$twoFaEnabled => __('Off for this site'),
                        (bool)$user->secret_verified => __('Set up'),
                        default => __('Not set up yet'),
                    }) ?>
                    <?= $row(__('Details confirmed'), $dt($user->info_confirmed_at)) ?>
                    <?= $row(__('Language'), match ($user->preferred_language) {
                        'fr'    => __('French'),
                        'en'    => __('English'),
                        default => null,
                    }) ?>
                    <?= $row(__('Privacy policy'), $user->club_privacy_policy?->created
                        ? __('Release of {0}', $d($user->club_privacy_policy->created))
                        : null) ?>
                    <?= $row(__('Last modified'), $dt($user->modified)) ?>
                </dl>
                <?php if ($twoFaEnabled && $user->secret_verified): ?>
                    <hr>
                    <?php if ($isSuperuser ?? false): ?>
                        <p class="small text-muted">
                            <?= __('If they have lost the phone with their authenticator app, clear the setup and they will be walked through it again at their next sign-in.') ?>
                        </p>
                        <?= $this->Form->postLink(
                            '<i class="bi bi-shield-lock me-1" aria-hidden="true"></i>' . __('Reset two-factor'),
                            '/users/two-factor-reset/' . $user->id,
                            [
                                'class' => 'btn btn-sm btn-outline-secondary',
                                'escapeTitle' => false,
                                'confirm' => __('Reset two-factor for {0}? They will set it up again at their next sign-in.', $user->full_name ?: $user->username),
                            ],
                        ) ?>
                    <?php else: ?>
                        <p class="small text-muted mb-0">
                            <?= __('If they have lost the phone with their authenticator app, a superuser can clear the setup for them.') ?>
                        </p>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if (!$user->active): ?>
                    <?php // Not inside any form on this page -- a postLink nested in one is
                          // dropped by the browser without a word. ?>
                    <hr>
                    <p class="small text-muted">
                        <?= __('This account cannot sign in until the address is confirmed. Send the email again if it never arrived.') ?>
                    </p>
                    <?= $this->Form->postLink(
                        '<i class="bi bi-envelope me-1" aria-hidden="true"></i>' . __('Send the confirmation email again'),
                        ['prefix' => 'Admin', 'controller' => 'Users', 'action' => 'resendInvite', $user->id],
                        [
                            'class' => 'btn btn-sm btn-outline-primary',
                            'escapeTitle' => false,
                            'confirm' => __('Send a new confirmation email to {0}?', $user->email),
                        ],
                    ) ?>
                <?php endif; ?>
            </div>
        </div>

        <?= $this->element('role_summary', ['held' => $heldRoles, 'manage' => true]) ?>

        <?php /* Contact + personal details */ ?>
        <div class="card shadow-sm">
            <div class="card-header fw-semibold bg-white">
                <i class="bi bi-person-vcard me-1 text-primary" aria-hidden="true"></i><?= __('Details') ?>
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <?= $row(__('Email'), $user->email) ?>
                    <?= $row(__('Newsletters'), $getsNewsletters ? __('Yes') : __('No')) ?>
                    <?= $row(__('Phone'), $user->phone) ?>
                    <?php // Was rendering swim_gender_id when the association was
                          // not contained, so the page showed a bare number. ?>
                    <?= $row(__('Gender'), $user->swim_gender?->name) ?>
                    <?= $row(__('Date of Birth'), $d($user->date_of_birth),
                        $user->date_of_birth
                            ? __('{0} years old', $user->date_of_birth->diffInYears(\Cake\I18n\Date::now()))
                            : null) ?>
                    <?= $row(__('Address'), $user->address_line) ?>
                </dl>
            </div>
        </div>

    </div><!-- /left column -->

    <?php /* ══════ RIGHT COLUMN — the same three tabs the member sees ═════ */ ?>
    <div class="col-lg-8">
        <?= $this->element('profile/tabs', [
            'user'            => $user,
            'membershipStats' => $membershipStats,
            'sectionBase'     => '/admin/users/member-section/' . $user->id,
            // No self-service controls: the buttons for linking a swim service or
            // unlinking a social account act on whoever is signed in, which here
            // is the administrator, not the member being looked at.
            'selfService'     => false,
        ]) ?>
    </div>
</div>

<?= $this->element('profile/section_loader') ?>
