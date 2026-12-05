<?php
/**
 * The layout every 4xx and 5xx page is rendered in.
 *
 * ## Why this is not the skeleton's version any more
 *
 * It was, until FB-0033. CakePHP's shipped error layout asks for `normalize.min`, `milligram.min`
 * and `cake` — three stylesheets from the framework's own skeleton, none of which has ever existed
 * in this application's `webroot/css`. That directory holds exactly two files, `site.css` and
 * `custom.css`, so all three links 404'd and every error page in production rendered as unstyled
 * HTML: black Times New Roman on white, no header, nothing identifying the site it came from.
 *
 * Nobody noticed for as long as nobody hit an error page, which is the trap — the one screen you
 * only ever see on a bad day is also the one nobody thinks to look at on a good one.
 *
 * ## What it does now
 *
 * Carries the same head as the real layouts: the club's icon, Bootstrap, and the site's own
 * stylesheets, cache-busted on their file timestamps exactly as `layout/default.php` does it.
 *
 * **Nothing here may assume a controller ran.** An error page is rendered from a fresh View with
 * none of `AppController::beforeRender()`'s variables, so `$siteName`, `$siteSettings` and
 * `$faviconUrl` are all absent and every read of them is guarded. That is also why the icon falls
 * back to the shipped default rather than the club's uploaded one: the branding lives behind a
 * site-strings lookup that belongs to a controller, and a layout reaching into the database to
 * resolve an icon would be a worse bug than a generic icon on an error page.
 *
 * @var \App\View\AppView $this
 */
$siteName = trim((string)($siteName ?? ''));
$pageTitle = trim((string)$this->fetch('title'));
$siteCssPath = WWW_ROOT . 'css' . DS . 'site.css';
$customCssPath = WWW_ROOT . 'css' . DS . 'custom.css';
?>
<!DOCTYPE html>
<html lang="<?= h($lang ?? 'en') ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php // Ahead of every other script. See templates/element/feedback_recorder.php. ?>
    <?= $this->element('feedback_recorder') ?>
    <title><?= $pageTitle !== '' ? h($pageTitle) : __('Something went wrong') ?><?= $siteName !== '' ? ' — ' . h($siteName) : '' ?></title>

    <?php // Falls back to the shipped icons when the club's branding is not loaded — see above. ?>
    <?= $this->element('favicon') ?>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
          crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet" href="/css/site.css?v=<?= file_exists($siteCssPath) ? filemtime($siteCssPath) : 0 ?>">
    <?php // onerror: custom.css is generated from the theme settings and is absent on a fresh install. ?>
    <link rel="stylesheet" href="/css/custom.css?v=<?= file_exists($customCssPath) ? filemtime($customCssPath) : 0 ?>" onerror="this.remove()">

    <?= $this->fetch('meta') ?>
    <?= $this->fetch('css') ?>
    <?= $this->fetch('script') ?>
</head>
<body class="d-flex flex-column min-vh-100 bg-body-tertiary">
    <main class="container my-auto py-5">
        <div class="row justify-content-center">
            <div class="col-12 col-lg-8 col-xl-6">
                <?= $this->Flash->render() ?>
                <div class="card shadow-sm">
                    <div class="card-body p-4 p-md-5">
                        <?= $this->fetch('content') ?>
                        <div class="d-flex flex-wrap gap-2 mt-4">
                            <?= $this->Html->link(
                                '<i class="bi bi-arrow-left me-1" aria-hidden="true"></i>' . __('Go back'),
                                'javascript:history.back()',
                                ['class' => 'btn btn-outline-secondary', 'escape' => false],
                            ) ?>
                            <?= $this->Html->link(
                                '<i class="bi bi-house me-1" aria-hidden="true"></i>' . __('Home'),
                                '/',
                                ['class' => 'btn btn-primary', 'escape' => false],
                            ) ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
