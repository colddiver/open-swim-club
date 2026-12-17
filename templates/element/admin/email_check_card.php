<?php
/**
 * A button that sends a real message through the saved SMTP settings, to whoever is signed in.
 *
 * The one check on this page that cannot be read-only: the only proof that mail goes out is mail
 * going out. It goes to the person pressing the button so nobody else's inbox is involved. The
 * transport's own complaint comes back into this card when it fails — a wrong password and a
 * closed port say different things.
 *
 * Submits through the `settingsCheckForms` block, for the reason given on the webhook card.
 *
 * @var \App\View\AppView $this
 */
$to = (string)$this->request->getAttribute('identity')?->get('email');
?>
<div id="email-check" class="card mt-3 border-secondary-subtle">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= __('Delivery check') ?></span>
    </div>
    <div class="card-body">
        <p class="small mb-3">
            <?= __('Sends a short test message through these SMTP settings to your own address, {0}. Saved settings can be wrong in ways nothing on this page can see — a changed password, a blocked port — and every member email would fail the same silent way.', '<strong>' . h($to) . '</strong>') ?>
        </p>
        <?php // The answer lands here, not at the top of the page: this card is what the
              // button scrolls to, so a flash up there was scrolled straight past. ?>
        <?= $this->Flash->render('emailCheck') ?>
        <?= $this->Form->postLink(
            '<i class="bi bi-envelope-check me-1"></i>' . __('Send me a test message'),
            '/admin/settings/test-email',
            ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false, 'block' => 'settingsCheckForms'],
        ) ?>
        <div class="form-text"><?= __('Uses the settings as they were last saved — save any change first.') ?></div>
    </div>
</div>
