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
?>
<!DOCTYPE html>
<html lang="<?= h($lang ?? 'en') ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/lib/bootstrap-5.3.9/css/bootstrap.min.css">
    <link rel="stylesheet" href="/lib/bootstrap-icons-1.13.2/bootstrap-icons.min.css">
    <?= $this->Html->css('site') ?>
    <?= $this->Html->css('custom', ['onerror' => 'this.remove()']) ?>
    <style>body { min-height: 0; } a { pointer-events: none; }</style>
</head>
<body>
<?= $this->fetch('content') ?>
<?= $this->Html->script('/lib/bootstrap-5.3.9/js/bootstrap.bundle.min.js') ?>
</body>
</html>
