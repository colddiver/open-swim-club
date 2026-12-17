<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 * @var array $genders
 * @var \App\Model\Entity\ClubPrivacyPolicy|null $currentPrivacyPolicy
 * @var float $maxPhotoSize
 * @var bool $confirming True when this member has yet to confirm their details
 * @var bool $needsPassword True when the account has no password that can sign in
 */
$this->assign('title', $confirming ? __('Confirm Your Details') : __('Update My Account'));
?>
<?php if ($confirming): ?>
<div class="alert alert-warning">
    <h2 class="h5"><i class="bi bi-person-check me-1" aria-hidden="true"></i><?= __('Please confirm your details') ?></h2>
    <p class="mb-2">
        <?= __('We are asking every member to check the information we hold, because these records were carried over from our previous site. Correct anything that is out of date, then tick the box at the bottom.') ?>
    </p>
    <p class="mb-0">
        <strong><?= __('Your date of birth matters most.') ?></strong>
        <?= __('We share it with the provincial and national swimming bodies when we register you, and it decides the age group your times are recorded under, so a wrong year files your results in the wrong category.') ?>
    </p>
</div>
<?php else: ?>
<div class="mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left me-1" aria-hidden="true"></i>' . __('Back to profile'),
        ['action' => 'profile'],
        ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]
    ) ?>
</div>
<?php endif; ?>

