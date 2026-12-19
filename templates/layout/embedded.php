<?php
/**
 * An admin form shown inside another screen's modal, in a frame: the admin stylesheets and
 * scripts, the flash messages and the form, and nothing else -- no menu, no header, no footer.
 *
 * First used by the check before a group email goes (Docs/ai-assistance.md, section 5.3): its
 * *Create the event* opens the club event form here, so the event is saved by the same action and
 * validation as from the events screen. Keep the <head> in step with layout/settings.php.
 *
 * @var \App\View\AppView $this
 */
?>
<!DOCTYPE html>
<html lang="<?= h(substr((string)\Cake\I18n\I18n::getLocale(), 0, 2)) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= hd($this->fetch('title')) ?> | <?= __('Site Administration') ?></title>
    <link rel="stylesheet" href="<?= $this->Url->build('/lib/adminlte-4.10.5/adminlte.min.css') ?>">
    <link rel="stylesheet" href="/lib/bootstrap-icons-1.13.2/bootstrap-icons.min.css">
    <?= $this->fetch('css') ?>
    <?= $this->Html->script('/lib/bootstrap-5.3.9/js/bootstrap.bundle.min.js') ?>
    <?= $this->Html->script('osc-html') ?>
    <?= $this->Html->script('osc-busy') ?>
</head>
<body class="bg-body-tertiary">
<main class="container-fluid py-3">
    <?php
    foreach (['flash', 'auth', 'warning', 'success', 'error'] as $key) {
        echo $this->Flash->render($key);
    }
    ?>
    <?= $this->fetch('content') ?>
</main>
<?= $this->element('pickers') ?>
<?= $this->fetch('script') ?>
</body>
</html>
