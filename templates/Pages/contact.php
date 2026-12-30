<?php
/**
 * Public Contact page — content comes from site_strings key 'page.contact',
 * followed by a contact form that mails the club's generic email.
 *
 * The form carries two anti-spam fields alongside the visible ones: a honeypot
 * that only a bot fills in, and a signed timestamp that proves the page was
 * actually rendered and read. Both are checked by App\Service\ContactFormGuard.
 *
 * @var \App\View\AppView $this
 * @var array $siteStringMap
 * @var string $lang
 * @var array{issued: int, signature: string} $contactToken
 * @var array $contactDraft Values from a rejected submission, so nothing is lost.
 */

use App\Service\ContactFormGuard;
use App\Service\HtmlSanitizer;

$this->assign('title', __('Contact'));
// The words above the form are a CMS page with the slug `contact`, edited at *Admin → Content →
// Pages*. The form is not content and stays in this template. The old `page.contact` token is read
// when there is no CMS page, so an installation that created one keeps working.
$content = (string)$cmsPage?->get('content')
    ?: HtmlSanitizer::cleanCode($siteStringMap[$lang]['page.contact'] ?? $siteStringMap['en']['page.contact'] ?? '');

$draft = fn(string $field): string => (string)($contactDraft[$field] ?? '');
?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <h1 class="h3 fw-bold mb-4"><?= h(trim((string)$cmsPage?->get('title')) ?: __('Contact')) ?></h1>

        <?php if (trim($content) !== ''): ?>
        <div class="contact-content lh-lg mb-4">
            <?= (new \App\Service\Cms\SeasonPackageList())->inPage($content) ?>
        </div>
        <?php endif; ?>

        <div class="card shadow-sm">
            <div class="card-header auth-card-header">
                <h5 class="mb-0"><i class="bi bi-envelope me-2"></i><?= __('Send Us a Message') ?></h5>
            </div>
            <div class="card-body">
                <?= $this->Form->create(null, [
                    'url'    => ['controller' => 'Pages', 'action' => 'submitContact'],
                    'method' => 'post',
                ]) ?>

                <?= $this->Form->control('name', [
                    'type' => 'text',
                    'label' => ['text' => __('Your Name') . ' <span class="text-danger">*</span>', 'escape' => false],
                    'value' => $draft('name'),
                    'id' => 'contact-name',
                    'required' => true,
                ]) ?>

                <?= $this->Form->control('email', [
                    'type' => 'email',
                    'label' => ['text' => __('Your Email') . ' <span class="text-danger">*</span>', 'escape' => false],
                    'value' => $draft('email'),
                    'id' => 'contact-email',
                    'required' => true,
                ]) ?>

                <?= $this->Form->control('subject', [
                    'type' => 'text',
                    'label' => ['text' => __('Subject') . ' <span class="text-danger">*</span>', 'escape' => false],
                    'value' => $draft('subject'),
                    'id' => 'contact-subject',
                    'required' => true,
                ]) ?>

                <?= $this->Form->control('message', [
                    'type' => 'textarea',
                    'label' => ['text' => __('Message') . ' <span class="text-danger">*</span>', 'escape' => false],
                    'value' => $draft('message'),
                    'id' => 'contact-message',
                    'rows' => '5',
                    'required' => true,
                    'maxlength' => '5000',
                ]) ?>

                <?php /*
                     Honeypot. Hidden by CSS rather than type="hidden", because a
                     bot that skips hidden inputs will still fill in a visible text
                     field. aria-hidden and tabindex keep it away from screen readers
                     and keyboard navigation; the field name is deliberately outside
                     the browsers' autofill schema so no real visitor's browser ever
                     completes it for them (see ContactFormGuard::HONEYPOT_FIELD).
                */ ?>
                <div class="d-none" aria-hidden="true">
                    <label for="contact-reference"><?= __('Leave this field empty') ?></label>
                    <input type="text" id="contact-reference" name="<?= ContactFormGuard::HONEYPOT_FIELD ?>"
                           value="" tabindex="-1" autocomplete="off">
                </div>

                <?php // Signed render time — proves the form was loaded, and how long ago. ?>
                <input type="hidden" name="<?= ContactFormGuard::TIMESTAMP_FIELD ?>" value="<?= h((string)$contactToken['issued']) ?>">
                <input type="hidden" name="<?= ContactFormGuard::SIGNATURE_FIELD ?>" value="<?= h($contactToken['signature']) ?>">

                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-send me-1"></i><?= __('Submit') ?>
                </button>

                <?= $this->Form->end() ?>
            </div>
        </div>
    </div>
</div>
