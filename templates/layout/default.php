<?php
/**
 * Public site layout — Bootstrap 5, mobile-first, bilingual.
 *
 * Variables set by AppController:
 * @var \App\View\AppView $this
 * @var string  $lang           'en' or 'fr'
 * @var array   $siteSettings   key → value from site_settings table
 * @var array   $siteStringMap  ['en' => [key => val], 'fr' => [key => val]]
 * @var array   $footerLinks    [['url' => '...', 'label_en' => '...', 'label_fr' => '...'], ...]
 * @var mixed   $identity       Authenticated user identity or null
 * @var bool    $isSuperuser
 * @var object|null $currentSeason  The season open for management, or null between seasons
 * @var bool    $helpTopicsAvailable  Whether this reader has any help topic to open
 */
$siteName  = $siteSettings['name'] ?? 'Swim Club';
$pageTitle = trim($this->fetch('title'));
?>
<!DOCTYPE html>
<html lang="<?= h($lang) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php // Ahead of every other script. See templates/element/feedback_recorder.php. ?>
    <?= $this->element('feedback_recorder') ?>
    <title><?= $pageTitle ? h($pageTitle) . ' — ' . h($siteName) : h($siteName) ?></title>
    <?php if (!empty($siteSettings['description'])): ?>
    <meta name="description" content="<?= h($siteSettings['description']) ?>">
    <?php endif; ?>
    <?= $this->element('favicon') ?>

    <!-- Bootstrap 5 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
          crossorigin="anonymous">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- Base club design tokens + structural styles -->
    <?php /*
     * Cache-busted on the file's own timestamp, like custom.css below and osc-pickers.js at the
     * foot. Without it a browser holds whatever it fetched last: a rule added here reached nobody
     * who had already visited the site, which is every user. The help figures shipped as black
     * boxes for exactly this reason -- their `fill` is a stylesheet rule, and an SVG rect with no
     * fill rule is black.
     */ ?>
    <?php $siteCssPath = WWW_ROOT . 'css' . DS . 'site.css'; ?>
    <link rel="stylesheet" href="/css/site.css?v=<?= file_exists($siteCssPath) ? filemtime($siteCssPath) : 0 ?>">
    <!-- Deployed custom CSS (club colors, overrides) — may not exist on first run -->
    <?php $customCssPath = WWW_ROOT . 'css' . DS . 'custom.css'; ?>
    <link rel="stylesheet" href="/css/custom.css?v=<?= file_exists($customCssPath) ? filemtime($customCssPath) : 0 ?>" onerror="this.remove()">

    <?= $this->fetch('meta') ?>
    <?= $this->fetch('css') ?>
    <script src="<?= $this->Url->build('/js/osc-busy.js') ?>?v=<?= file_exists(WWW_ROOT . 'js' . DS . 'osc-busy.js') ? filemtime(WWW_ROOT . 'js' . DS . 'osc-busy.js') : '' ?>"></script>
</head>
<body<?= $isImpersonating ?? false ? ' style="padding-top:46px"' : '' ?><?= $this->element('session_timeout_attrs') ?>>

<?= $this->element('impersonation_banner') ?>

