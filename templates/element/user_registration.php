<?php
/**
 * Reusable user registration / account creation form fields.
 *
 * Parameters:
 *   $genders            array    Gender entities (requires TranslateBehavior)
 *   $formData           array    Pre-populated field values (e.g. on validation error)
 *   $showLocationFields bool     Show address field via HereGeocoding autocomplete (default: true)
 *   $showPrivacyConsent bool     Show privacy policy acceptance checkbox (default: true)
 *   $showPhoto          bool     Show profile photo upload (default: false)
 *   $showName           bool     Show first/last name (default: true)
 *   $showPersonal       bool     Show date of birth, gender and phone (default: true)
 *   $showCredentials    bool     Show username, email and password (default: true)
 *   $isSetupWizard      bool     Hides fields irrelevant to first-run (default: false)
 *   $entity             object   Entity being created/edited — required when $showPhoto is true
 *                                so the photo_upload element can read crop dimensions and
 *                                existing photo state.
 *
 * The element renders FIELDS ONLY — the caller is responsible for wrapping
 * them in a <form> tag (type=file) with CSRF token and submit button.
 *
 * @var \App\View\AppView $this
 * @var array  $genders
 * @var array  $formData
 * @var bool   $showLocationFields
 * @var bool   $showPrivacyConsent
 * @var bool   $showPhoto
 * @var bool   $showName
 * @var bool   $showPersonal
 * @var bool   $showCredentials
 * @var bool   $isSetupWizard
 * @var \Cake\Datasource\EntityInterface|null $entity
 */
$formData           = $formData           ?? [];
$genders            = $genders            ?? [];
$showLocationFields = $showLocationFields ?? true;
$showPrivacyConsent = $showPrivacyConsent ?? true;
$showPhoto          = $showPhoto          ?? false;
$isSetupWizard      = $isSetupWizard      ?? false;
$entity             = $entity             ?? null;
// Public registration asks only for credentials and consent; the rest is
// collected on complete-profile, once the member has verified their address and
// is signed in. See UsersController::register().
$showName           = $showName           ?? true;
$showPersonal       = $showPersonal       ?? true;
$showCredentials    = $showCredentials    ?? true;

$v = fn(string $k) => h($formData[$k] ?? '');
?>

<!-- ── Name ─────────────────────────────────────────────────────────────────── -->
<?php if ($showName): ?>
<div class="row g-3 mb-3">
    <div class="col-md-6">
        <label class="form-label fw-semibold" for="reg-first-name">
            <?= __('First Name') ?> <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <input type="text" id="reg-first-name" name="first_name"
               class="form-control" value="<?= $v('first_name') ?>"
               required maxlength="100" autocomplete="given-name">
    </div>
    <div class="col-md-6">
        <label class="form-label fw-semibold" for="reg-last-name">
            <?= __('Last Name') ?> <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <input type="text" id="reg-last-name" name="last_name"
               class="form-control" value="<?= $v('last_name') ?>"
               required maxlength="100" autocomplete="family-name">
    </div>
</div>
<?php endif; ?>

<!-- ── Username & Email ─────────────────────────────────────────────────────── -->
<?php if ($showCredentials): ?>
<div class="mb-3">
    <label class="form-label fw-semibold" for="reg-username">
        <?= __('Username') ?> <span class="text-danger" aria-hidden="true">*</span>
    </label>
    <input type="text" id="reg-username" name="username"
           class="form-control" value="<?= $v('username') ?>"
           required minlength="3" maxlength="30" autocomplete="username"
           pattern="<?= h(\App\Model\Entity\User::USERNAME_HTML_PATTERN) ?>"
           aria-describedby="reg-username-help">
    <div id="reg-username-help" class="form-text">
        <?= __('3 to 30 letters or digits; dots, hyphens and underscores are fine. No spaces.') ?>
    </div>
</div>

<div class="mb-3">
    <label class="form-label fw-semibold" for="reg-email">
        <?= __('Email Address') ?> <span class="text-danger" aria-hidden="true">*</span>
    </label>
    <input type="email" id="reg-email" name="email"
           class="form-control" value="<?= $v('email') ?>"
           required maxlength="255" autocomplete="email">
</div>

<!-- ── Password ─────────────────────────────────────────────────────────────── -->
<div class="mb-3">
    <label class="form-label fw-semibold" for="reg-password">
        <?= __('Password') ?> <span class="text-danger" aria-hidden="true">*</span>
    </label>
    <input type="password" id="reg-password" name="password"
           class="form-control"
           required minlength="12" autocomplete="new-password"
           aria-describedby="reg-password-help">
    <?php // The rules in one place, so three forms cannot come to say three different things. ?>
    <div id="reg-password-help" class="form-text"><?= h(\App\Service\PasswordPolicy::hint()) ?></div>
</div>

