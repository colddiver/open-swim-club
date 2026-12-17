<?php
/**
 * The executives section of the season manager's Roles tab. Was the Executives tab.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var \App\Model\Entity\ClubExecutive[]|\Cake\Collection\CollectionInterface $executives
 * @var \Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExecutiveRequest> $executiveRequests
 * @var array $executiveRoles
 * @var array $users
 */
$base = '/admin/season/season-manager';
$decides = \App\Auth\Staff::isSuperuser($this->request->getAttribute('identity'));
?>

<?php if (!$executiveRequests->isEmpty()): ?>
<div class="card border-warning mb-3">
    <div class="card-header fw-semibold"><?= __('Waiting for a superuser') ?></div>
    <div class="card-body p-0">
        <?= $this->element('executive_requests', ['requests' => $executiveRequests, 'seasonId' => $season->id]) ?>
    </div>
</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-body p-0">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Name') ?></th>
                            <th><?= __('Email') ?></th>
                            <th><?= __('Role') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($executives->isEmpty()): ?>
                        <tr><td colspan="4" class="text-center text-muted py-4"><?= __('No executives assigned this season.') ?></td></tr>
                        <?php endif; ?>
                        <?php foreach ($executives as $exec): ?>
                        <tr>
                            <td class="fw-semibold"><?= h($exec->user->full_name ?? '—') ?></td>
                            <td class="small text-muted"><?= h($exec->user->email ?? '') ?></td>
                            <td style="width:230px">
                                <?php // Submits on change: the row is the record, so choosing
                                      // a role here is the edit -- a separate save button would
                                      // only be a second chance to forget to press it. ?>
                                <?= $this->Form->create(null, [
                                    'url' => $base . '/update-executive-role/' . $season->id . '/' . $exec->id,
                                    'class' => 'exec-role-form',
                                ]) ?>
                                <?= $this->Form->control('club_executive_role_id', [
                                    'options'  => $executiveRoles,
                                    'empty'    => __('-- Role --'),
                                    'value'    => $exec->club_executive_role_id,
                                    'label'    => false,
                                    'aria-label' => __('Role for {0}', $exec->user->full_name ?? ''),
                                ]) ?>
                                <?= $this->Form->end() ?>
                            </td>
                            <td class="text-end">
                                <?= $this->Form->postLink(
                                    '<i class="bi bi-trash"></i>',
                                    $base . '/delete-executive/' . $season->id . '/' . $exec->id,
                                    ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 
                                        'confirm' => $decides
                                            ? __('Remove this executive?')
                                            : __('Ask a superuser to remove this executive?')]
                                ) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header fw-semibold"><?= __('Add Executive') ?></div>
            <div class="card-body">
                <div class="alert alert-warning small py-2">
                    <i class="bi bi-shield-exclamation me-1"></i>
                    <?= __('An executive can use the whole administration panel and receives the executives\' notification emails. Somebody who helps with one part of club life, such as social events, belongs on a committee instead.') ?>
                </div>
                <?php if (!$decides): ?>
                <p class="small text-muted"><?= __('You are asking: a superuser decides, and is told at once.') ?></p>
                <?php endif; ?>
                <?= $this->Form->create(null, ['url' => $base . '/add-executive/' . $season->id]) ?>
                <?= $this->element('user_autocomplete', ['name' => 'user_id', 'users' => $users, 'label' => __('User'), 'required' => true]) ?>
                <?= $this->Form->control('club_executive_role_id', ['options' => $executiveRoles, 'empty' => __('-- Role --'), 'label' => __('Role'), 'required' => true]) ?>
                <button type="submit" class="btn btn-primary w-100 mt-1"><?= $decides ? __('Add') : __('Ask to add') ?></button>
                <?= $this->Form->end() ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Executive Roles') ?></span>
                <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('Add Role'), $this->Back->from('/admin/club/executive-roles/add', '#executives'), ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'escapeTitle' => false]) ?>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <?php foreach ($executiveRoles as $rid => $rname): ?>
                    <tr>
                        <td><?= h($rname) ?></td>
                        <td class="text-end">
                            <?= $this->Html->link('<i class="bi bi-pencil"></i>', $this->Back->from('/admin/club/executive-roles/edit/' . $rid, '#executives'), ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($executiveRoles)): ?>
                    <tr><td class="text-muted text-center py-2"><?= __('No roles defined.') ?></td></tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
// Delegated so it survives anything that re-renders the table.
//
// Keyed off the form, not the select: config/form_templates.php hardcodes
// class="form-select" into the select template, so a class passed through
// Form->control() is rendered as a second class attribute and the browser keeps
// only the first. A marker class on the select is therefore never there, which
// is why choosing a role appeared to do nothing and the old value came back on
// the next visit.
document.addEventListener('change', function (e) {
    if (!e.target.matches('select[name="club_executive_role_id"]') || !e.target.value) {
        return;
    }
    var form = e.target.closest('form.exec-role-form');
    if (form) { form.submit(); }
});
</script>