<!-- ── Top bar: language selector + auth ──────────────────────────────────── -->
<div class="site-topbar">
    <div class="container-fluid d-flex justify-content-end align-items-center gap-3 py-1">

        <?php if (!empty($assistantPanel)): ?>
        <button type="button" class="btn btn-sm btn-outline-light" data-bs-toggle="offcanvas" data-bs-target="#ai-assistant-panel"
                aria-controls="ai-assistant-panel" title="<?= h(__('Assistant')) ?>">
            <i class="bi bi-stars" aria-hidden="true"></i><span class="d-none d-md-inline ms-1"><?= __('Assistant') ?></span>
        </button>
        <?php endif; ?>

        <!-- Language toggle -->
        <?= $this->element('language_switch', ['class' => 'site-lang-selector small']) ?>

        <!-- Auth -->
        <?php if ($identity): ?>
        <div class="dropdown">
            <button class="btn btn-sm btn-outline-light dropdown-toggle" type="button"
                    data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-person-fill"></i>
                <?= h($identity->get('first_name') ?? $identity->get('username') ?? '') ?>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="/users/profile">
                    <i class="bi bi-person me-1"></i><?= __('My Profile') ?>
                </a></li>
                <li><a class="dropdown-item" href="/store">
                    <i class="bi bi-bag me-1"></i><?= __('Store') ?>
                </a></li>
                <?php if ($identity->get('is_coach') || !empty($isSuperuser)): ?>
                <li><a class="dropdown-item" href="/coaching">
                    <i class="bi bi-stopwatch me-1"></i><?= __('Coaching') ?>
                </a></li>
                <?php endif; ?>
                <?php if (!empty($canAccessAdmin)): ?>
                <li><a class="dropdown-item" href="/admin">
                    <i class="bi bi-gear me-1"></i><?= __('Administration') ?>
                </a></li>
                <?php // The screen the committee actually works in, one click from anywhere on the
                      // site rather than two through the admin dashboard. Only while there is a
                      // season to manage: between seasons the link would have no id to point at. ?>
                <?php if (!empty($currentSeason)): ?>
                <li><a class="dropdown-item" href="<?= $this->Url->build('/admin/season/season-manager/manage/' . $currentSeason->id) ?>">
                    <i class="bi bi-speedometer2 me-1"></i><?= __('Current Season Manager') ?>
                </a></li>
                <?php endif; ?>
                <?php endif; ?>
                <?php /*
                 * The manual. Shown to whoever has a topic they may open — a coach has no admin
                 * panel, so this menu is their only way in. See HelpTopics::mayRead().
                 *
                 * `plugin => null` is load-bearing. This layout renders on plugin pages too, and
                 * CakePHP inherits the *current* plugin into any URL array that does not say
                 * otherwise — so on /feedback this built `Feedback.Help::index`, which has no
                 * route, and took every page of the Feedback plugin down with a 404. The same trap
                 * is documented in plugins/Feedback/src/Controller/TriageController.php, about
                 * prefixes; it applies to plugins in exactly the same way.
                 */ ?>
                <?php if (!empty($helpTopicsAvailable)): ?>
                <li><a class="dropdown-item" href="<?= $this->Url->build(['plugin' => null, 'prefix' => false, 'controller' => 'Help', 'action' => 'index']) ?>">
                    <i class="bi bi-question-circle me-1"></i><?= __('Help') ?>
                </a></li>
                <?php endif; ?>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="/logout">
                    <i class="bi bi-box-arrow-right me-1"></i><?= __('Sign Out') ?>
                </a></li>
            </ul>
        </div>
        <?php else: ?>
        <a href="/login" class="btn btn-sm btn-outline-light"><?= __('Sign In') ?></a>
        <a href="/users/register" class="btn btn-sm btn-success border border-white"><?= __('Sign Up') ?></a>
        <?php endif; ?>

    </div>
</div>

<!-- ── Banner: club logo or name ──────────────────────────────────────────── -->
<header class="site-banner">
    <?= $themeBlockMap['site_banner'] ?? '' ?>
</header>

