<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User[]|\Cake\Collection\CollectionInterface $users
 * @var string $q
 * @var list<\App\Model\Entity\User> $waiting
 * @var bool $overflow
 */
$this->assign('title', __('Users'));
$fields = [
    'full_name' => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'email'        => ['label' => __('Email'), 'hd' => true],
    'username'     => ['label' => __('Username'), 'hd' => true],
    'role'         => ['label' => __('Role'), 'hd' => true],
    // Self-registration leaves an account inactive until the member confirms
    // their address, so whether someone can actually sign in is worth seeing at
    // a glance — and switchable without opening the record.
    'active'       => [
        'label'    => __('Can sign in'),
        'sortable' => true,
        'format'   => function ($user) {
            $on   = (bool)$user->active;
            $name = trim((string)($user->full_name ?? $user->email ?? ''));

            // Built with the Form helper rather than by hand. toggleActive is form-protected, and
            // only the helper emits the `_Token` fields that protection checks for -- a hand-written
            // <form> carrying just the CSRF token was refused as tampering on every flip, which is
            // how this sat broken and looked like a permissions problem.
            return $this->Form->create(null, [
                'url'   => ['prefix' => 'Admin', 'controller' => 'Users', 'action' => 'toggleActive', $user->id],
                'class' => 'd-inline user-active-form',
            ])
                . '<div class="form-check form-switch mb-0" title="'
                . h($on ? __('Active — can sign in') : __('Not activated — cannot sign in')) . '">'
                // Deliberately nameless, so it posts nothing: the action toggles whatever the
                // account currently is, and the switch is only the affordance that submits.
                . '<input class="form-check-input user-active-switch" type="checkbox" role="switch"'
                . ($on ? ' checked' : '')
                . ' aria-label="' . h($on ? __('Deactivate {0}', $name) : __('Activate {0}', $name)) . '">'
                . '</div>'
                . $this->Form->end();
        },
    ],
    //'group.name'   => ['label' => __('Group'), 'hd' => true, 'sortable' => false],
];
?>
<?= $this->element('Admin/unconfirmed_accounts_card') ?>
<?= $this->element('Admin/stalled_registrations_card') ?>

<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
    <form method="get" action="/admin/users" id="user-search-form" class="flex-grow-1" style="max-width:26rem;">
        <div class="input-group">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="text" name="q" id="user-search" class="form-control" value="<?= h($q) ?>"
                   placeholder="<?= h(__('Search by name or email…')) ?>" autocomplete="off">
            <?php if ($q !== ''): ?>
            <?= $this->Html->link('<i class="bi bi-x-lg"></i>', '/admin/users', ['class' => 'btn btn-outline-secondary', 'escape' => false, 'title' => __('Clear')]) ?>
            <?php endif; ?>
        </div>
    </form>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-search"></i> ' . __('Find duplicates'), ['action' => 'duplicates'], ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
        <?= $this->Html->link('<i class="bi bi-people"></i> ' . __('Merge Duplicates'), '/admin/users/merge', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
        <?php if ($this->request->getAttribute('identity')?->get('is_superuser')): ?>
        <?= $this->Html->link('<i class="bi bi-trash"></i> ' . __('Delete abandoned sign-ups'), ['action' => 'pruneSignups'], ['class' => 'btn btn-outline-danger', 'escape' => false]) ?>
        <?php endif; ?>
        <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New User'), '/admin/users/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
    </div>
</div>
<?php if ($q !== ''): ?>
<p class="text-muted small mb-2"><?= __('Showing results for “{0}”.', h($q)) ?></p>
<?php endif; ?>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('Users', $fields, $users, ['paginate' => true, 'adminPrefix' => true]) ?>
</div></div>

<script>
// Flipping the switch submits its own little form — no confirm dialog, because
// this is trivially reversible by flipping it back.
document.addEventListener('change', function (e) {
    if (e.target.classList.contains('user-active-switch')) {
        e.target.disabled = true;
        e.target.closest('form').submit();
    }
});
</script>

<script>
(function () {
    var input = document.getElementById('user-search');
    var form  = document.getElementById('user-search-form');
    if (!input || !form) { return; }

    // Keep focus + caret at the end after each reload so typing stays continuous.
    input.focus();
    var v = input.value;
    input.value = '';
    input.value = v;

    var timer = null;
    input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () { form.submit(); }, 350);
    });
}());
</script>