<div class="mb-4">
    <label class="form-label fw-semibold" for="reg-password-confirm">
        <?= __('Confirm Password') ?> <span class="text-danger" aria-hidden="true">*</span>
    </label>
    <input type="password" id="reg-password-confirm" name="password_confirm"
           class="form-control"
           required minlength="12" autocomplete="new-password">
    <div id="reg-password-match-msg" class="form-text text-danger d-none">
        <?= __('Passwords do not match.') ?>
    </div>
</div>
<?php endif; ?>

<!-- ── Personal information ──────────────────────────────────────────────────── -->
<?php if ($showPersonal): ?>
<div class="row g-3 mb-3">
    <div class="col-md-4">
        <label class="form-label fw-semibold" for="reg-dob">
            <?= __('Date of Birth') ?><?= !$isSetupWizard ? ' <span class="text-danger" aria-hidden="true">*</span>' : '' ?>
        </label>
        <input type="date" max="<?= date('Y-m-d') ?>" id="reg-dob" name="date_of_birth"
               class="form-control" value="<?= $v('date_of_birth') ?>"
               <?= !$isSetupWizard ? 'required' : '' ?>
               autocomplete="bday" max="<?= date('Y-m-d') ?>">
    </div>
    <div class="col-md-4">
        <label class="form-label fw-semibold" for="reg-gender">
            <?= __('Gender') ?><?= !$isSetupWizard ? ' <span class="text-danger" aria-hidden="true">*</span>' : '' ?>
        </label>
        <select id="reg-gender" name="swim_gender_id"
                class="form-select"
                <?= !$isSetupWizard ? 'required' : '' ?>>
            <option value=""><?= __('— Select —') ?></option>
            <?php foreach ($genders as $gender):
                $allTrans = $gender->get('_translations') ?? [];
                $genderName = $allTrans[$this->request->getParam('lang') ?? 'en']->name
                           ?? $allTrans['en']->name
                           ?? $gender->id;
                $selected = ($formData['swim_gender_id'] ?? '') === $gender->id ? 'selected' : '';
            ?>
            <option value="<?= h($gender->id) ?>" <?= $selected ?>>
                <?= h($genderName) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label fw-semibold" for="reg-phone">
            <?= __('Phone') ?><?= !$isSetupWizard ? ' <span class="text-danger" aria-hidden="true">*</span>' : '' ?>
        </label>
        <input type="tel" id="reg-phone" name="phone"
               class="form-control" value="<?= $v('phone') ?>"
               <?= !$isSetupWizard ? 'required' : '' ?>
               maxlength="45" autocomplete="tel">
    </div>
</div>
<?php endif; ?>

<!-- ── Location (hidden during first-run) ────────────────────────────────────── -->
<?php if ($showLocationFields): ?>
<div class="mb-4 position-relative">
    <?= $this->element('HereGeocoding.autocomplete', [
        'fieldName'     => 'location_id',
        'label'         => __('Address'),
        'type'          => 'address',
        'required'      => !$isSetupWizard,
        'locationId'    => $formData['location_id'] ?? null,
        'locationTitle' => $formData['_location_title'] ?? null,
        'showUnit'      => true,
        'unitValue'     => $formData['address_unit'] ?? null,
    ]) ?>
</div>
<?php endif; ?>

<!-- ── Privacy consent (hidden during first-run) ─────────────────────────────── -->
<?php if ($showPrivacyConsent): ?>
<div class="mb-4">
    <div class="form-check">
        <input class="form-check-input" type="checkbox"
               id="reg-privacy-consent" name="providedPrivacyConsent"
               value="1" required
               <?= !empty($formData['providedPrivacyConsent']) ? 'checked' : '' ?>>
        <label class="form-check-label" for="reg-privacy-consent">
            <?= __('I have read and accept the') ?>
            <a href="<?= $this->Url->build('/privacy') ?>" target="_blank"><?= __('Privacy Policy') ?></a>.
            <span class="text-danger" aria-hidden="true">*</span>
        </label>
    </div>
</div>
<?php endif; ?>

<!-- ── Profile photo (optional) ──────────────────────────────────────────────── -->
<?php if ($showPhoto && $entity !== null): ?>
<div class="mb-4">
    <label class="form-label fw-semibold"><?= __('Profile Photo') ?></label>
    <?= $this->element('photo_upload', ['entity' => $entity]) ?>
    <div class="form-text">
        <?= __('A photo helps coaches and other members recognize swimmers.') ?>
        <?= __('Optional. JPEG or PNG recommended.') ?>
    </div>
</div>
<?php endif; ?>

<script>
/* Real-time password match indicator */
(function () {
    var pw1 = document.getElementById('reg-password');
    var pw2 = document.getElementById('reg-password-confirm');
    var msg = document.getElementById('reg-password-match-msg');
    if (!pw1 || !pw2 || !msg) return;
    function check() {
        var mismatch = pw2.value.length > 0 && pw1.value !== pw2.value;
        msg.classList.toggle('d-none', !mismatch);
        pw2.setCustomValidity(mismatch ? '<?= addslashes(__('Passwords do not match.')) ?>' : '');
    }
    pw1.addEventListener('input', check);
    pw2.addEventListener('input', check);
}());
</script>
