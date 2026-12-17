<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Place $place
 */
$this->assign('title', hd($place->name ?? ''));
$loc = $place->location ?? null;
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/places'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/places/edit/' . $place->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/places/delete/' . $place->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this place?')]) ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Place Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4"><?= __('Name') ?></dt>
                    <dd class="col-sm-8"><?= hd($place->name ?? '') ?></dd>

                    <dt class="col-sm-4"><?= __('Type') ?></dt>
                    <dd class="col-sm-8"><?= hd($place->place_type->name ?? '—') ?></dd>

                    <dt class="col-sm-4"><?= __('Used for') ?></dt>
                    <dd class="col-sm-8">
                        <?php
                        $tags = [];
                        if ($place->is_used_for_season_practices) $tags[] = '<span class="badge text-bg-primary">' . __('Season Practices') . '</span>';
                        if ($place->is_used_for_club_events)      $tags[] = '<span class="badge text-bg-secondary">' . __('Club Events') . '</span>';
                        echo $tags ? implode(' ', $tags) : '<span class="text-muted">—</span>';
                        ?>
                    </dd>

                    <?php if ($loc): ?>
                    <dt class="col-sm-4"><?= __('Location') ?></dt>
                    <dd class="col-sm-8"><?= hd($loc->title ?? '') ?></dd>

                    <?php if ($loc->label && $loc->label !== $loc->title): ?>
                    <dt class="col-sm-4"><?= __('Address') ?></dt>
                    <dd class="col-sm-8"><?= hd($loc->label) ?></dd>
                    <?php endif; ?>

                    <?php if ($loc->city): ?>
                    <dt class="col-sm-4"><?= __('City') ?></dt>
                    <dd class="col-sm-8"><?= hd($loc->city) ?></dd>
                    <?php endif; ?>

                    <?php if ($loc->state): ?>
                    <dt class="col-sm-4"><?= __('Province / State') ?></dt>
                    <dd class="col-sm-8"><?= hd($loc->state) ?></dd>
                    <?php endif; ?>

                    <?php if ($loc->country_name): ?>
                    <dt class="col-sm-4"><?= __('Country') ?></dt>
                    <dd class="col-sm-8"><?= hd($loc->country_name) ?></dd>
                    <?php endif; ?>

                    <?php if ($loc->lat && $loc->lng): ?>
                    <dt class="col-sm-4"><?= __('Coordinates') ?></dt>
                    <dd class="col-sm-8"><?= h($loc->lat) ?>, <?= h($loc->lng) ?></dd>
                    <?php endif; ?>
                    <?php endif; ?>

                    <dt class="col-sm-4"><?= __('Courses') ?></dt>
                    <dd class="col-sm-8">
                        <?php
                        $courses = $place->swim_courses ?? [];
                        if ($courses) {
                            $labels = array_map(fn($c) => h($c->name ?? ''), $courses);
                            echo implode(', ', $labels);
                        } else {
                            echo '—';
                        }
                        ?>
                    </dd>

                    <dt class="col-sm-4"><?= __('Lanes') ?></dt>
                    <dd class="col-sm-8"><?= h($place->lanes ?? '—') ?></dd>

                    <dt class="col-sm-4"><?= __('Swimmers per lane') ?></dt>
                    <dd class="col-sm-8"><?= h($place->lane_capacity ?? '—') ?></dd>

                    <?php if ($place->url): ?>
                    <dt class="col-sm-4"><?= __('URL') ?></dt>
                    <dd class="col-sm-8"><a href="<?= hd(\App\Lib\WebAddress::safe($place->url)) ?>" target="_blank"><?= hd($place->url) ?></a></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>
</div>

<?php if ($loc && !empty($loc->lat) && !empty($loc->lng)): ?>
<div class="card mt-3 overflow-hidden">
    <div class="card-header fw-semibold small">
        <i class="bi bi-map me-1"></i><?= __('Map') ?>
    </div>
    <?= $this->element('location_map', ['location' => $loc, 'zoom' => 15, 'height' => '300px']) ?>
</div>
<?php endif; ?>