<?= $this->Form->create($user, ['url' => ['action' => 'updateAccount'], 'type' => 'file']) ?>
<div class="row g-4">

    <?php /* ── Left: contact & identity ─────────────────────────────── */ ?>
    <div class="col-md-6">
        <div class="card shadow-sm mb-4">
            <div class="card-header fw-semibold"><?= __('Personal Info') ?></div>
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="first-name"><?= __('First Name') ?></label>
                        <input type="text" name="first_name" id="first-name" class="form-control<?= $user->hasErrors() && $user->getError('first_name') ? ' is-invalid' : '' ?>"
                               value="<?= h($user->first_name) ?>">
                        <?php if ($user->getError('first_name')): ?>
                            <div class="invalid-feedback"><?= h(implode(', ', (array)$user->getError('first_name'))) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="last-name"><?= __('Last Name') ?></label>
                        <input type="text" name="last_name" id="last-name" class="form-control<?= $user->getError('last_name') ? ' is-invalid' : '' ?>"
                               value="<?= h($user->last_name) ?>">
                        <?php if ($user->getError('last_name')): ?>
                            <div class="invalid-feedback"><?= h(implode(', ', (array)$user->getError('last_name'))) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="email"><?= __('Email') ?></label>
                    <input type="email" name="email" id="email" class="form-control<?= $user->getError('email') ? ' is-invalid' : '' ?>"
                           value="<?= h($user->email) ?>">
                    <?php if (!empty($user->additional_data['email_change']['to'])): ?>
                        <div class="form-text">
                            <?= __('Waiting for {0} to be confirmed, by the link sent there.', h($user->additional_data['email_change']['to'])) ?>
                            <button type="submit" form="cancel-email-change" class="btn btn-link btn-sm p-0 align-baseline">
                                <?= __('Call off the change') ?>
                            </button>
                        </div>
                    <?php endif; ?>
                    <?php if ($user->getError('email')): ?>
                        <div class="invalid-feedback"><?= h(implode(', ', (array)$user->getError('email'))) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="phone"><?= __('Phone') ?></label>
                    <input type="text" name="phone" id="phone" class="form-control<?= $user->getError('phone') ? ' is-invalid' : '' ?>"
                           value="<?= h($user->phone) ?>">
                    <?php if ($user->getError('phone')): ?>
                        <div class="invalid-feedback"><?= h(implode(', ', (array)$user->getError('phone'))) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-3 position-relative">
                    <?= $this->element('HereGeocoding.autocomplete', [
                        'fieldName'     => 'location_id',
                        'label'         => __('Address'),
                        'type'          => 'address',
                        'locationId'    => $user->location_id,
                        'locationTitle' => $user->location ? hd($user->location->title) : null,
                        'showUnit'      => true,
                        'unitValue'     => $user->address_unit,
                    ]) ?>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="gender-id"><?= __('Gender') ?></label>
                        <?= $this->Form->select('swim_gender_id', $genders, [
                            'id'    => 'gender-id',
                            'empty' => __('-- Select --'),
                            'class' => 'form-select' . ($user->getError('swim_gender_id') ? ' is-invalid' : ''),
                            'default' => (string)$user->swim_gender_id,
                        ]) ?>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="dob">
                            <?= __('Date of Birth') ?>
                            <?php if ($confirming): ?><span class="text-danger">*</span><?php endif; ?>
                        </label>
                        <input type="date" max="<?= date('Y-m-d') ?>" name="date_of_birth" id="dob" class="form-control<?= $user->getError('date_of_birth') ? ' is-invalid' : '' ?>"
                               value="<?= h($user->date_of_birth?->format('Y-m-d') ?? '') ?>">
                        <div class="form-text">
                            <?= __('Used for age group categories and shared with the swimming bodies — please check it carefully.') ?>
                        </div>

                <div class="mb-3">
                    <label class="form-label" for="preferred-language"><?= __('Preferred language') ?></label>
                    <?php
                    // Drives which language the club writes to this member in.
                    // Named for the locales the site is actually configured for
                    // rather than a fixed pair, so it stays right if a third is
                    // ever added.
                    $languageNames = ['en' => __('English'), 'fr' => __('French')];
                    $languageOptions = [];
                    foreach ($configuredLocales ?? ['en'] as $loc) {
                        $languageOptions[$loc] = $languageNames[$loc] ?? strtoupper($loc);
                    }
                    ?>
                    <?= $this->Form->select('preferred_language', $languageOptions, [
                        'id'      => 'preferred-language',
                        'class'   => 'form-select',
                        'default' => (string)($user->preferred_language ?? $lang ?? 'en'),
                    ]) ?>
                    <div class="form-text">
                        <?= __('Emails from the club — registration confirmations, receipts, reminders — are sent in this language.') ?>
                    </div>
                </div>
                    </div>
                </div>

            </div>
        </div>

        <?php /* ── Privacy policy ────────────────────────────────────── */ ?>
        <?php if ($currentPrivacyPolicy): ?>
        <div class="card shadow-sm mb-4" id="privacy">
            <div class="card-header fw-semibold"><?= __('Privacy Policy') ?></div>
            <div class="card-body">
                <p class="small text-muted"><?= __('By using this site you agree to our privacy policy.') ?></p>
                <?php if (!empty($currentPrivacyPolicy->description)): ?>
                <?php // Inline, not a link: while a confirmation is outstanding every other
                      // page redirects back here, so a new tab would land on this form again. ?>
                <div class="border rounded p-3 mb-3 bg-body-tertiary small" style="max-height:240px;overflow-y:auto">
                    <?= $this->Policy->body($currentPrivacyPolicy->description) ?>
                </div>
                <?php endif; ?>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="providedPrivacyConsent" value="1" id="privacy-consent"
                           <?= ($user->club_privacy_policy_id == $currentPrivacyPolicy->id) ? 'checked' : '' ?>>
                    <input type="hidden" name="club_privacy_policy_id" value="<?= h($currentPrivacyPolicy->id) ?>">
                    <label class="form-check-label" for="privacy-consent">
                        <?= __('I have read and accept the privacy policy (version {0})', h($currentPrivacyPolicy->id)) ?>
                    </label>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <?php /* ── Right: photo & account ──────────────────────────────── */ ?>
    <div class="col-md-6">
        <div class="card shadow-sm mb-4" id="photo">
            <div class="card-header fw-semibold"><?= __('Profile Photo') ?></div>
            <div class="card-body">
                <?php if ($user->photo_url): ?>
                <div class="mb-3 text-center">
                    <img src="<?= h($user->photo_url) ?>" alt="<?= h($user->full_name) ?>"
                         class="rounded-circle border" style="width:100px;height:100px;object-fit:cover;">
                </div>
                <?php endif; ?>
                <?= $this->element('photo_upload', ['entity' => $user, 'maxPhotoSize' => $maxPhotoSize]) ?>
            </div>
        </div>

        <div class="card shadow-sm mb-4">
            <div class="card-header fw-semibold"><?= __('Login Credentials') ?></div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label" for="username"><?= __('Username') ?></label>
                    <input type="text" name="username" id="username" class="form-control<?= $user->getError('username') ? ' is-invalid' : '' ?>"
                           value="<?= h($user->username) ?>">
                    <?php if ($user->getError('username')): ?>
                        <div class="invalid-feedback"><?= h(implode(', ', (array)$user->getError('username'))) ?></div>
                    <?php endif; ?>
                </div>
                <?php if ($needsPassword): ?>
                <div class="alert alert-warning small">
                    <?= __('Your old password could not be carried over to the new site, so this account has no password yet. Choose one now and you will be able to sign in without waiting for an email link.') ?>
                </div>
                <?php endif; ?>

                <div class="row g-3">
                    <div class="col-sm-6">
                        <?= $this->Form->control('password', [
                            'type' => 'password',
                            'value' => '',
                            'label' => [
                                'text' => ($needsPassword ? __('Choose a password') : __('New password'))
                                    . ($needsPassword ? ' <span class="text-danger">*</span>' : ''),
                                'escape' => false,
                            ],
                            'id' => 'new-password',
                            'autocomplete' => 'new-password',
                            'minlength' => '12',
                        ]) ?>
                    </div>
                    <div class="col-sm-6">
                        <?= $this->Form->control('password_confirm', [
                            'type' => 'password',
                            'value' => '',
                            'label' => [
                                'text' => __('Confirm password') . ($needsPassword ? ' <span class="text-danger">*</span>' : ''),
                                'escape' => false,
                            ],
                            'id' => 'new-password-confirm',
                            'autocomplete' => 'new-password',
                            'minlength' => '12',
                        ]) ?>
                    </div>
                </div>
                <?php // The rules in one place, so three forms cannot come to say three different
                      // things -- two named the length and none named the breach check, which is
                      // the rule people are least able to guess. ?>
                <div class="form-text">
                    <?= h(\App\Service\PasswordPolicy::hint()) ?>
                    <?php if (!$needsPassword): ?>
                        <?= __('Leave both boxes empty to keep your current password.') ?>
                    <?php endif; ?>
                </div>
                <?php if (!$needsPassword): ?>
                <div class="row g-3 mt-0">
                    <div class="col-sm-6">
                        <?= $this->Form->control('current_password', [
                            'type' => 'password',
                            'label' => __d('cake_d_c/users', 'Current password'),
                            'value' => '',
                            'required' => false,
                            'autocomplete' => 'current-password',
                        ]) ?>
                        <div class="form-text">
                            <?= __('Needed to change your password or your email address.') ?>
                            <?= __d('cake_d_c/users', 'Forgot your current password?') ?>
                            <?= $this->Html->link(__d('cake_d_c/users', 'Request a reset link'), '/users/request-reset-password') ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12">
        <?php if ($confirming): ?>
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="confirmedDetails" value="1"
                   id="confirmed-details" required>
            <label class="form-check-label" for="confirmed-details">
                <?php // &nbsp;, or a full-width sentence leaves its asterisk alone on the next line. ?>
                <?= __('I have checked the details above, including my date of birth, and they are correct.') ?>&nbsp;<span class="text-danger">*</span>
            </label>
        </div>
        <?php endif; ?>
        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1" aria-hidden="true"></i>
                <?= $confirming ? __('Confirm My Details') : __('Save Changes') ?>
            </button>
            <?php if (!$confirming): ?>
            <?= $this->Html->link(__('Cancel'), ['action' => 'profile'], ['class' => 'btn btn-outline-secondary']) ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->Form->end() ?>

<?php // Its button is inside the account form, and a form cannot hold another. ?>
<?= $this->Form->create(null, ['url' => '/users/cancel-email-change', 'id' => 'cancel-email-change']) ?>
<?= $this->Form->end() ?>
