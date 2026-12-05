<?php
/**
 * What to do with the QR code on screen.
 *
 * Two-factor is mandatory for administrators and superusers, so the first many of them see of it is
 * a forced enrolment screen at sign-in: a black-and-white square, a box marked "Verification Code",
 * and nothing saying what either is for. Somebody who has never used an authenticator app cannot
 * guess, and cannot get past the screen to ask.
 *
 * @var \App\View\AppView $this
 * @var string|null $secret The shared secret, offered for typing in when a camera will not do it.
 * @var bool $enrolling Whether the code is being set up now, or simply asked for.
 * @var bool $mandatory Whether this account has no choice about it.
 */
$secret = $secret ?? null;
$enrolling = $enrolling ?? false;
// Only somebody who is being made to do this needs telling why. A member who chose it from their
// profile does not, and telling them their account "is one of them" is simply false.
$mandatory = $mandatory ?? false;
?>
<?php if (!$enrolling): ?>
    <p class="text-muted small mb-3">
        <?= __('Open your authenticator app and enter the six-digit code it shows for this site.') ?>
    </p>
<?php else: ?>
    <?php if ($mandatory): ?>
    <div class="alert alert-info small">
        <p class="mb-1 fw-semibold"><?= __('Why you are being asked for this') ?></p>
        <p class="mb-0">
            <?= __('Accounts that can administer the club are required to use two-factor authentication. Yours is one of them, which is why this appeared at sign-in and cannot be skipped. A password on its own can be guessed, reused or phished; a code that changes every thirty seconds on a device you are holding cannot be, so somebody who learns your password still cannot get in. Members who are not administrators can turn it on from their profile if they want it.') ?>
        </p>
    </div>
    <?php endif; ?>
    <p class="mb-2">
        <?= __('You set this up once. After that, signing in asks for a six-digit code from an app on your phone as well as your password.') ?>
    </p>
    <ol class="mb-3">
        <li class="mb-2">
            <?= __('Install an authenticator app, if you do not have one. Any of these work:') ?>
            <ul class="small text-muted mt-1 mb-0">
                <li><?= __('Google Authenticator, or Microsoft Authenticator — free, on iPhone and Android') ?></li>
                <li><?= __('1Password, Bitwarden or Authy — if you already keep your passwords in one of them') ?></li>
                <li><?= __('On an iPhone, the built-in Passwords app does it too, with no download') ?></li>
            </ul>
        </li>
        <li class="mb-2"><?= __('Open the app, choose to add an account, and point your camera at the square below.') ?></li>
        <li><?= __('The app will start showing a six-digit code. Type it in to finish.') ?></li>
    </ol>
<?php endif; ?>
