<?php
/**
 * The pictures attached to a report.
 *
 * Both view pages contained the screenshots and neither rendered them, so an image could be pasted,
 * stored on disk and recorded in the database, and then be visible to nobody — which is what
 * "I pasted one and it is not showing" turned out to mean.
 *
 * They are served through `Reports::screenshot`, not from a public path: the store lives outside
 * webroot on purpose, and that action is what checks the viewer is allowed to see this one.
 *
 * @var \App\View\AppView $this
 * @var \Feedback\Model\Entity\FeedbackReport $report
 */
$shots = $report->feedback_screenshots ?? [];
if (!$shots) {
    return;
}
?>
<h2 class="h5 mt-4"><?= __dn('feedback', 'Picture of the problem', 'Pictures of the problem', count($shots)) ?></h2>
<div class="d-flex flex-wrap gap-3 mb-3">
    <?php foreach ($shots as $shot): ?>
        <?php $url = $this->Url->build([
            'plugin' => 'Feedback', 'prefix' => false,
            'controller' => 'Reports', 'action' => 'screenshot', $shot->id,
        ]); ?>
        <figure class="mb-0">
            <?php // Full size in a new tab rather than a lightbox: the interesting part of a
                  // screenshot is usually small text, and a thumbnail is only ever the way in. ?>
            <a href="<?= h($url) ?>" target="_blank" rel="noopener">
                <img src="<?= h($url) ?>" class="img-thumbnail"
                     alt="<?= h(__d('feedback', 'Screenshot attached to report {0}', $report->reference)) ?>"
                     style="max-width:340px;max-height:260px;">
            </a>
            <figcaption class="small text-muted">
                <?= $shot->capture_method === 'paste'
                    ? __d('feedback', 'Pasted')
                    : __d('feedback', 'Uploaded') ?>
                <?= $shot->created ? '· ' . h($shot->created->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT])) : '' ?>
            </figcaption>
        </figure>
    <?php endforeach; ?>
</div>
