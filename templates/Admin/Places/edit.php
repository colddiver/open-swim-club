<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Place $place
 * @var array $courses
 * @var array $placeTypes
 */
$this->assign('title', __('Edit Place') . ': ' . hd($place->name ?? ''));
$selectedCourseIds = array_map(fn($c) => $c->id, $place->swim_courses ?? []);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/places/view/' . $place->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>

<?= $this->Form->create($place, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Place Details') ?></div>
            <div class="card-body">
                <div class="row g-3">
                    <?= $this->element('translation-row', [
                        'entity'    => $place,
                        'field'     => 'name',
                        'label'     => __('Name'),
                        'type'      => 'text',
                        'required'  => true,
                        'maxlength' => 100,
                    ]) ?>
                    <div class="col-md-4">
                        <?= $this->Form->control('place_type_id', ['options' => $placeTypes, 'empty' => __('-- Select type --'), 'label' => __('Type'), 'required' => true, 'onchange' => 'togglePoolFields(this.value)']) ?>
                    </div>
                    <div class="col-12 position-relative">
                        <?= $this->element('HereGeocoding.autocomplete', [
                            'fieldName'     => 'location_id',
                            'label'         => __('Location / Address'),
                            'type'          => 'address',
                            'locationId'    => $place->location_id,
                            'locationTitle' => $place->location ? hd($place->location->title) : null,
                        ]) ?>
                    </div>
                    <?= $this->element('translation-row', [
                        'entity'    => $place,
                        'field'     => 'url',
                        'label'     => __('URL'),
                        'type'      => 'url',
                        'maxlength' => 255,
                    ]) ?>
                    <div id="pool-fields" class="col-12 row g-3 m-0 p-0<?= ($place->place_type_id != 1) ? ' d-none' : '' ?>">
                        <div class="col-md-3">
                            <label class="form-label" for="lanes"><?= __('Lanes') ?></label>
                            <input type="number" name="lanes" id="lanes" class="form-control"
                                   value="<?= h($place->lanes ?? '') ?>" min="0"
                                   <?= ($place->place_type_id != 1) ? 'disabled' : '' ?>>
                        </div>
                        <div class="col-md-3">
                            <?= $this->Form->control('lane_capacity', [
                                'type'     => 'number',
                                'min'      => 1,
                                'step'     => 1,
                                'label'    => __('Swimmers per lane'),
                                'disabled' => $place->place_type_id != 1,
                            ]) ?>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="pool-length"><?= __('Pool Length') ?></label>
                            <input type="number" name="pool_length" id="pool-length" class="form-control"
                                   value="<?= h($place->pool_length ?? '') ?>" min="1"
                                   <?= ($place->place_type_id != 1) ? 'disabled' : '' ?>>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="pool-length-unit"><?= __('Unit') ?></label>
                            <select name="pool_length_unit" id="pool-length-unit" class="form-select"
                                    <?= ($place->place_type_id != 1) ? 'disabled' : '' ?>>
                                <option value=""><?= __('--') ?></option>
                                <option value="m"<?= ($place->pool_length_unit === 'm') ? ' selected' : '' ?>>m</option>
                                <option value="yd"<?= ($place->pool_length_unit === 'yd') ? ' selected' : '' ?>>yd</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label"><?= __('Courses') ?></label>
                            <div class="d-flex flex-wrap gap-3">
                            <?php foreach ($courses as $cId => $cName): ?>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox"
                                       name="swim_courses[_ids][]"
                                       id="course-<?= h($cId) ?>"
                                       value="<?= h($cId) ?>"
                                       <?= in_array($cId, $selectedCourseIds) ? 'checked' : '' ?>
                                       <?= ($place->place_type_id != 1) ? 'disabled' : '' ?>>
                                <label class="form-check-label" for="course-<?= h($cId) ?>"><?= h($cName) ?></label>
                            </div>
                            <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Site Usage') ?></div>
            <div class="card-body">
                <p class="text-muted small mb-2"><?= __('Controls where this place appears as an option in the site.') ?></p>
                <div class="d-flex gap-4">
                    <?= $this->Form->control('is_used_for_season_practices', ['label' => __('Season Practices')]) ?>
                    <?= $this->Form->control('is_used_for_club_events', ['label' => __('Club Events')]) ?>
                </div>
                <div class="row g-2 mt-2">
                    <div class="col-md-4">
                        <?= $this->Form->control('hourly_rental_rate', [
                            'type' => 'number', 'step' => '0.01', 'min' => '0',
                            'label' => __('Hourly rental rate ($)'), 'required' => false,
                        ]) ?>
                        <div class="form-text">
                            <?= __('What the club is charged per hour here. Filling this in lets a season project its pool rental month by month until the real invoice is entered; leave it empty for a pool the club does not pay for by the hour.') ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/places/view/' . $place->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<script>
function togglePoolFields(typeId) {
    const wrap   = document.getElementById('pool-fields');
    const isPool = String(typeId) === '1';
    wrap.classList.toggle('d-none', !isPool);
    wrap.querySelectorAll('input, select').forEach(el => {
        el.disabled = !isPool;
        if (!isPool && el.type !== 'checkbox') el.value = '';
        if (!isPool && el.type === 'checkbox') el.checked = false;
    });
}
</script>
