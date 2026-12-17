<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SwimCourse $course
 */
$this->assign('title', __('{0}: {1}', __('Edit Course'), hd($course->name ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/swim/courses/view/' . $course->id), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($course, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Course Details') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $course,
                    'field'    => 'name',
                    'label'    => __('Name'),
                    'type'     => 'text',
                    'required' => true,
                ]) ?>
                <?= $this->element('translation-row', [
                    'entity'    => $course,
                    'field'     => 'acronym',
                    'label'     => __('Acronym'),
                    'type'      => 'text',
                    'maxlength' => 5,
                ]) ?>
                <div class="mb-3">
                    <label class="form-label" for="distance_input"><?= __('Distance') ?></label>
                    <div class="input-group">
                        <input type="number" id="distance_input" class="form-control" min="1" step="1"
                               value="<?= h($course->distance ?? '') ?>">
                        <select id="distance_unit" class="form-select" style="max-width:100px">
                            <option value="m" selected><?= __('m') ?></option>
                            <option value="yd"><?= __('yd') ?></option>
                        </select>
                    </div>
                    <input type="hidden" name="distance" id="distance_m" value="<?= h($course->distance ?? '') ?>">
                    <div class="form-text"><?= __('Pool length stored in metres (1 yard ≈ 0.9144 m)') ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/swim/courses/view/' . $course->id), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<script>
(function () {
    var inp  = document.getElementById('distance_input');
    var unit = document.getElementById('distance_unit');
    var hid  = document.getElementById('distance_m');
    function updateHidden() {
        var v = parseFloat(inp.value);
        hid.value = (!isNaN(v) && v > 0)
            ? (unit.value === 'yd' ? Math.round(v * 0.9144) : Math.round(v))
            : '';
    }
    inp.addEventListener('input', updateHidden);
    unit.addEventListener('change', function () {
        // Convert displayed value when switching unit
        var v = parseFloat(inp.value);
        if (!isNaN(v) && v > 0) {
            inp.value = unit.value === 'yd' ? Math.round(v / 0.9144) : Math.round(v * 0.9144);
        }
        updateHidden();
    });
})();
</script>
