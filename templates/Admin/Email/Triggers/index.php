<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\EmailTrigger[]|\Cake\Collection\CollectionInterface $triggers
 * @var array<string,string> $eventLabels
 */
$this->assign('title', __('Email Triggers'));

/*
 * `subject` is the person the event is about. It is called that everywhere in the code, and the
 * word cannot be used on this screen: the same page has a Subject column meaning an email's
 * subject line, and French translates that one as "Objet" — so the recipient role was labelling a
 * person with the word for a subject line. Ambiguous in English, wrong in French.
 *
 * Not "member" either, because a meet swimmer can be a guest with no account.
 */
$roleLabels = [
    'actor'      => __('Actor'),
    'subject'    => __('Person concerned'),
    'executives' => __('Executives'),
    'coaches'    => __('Coaches'),
    'superusers' => __('Superusers'),
];
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted small mb-0">
        <?= __('Rules that decide which automated emails are sent, to whom, and with which template.') ?>
    </p>
    <div class="d-flex gap-2">
        <?php // Both are confirmed: "all off" is silent -- nothing breaks, the
              // club simply stops hearing from the site until somebody notices. ?>
        <?= $this->Form->postLink(
            '<i class="bi bi-bell-slash me-1"></i>' . __('Turn all off'),
            ['action' => 'toggleAll'],
            [
                'class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false,
                'data' => ['active' => '0'],
                'confirm' => __('Disable every email trigger? The site will stop sending automated email until you turn them back on.'),
            ]
        ) ?>
        <?= $this->Form->postLink(
            '<i class="bi bi-bell me-1"></i>' . __('Turn all on'),
            ['action' => 'toggleAll'],
            [
                'class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false,
                'data' => ['active' => '1'],
                'confirm' => __('Enable every email trigger, including any you had deliberately switched off?'),
            ]
        ) ?>
        <?= $this->Html->link(
            '<i class="bi bi-plus-lg me-1"></i>' . __('New Trigger'),
            ['action' => 'add'],
            ['class' => 'btn btn-primary btn-sm', 'escapeTitle' => false]
        ) ?>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th><?= __('Name') ?></th>
                    <th><?= __('Event') ?></th>
                    <th><?= __('Template') ?></th>
                    <th><?= __('Recipients') ?></th>
                    <th class="text-center"><?= __('Active') ?></th>
                    <th class="text-end"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($triggers as $trigger): ?>
                <tr>
                    <td><?= h($trigger->name) ?></td>
                    <td><code class="small"><?= h($trigger->event_key) ?></code><br>
                        <span class="text-muted small"><?= h($eventLabels[$trigger->event_key] ?? '') ?></span>
                    </td>
                    <td><?= h($trigger->email_template->name ?? '—') ?></td>
                    <td>
                        <?php foreach ((array)$trigger->recipient_roles_list as $role): ?>
                            <span class="badge text-bg-light border me-1"><?= h($roleLabels[$role] ?? $role) ?></span>
                        <?php endforeach; ?>
                    </td>
                    <td class="text-center">
                        <div class="form-check form-switch d-inline-flex align-items-center gap-2 m-0">
                            <input class="form-check-input trigger-toggle m-0" type="checkbox" role="switch"
                                   data-id="<?= (int)$trigger->id ?>" <?= $trigger->is_active ? 'checked' : '' ?>
                                   style="cursor:pointer"
                                   aria-label="<?= h(__('Toggle active for {0}', $trigger->name)) ?>">
                            <span class="toggle-label small <?= $trigger->is_active ? 'text-success' : 'text-muted' ?>">
                                <?= $trigger->is_active ? __('Active') : __('Off') ?>
                            </span>
                        </div>
                    </td>
                    <td class="text-end">
                        <?= $this->Html->link('<i class="bi bi-pencil"></i>', ['action' => 'edit', $trigger->id],
                            ['class' => 'btn btn-sm btn-outline-primary me-1', 'escapeTitle' => false, 'title' => __('Edit')]) ?>
                        <?= $this->Form->postLink('<i class="bi bi-trash"></i>', ['action' => 'delete', $trigger->id],
                            ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false,
                             'confirm' => __('Delete trigger "{0}"?', $trigger->name)]) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (empty($triggers->toArray())): ?>
<div class="text-muted text-center py-5">
    <i class="bi bi-bell-slash fs-1 d-block mb-2"></i>
    <?= __('No email triggers yet.') ?>
    <?= $this->Html->link(__('Create the first one.'), ['action' => 'add']) ?>
</div>
<?php endif; ?>

<script>
(function () {
    var LBL_ON  = <?= json_encode(__('Active')) ?>;
    var LBL_OFF = <?= json_encode(__('Off')) ?>;
    var ERR     = <?= json_encode(__('Could not update the trigger. Please try again.')) ?>;
    // The CSRF cookie is httponly (unreadable by JS), so the token is injected
    // from the request attribute and sent back in the X-CSRF-Token header.
    var CSRF    = <?= json_encode((string)$this->getRequest()->getAttribute('csrfToken')) ?>;

    document.querySelectorAll('.trigger-toggle').forEach(function (sw) {
        sw.addEventListener('change', function () {
            sw.disabled = true;
            fetch('/admin/email/triggers/toggle/' + encodeURIComponent(sw.dataset.id), {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': CSRF,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(function (r) { return r.ok ? r.json() : Promise.reject(); })
            .then(function (d) {
                if (!d.ok) { throw new Error('save failed'); }
                sw.checked = !!d.is_active;
                var lbl = sw.parentNode.querySelector('.toggle-label');
                if (lbl) {
                    lbl.textContent = d.is_active ? LBL_ON : LBL_OFF;
                    lbl.className = 'toggle-label small ' + (d.is_active ? 'text-success' : 'text-muted');
                }
            })
            .catch(function () { sw.checked = !sw.checked; window.alert(ERR); })
            .finally(function () { sw.disabled = false; });
        });
    });
}());
</script>
