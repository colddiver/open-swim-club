<!DOCTYPE html>
<?php // Off: AdminLTE would follow a computer set to dark, and our own colours are for a light page. ?>
<html lang="en" data-lte-color-mode="off">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title ?? __('Setup Wizard')) ?> | <?= __('Setup Wizard') ?></title>
    <!-- AdminLTE CSS -->
    <link rel="stylesheet" href="<?= $this->Url->build('/lib/adminlte-4.10.5/adminlte.min.css') ?>">
    <link rel="stylesheet" href="/lib/bootstrap-icons-1.13.2/bootstrap-icons.min.css">
    <?= $this->element('favicon') ?>
    <?= $this->fetch('css') ?>
    <style>
        body { background: #f4f6f9; }
        .setup-wizard-card {
            max-width: 760px;
            margin: 60px auto;
        }
        .wizard-steps {
            display: flex;
            justify-content: space-between;
            margin-bottom: 2rem;
            counter-reset: step;
        }
        .wizard-step {
            flex: 1;
            text-align: center;
            position: relative;
        }
        .wizard-step::before {
            counter-increment: step;
            content: counter(step);
            display: block;
            width: 36px;
            height: 36px;
            line-height: 36px;
            background: #dee2e6;
            border-radius: 50%;
            margin: 0 auto 8px;
            font-weight: bold;
        }
        .wizard-step.active::before { background: #007bff; color: #fff; }
        .wizard-step.done::before   { background: #28a745; color: #fff; }
    </style>
</head>
<body class="bg-body-tertiary">

<div class="setup-wizard-card">
    <div class="card shadow">
        <div class="card-header bg-primary text-white text-center py-4">
            <h1 class="h3 mb-0">
                <i class="bi bi-magic me-2" aria-hidden="true"></i>
                <?= __('Site Setup Wizard') ?>
            </h1>
        </div>
        <div class="card-body p-4">
            <?php
                foreach (['flash', 'auth', 'warning', 'success', 'error'] as $key) {
                    echo $this->Flash->render($key);
                }
            ?>
            <?= $this->fetch('content') ?>
        </div>
    </div>
</div>

<script src="<?= $this->Url->build('/lib/adminlte-4.10.5/adminlte.min.js') ?>"></script>
<?= $this->fetch('script') ?>
</body>
</html>
