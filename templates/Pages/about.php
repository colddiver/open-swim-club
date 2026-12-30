<?php
/**
 * Public About page.
 *
 * The words are a CMS page with the slug `about`, edited at *Admin → Content → Pages* like any
 * other. Before that they came from a token named `page.about`, which nobody ever created and
 * nothing in the admin mentioned, so this page showed its placeholder from the day it was written.
 * The token is still read if a CMS page is absent, so an installation that did create one keeps
 * working.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsPage|null $cmsPage
 * @var array $siteStringMap
 * @var string $lang
 */

use App\Service\HtmlSanitizer;

$heading = trim((string)$cmsPage?->get('title')) ?: __('About Us');
$content = (string)$cmsPage?->get('content')
    ?: HtmlSanitizer::cleanCode($siteStringMap[$lang]['page.about'] ?? $siteStringMap['en']['page.about'] ?? '');
$this->assign('title', $heading);
?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <h1 class="h3 fw-bold mb-4"><?= h($heading) ?></h1>
        <?php if (trim($content) !== ''): ?>
        <?php // Already sanitised on the way into the database, at the translations chokepoint. ?>
        <div class="about-content lh-lg">
            <?= (new \App\Service\Cms\SeasonPackageList())->inPage($content) ?>
        </div>
        <?php else: ?>
        <p class="text-muted"><?= __('Content coming soon.') ?></p>
        <?php endif; ?>
    </div>
</div>
