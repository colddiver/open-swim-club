<?php
/**
 * @var \App\View\AppView $this
 * @var \Cake\ORM\ResultSet $workouts
 * @var bool $isSuperuser
 */

use App\Lib\LocalDate;

$this->assign('title', __('Workouts'));
?>

<div class="container py-4" style="max-width:720px">

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 mb-0">
        <i class="bi bi-activity me-1 text-primary"></i><?= __('Workouts') ?>
    </h1>
    <?php if (!empty($isSuperuser)): ?>
    <?= $this->Html->link(
        '<i class="bi bi-gear me-1"></i>' . __('Manage Workouts'),
        '/admin/club/workouts',
        ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]
    ) ?>
    <?php endif; ?>
</div>

<?php if ($workouts->count() === 0): ?>
<p class="text-muted"><?= __('No workouts have been posted yet.') ?></p>
<?php else: ?>
    <?php foreach ($workouts as $workout): ?>
    <div class="card mb-3 border-0 shadow-sm">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                <h2 class="h6 fw-semibold mb-0">
                    <?= $this->Html->link(
                        h(strip_tags(html_entity_decode($workout->description ?? __('Workout #{0}', $workout->id), ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
                        '/workouts/view/' . $workout->id,
                        ['escapeTitle' => false, 'class' => 'text-decoration-none stretched-link']
                    ) ?>
                </h2>
                <?php if (!empty($workout->club_workout_type)): ?>
                <span class="badge text-bg-secondary flex-shrink-0"><?= hd($workout->club_workout_type->name ?? '') ?></span>
                <?php endif; ?>
            </div>
            <p class="text-muted small mb-0">
                <i class="bi bi-rulers me-1"></i><?= h($workout->distance) ?> m
                <?php if (!empty($workout->created)): ?>
                &nbsp;·&nbsp;<i class="bi bi-clock me-1"></i><?= LocalDate::parts($workout->created, 'yMMMd') ?>
                <?php endif; ?>
            </p>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

</div>
