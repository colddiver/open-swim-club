<?php
/**
 * Volunteer step 1 — email + name form for an anonymous volunteer.
 *
 * POSTs to /meets/volunteer-request-access/{meetId}. The controller sends a
 * magic link via the CakeDC/Users OneTimeLogin behavior; clicking it lands the
 * volunteer back at /meets/volunteer/{meetId}/1 authenticated, where the
 * existing logged-in branch in MeetsController::volunteer skips this step.
 *
 * @var \App\View\AppView $this
 * @var int    $meetId
 */
$csrfToken = $this->request->getAttribute('csrfToken');
?>
<p class="text-muted">
    <?= __("Let's start by confirming your identity. We'll email you a one-click link so you can continue volunteering on any device.") ?>
</p>

<form method="post" action="/meets/volunteer-request-access/<?= (int)$meetId ?>" style="max-width:520px">
    <input type="hidden" name="_csrfToken" value="<?= h($csrfToken) ?>">

    <div class="mb-3">
        <label class="form-label fw-semibold" for="email-input"><?= __('Email address') ?></label>
        <input type="email" name="email" id="email-input" class="form-control"
               autocomplete="email" placeholder="you@example.com" required>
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
