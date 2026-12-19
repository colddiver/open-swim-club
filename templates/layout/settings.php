<!DOCTYPE html>
<?php // Off: AdminLTE would follow a computer set to dark, and our own colours are for a light page. ?>
<html lang="<?= h($lang ?? 'en') ?>" data-lte-color-mode="off">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php // Ahead of every other script. See templates/element/feedback_recorder.php. ?>
    <?= $this->element('feedback_recorder') ?>
    <title><?= hd($title ?? $this->fetch('title')) ?> | <?= __('Site Administration') ?></title>

    <!-- AdminLTE CSS -->
    <link rel="stylesheet" href="<?= $this->Url->build('/lib/adminlte-4.10.5/adminlte.min.css') ?>">
    <!-- Bootstrap Icons (AdminLTE 4 dependency) -->
    <link rel="stylesheet" href="/lib/bootstrap-icons-1.13.2/bootstrap-icons.min.css">
    <?= $this->element('favicon') ?>

    <?= $this->fetch('css') ?>

    <!-- Pickr colour picker -->
    <link rel="stylesheet" href="<?= $this->Url->build('/pickr/pickr.nano.min.css') ?>">

    <!-- Bootstrap + AdminLTE JS loaded in <head> so they run before Monaco's AMD loader -->
    <?= $this->Html->script('/lib/bootstrap-5.3.9/js/bootstrap.bundle.min.js') ?>
    <script src="<?= $this->Url->build('/lib/adminlte-4.10.5/adminlte.min.js') ?>"></script>
    <script src="<?= $this->Url->build('/pickr/pickr.min.js') ?>"></script>
    <?php // escHtml(), shared: see webroot/js/osc-html.js for why it is here and not in each page. ?>
    <?= $this->Html->script('osc-html') ?>
    <?= $this->Html->script('osc-busy') ?>
    <style>
        /* Closed, the menu waits just outside a small screen, and its shadow fell on the page. */
        @media (max-width: 991.98px) {
            body:not(.sidebar-open) .app-sidebar { box-shadow: none !important; }
        }
    </style>
</head>
<?php
$roleOverride = $this->request->getSession()->read(\App\Middleware\RoleImpersonationMiddleware::SESSION_KEY);
$showImpersonationBanner = !empty($roleOverride) && \Cake\Core\Configure::read('debug');
// Either banner is fixed to the top of the window, so the page has to start below it.
$topOffset = $showImpersonationBanner || ($isImpersonating ?? false) ? ' style="padding-top:46px"' : '';
?>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary"<?= $topOffset ?><?= $this->element('session_timeout_attrs') ?>>

<?php // AdminLTE adds these itself, in English, to a page that has none. ?>
<div class="skip-links">
    <a href="#main" class="skip-link"><?= __('Skip to main content') ?></a>
    <a href="#navigation" class="skip-link"><?= __('Skip to navigation') ?></a>
</div>

<?= $this->element('impersonation_banner') ?>

<?php if ($showImpersonationBanner): ?>
<div class="bg-warning py-2 px-3 d-flex align-items-center gap-3" style="position:fixed;top:0;left:0;right:0;z-index:9999;">
    <i class="bi bi-person-fill-gear fs-5"></i>
    <span>
        <strong><?= __('Impersonating:') ?></strong>
        <?= __('role={0} | coach={1} | executive={2} | member={3}',
            h($roleOverride['role'] ?? '?'),
            ($roleOverride['is_coach'] ?? false) ? __('yes') : __('no'),
            ($roleOverride['is_executive'] ?? false) ? __('yes') : __('no'),
            ($roleOverride['is_valid_member'] ?? false) ? __('yes') : __('no')
        ) ?>
    </span>
    <?= $this->Form->create(null, ['url' => '/admin/impersonate/clear', 'method' => 'post', 'style' => 'margin:0']) ?>
    <?= $this->Form->hidden('redirect_to', ['value' => $this->request->getRequestTarget()]) ?>
    <?= $this->Form->button(__('Stop'), ['class' => 'btn btn-sm btn-outline-dark ms-auto']) ?>
    <?= $this->Form->end() ?>
    <a href="<?= $this->Url->build('/admin/impersonate') ?>" class="btn btn-sm btn-outline-dark"><?= __('Edit') ?></a>
</div>
<?php endif; ?>

