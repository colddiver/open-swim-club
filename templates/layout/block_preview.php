<?php
/**
 * The visual editor's preview frame: one block, with the public site's stylesheets and scripts
 * and nothing else. See App\Controller\Admin\BlockEditorController::preview().
 *
 * Kept in step with the <head> of templates/layout/default.php by hand -- a block that looks
 * right here and wrong on the site is the one thing this frame must not do.
 *
 * @var \App\View\AppView $this
 * @var string $lang
 */
$siteCssPath   = WWW_ROOT . 'css' . DS . 'site.css';
$customCssPath = WWW_ROOT . 'css' . DS . 'custom.css';
?>
<!DOCTYPE html>
<html lang="<?= h($lang ?? 'en') ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
          crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/css/site.css?v=<?= file_exists($siteCssPath) ? filemtime($siteCssPath) : 0 ?>">
    <link rel="stylesheet" href="/css/custom.css?v=<?= file_exists($customCssPath) ? filemtime($customCssPath) : 0 ?>" onerror="this.remove()">
    <style>body { min-height: 0; } a { pointer-events: none; }</style>
</head>
<body>
<?= $this->fetch('content') ?>
<script src="<?= $this->Url->build('/js/bootstrap.bundle.min.js') ?>"></script>
</body>
</html>
