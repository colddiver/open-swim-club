<?php
/**
 * Step 1 — Email + name form for an anonymous swimmer.
 *
 * POSTs to /meets/request-access/{meetId}. The controller branches by whether
 * the email already belongs to a real account (login redirect) or not (magic
 * link via the CakeDC/Users OneTimeLogin behavior).
 *
 * @var \App\View\AppView $this
 * @var array  $wizardData
 * @var int    $meetId
 * @var string $csrfToken
 */
?>
<p class="text-muted">
    <?= __("Let's start by confirming your identity. We'll email you a one-click link so you can continue your registration on any device.") ?>
</p>

<form method="post" action="/meets/request-access/<?= (int)$meetId ?>" style="max-width:520px">
    <input type="hidden" name="_csrfToken" value="<?= h($csrfToken) ?>">

    <div class="mb-3">
        <label class="form-label fw-semibold" for="email-input"><?= __('Email address') ?></label>
        <input type="email" name="email" id="email-input" class="form-control"
               autocomplete="email" placeholder="you@example.com" required
               value="<?= h($wizardData['email'] ?? '') ?>">
    </div>

    <div class="row g-3 mb-3">
        <div class="col-sm-6">
            <label class="form-label fw-semibold" for="first-name"><?= __('First Name') ?></label>
            <input type="text" name="first_name" id="first-name" class="form-control"
                   autocomplete="given-name" required>
        </div>
        <div class="col-sm-6">
            <label class="form-label fw-semibold" for="last-name"><?= __('Last Name') ?></label>
            <input type="text" name="last_name" id="last-name" class="form-control"
                   autocomplete="family-name" required>
        </div>
    </div>

    <button type="submit" class="btn btn-primary">
        <?= __('Continue') ?> <i class="bi bi-arrow-right ms-1"></i>
    </button>
    <div class="form-text mt-2">
        <?= __('Already have an account? You can also sign in directly from the email we send you.') ?>
    </div>
</form>
