<?php
/**
 * Onboarding, reached two ways.
 *
 * A guest account created by an administrator lands here at first sign-in with
 * details carried over from the old site and no password yet. Somebody who
 * registered themselves lands here from the link in their validation email,
 * having already chosen a password at step one -- for them this is step two,
 * and it is where everything registration deliberately did not ask for is
 * collected: name, date of birth, gender, phone, address and photo.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 * @var string $redirect
 * @var array $genders
 * @var bool $needsPassword  False when they already chose one at registration.
 * @var bool $needsPrivacyConsent  False when they already accepted this release.
 * @var \App\Model\Entity\ClubPrivacyPolicy|null $currentPrivacyPolicy
 */
$needsPassword       = $needsPassword       ?? true;
$needsPrivacyConsent = $needsPrivacyConsent ?? (bool)$currentPrivacyPolicy;
$this->assign('title', __('Complete Your Profile'));
?>
<div class="row justify-content-center">
    <div class="col-lg-7 col-md-9">
        <div class="card shadow-sm">
            <div class="card-header fw-semibold"><?= __('Complete your profile') ?></div>
            <div class="card-body">
                <p class="text-muted">
                    <?php if ($needsPassword): ?>
                        <?= __('Welcome to the new site. Your details were carried over from the old one, so please check every field below and correct anything that is wrong, then choose a password so you can sign in again later.') ?>
                    <?php else: ?>
                        <?= __('Your email address is confirmed and you are signed in — this is the last step. The club needs these details to register you with the provincial and national swimming bodies.') ?>
                    <?php endif; ?>
                </p>

                <div class="alert alert-info d-flex gap-2">
                    <i class="bi bi-calendar-check fs-5" aria-hidden="true"></i>
                    <div>
                        <strong><?= __('Please pay particular attention to your date of birth.') ?></strong><br>
                        <?= __('We share it with the provincial and national swimming bodies when we register you, and it decides the age group your times are recorded under. A wrong year files your results in the wrong category, so it needs to be exact.') ?>
                    </div>
                </div>

                <?= $this->Form->create($user, ['url' => ['action' => 'completeProfile'], 'type' => 'file']) ?>
                <?= $this->Form->hidden('redirect', ['value' => $redirect]) ?>

                <div class="row g-3">
                    <div class="col-sm-6">
                        <?= $this->Form->control('first_name', ['label' => __('First name'), 'required' => true]) ?>
                    </div>
                    <div class="col-sm-6">
                        <?= $this->Form->control('last_name', ['label' => __('Last name'), 'required' => true]) ?>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-sm-6">
                        <?= $this->Form->control('date_of_birth', [
                            'type'  => 'date',
                            'label' => __('Date of birth'),
                            'required' => true,
                            'max'   => date('Y-m-d'),
                            'value' => $user->date_of_birth?->format('Y-m-d'),
                            'help'  => __('Used for age group categories and shared with the swimming bodies — please check it carefully.'),
                        ]) ?>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="gender-id"><?= __('Gender') ?> <span class="text-danger">*</span></label>
                        <?= $this->Form->select('swim_gender_id', $genders, [
                            'id'      => 'gender-id',
                            'empty'   => __('-- Select --'),
                            'class'   => 'form-select',
                            'default' => (string)($user->swim_gender_id ?? ''),
                            'required' => true,
                        ]) ?>
                    </div>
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

                <?= $this->Form->control('phone', ['label' => __('Phone'), 'required' => true, 'value' => $user->phone]) ?>

                <div class="position-relative mb-3">
                    <?= $this->element('HereGeocoding.autocomplete', [
                        'fieldName'     => 'location_id',
                        'label'         => __('Address'),
                        'type'          => 'address',
                        'required'      => true,
                        'locationId'    => $user->location_id,
                        'locationTitle' => $user->location ? hd($user->location->title) : null,
                        'showUnit'      => true,
                        'unitValue'     => $user->address_unit,
                    ]) ?>
                </div>
                <p class="form-text mt-0 mb-2"><?= __('Phone, address and gender are required to register you with the swimming governing body.') ?></p>

                <hr>

                <label class="form-label mb-1"><?= __('Profile photo') ?>
                    <span class="text-muted small fw-normal">— <?= __('optional') ?></span>
                </label>
                <p class="form-text mt-0 mb-2"><?= __('A photo helps coaches and other members recognize swimmers.') ?></p>
                <?= $this->element('photo_upload', ['entity' => $user]) ?>

                <?php // Only guests reach here without one; asking somebody who
                      // chose a password at registration to choose another would
                      // read as though the first attempt had not worked. ?>
                <?php if ($needsPassword): ?>
                <hr>

                <?= $this->Form->control('password', [
                    'type'  => 'password',
                    'label' => __('Choose a password'),
                    'required' => true,
                    'autocomplete' => 'new-password',
                    'help' => \App\Service\PasswordPolicy::hint(),
                ]) ?>
                <?= $this->Form->control('password_confirm', [
                    'type'  => 'password',
                    'label' => __('Confirm password'),
                    'required' => true,
                    'autocomplete' => 'new-password',
                ]) ?>
                <?php endif; ?>

                <?php if ($needsPrivacyConsent): ?>
                <hr>
                <h6 class="fw-semibold"><?= __('Privacy Policy') ?></h6>
                <?php if (!empty($currentPrivacyPolicy->description)): ?>
                <?php // The body's own title is dropped by the helper — the heading above is it. ?>
                <div class="border rounded p-3 mb-2 bg-body-tertiary small" style="max-height:240px;overflow-y:auto">
                    <?= $this->Policy->body($currentPrivacyPolicy->description) // trusted admin-authored rich text ?>
                </div>
                <?php endif; ?>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="providedPrivacyConsent" value="1" id="privacy-consent" required>
                    <input type="hidden" name="club_privacy_policy_id" value="<?= h($currentPrivacyPolicy->id) ?>">
                    <label class="form-check-label" for="privacy-consent">
                        <?= __('I have read and accept the privacy policy.') ?>&nbsp;<span class="text-danger">*</span>
                    </label>
                </div>
                <?php endif; ?>

                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" name="confirmedDetails" value="1"
                           id="confirmed-details" required>
                    <label class="form-check-label" for="confirmed-details">
                        <?php // &nbsp;, or a full-width sentence leaves its asterisk alone on the next line. ?>
                        <?= __('I have checked the details above, including my date of birth, and they are correct.') ?>&nbsp;<span class="text-danger">*</span>
                    </label>
                </div>

                <div class="d-grid mt-4">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1" aria-hidden="true"></i><?= __('Confirm and Continue') ?>
                    </button>
                </div>
                <?= $this->Form->end() ?>
            </div>
        </div>
    </div>
</div>
