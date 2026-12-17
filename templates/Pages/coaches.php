<?php
/**
 * Public coaches roster for the current season.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season|null $season
 * @var \Cake\ORM\ResultSet|\App\Model\Entity\ClubCoach[] $coaches
 */
$this->assign('title', __('Coaches'));
?>
<div class="d-flex flex-wrap justify-content-between align-items-end mb-4">
    <div>
        <h1 class="h3 mb-1"><?= __('Our Coaches') ?></h1>
        <?php if ($season): ?>
        <p class="text-muted mb-0"><?= h($season->name) ?></p>
        <?php endif; ?>
    </div>
</div>

<?php if (empty($coaches) || (is_countable($coaches) ? count($coaches) : $coaches->count()) === 0): ?>
<div class="alert alert-light border text-center text-muted">
    <i class="bi bi-people fs-3 d-block mb-2"></i>
    <?= __('The coaching roster for this season has not been published yet. Please check back soon.') ?>
</div>
<?php else: ?>
<div class="row g-4">
    <?php foreach ($coaches as $coach): ?>
    <?php
        $user     = $coach->user;
        $name     = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
        $roleName = $coach->club_coach_role->name ?? null;
        $photoUrl = $user->coach_photo_url ?? null;
        $bio      = $coach->biography ?? null;
    ?>
    <div class="col-12 col-lg-6">
        <div class="card h-100 shadow-sm border-0">
            <div class="card-body">
                <div class="d-flex gap-3">
                    <div class="flex-shrink-0 text-center" style="width:96px;">
                        <?php if ($photoUrl): ?>
                        <img src="<?= h($photoUrl) ?>" alt="<?= h($name) ?>"
                             class="rounded-circle img-thumbnail"
                             style="width:96px;height:96px;object-fit:cover;">
                        <?php else: ?>
                        <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-light text-secondary"
                              style="width:96px;height:96px;">
                            <i class="bi bi-person-fill" style="font-size:3rem;"></i>
                        </span>
                        <?php endif; ?>
                    </div>
                    <div class="flex-grow-1">
                        <h2 class="h5 mb-1"><?= h($name) ?: h($user->username ?? '') ?></h2>
                        <?php if ($roleName): ?>
                        <span class="badge text-bg-primary mb-2"><?= h($roleName) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($bio)): ?>
                        <div class="coach-bio mt-1"><?= $this->RichText->html($bio) ?></div>
                        <?php else: ?>
                        <p class="text-muted small mb-0"><?= __('Biography coming soon.') ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