<!-- ── Main navigation ────────────────────────────────────────────────────── -->
<nav class="site-nav navbar navbar-expand-lg" aria-label="<?= __('Main navigation') ?>">
    <div class="container">
        <button class="navbar-toggler border-0" type="button"
                data-bs-toggle="collapse" data-bs-target="#siteMainNav"
                aria-controls="siteMainNav" aria-expanded="false"
                aria-label="<?= __('Toggle navigation') ?>">
            <i class="bi bi-list fs-4 text-white"></i>
        </button>
        <div class="collapse navbar-collapse" id="siteMainNav">
            <ul class="navbar-nav me-auto">
            <?php if (!empty($mainNavItems)): ?>
                <?php foreach ($mainNavItems as $navItem): ?>
                <?php if (!empty($navItem->child_items)): ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button"
                       data-bs-toggle="dropdown" aria-expanded="false">
                        <?= h($navItem->label) ?>
                    </a>
                    <ul class="dropdown-menu">
                        <?php foreach ($navItem->child_items as $child): ?>
                        <li>
                            <a class="dropdown-item" href="<?= h($child->href) ?>"
                               <?= $child->opens_new_tab ? 'target="_blank" rel="noopener"' : '' ?>>
                                <?= h($child->label) ?>
                            </a>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </li>
                <?php else: ?>
                <li class="nav-item">
                    <a class="nav-link" href="<?= h($navItem->href) ?>"
                       <?= $navItem->opens_new_tab ? 'target="_blank" rel="noopener"' : '' ?>>
                        <?= h($navItem->label) ?>
                    </a>
                </li>
                <?php endif; ?>
                <?php endforeach; ?>
            <?php else: ?>
                <?php // Shown until a menu with the handle "main" exists. Mirrored by
                      // config/Seeds/data/cms_menus_seed.php, which CmsMenusSeed uses to
                      // create that menu on a fresh install — keep the two in step. ?>
                <li class="nav-item"><a class="nav-link" href="/"><?= __('Home') ?></a></li>
                <li class="nav-item"><a class="nav-link" href="/meets"><?= __('Meets') ?></a></li>
                <li class="nav-item"><a class="nav-link" href="/news"><?= __('News') ?></a></li>
                <li class="nav-item"><a class="nav-link" href="/workouts"><?= __('Workouts') ?></a></li>
                <li class="nav-item"><a class="nav-link" href="/events"><?= __('Events') ?></a></li>
                <li class="nav-item"><a class="nav-link" href="/coaches"><?= __('Coaches') ?></a></li>
                <li class="nav-item"><a class="nav-link" href="/seasons"><?= __('Seasons') ?></a></li>
                <li class="nav-item"><a class="nav-link" href="/store"><?= __('Store') ?></a></li>
                <li class="nav-item"><a class="nav-link" href="/club-records"><?= __('Club Records') ?></a></li>
            <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<!-- ── Flash messages ─────────────────────────────────────────────────────── -->
<?php $flashContent = $this->Flash->render(); ?>
<?php if ($flashContent): ?>
<div class="container mt-3">
    <?= $flashContent ?>
</div>
<?php endif; ?>

<!-- ── Main content ───────────────────────────────────────────────────────── -->
<?php $zones = $widgetZones ?? []; ?>
<main class="container py-4">

    <?php if (!empty($zones['top']) && $this->request->getPath() === '/'): ?>
    <div class="widget-zone widget-zone--top mb-4">
        <?php foreach ($zones['top'] as $html): ?><?= $html ?><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?= $this->fetch('content') ?>

</main>

<!-- ── Footer ─────────────────────────────────────────────────────────────── -->
<footer class="site-footer py-4 mt-auto">
    <?= $themeBlockMap['site_footer'] ?? '' ?>
</footer>

<!-- ── Report a problem ───────────────────────────────────────────────────── -->
<?php // Shown on the pages that ask a member for something. The rule is in the element. ?>
<?= $this->element('feedback_trigger') ?>

<!-- Bootstrap 5 JS (local) -->
<script src="<?= $this->Url->build('/js/bootstrap.bundle.min.js') ?>"></script>
<!-- Custom pickers -->
<script src="<?= $this->Url->build('/js/osc-pickers.js') ?>?v=<?= file_exists(WWW_ROOT . 'js' . DS . 'osc-pickers.js') ? filemtime(WWW_ROOT . 'js' . DS . 'osc-pickers.js') : 0 ?>"></script>
<?= $this->element('session_timeout_script') ?>
<?= $this->element('ai_assistant/panel') ?>
<?= $this->fetch('script') ?>
</body>
</html>
