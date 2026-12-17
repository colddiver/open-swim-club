<?php
/**
 * The fields of a practice, for adding one and for changing one.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonPractice $practice
 * @var array $seasons
 * @var array $places
 * @var \Cake\ORM\ResultSet $placesWithLanes
 * @var array $workoutRows
 * @var array $workoutTypes
 * @var array<int, string> $practiceGroups
 */
?>
<?= $this->Form->control('date', ['type' => 'date', 'label' => __('Date'), 'required' => true]) ?>
<div class="row g-3 mb-3">
    <div class="col-md-6">
        <?= $this->Form->control('start_time', ['type' => 'time', 'label' => __('Start Time'), 'required' => true]) ?>
    </div>
    <div class="col-md-6">
        <?= $this->Form->control('end_time', ['type' => 'time', 'label' => __('End Time'), 'required' => true]) ?>
    </div>
</div>
<?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'required' => true]) ?>
<?= $this->Form->control('place_id', ['options' => $places, 'empty' => __('-- Select Place --'), 'label' => __('Place'), 'required' => true]) ?>
<?php if ($practiceGroups !== []): ?>
<?= $this->Form->control('club_practice_groups._ids', [
    'options' => $practiceGroups,
    'multiple' => 'checkbox',
    'label' => __('Practice groups'),
]) ?>
<?php endif; ?>
<div id="lane-picker" class="mb-3" style="display:none;">
    <label class="form-label"><?= __('Lanes Used') ?></label>
    <div id="lane-checkboxes" class="d-flex flex-wrap gap-2">
        <!-- populated by JS when place is selected -->
    </div>
    <input type="hidden" name="lanes" id="lanes-hidden" value="<?= h($practice->lanes ?? '[]') ?>">
    <div class="mt-2" style="max-width:14rem">
        <?= $this->Form->control('lane_capacity', [
            'type'  => 'number',
            'min'   => 1,
            'step'  => 1,
            'label' => __('Swimmers per lane'),
            'placeholder' => __('The pool\'s usual'),
        ]) ?>
    </div>
</div>
<script>
<?php $placesWithLanesArr = iterator_to_array($placesWithLanes); ?>
const placeLanes = <?= json_encode(array_combine(
    array_column($placesWithLanesArr, 'id'),
    array_column($placesWithLanesArr, 'lanes')
)) ?>;
// When place changes, show lane checkboxes 1..N
document.addEventListener('DOMContentLoaded', function() {
    const placeSelect = document.querySelector('[name="place_id"]');
    const lanePicker = document.getElementById('lane-picker');
    const laneBoxes = document.getElementById('lane-checkboxes');
    const lanesHidden = document.getElementById('lanes-hidden');

    let selectedLanes = JSON.parse(lanesHidden.value || '[]');

    function renderLanes(placeId) {
        const n = placeLanes[placeId] || 0;
        laneBoxes.innerHTML = '';
        if (n === 0) { lanePicker.style.display = 'none'; return; }
        lanePicker.style.display = '';
        for (let i = 1; i <= n; i++) {
            const checked = selectedLanes.includes(i);
            laneBoxes.innerHTML += `<div class="form-check form-check-inline">
                <input class="form-check-input lane-cb" type="checkbox" value="${i}" id="lane-${i}" ${checked ? 'checked' : ''}>
                <label class="form-check-label" for="lane-${i}">${<?= json_encode(h(__('Lane'))) ?>} ${i}</label>
            </div>`;
        }
        // All lanes checkbox
        laneBoxes.innerHTML += `<div class="form-check form-check-inline ms-3">
            <input class="form-check-input" type="checkbox" id="lane-all" ${selectedLanes.length === n ? 'checked' : ''}>
            <label class="form-check-label fw-semibold" for="lane-all">${<?= json_encode(h(__('All Lanes'))) ?>}</label>
        </div>`;
        updateHidden();
        document.getElementById('lane-all').addEventListener('change', function() {
            document.querySelectorAll('.lane-cb').forEach(cb => cb.checked = this.checked);
            updateHidden();
        });
        document.querySelectorAll('.lane-cb').forEach(cb => cb.addEventListener('change', updateHidden));
    }

    function updateHidden() {
        const checked = [...document.querySelectorAll('.lane-cb:checked')].map(cb => parseInt(cb.value));
        lanesHidden.value = JSON.stringify(checked);
        const all = document.getElementById('lane-all');
        if (all) all.checked = checked.length === (placeLanes[placeSelect.value] || 0);
    }

    placeSelect.addEventListener('change', function() {
        selectedLanes = [];
        renderLanes(this.value);
    });

    if (placeSelect.value) renderLanes(placeSelect.value);
});
</script>
<?= $this->element('workout_picker', [
    'workoutRows'  => $workoutRows,
    'workoutTypes' => $workoutTypes,
    'selected'     => $practice->club_workout_id ?? null,
]) ?>
<div class="row g-3 mb-3">
    <div class="col-md-6">
        <?= $this->Form->control('distance', ['type' => 'number', 'label' => __('Distance (m)'), 'min' => 0]) ?>
    </div>
    <div class="col-md-6">
        <?= $this->Form->control('attendance', ['type' => 'number', 'label' => __('Attendance'), 'min' => 0]) ?>
    </div>
</div>
<div class="row g-2">
    <div class="col-6">
        <?= $this->Form->control('is_cancelled', ['type' => 'checkbox', 'label' => __('Cancelled')]) ?>
    </div>
    <div class="col-6">
        <?= $this->Form->control('is_not_regular_datetime', ['type' => 'checkbox', 'label' => __('Irregular Time')]) ?>
    </div>
</div>
