<?php
/**
 * The coach's *Build with AI* (Docs/ai-assistance.md, section 8): shorthand, or a photograph of
 * the board attached to this practice, made into the builder's rows and the description in every
 * language. webroot/js/ai-workout.js fills the form; the form's Save stores it.
 *
 * Renders nothing unless the writing aids are connected. The photographs are offered only when the
 * model passed the image test, which the controller has already asked.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonPractice $practice
 * @var list<\App\Model\Entity\ContentPhoto> $boardPhotos
 * @var bool $aiWorkouts
 * @var int $chosenPhotoId Preselected photograph (from the practice page's button), 0 for none.
 */
$chosenPhotoId = (int)($chosenPhotoId ?? 0);
if (empty($aiWorkouts)) {
    return;
}
$config = [
    'url' => $this->Url->build(['controller' => 'Coaching', 'action' => 'workoutDraft', $practice->id]),
    'csrf' => (string)$this->getRequest()->getAttribute('csrfToken'),
    'strings' => [
        'working' => __('Building the workout…'),
        'workingPhoto' => __('Reading the board and building the workout… this can take up to a minute.'),
        // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
        'done' => __('Filled: {0} m. The shorthand and the builder add up to the same distance and send-offs. Check it before you save.'),
        // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
        'read' => __('This is what was read on the board. Correct it if a number is wrong, then build again from the shorthand.'),
        'nothing' => __('Write the workout in shorthand first, or choose a photograph of the board.'),
        'confirmReplace' => __('Replace the workout already in the builder, and its description?'),
        'failed' => __('The writing service did not answer. Try again in a moment.'),
    ],
];
?>
<div class="card mb-3 border-info-subtle ai-workout-panel">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><i class="bi bi-stars me-1" aria-hidden="true"></i><?= __('Build with AI') ?></span>
        <?= $this->Html->link(__('How this works'), '/help/coaching-dashboard', ['class' => 'ms-auto small', 'target' => '_blank']) ?>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-12 ai-workout-text">
                <label class="form-label" for="ai-workout-shorthand"><?= __('The workout in shorthand') ?></label>
                <textarea class="form-control font-monospace ai-workout-shorthand" id="ai-workout-shorthand" rows="5"
                          placeholder="<?= h("400 free\n8x50 kick @1:00\n10x100 @1:40 desc 1-5\n200 easy") ?>"></textarea>
                <div class="form-text"><?= __('As you would write it on the board. Every distance and send-off is counted, and the workout built must add up to the same.') ?></div>
            </div>
            <?php /* The photograph beside the reading, large enough to check it line by line. */ ?>
            <div class="col-12 col-lg-6 d-none ai-workout-compare">
                <div class="form-label d-flex align-items-center">
                    <span><?= __('The photograph') ?></span>
                    <a class="ms-auto small ai-workout-compare-open" href="#" target="_blank" rel="noopener"><?= __('Open full size') ?></a>
                </div>
                <img class="img-fluid rounded border ai-workout-compare-image" alt="<?= __('Photograph of the board') ?>"
                     style="max-height:560px;width:100%;object-fit:contain;background:#f8f9fa">
            </div>
        </div>
        <?php if (!empty($boardPhotos)): ?>
        <fieldset class="mt-3">
            <legend class="form-label fs-6 mb-1"><?= __('Or read a photograph of the board') ?></legend>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($boardPhotos as $photo): ?>
                <label class="border rounded p-1 text-center" style="cursor:pointer">
                    <input type="radio" class="form-check-input d-block mx-auto mb-1 ai-workout-photo" name="ai_workout_photo"
                           value="<?= (int)$photo->id ?>" form="ai-workout-none"
                           <?= (int)$photo->id === $chosenPhotoId ? 'checked' : '' ?>>
                    <img src="<?= h($photo->url) ?>" alt="<?= h($photo->caption ?: __('Photograph of the board')) ?>"
                         style="height:80px;width:auto" loading="lazy">
                </label>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-link btn-sm px-0 ai-workout-clear"><?= __('Use the shorthand instead') ?></button>
        </fieldset>
        <?php endif; ?>
        <button type="button" class="btn btn-outline-primary btn-sm mt-2 ai-workout-button">
            <span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span><i
                class="bi bi-stars me-1" aria-hidden="true"></i><?= __('Build the workout') ?>
        </button>
        <div class="ai-workout-status small mt-2" role="status" aria-live="polite"></div>
        <script type="application/json"><?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    </div>
</div>
<?php $this->Html->script('ai-workout', ['block' => 'script']); ?>
