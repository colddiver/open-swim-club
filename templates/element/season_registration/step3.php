<?php
/**
 * Step 3 — Liability waiver acceptance.
 *
 * @var \App\View\AppView $this
 * @var object|null $waiver  ClubLiabilityWaiver entity
 * @var string      $wizardBase
 * @var array       $wizardData
 * @var int         $waiverStep  Step number this form posts back to
 */
$alreadyAccepted = !empty($wizardData['step3']['waiver_accepted']);
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $waiverStep, 'id' => 'reg-step3']) ?>

<?php if ($waiver && !empty($waiver->waiver_body)): ?>
<div class="mx-n4 mt-n4 mb-4 px-4 py-3 border-bottom" style="max-height:380px;overflow-y:auto;font-size:.9rem">
    <?= $this->RichText->html($waiver->waiver_body) ?>
</div>
<?php else: ?>
<div class="alert alert-warning mb-4">
    <?= __('Waiver text is not available. Please contact the club administrator.') ?>
</div>
<?php endif; ?>

<div class="form-check mb-4">
    <input type="checkbox" class="form-check-input" name="waiver_accepted" id="waiver-accepted"
           value="1" required <?= $alreadyAccepted ? 'checked' : '' ?>>
    <label class="form-check-label fw-semibold" for="waiver-accepted">
        <?= __('I have read and accept the liability waiver.') ?>
    </label>
</div>

<div class="d-flex gap-2 flex-wrap">
    <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary" formnovalidate>
        <i class="bi bi-chevron-left me-1"></i><?= __('Back') ?>
    </button>
    <button type="submit" name="_wizard_action" value="save_for_later" class="btn btn-outline-secondary" formnovalidate>
        <i class="bi bi-floppy me-1"></i><?= __('Save for Later') ?>
    </button>
    <button type="submit" name="_wizard_action" value="next" class="btn btn-primary ms-auto">
        <?= __('Accept & Continue') ?><i class="bi bi-chevron-right ms-1"></i>
    </button>
</div>
<?= $this->Form->end() ?>
