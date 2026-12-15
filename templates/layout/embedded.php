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
    <title><?= $this->fetch('title') ?> | <?= __('Site Administration') ?></title>
    <link rel="stylesheet" href="<?= $this->Url->build('/AdminLTE-4.0.0-rc7/dist/css/adminlte.min.css') ?>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <?= $this->fetch('css') ?>
    <script src="<?= $this->Url->build('/js/bootstrap.bundle.min.js') ?>"></script>
    <script src="<?= $this->Url->build('/js/osc-html.js') ?>?v=<?= file_exists(WWW_ROOT . 'js' . DS . 'osc-html.js') ? filemtime(WWW_ROOT . 'js' . DS . 'osc-html.js') : 0 ?>"></script>
    <script src="<?= $this->Url->build('/js/osc-busy.js') ?>?v=<?= file_exists(WWW_ROOT . 'js' . DS . 'osc-busy.js') ? filemtime(WWW_ROOT . 'js' . DS . 'osc-busy.js') : '' ?>"></script>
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
<script src="<?= $this->Url->build('/js/osc-pickers.js') ?>?v=<?= file_exists(WWW_ROOT . 'js' . DS . 'osc-pickers.js') ? filemtime(WWW_ROOT . 'js' . DS . 'osc-pickers.js') : 0 ?>"></script>
<?= $this->fetch('script') ?>
</body>
</html>