<div class="app-wrapper">

    <!-- Navbar -->
    <nav class="app-header navbar navbar-expand bg-body" role="navigation" aria-label="<?= __('Main navigation') ?>">
        <div class="container-fluid">
            <ul class="navbar-nav">
                <li class="nav-item">
                    <a class="nav-link" data-lte-toggle="sidebar" href="#" role="button" aria-label="<?= __('Toggle sidebar') ?>">
                        <i class="bi bi-list" aria-hidden="true"></i>
                    </a>
                </li>
                <?php /*
                 * The way out of the admin panel, on every screen size.
                 *
                 * This was `d-none d-md-block`, so on a phone there was no way back to the public
                 * site at all -- the one link in the header that has to be there is the one that
                 * was hidden first. The words are dropped below md rather than the link: the icon
                 * alone is what fits, and it keeps its accessible name either way.
                 */ ?>
                <li class="nav-item">
                    <a href="<?= $this->Url->build('/') ?>" class="nav-link"
                       aria-label="<?= __('Back to Site') ?>" title="<?= __('Back to Site') ?>">
                        <i class="bi bi-box-arrow-left" aria-hidden="true"></i>
                        <span class="d-none d-md-inline ms-1"><?= __('Back to Site') ?></span>
                    </a>
                </li>
            </ul>
            <ul class="navbar-nav ms-auto align-items-center">
                <?php // A site on the provider's test keys takes no money: whoever runs it should not forget. ?>
                <?php if (\App\Service\StripeService::keyMode((string)\Cake\Core\Configure::read('Stripe.secretKey', '')) === 'test'): ?>
                <li class="nav-item">
                    <?= $this->Html->link(
                        '<i class="bi bi-cone-striped" aria-hidden="true"></i><span class="d-none d-md-inline ms-1">' . __('Sandbox: no money moves') . '</span>',
                        ['prefix' => false, 'plugin' => null, 'controller' => 'Help', 'action' => 'view', 'site-settings'],
                        ['class' => 'nav-link text-warning-emphasis', 'escapeTitle' => false, 'title' => __('This site takes card payments on the provider\'s test keys')],
                    ) ?>
                </li>
                <?php endif; ?>
                <?php if (!empty($assistantPanel)): ?>
                <li class="nav-item">
                    <button type="button" class="nav-link btn btn-link" data-bs-toggle="offcanvas" data-bs-target="#ai-assistant-panel"
                            aria-controls="ai-assistant-panel" title="<?= h(__('Assistant')) ?>">
                        <i class="bi bi-stars" aria-hidden="true"></i><span class="d-none d-md-inline ms-1"><?= __('Assistant') ?></span>
                    </button>
                </li>
                <?php endif; ?>
                <li class="nav-item">
                    <?= $this->element('language_switch', ['class' => 'nav-link small pe-0']) ?>
                </li>
                <?php // Says nothing a phone's narrow header has room for: the page has its own title. ?>
                <li class="nav-item d-none d-md-block">
                    <span class="nav-link"><?= __('Site Administration') ?></span>
                </li>
            </ul>
        </div>
    </nav>

    <!-- Sidebar -->
    <aside class="app-sidebar bg-body-secondary shadow" role="complementary" aria-label="<?= __('Administration sidebar') ?>">
        <div class="sidebar-brand">
            <a href="<?= $this->Url->build('/admin') ?>" class="brand-link">
                <span class="brand-text fw-light"><?= __('Admin Panel') ?></span>
            </a>
        </div>

        <?php
        $ac = $adminController ?? '';
        $aa = $adminAction ?? '';
        $isActive = fn(string ...$controllers): string =>
            in_array($ac, $controllers, true) ? ' active' : '';
        $isActiveAction = fn(string $controller, string ...$actions): string =>
            ($ac === $controller && in_array($aa, $actions, true)) ? ' active' : '';
        // Returns 'active' and 'menu-open' if any given controller is active
        $menuOpen = fn(string ...$controllers): string =>
            in_array($ac, $controllers, true) ? ' active menu-open' : '';
        ?>
        <div class="sidebar-wrapper">
            <nav class="mt-2" aria-label="<?= __('Administration menu') ?>">
                <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="menu">

                    <!-- ── Site ──────────────────────────────────────── -->
                    <li class="nav-header"><?= __('Site') ?></li>
                    <li class="nav-item<?= $isActive('Settings') ?>">
                        <a href="<?= $this->Url->build('/admin/site-settings') ?>" class="nav-link<?= $isActive('Settings') ?>" role="menuitem">
                            <i class="nav-icon bi bi-gear" aria-hidden="true"></i>
                            <p><?= __('Site Settings') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('PrivacyPolicies') ?>">
                        <a href="<?= $this->Url->build('/admin/club/privacy-policies') ?>" class="nav-link<?= $isActive('PrivacyPolicies') ?>" role="menuitem">
                            <i class="nav-icon bi bi-shield-check" aria-hidden="true"></i>
                            <p><?= __('Privacy Policy') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('AuditLogs') ?>">
                        <a href="<?= $this->Url->build('/admin/audit-logs') ?>" class="nav-link<?= $isActive('AuditLogs') ?>" role="menuitem">
                            <i class="nav-icon bi bi-clock-history" aria-hidden="true"></i>
                            <p><?= __('Change History') ?></p>
                        </a>
                    </li>
                    <?php if (\App\Service\Ai\AiSettings::load()->isEnabled('translation')): ?>
                    <li class="nav-item<?= $isActive('AiGlossaryTerms') ?>">
                        <a href="<?= $this->Url->build('/admin/ai-glossary-terms') ?>" class="nav-link<?= $isActive('AiGlossaryTerms') ?>" role="menuitem">
                            <i class="nav-icon bi bi-translate" aria-hidden="true"></i>
                            <p><?= __('Translation glossary') ?></p>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if ($isSuperuser ?? false): ?>
                    <li class="nav-item<?= $isActive('Ai') ?>">
                        <a href="<?= $this->Url->build('/admin/ai') ?>" class="nav-link<?= $isActive('Ai') ?>" role="menuitem">
                            <i class="nav-icon bi bi-stars" aria-hidden="true"></i>
                            <p><?= __('AI assistance') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActiveAction('Database', 'index', 'export', 'partialExport', 'restore', 'reset', 'executeSql') ?>">
                        <a href="<?= $this->Url->build('/admin/database') ?>" class="nav-link<?= $isActiveAction('Database', 'index', 'export', 'partialExport', 'restore', 'reset', 'executeSql') ?>" role="menuitem">
                            <i class="nav-icon bi bi-database" aria-hidden="true"></i>
                            <p><?= __('Database') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActiveAction('Database', 'backup', 'downloadBackup', 'validateBackup', 'confirmRestore') ?>">
                        <a href="<?= $this->Url->build('/admin/backup') ?>" class="nav-link<?= $isActiveAction('Database', 'backup', 'downloadBackup', 'validateBackup', 'confirmRestore') ?>" role="menuitem">
                            <i class="nav-icon bi bi-box-arrow-down" aria-hidden="true"></i>
                            <p><?= __('Backup & Restore') ?></p>
                        </a>
                    </li>
                    <?php endif; ?>
                    <li class="nav-item<?= $isActiveAction('Settings', 'system') ?>">
                        <a href="<?= $this->Url->build('/admin/system') ?>" class="nav-link<?= $isActiveAction('Settings', 'system') ?>" role="menuitem">
                            <i class="nav-icon bi bi-info-circle" aria-hidden="true"></i>
                            <p><?= __('System Info') ?></p>
                        </a>
                    </li>
                    <?php
                    /*
                     * Feedback triage. Not an /admin URL and so not matched by $isActive, which
                     * reads $adminController — the plugin owns /feedback, for the reasons in
                     * plugins/Feedback/config/routes.php, and this menu is the way in.
                     *
                     * Guarded on the plugin being loaded rather than assumed: removing the plugin
                     * should cost a menu entry, not every admin page.
                     */
                    $feedbackActive = $this->request->getParam('plugin') === 'Feedback' ? ' active' : '';
                    ?>
                    <?php if (\Cake\Core\Plugin::isLoaded('Feedback')): ?>
                    <li class="nav-item<?= $feedbackActive ?>">
                        <a href="<?= $this->Url->build(['plugin' => 'Feedback', 'prefix' => false, 'controller' => 'Triage', 'action' => 'index']) ?>" class="nav-link<?= $feedbackActive ?>" role="menuitem">
                            <i class="nav-icon bi bi-chat-left-dots" aria-hidden="true"></i>
                            <p><?= __('Feedback') ?></p>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php
                    // The manual. Also at /help and in the user menu, because coaches need it and
                    // have no admin panel — this is the same page, not a second one.
                    $helpActive = $this->request->getParam('controller') === 'Help' ? ' active' : '';
                    ?>
                    <?php if (!empty($helpTopicsAvailable)): ?>
                    <li class="nav-item<?= $helpActive ?>">
                        <a href="<?= $this->Url->build(['plugin' => null, 'prefix' => false, 'controller' => 'Help', 'action' => 'index']) ?>" class="nav-link<?= $helpActive ?>" role="menuitem">
                            <i class="nav-icon bi bi-question-circle" aria-hidden="true"></i>
                            <p><?= __('Help') ?></p>
                        </a>
                    </li>
                    <?php endif; ?>

                    <!-- ── Theme ─────────────────────────────────────── -->
                    <li class="nav-header"><?= __('Theme') ?></li>
                    <li class="nav-item<?= $isActiveAction('Settings', 'branding') ?>">
                        <a href="<?= $this->Url->build('/admin/branding') ?>" class="nav-link<?= $isActiveAction('Settings', 'branding') ?>" role="menuitem">
                            <?php // Not the palette — that is Styles, directly below, and the two
                                  // sat side by side wearing the same glyph. Branding is the logo
                                  // and favicon, so an identity mark rather than a colour one. ?>
                            <i class="nav-icon bi bi-fingerprint" aria-hidden="true"></i>
                            <p><?= __('Branding') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActiveAction('Settings', 'siteStyles') ?>">
                        <a href="<?= $this->Url->build('/admin/styles') ?>" class="nav-link<?= $isActiveAction('Settings', 'siteStyles') ?>" role="menuitem">
                            <i class="nav-icon bi bi-palette2" aria-hidden="true"></i>
                            <p><?= __('Styles') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActiveAction('Settings', 'themeBlocks', 'editThemeBlock') ?>">
                        <a href="<?= $this->Url->build('/admin/theme-blocks') ?>" class="nav-link<?= $isActiveAction('Settings', 'themeBlocks', 'editThemeBlock') ?>" role="menuitem">
                            <i class="nav-icon bi bi-layout-text-window" aria-hidden="true"></i>
                            <p><?= __('Theme Blocks') ?></p>
                        </a>
                    </li>

                    <!-- ── Content ────────────────────────────────────── -->
                    <li class="nav-header"><?= __('Content') ?></li>
                    <li class="nav-item<?= $isActive('Pages') ?>">
                        <a href="<?= $this->Url->build('/admin/cms/pages') ?>" class="nav-link<?= $isActive('Pages') ?>" role="menuitem">
                            <i class="nav-icon bi bi-file-text" aria-hidden="true"></i>
                            <p><?= __('Pages') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('Menus') ?>">
                        <a href="<?= $this->Url->build('/admin/cms/menus') ?>" class="nav-link<?= $isActive('Menus') ?>" role="menuitem">
                            <i class="nav-icon bi bi-list-ul" aria-hidden="true"></i>
                            <p><?= __('Menu') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('Widgets') ?>">
                        <a href="<?= $this->Url->build('/admin/widgets') ?>" class="nav-link<?= $isActive('Widgets') ?>" role="menuitem">
                            <i class="nav-icon bi bi-layout-wtf" aria-hidden="true"></i>
                            <p><?= __('Widgets') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActiveAction('Settings', 'tokens', 'editToken') ?>">
                        <a href="<?= $this->Url->build('/admin/tokens') ?>" class="nav-link<?= $isActiveAction('Settings', 'tokens', 'editToken') ?>" role="menuitem">
                            <i class="nav-icon bi bi-braces-asterisk" aria-hidden="true"></i>
                            <p><?= __('Tokens') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActiveAction('Settings', 'media', 'uploadMedia', 'editMedia') ?>">
                        <a href="<?= $this->Url->build('/admin/media') ?>" class="nav-link<?= $isActiveAction('Settings', 'media', 'uploadMedia', 'editMedia') ?>" role="menuitem">
                            <i class="nav-icon bi bi-images" aria-hidden="true"></i>
                            <p><?= __('Media Library') ?></p>
                        </a>
                    </li>

                    <!-- ── Season Management ──────────────────────────── -->
                    <li class="nav-header"><?= __('Season Management') ?></li>
                    <?php if (!empty($currentSeason)): ?>
                    <li class="nav-item<?= $isActive('SeasonManager') ?>">
                        <a href="<?= $this->Url->build('/admin/season/season-manager/manage/' . $currentSeason->id) ?>" class="nav-link<?= $isActive('SeasonManager') ?>" role="menuitem">
                            <i class="nav-icon bi bi-speedometer2" aria-hidden="true"></i>
                            <p><?= __('Current Season') ?></p>
                        </a>
                    </li>
                    <?php endif; ?>
                    <li class="nav-item<?= $isActiveAction('Seasons', 'wizard') ?>">
                        <a href="<?= $this->Url->build('/admin/season/seasons/start') ?>" class="nav-link<?= $isActiveAction('Seasons', 'wizard') ?>" role="menuitem">
                            <i class="nav-icon bi bi-stars" aria-hidden="true"></i>
                            <p><?= __('New Season') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActiveAction('Seasons', 'index') ?>">
                        <a href="<?= $this->Url->build('/admin/season/seasons') ?>" class="nav-link<?= $isActiveAction('Seasons', 'index') ?>" role="menuitem">
                            <i class="nav-icon bi bi-list-ul" aria-hidden="true"></i>
                            <p><?= __('All Seasons') ?></p>
                        </a>
                    </li>
                    <!-- ── Membership Setup ───────────────────────────── -->
                    <li class="nav-header"><?= __('Membership Setup') ?></li>
                    <li class="nav-item<?= $isActive('LiabilityWaivers') ?>">
                        <a href="<?= $this->Url->build('/admin/club/liability-waivers') ?>" class="nav-link<?= $isActive('LiabilityWaivers') ?>" role="menuitem">
                            <i class="nav-icon bi bi-file-earmark-check" aria-hidden="true"></i>
                            <p><?= __('Liability Waivers') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('GoverningBodies', 'GoverningBodyYears', 'FeeTypes') ?>">
                        <a href="<?= $this->Url->build('/admin/club/governing-bodies') ?>" class="nav-link<?= $isActive('GoverningBodies', 'GoverningBodyYears', 'FeeTypes') ?>" role="menuitem">
                            <i class="nav-icon bi bi-building-check" aria-hidden="true"></i>
                            <p><?= __('Governing Bodies') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('RebateTypes') ?>">
                        <a href="<?= $this->Url->build('/admin/season/rebate-types') ?>" class="nav-link<?= $isActive('RebateTypes') ?>" role="menuitem">
                            <i class="nav-icon bi bi-percent" aria-hidden="true"></i>
                            <p><?= __('Rebate Types') ?></p>
                        </a>
                    </li>

                    <!-- ── Finance ────────────────────────────────────── -->
                    <?php /*
                     * Payments cut across memberships, the store and meets, so they cannot live
                     * inside any one of those managers without being split three ways. The money a
                     * season, meet or order brought in still belongs on its own Finances tab; this
                     * is the other question -- "find me this payment" -- and it needs one place.
                     *
                     * Until now it had none: /admin/payment/payments and payment-types had no link
                     * anywhere in the application, and Refund Reasons sat by itself under
                     * Membership Setup, which is where it has been lifted from.
                     */ ?>
                    <li class="nav-header"><?= __('Finance') ?></li>
                    <li class="nav-item<?= $isActive('Payments') ?>">
                        <a href="<?= $this->Url->build('/admin/payment/payments') ?>" class="nav-link<?= $isActive('Payments') ?>" role="menuitem">
                            <i class="nav-icon bi bi-cash-stack" aria-hidden="true"></i>
                            <p><?= __('All Payments') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('StaffPayouts') ?>">
                        <a href="<?= $this->Url->build('/admin/payment/staff-payouts') ?>" class="nav-link<?= $isActive('StaffPayouts') ?>" role="menuitem">
                            <i class="nav-icon bi bi-send" aria-hidden="true"></i>
                            <p><?= __('Staff Payouts') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('PaymentTypes') ?>">
                        <a href="<?= $this->Url->build('/admin/payment/payment-types') ?>" class="nav-link<?= $isActive('PaymentTypes') ?>" role="menuitem">
                            <i class="nav-icon bi bi-tags" aria-hidden="true"></i>
                            <p><?= __('Payment Types') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('RefundReasons') ?>">
                        <a href="<?= $this->Url->build('/admin/payment/refund-reasons') ?>" class="nav-link<?= $isActive('RefundReasons') ?>" role="menuitem">
                            <i class="nav-icon bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                            <p><?= __('Refund Reasons') ?></p>
                        </a>
                    </li>

                    <!-- ── Meet Management ────────────────────────────── -->
                    <li class="nav-header"><?= __('Meet Management') ?></li>
                    <li class="nav-item<?= $menuOpen('Meets', 'ImportReview', 'EntryFiles') ?>">
                        <a href="#" class="nav-link<?= $isActive('Meets') ?>" role="menuitem">
                            <i class="nav-icon bi bi-trophy" aria-hidden="true"></i>
                            <p><?= __('Meets') ?><i class="nav-arrow bi bi-chevron-right"></i></p>
                        </a>
                        <ul class="nav nav-treeview">
                            <li class="nav-item<?= $isActiveAction('Meets', 'wizard') ?>">
                                <a href="<?= $this->Url->build('/admin/meet/meets/wizard/1') ?>" class="nav-link<?= $isActiveAction('Meets', 'wizard') ?>" role="menuitem">
                                    <i class="nav-icon bi bi-plus-circle" aria-hidden="true"></i>
                                    <p><?= __('New Meet') ?></p>
                                </a>
                            </li>
                            <li class="nav-item<?= $isActiveAction('EntryFiles', 'start', 'match') ?>">
                                <a href="<?= $this->Url->build('/admin/meet/entry-files/start') ?>" class="nav-link<?= $isActiveAction('EntryFiles', 'start', 'match') ?>" role="menuitem">
                                    <i class="nav-icon bi bi-box-arrow-in-down" aria-hidden="true"></i>
                                    <p><?= __('Enter a meet from its package') ?></p>
                                </a>
                            </li>
                            <li class="nav-item<?= $isActiveAction('Meets', 'index') ?>">
                                <a href="<?= $this->Url->build('/admin/meet/meets') ?>" class="nav-link<?= $isActiveAction('Meets', 'index') ?>" role="menuitem">
                                    <i class="nav-icon bi bi-list-ul" aria-hidden="true"></i>
                                    <p><?= __('All Meets') ?></p>
                                </a>
                            </li>
                            <li class="nav-item<?= $isActive('ImportReview', 'Services', 'ServiceClubs', 'Swimmers') ?>">
                                <a href="<?= $this->Url->build('/admin/swim/services') ?>" class="nav-link<?= $isActive('ImportReview', 'Services', 'ServiceClubs', 'Swimmers') ?>" role="menuitem">
                                    <i class="nav-icon bi bi-cloud-arrow-down" aria-hidden="true"></i>
                                    <p><?= __('Swim Time Services') ?></p>
                                </a>
                            </li>
                        </ul>
                    </li>
                    <li class="nav-item<?= $menuOpen('Events', 'EventDefinitions', 'EventTypes', 'AgeGroups', 'Strokes') ?>">
                        <a href="#" class="nav-link<?= $isActive('Events', 'EventDefinitions', 'EventTypes', 'AgeGroups', 'Strokes') ?>" role="menuitem">
                            <i class="nav-icon bi bi-list-stars" aria-hidden="true"></i>
                            <p><?= __('Swim Events') ?><i class="nav-arrow bi bi-chevron-right"></i></p>
                        </a>
                        <ul class="nav nav-treeview">
                            <li class="nav-item<?= $isActive('Events') ?>">
                                <a href="<?= $this->Url->build('/admin/swim/events') ?>" class="nav-link<?= $isActive('Events') ?>" role="menuitem">
                                    <i class="nav-icon bi bi-dot" aria-hidden="true"></i>
                                    <p><?= __('Events') ?></p>
                                </a>
                            </li>
                            <li class="nav-item<?= $isActive('EventDefinitions') ?>">
                                <a href="<?= $this->Url->build('/admin/swim/event-definitions') ?>" class="nav-link<?= $isActive('EventDefinitions') ?>" role="menuitem">
                                    <i class="nav-icon bi bi-dot" aria-hidden="true"></i>
                                    <p><?= __('Event Definitions') ?></p>
                                </a>
                            </li>
                            <li class="nav-item<?= $isActive('EventTypes') ?>">
                                <a href="<?= $this->Url->build('/admin/swim/event-types') ?>" class="nav-link<?= $isActive('EventTypes') ?>" role="menuitem">
                                    <i class="nav-icon bi bi-dot" aria-hidden="true"></i>
                                    <p><?= __('Event Types') ?></p>
                                </a>
                            </li>
                            <li class="nav-item<?= $isActive('AgeGroups') ?>">
                                <a href="<?= $this->Url->build('/admin/swim/age-groups') ?>" class="nav-link<?= $isActive('AgeGroups') ?>" role="menuitem">
                                    <i class="nav-icon bi bi-dot" aria-hidden="true"></i>
                                    <p><?= __('Age Groups') ?></p>
                                </a>
                            </li>
                            <li class="nav-item<?= $isActive('Strokes') ?>">
                                <a href="<?= $this->Url->build('/admin/swim/strokes') ?>" class="nav-link<?= $isActive('Strokes') ?>" role="menuitem">
                                    <i class="nav-icon bi bi-dot" aria-hidden="true"></i>
                                    <p><?= __('Strokes') ?></p>
                                </a>
                            </li>
                        </ul>
                    </li>
                    <li class="nav-item<?= $isActive('Roles') ?>">
                        <a href="<?= $this->Url->build('/admin/meet/roles') ?>" class="nav-link<?= $isActive('Roles') ?>" role="menuitem">
                            <i class="nav-icon bi bi-tag" aria-hidden="true"></i>
                            <p><?= __('Volunteer Roles') ?></p>
                        </a>
                    </li>

                    <!-- ── Email ─────────────────────────────────────── -->
                    <li class="nav-header"><?= __('Email') ?></li>
                    <li class="nav-item<?= $isActive('Templates') ?>">
                        <a href="<?= $this->Url->build('/admin/email/templates') ?>" class="nav-link<?= $isActive('Templates') ?>" role="menuitem">
                            <i class="nav-icon bi bi-file-earmark-text" aria-hidden="true"></i>
                            <p><?= __('Templates') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('Triggers') ?>">
                        <a href="<?= $this->Url->build('/admin/email/triggers') ?>" class="nav-link<?= $isActive('Triggers') ?>" role="menuitem">
                            <i class="nav-icon bi bi-bell" aria-hidden="true"></i>
                            <p><?= __('Triggers') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('Campaigns') ?>">
                        <a href="<?= $this->Url->build('/admin/email/campaigns/add') ?>" class="nav-link<?= $isActive('Campaigns') ?>" role="menuitem">
                            <i class="nav-icon bi bi-send" aria-hidden="true"></i>
                            <p><?= __('Send Email') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('Logs') ?>">
                        <a href="<?= $this->Url->build('/admin/email/logs') ?>" class="nav-link<?= $isActive('Logs') ?>" role="menuitem">
                            <i class="nav-icon bi bi-journal-text" aria-hidden="true"></i>
                            <p><?= __('Email Log') ?></p>
                        </a>
                    </li>
                    <?php // Filled by a model reading group emails; nothing to show a club without one. ?>
                    <?php if (\App\Service\Ai\AiSettings::load()->isEnabled('extraction')): ?>
                    <li class="nav-item<?= $isActive('AnnouncedEvents') ?>">
                        <a href="<?= $this->Url->build('/admin/email/announced-events') ?>" class="nav-link<?= $isActive('AnnouncedEvents') ?>" role="menuitem">
                            <i class="nav-icon bi bi-calendar-x" aria-hidden="true"></i>
                            <p><?= __('Announced but not in the calendar') ?></p>
                        </a>
                    </li>
                    <?php endif; ?>

                    <!-- ── Store ──────────────────────────────────────── -->
                    <li class="nav-header"><?= __('Store') ?></li>
                    <li class="nav-item<?= $isActive('Manager', 'Products', 'Orders', 'GroupOrders', 'OrderStatuses') ?>">
                        <a href="<?= $this->Url->build('/admin/store/manager') ?>" class="nav-link<?= $isActive('Manager', 'Products', 'Orders', 'GroupOrders', 'OrderStatuses') ?>" role="menuitem">
                            <i class="nav-icon bi bi-speedometer2" aria-hidden="true"></i>
                            <p><?= __('Store Manager') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActiveAction('Manager', 'finances') ?>">
                        <a href="<?= $this->Url->build('/admin/store/manager/finances') ?>" class="nav-link<?= $isActiveAction('Manager', 'finances') ?>" role="menuitem">
                            <i class="nav-icon bi bi-graph-up-arrow" aria-hidden="true"></i>
                            <p><?= __('Store Finances') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('PurchaseOrders') ?>">
                        <a href="<?= $this->Url->build('/admin/store/purchase-orders') ?>" class="nav-link<?= $isActive('PurchaseOrders') ?>" role="menuitem">
                            <i class="nav-icon bi bi-box-seam" aria-hidden="true"></i>
                            <p><?= __('Restocking') ?></p>
                        </a>
                    </li>

                    <!-- ── Club ───────────────────────────────────────── -->
                    <li class="nav-header"><?= __('Club') ?></li>
                    <?php // Committees and awards are recorded per season, from the season manager's
                          // Roles and Awards tabs -- listed here, nobody running a season found them. ?>
                    <li class="nav-item<?= $isActive('Places', 'PlaceTypes', 'Locations') ?>">
                        <a href="<?= $this->Url->build('/admin/places') ?>" class="nav-link<?= $isActive('Places', 'PlaceTypes', 'Locations') ?>" role="menuitem">
                            <i class="nav-icon bi bi-building" aria-hidden="true"></i>
                            <p><?= __('Places') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('Assets') ?>">
                        <a href="<?= $this->Url->build('/admin/club/assets') ?>" class="nav-link<?= $isActive('Assets') ?>" role="menuitem">
                            <i class="nav-icon bi bi-box-seam" aria-hidden="true"></i>
                            <p><?= __('Assets') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('BylawDocs') ?>">
                        <a href="<?= $this->Url->build('/admin/club/bylaw-docs') ?>" class="nav-link<?= $isActive('BylawDocs') ?>" role="menuitem">
                            <i class="nav-icon bi bi-journal-text" aria-hidden="true"></i>
                            <p><?= __('Bylaws') ?></p>
                        </a>
                    </li>

                    <!-- ── User Management ────────────────────────────── -->
                    <li class="nav-header"><?= __('User Management') ?></li>
                    <li class="nav-item<?= $isActive('Users') ?>">
                        <a href="<?= $this->Url->build('/admin/users') ?>" class="nav-link<?= $isActive('Users') ?>" role="menuitem">
                            <i class="nav-icon bi bi-people" aria-hidden="true"></i>
                            <p><?= __('Users') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('Permissions') ?>">
                        <a href="<?= $this->Url->build('/admin/permissions') ?>" class="nav-link<?= $isActive('Permissions') ?>" role="menuitem">
                            <i class="nav-icon bi bi-shield-lock" aria-hidden="true"></i>
                            <p><?= __('Roles and Permissions') ?></p>
                        </a>
                    </li>
                    <?php /* Superuser-only, and the page refuses anyone else. Signing in as a
                             user is a production support tool, so it is not behind debug; the
                             role-override half of the page is. */ ?>
                    <?php if ($isSuperuser ?? false): ?>
                    <?php /* Account clean-up: both pages delete, so both are a superuser's. */ ?>
                    <li class="nav-item<?= $isActiveAction('Users', 'pruneSignups') ?>">
                        <a href="<?= $this->Url->build('/admin/users/prune-signups') ?>" class="nav-link<?= $isActiveAction('Users', 'pruneSignups') ?>" role="menuitem">
                            <i class="nav-icon bi bi-person-x" aria-hidden="true"></i>
                            <p><?= __('Abandoned sign-ups') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActiveAction('Users', 'orphans') ?>">
                        <a href="<?= $this->Url->build('/admin/users/orphans') ?>" class="nav-link<?= $isActiveAction('Users', 'orphans') ?>" role="menuitem">
                            <i class="nav-icon bi bi-eraser" aria-hidden="true"></i>
                            <p><?= __('Records of deleted accounts') ?></p>
                        </a>
                    </li>
                    <li class="nav-item<?= $isActive('Impersonate') ?>">
                        <a href="<?= $this->Url->build('/admin/impersonate') ?>" class="nav-link<?= $isActive('Impersonate') ?>" role="menuitem">
                            <i class="nav-icon bi bi-person-fill-gear" aria-hidden="true"></i>
                            <p><?= __('Impersonation') ?></p>
                        </a>
                    </li>
                    <?php endif; ?>

                </ul>
            </nav>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="app-main" role="main">
        <div class="app-content-header">
            <div class="container-fluid">
                <h1 class="mb-2"><?= hd($title ?? $this->fetch('title')) ?></h1>
            </div>
        </div>
        <div class="app-content">
            <div class="container-fluid">
                <?php
                    foreach (['flash', 'auth', 'warning', 'success', 'error'] as $key) {
                        echo $this->Flash->render($key);
                    }
                ?>
                <?= $this->element('admin_setup_issues', ['issues' => $adminSetupIssues ?? []]) ?>
                <?= $this->fetch('content') ?>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="app-footer" role="contentinfo">
        <span class="text-muted small"><?= __('Powered by {0}', 'Open Swim Club') ?></span>
    </footer>

    <?php // "Report a problem", on every admin screen. See templates/element/feedback_trigger.php. ?>
    <?= $this->element('feedback_trigger') ?>

</div>

<?= $this->element('pickers') ?>
<?= $this->element('session_timeout_script') ?>
<?= $this->element('ai_assistant/panel') ?>
<?= $this->fetch('script') ?>
</body>
</html>
