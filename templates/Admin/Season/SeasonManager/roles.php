<?php
/**
 * Everyone with a role this season: coaches, executives and committee members.
 *
 * The three were separate screens, and the committee one was under Club in the side menu where
 * nobody running a season found it -- so people helping with social events were added as
 * executives, the role that opens the whole administration panel. The panel at the top says what
 * each role grants before anybody picks one.
 *
 * What it says has to match config/permissions.php, App\Model\Entity\User::_getIsExecutive() /
 * _getIsCoach() and the email triggers addressed to each role. Change one, change this.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var \Cake\Collection\CollectionInterface $coaches
 * @var \Cake\Collection\CollectionInterface $executives
 * @var \Cake\Collection\CollectionInterface $committees
 * @var array $committeeMembers
 * @var array $users
 */
$this->assign('title', __('Roles') . ' — ' . hd($season->name));

$memberCount = array_sum(array_map('count', $committeeMembers));
$sections = [
    'coaches' => ['icon' => 'bi-person-badge', 'label' => __('Coaches'), 'count' => $coaches->count()],
    'executives' => ['icon' => 'bi-briefcase', 'label' => __('Executives'), 'count' => $executives->count()],
    'committees' => ['icon' => 'bi-diagram-3', 'label' => __('Committees'), 'count' => $memberCount],
];
?>
<?= $this->element('season_manager_nav', ['season' => $season, 'activeSection' => 'roles']) ?>

<div class="card mb-3">
    <div class="card-header fw-semibold">
        <i class="bi bi-shield-lock me-1"></i><?= __('What each role gives on the website') ?>
    </div>
    <div class="card-body">
        <p class="small text-muted mb-3">
            <?= __('Access applies while this season is current or open for registration. Executives keep theirs after the season ends, until the next season\'s executives are entered. Choose the smallest role that fits the job.') ?>
        </p>
        <div class="row g-3">
            <div class="col-md-4">
                <div class="border rounded p-3 h-100">
                    <div class="fw-semibold mb-2"><i class="bi bi-person-badge me-1"></i><?= __('Coaches') ?></div>
                    <ul class="small mb-0 ps-3">
                        <li><?= __('The coaching dashboard: practices and attendance, workouts, the stopwatch and swimmers\' times.') ?></li>
                        <li><?= __('No access to the administration panel.') ?></li>
                        <li><?= __('Receive the automatic emails addressed to coaches under Email → Triggers.') ?></li>
                    </ul>
                </div>
            </div>
            <div class="col-md-4">
                <div class="border border-warning rounded p-3 h-100">
                    <div class="fw-semibold mb-2"><i class="bi bi-briefcase me-1"></i><?= __('Executives') ?></div>
                    <ul class="small mb-0 ps-3">
                        <li><strong><?= __('The whole administration panel:') ?></strong> <?= __('members\' accounts and personal details, registrations, payments and refunds, finances, the store, email and site content.') ?></li>
                        <li><?= __('Triage feedback reports.') ?></li>
                        <li><?= __('Receive the automatic emails addressed to executives — by default every completed season registration and every store and group order.') ?></li>
                    </ul>
                </div>
            </div>
            <div class="col-md-4">
                <div class="border rounded p-3 h-100">
                    <div class="fw-semibold mb-2"><i class="bi bi-diagram-3 me-1"></i><?= __('Committee members') ?></div>
                    <ul class="small mb-0 ps-3">
                        <li><strong><?= __('No site permissions and no automatic emails.') ?></strong></li>
                        <li><?= __('A record of who helped with what, shown on the member\'s profile.') ?></li>
                        <li><?= __('Can be chosen as recipients when you send an email.') ?></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<nav class="nav nav-pills mb-3 gap-1">
    <?php foreach ($sections as $anchor => $item): ?>
    <a class="nav-link border" href="#<?= $anchor ?>">
        <i class="bi <?= $item['icon'] ?> me-1"></i><?= $item['label'] ?>
        <span class="badge text-bg-secondary ms-1"><?= $item['count'] ?></span>
    </a>
    <?php endforeach; ?>
</nav>

<section id="coaches" class="mb-4">
    <h2 class="h5 mb-3"><i class="bi bi-person-badge me-1"></i><?= __('Coaches') ?></h2>
    <?= $this->element('season_manager/roles_coaches') ?>
</section>

<section id="executives" class="mb-4">
    <h2 class="h5 mb-3"><i class="bi bi-briefcase me-1"></i><?= __('Executives') ?></h2>
    <?= $this->element('season_manager/roles_executives') ?>
</section>

<section id="committees" class="mb-4">
    <h2 class="h5 mb-3"><i class="bi bi-diagram-3 me-1"></i><?= __('Committees') ?></h2>
    <?= $this->element('season_manager/roles_committees') ?>
</section>

<?= $this->element('user_autocomplete_script', ['users' => $users]) ?>
