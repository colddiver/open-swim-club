<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetRole $meetRole
 */
$this->assign('title', __('{0}: {1}', __('Edit Meet Role'), hd($meetRole->name ?? '')));
$perPoolLane = (bool)($meetRole->per_pool_lane ?? false);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/meet/roles/view/' . $meetRole->id), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($meetRole, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-7">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Meet Role Details') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'    => $meetRole,
                    'field'     => 'name',
                    'label'     => __('Name'),
                    'type'      => 'text',
                    'required'  => true,
                    'maxlength' => 100,
                ]) ?>
                <?= $this->element('translation-row', [
                    'entity' => $meetRole,
                    'field'  => 'description',
                    'label'  => __('Description'),
                    'type'   => 'textarea',
                    'rows'   => 3,
                ]) ?>
                <?= $this->Form->control('is_core_official', ['type' => 'checkbox', 'label' => __('Certified Official Role')]) ?>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header fw-semibold"><?= __('Staffing Requirements') ?></div>
            <div class="card-body">
                <?= $this->Form->control('number_required', ['type' => 'number', 'label' => __('Number Required'), 'min' => 0, 'style' => 'width:100px']) ?>
                <div class="mb-0">
                    <label class="form-label d-block"><?= __('Requirement Applies Per') ?></label>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="per_scope" id="per-session"
                               value="per_session"<?= !$perPoolLane ? ' checked' : '' ?>
                               onchange="updatePerScope(this.value)">
                        <label class="form-check-label" for="per-session"><?= __('Session') ?></label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="per_scope" id="per-pool-lane"
                               value="per_pool_lane"<?= $perPoolLane ? ' checked' : '' ?>
                               onchange="updatePerScope(this.value)">
                        <label class="form-check-label" for="per-pool-lane"><?= __('Pool Lane') ?></label>
                    </div>
                    <input type="hidden" name="per_session"   id="hidden-per-session"   value="<?= $perPoolLane ? '0' : '1' ?>">
                    <input type="hidden" name="per_pool_lane" id="hidden-per-pool-lane" value="<?= $perPoolLane ? '1' : '0' ?>">
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/meet/roles/view/' . $meetRole->id), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<script>
function updatePerScope(value) {
    document.getElementById('hidden-per-session').value   = value === 'per_session'   ? '1' : '0';
    document.getElementById('hidden-per-pool-lane').value = value === 'per_pool_lane' ? '1' : '0';
}
</script>
