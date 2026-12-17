<?php
/**
 * Public practice list
 *
 * @var \App\View\AppView $this
 * @var \Cake\ORM\ResultSet $practices
 * @var \App\Model\Entity\Season|null $season
 * @var bool $showPast
 * @var int $pastCount
 * @var bool $isSuperuser
 */

use App\Lib\LocalDate;

$heading = $showPast ? __('Past Practices') : __('Upcoming Practices');
$this->assign('title', $heading);
?>

<div class="container py-4" style="max-width:720px">

<div class="d-flex align-items-center mb-2">
    <h1 class="h4 mb-0">
        <i class="bi bi-water me-1 text-primary"></i><span><?= h($heading) ?></span>
    </h1>
    <?php if (!empty($isSuperuser)): ?>
    <?= $this->Html->link('<i class="bi bi-gear me-1"></i>' . __('Manage Practices'),
        '/admin/season/practices',
        ['class' => 'btn btn-sm btn-outline-secondary ms-auto', 'escapeTitle' => false]) ?>
    <?php endif; ?>
</div>

<?php
/*
 * Back over the season, and forward again. FB-0039.
 *
 * Offered only when there is a season in progress and something behind the member in it -- on the
 * first morning of a season a "Past" tab that opens an empty page is worse than no tab. The two
 * are plain links rather than a dropdown so the page a member lands on is the page in the address
 * bar: one of these gets sent to a team-mate.
 */
if (!empty($season) && ($pastCount > 0 || $showPast)):
    ?>
<ul class="nav nav-pills nav-fill mb-3" role="tablist">
    <li class="nav-item" role="presentation">
        <?= $this->Html->link(
            __('Upcoming'),
            ['action' => 'index'],
            ['class' => 'nav-link' . ($showPast ? '' : ' active'), 'role' => 'tab'],
        ) ?>
    </li>
    <li class="nav-item" role="presentation">
        <?= $this->Html->link(
            __('Past') . ' (' . $pastCount . ')',
            ['action' => 'index', '?' => ['show' => 'past']],
            ['class' => 'nav-link' . ($showPast ? ' active' : ''), 'role' => 'tab'],
        ) ?>
    </li>
</ul>
<?php endif; ?>

<?php if (!empty($season) && !empty($season->name)): ?>
<p class="text-muted small mb-3"><?= h($season->name) ?></p>
<?php endif; ?>

<?php if ($practices->count() === 0): ?>
<p class="text-muted"><?= $showPast ? __('No practices have taken place yet this season.') : __('No upcoming practices.') ?></p>
<?php else: ?>
<div class="list-group">
    <?php foreach ($practices as $practice):
        $isCancelled = $practice->is_cancelled ?? false;
        $isModified  = $practice->is_not_regular_datetime ?? false;
    ?>
    <a href="<?= $this->Url->build(['controller' => 'SeasonPractices', 'action' => 'view', $practice->id]) ?>"
       class="list-group-item list-group-item-action<?= $isCancelled || $isModified ? ' list-group-item-warning' : '' ?>">
        <div class="d-flex justify-content-between align-items-start">
            <div>
                <div class="fw-semibold<?= $isCancelled ? ' text-decoration-line-through' : '' ?>">
                    <?php if ($isCancelled || $isModified): ?>
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    <?php endif; ?>
                    <?= h($practice->name ?? LocalDate::parts($practice->date, 'MMMEd')) ?>
                </div>
                <?php if (!empty($practice->place)): ?>
                <div class="small text-muted"><?= h($practice->place->name) ?></div>
                <?php endif; ?>
                <?php
                // `club_coaches`, not `coaches`, and the name is on the user rather than on the
                // coach row: this line has never appeared on the list either. FB-0039.
                $listCoaches = $practice->club_coaches ?? [];
                ?>
                <?php if (!empty($listCoaches)): ?>
                <div class="small text-muted">
                    <?php
                    $names = [];
                    foreach ($listCoaches as $coach) {
                        $names[] = h($coach->user->first_name ?? '');
                    }
                    echo __n('Coach: {0}', 'Coaches: {0}', count($names), implode(', ', $names));
                    ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="text-end text-muted small ms-3 text-nowrap">
                <?php if (!empty($practice->date)): ?>
                <div><?= h(LocalDate::parts($practice->date, 'MMMEd')) ?></div>
                <?php endif; ?>
                <?php if (!empty($practice->start_time)): ?>
                <div><?= h(LocalDate::time($practice->start_time)) ?>
                    <?php if (!empty($practice->end_time)): ?>– <?= h(LocalDate::time($practice->end_time)) ?><?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($isCancelled): ?>
        <span class="badge text-bg-danger mt-1"><?= __('Cancelled') ?></span>
        <?php elseif ($isModified): ?>
        <span class="badge text-bg-warning mt-1"><?= __('Modified Schedule') ?></span>
        <?php endif; ?>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

</div>
