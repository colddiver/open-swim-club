<?php
/**
 * A button that proves the geocoding key works, rather than merely that one is saved.
 *
 * Not run on page load: each lookup is a metered request against the provider, and the settings
 * page is opened far more often than the key changes. The answer comes back into this card
 * after the redirect, read once and cleared, because there is nothing worth keeping between presses.
 *
 * The button submits through a hidden form appended to the `settingsCheckForms` block; the page
 * is one long form and a form inside a form is discarded by the browser. See the webhook card.
 *
 * @var \App\View\AppView $this
 */
?>
<div id="geocoding-check" class="card mt-3 border-secondary-subtle">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= __('Connection check') ?></span>
    </div>
    <div class="card-body">
        <p class="small mb-3">
            <?= __('Sends one address lookup to the provider with the saved key and reports what comes back. A saved key is not proof of a working one — a key that has been disabled, or copied wrong, saves exactly like a good one.') ?>
        </p>
        <?php // The answer lands here, not at the top of the page: this card is what the
              // button scrolls to, so a flash up there was scrolled straight past. ?>
        <?= $this->Flash->render('geocodingCheck') ?>
        <?= $this->Form->postLink(
            '<i class="bi bi-geo-alt me-1"></i>' . __('Test the geocoding key'),
            '/admin/settings/test-geocoding',
            ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false, 'block' => 'settingsCheckForms'],
        ) ?>
        <div class="form-text"><?= __('One lookup, counted against the key’s plan.') ?></div>
    </div>
</div>
