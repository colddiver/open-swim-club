<?php
/**
 * @var \App\View\AppView $this
 * @var list<\App\Model\Entity\User> $waiting
 * @var bool $overflow
 * @var array{signups: int, records: int}|null $cleanup Superusers only.
 */
?>
<div class="row">
    <div class="col-12">
        <?= $this->element('Admin/unconfirmed_accounts_card') ?>
    </div>
</div>

<?php if ($cleanup && ($cleanup['signups'] > 0 || $cleanup['records'] > 0)): ?>
<div class="row">
    <div class="col-12">
        <div class="card mb-4 border-secondary overflow-hidden">
            <div class="card-header d-flex align-items-center">
                <span class="card-title">
                    <i class="bi bi-eraser me-2" aria-hidden="true"></i><?= __('Clean up accounts') ?>
                </span>
            </div>
            <div class="card-body p-0">
                <ul class="list-group list-group-flush">
                    <?php if ($cleanup['signups'] > 0): ?>
                    <li class="list-group-item d-flex align-items-center gap-3">
                        <span><?= __n(
                            'One sign-up older than a month never became a member.',
                            '{0} sign-ups older than a month never became members.',
                            $cleanup['signups'],
                            $this->Number->format($cleanup['signups']),
                        ) ?></span>
                        <?= $this->Html->link(__('Review and delete'), '/admin/users/prune-signups', ['class' => 'btn btn-sm btn-outline-danger ms-auto']) ?>
                    </li>
                    <?php endif; ?>
                    <?php if ($cleanup['records'] > 0): ?>
                    <li class="list-group-item d-flex align-items-center gap-3">
                        <span><?= __n(
                            'One record still names a deleted account.',
                            '{0} records still name deleted accounts.',
                            $cleanup['records'],
                            $this->Number->format($cleanup['records']),
                        ) ?></span>
                        <?= $this->Html->link(__('Review and clean up'), '/admin/users/orphans', ['class' => 'btn btn-sm btn-outline-danger ms-auto']) ?>
                    </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="row">
    <div class="col-12">
        <div class="card mb-4">
            <div class="card-header">
                <h3 class="card-title"><?= __('Welcome to Site Administration') ?></h3>
            </div>
            <div class="card-body">
                <p class="card-text"><?= __('Use the sidebar to navigate between administration sections. Quick links to common tasks are listed below.') ?></p>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Quick Actions -->
    <div class="col-lg-4 mb-4">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title"><i class="bi bi-lightning me-2"></i><?= __('Quick Actions') ?></h3>
            </div>
            <div class="card-body p-0">
                <ul class="list-group list-group-flush">
                    <li class="list-group-item">
                        <a href="<?= $this->Url->build('/admin/season/seasons/start') ?>" class="text-decoration-none">
                            <i class="bi bi-calendar-plus me-2 text-success"></i><?= __('New Season') ?>
                        </a>
                    </li>
                    <li class="list-group-item">
                        <a href="<?= $this->Url->build('/admin/meet/meets/wizard/1') ?>" class="text-decoration-none">
                            <i class="bi bi-trophy me-2 text-primary"></i><?= __('New Meet') ?>
                        </a>
                    </li>
                    <li class="list-group-item">
                        <a href="<?= $this->Url->build('/admin/users/add') ?>" class="text-decoration-none">
                            <i class="bi bi-person-plus me-2 text-info"></i><?= __('Add User') ?>
                        </a>
                    </li>
                    <li class="list-group-item">
                        <a href="<?= $this->Url->build('/admin/club/news-articles/add') ?>" class="text-decoration-none">
                            <i class="bi bi-newspaper me-2 text-warning"></i><?= __('Post News') ?>
                        </a>
                    </li>
                    <li class="list-group-item">
                        <a href="<?= $this->Url->build('/admin/theme-blocks') ?>" class="text-decoration-none">
                            <i class="bi bi-layout-text-window me-2 text-secondary"></i><?= __('Edit Theme Blocks') ?>
                        </a>
                    </li>
                    <li class="list-group-item">
                        <a href="<?= $this->Url->build('/admin/site-settings') ?>" class="text-decoration-none">
                            <i class="bi bi-gear me-2 text-dark"></i><?= __('Site Settings') ?>
                        </a>
                    </li>
                    <li class="list-group-item">
                        <a href="<?= $this->Url->build('/admin/branding') ?>" class="text-decoration-none">
                            <i class="bi bi-palette2 me-2 text-primary"></i><?= __('Branding') ?>
                        </a>
                    </li>
                    <?php if ($isSuperuser ?? false): ?>
                    <li class="list-group-item">
                        <a href="<?= $this->Url->build('/admin/ai') ?>" class="text-decoration-none">
                            <i class="bi bi-stars me-2 text-primary"></i><?= __('AI assistance') ?>
                        </a>
                    </li>
                    <?php endif; ?>
                    <li class="list-group-item">
                        <a href="<?= $this->Url->build('/admin/system') ?>" class="text-decoration-none">
                            <i class="bi bi-info-circle me-2 text-secondary"></i><?= __('System Info') ?>
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Documentation -->
    <div class="col-lg-8 mb-4">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title"><i class="bi bi-book me-2"></i><?= __('Documentation & Help') ?></h3>
            </div>
            <div class="card-body">
                <h5><?= __('Getting Started') ?></h5>
                <p class="text-muted"><?= __('Placeholder — documentation will be added here. Use the sidebar to navigate to the section you need.') ?></p>

                <hr>

                <h5><?= __('Season Management') ?></h5>
                <p class="text-muted"><?= __('Create and manage seasons using the Season Wizard. Each season holds associated meets, practices, news, coaches, and membership packages.') ?></p>

                <h5><?= __('Meet Management') ?></h5>
                <p class="text-muted"><?= __('Use the Meet Wizard to create a new meet. Once created, manage sessions, events, registrations, volunteers, and fees from the meet view.') ?></p>

                <h5><?= __('Theme & Branding') ?></h5>
                <p class="text-muted"><?= __('Use <strong>Styles</strong> to define club colours and fonts, <strong>Site Strings</strong> to manage translatable text tokens, and <strong>Theme Blocks</strong> to edit the banner and footer HTML. Tokens are referenced as <code>{{token.key}}</code> in theme block HTML.') ?></p>

                <h5><?= __('User Management') ?></h5>
                <p class="text-muted"><?= __('Manage member accounts. Members can self-register. Access comes from a seat on the committee or a coaching assignment, not from a setting on the account: Roles and Permissions explains each.') ?></p>
            </div>
        </div>
    </div>
</div>
