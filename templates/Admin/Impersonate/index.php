<?php
/**
 * @var \App\View\AppView $this
 * @var array $current
 * @var string|null $impersonating
 * @var \App\Model\Entity\User|null $chosen Picked before the password was asked for again.
 * @var string $redirectTo
 */
$this->assign('title', __('Impersonation'));
?>
<div class="row justify-content-center">
    <div class="col-lg-6">

        <?php if ($impersonating !== null): ?>
        <div class="alert alert-danger d-flex align-items-center justify-content-between gap-3 mb-4">
            <div>
                <i class="bi bi-person-badge-fill me-1" aria-hidden="true"></i>
                <?= __('You are signed in as somebody else. Your own account is {0}.', h($impersonating)) ?>
            </div>
            <?= $this->Form->postLink(
                __('Stop'),
                ['action' => 'stop'],
                ['class' => 'btn btn-sm btn-danger flex-shrink-0'],
            ) ?>
        </div>
        <?php endif; ?>

        <div class="card card-danger card-outline mb-4">
            <div class="card-header">
                <h3 class="card-title"><?= __('Sign in as another user') ?></h3>
            </div>
            <?= $this->Form->create(null, ['url' => ['action' => 'user']]) ?>
            <div class="card-body">
                <p class="text-muted small">
                    <?= __(
                        'The site will behave exactly as it does for them — their language, their '
                        . 'memberships, what they are allowed to do. Use this to reproduce a '
                        . 'problem somebody has reported.',
                    ) ?>
                    <br>
                    <?= __('Every time this is used, both names are written to the log.') ?>
                </p>
                <?php /* A search, not a 350-option select: the accounts worth signing in as are
                         the ones whose spelling you are unsure of. */ ?>
                <div class="mb-3 position-relative">
                    <label for="user-lookup" class="form-label fw-semibold"><?= __('Account') ?></label>
                    <input type="text" id="user-lookup" class="form-control" autocomplete="off"
                           placeholder="<?= h(__('Start typing a name or email…')) ?>">
                    <div id="user-lookup-results" class="list-group position-absolute w-100 shadow-sm"
                         style="display:none;z-index:1050;max-height:18rem;overflow-y:auto"></div>
                    <?= $this->Form->hidden('user_id', ['id' => 'user-lookup-id']) ?>
                    <div id="user-lookup-chosen" class="form-text d-none"></div>
                </div>
                <?= $this->Form->control('redirect_to', [
                    'label' => __('Go to'),
                    'value' => $redirectTo,
                    'help'  => __('Where to land once signed in as them.'),
                ]) ?>
            </div>
            <div class="card-footer">
                <?= $this->Form->button(__('Sign in as this user'), [
                    'class' => 'btn btn-danger',
                    'id' => 'user-lookup-submit',
                    'disabled' => true,
                ]) ?>
            </div>
            <?= $this->Form->end() ?>
        </div>

        <?php if (!empty($current)): ?>
        <div class="alert alert-warning d-flex align-items-center gap-2 mb-4">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <strong><?= __('Impersonation active') ?></strong>
            &mdash;
            <?= __('role: {0} | coach: {1} | executive: {2} | member: {3}',
                h($current['role'] ?? '?'),
                ($current['is_coach'] ?? false) ? __('yes') : __('no'),
                ($current['is_executive'] ?? false) ? __('yes') : __('no'),
                ($current['is_valid_member'] ?? false) ? __('yes') : __('no')
            ) ?>
        </div>
        <?php endif; ?>

        <?php /*
            Hidden when debug is off, because the action behind it is too.

            The role override is a development tool: it rewrites the roles on your own identity,
            and the banner announcing it only renders in debug, so in production it would leave
            somebody quietly pretending to be a coach with nothing on screen to say so. Showing the
            form anyway meant a button whose only possible outcome was a 404.
        */ ?>
        <?php if (\Cake\Core\Configure::read('debug')): ?>
        <div class="card card-primary card-outline mb-4">
            <div class="card-header">
                <h3 class="card-title"><?= __('Apply Role Override') ?></h3>
            </div>
            <?= $this->Form->create(null, ['url' => '/admin/impersonate/apply', 'method' => 'post']) ?>
            <div class="card-body">
                <p class="text-muted small"><?= __('Overrides are applied only to your session and only while debug mode is on. Your real database record is never changed.') ?></p>

                <div class="mb-3">
                    <?= $this->Form->label('role', __('Role')) ?>
                    <?= $this->Form->select('role', [
                        'user'      => __('user'),
                        'superuser' => __('superuser'),
                    ], [
                        'class' => 'form-select',
                        'value' => $current['role'] ?? 'user',
                    ]) ?>
                </div>

                <div class="mb-2">
                    <?= $this->Form->checkbox('is_coach', [
                        'id'      => 'is_coach',
                        'checked' => !empty($current['is_coach']),
                        'class'   => 'form-check-input',
                    ]) ?>
                    <?= $this->Form->label('is_coach', __('is_coach'), ['class' => 'form-check-label ms-1']) ?>
                </div>

                <div class="mb-2">
                    <?= $this->Form->checkbox('is_executive', [
                        'id'      => 'is_executive',
                        'checked' => !empty($current['is_executive']),
                        'class'   => 'form-check-input',
                    ]) ?>
                    <?= $this->Form->label('is_executive', __('is_executive'), ['class' => 'form-check-label ms-1']) ?>
                </div>

                <div class="mb-3">
                    <?= $this->Form->checkbox('is_valid_member', [
                        'id'      => 'is_valid_member',
                        'checked' => !empty($current['is_valid_member']),
                        'class'   => 'form-check-input',
                    ]) ?>
                    <?= $this->Form->label('is_valid_member', __('is_valid_member'), ['class' => 'form-check-label ms-1']) ?>
                </div>

                <?= $this->Form->hidden('redirect_to', ['value' => '/admin']) ?>
            </div>
            <div class="card-footer d-flex gap-2">
                <?= $this->Form->button(__('Apply Override'), ['class' => 'btn btn-warning']) ?>
            </div>
            <?= $this->Form->end() ?>
        </div>

        <?php if (!empty($current)): ?>
        <div class="card card-outline card-secondary">
            <div class="card-header">
                <h3 class="card-title"><?= __('Stop Impersonating') ?></h3>
            </div>
            <div class="card-body">
                <p class="text-muted small"><?= __('Clear the override and return to your real identity.') ?></p>
            </div>
            <div class="card-footer">
                <?= $this->Form->create(null, ['url' => '/admin/impersonate/clear', 'method' => 'post']) ?>
                <?= $this->Form->hidden('redirect_to', ['value' => '/admin']) ?>
                <?= $this->Form->button(__('Clear Override'), ['class' => 'btn btn-secondary']) ?>
                <?= $this->Form->end() ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; /* role override, debug only */ ?>

    </div>
</div>

<script>
(function () {
    var input   = document.getElementById('user-lookup');
    var results = document.getElementById('user-lookup-results');
    var hidden  = document.getElementById('user-lookup-id');
    var chosen  = document.getElementById('user-lookup-chosen');
    var submit  = document.getElementById('user-lookup-submit');
    if (!input || !results) { return; }

    var SEARCHING = <?= json_encode(__('Searching…')) ?>;
    var NOBODY    = <?= json_encode(__('Nobody matches that.')) ?>;
    var FAILED    = <?= json_encode(__('Search failed.')) ?>;
    var INACTIVE  = <?= json_encode(__('inactive')) ?>;
    var CHOSEN    = <?= json_encode(__('Signing in as {0}')) ?>;
    var URL       = <?= json_encode($this->Url->build(['action' => 'search'])) ?>;

    var timer = null;

    function note(text, cls) {
        results.innerHTML = '';
        var span = document.createElement('span');
        span.className = 'list-group-item small ' + (cls || 'text-muted');
        span.textContent = text;
        results.appendChild(span);
        results.style.display = 'block';
    }

    // Choosing somebody is what arms the button; typing again disarms it, so the form can never
    // be submitted against a name that is no longer what the box says.
    function clearChoice() {
        hidden.value = '';
        chosen.classList.add('d-none');
        chosen.textContent = '';
        submit.disabled = true;
    }

    function choose(user) {
        hidden.value = user.id;
        input.value = user.name;
        chosen.textContent = CHOSEN.replace('{0}', user.name + ' (' + user.email + ')');
        chosen.classList.remove('d-none');
        submit.disabled = false;
        results.style.display = 'none';
    }

    var CHOSEN_BEFORE = <?= json_encode($chosen === null ? null : [
        'id' => $chosen->id,
        'name' => trim($chosen->first_name . ' ' . $chosen->last_name) ?: $chosen->username,
        'email' => $chosen->email,
    ], JSON_HEX_TAG) ?>;
    if (CHOSEN_BEFORE) { choose(CHOSEN_BEFORE); }

    input.addEventListener('input', function () {
        clearChoice();
        window.clearTimeout(timer);
        var q = input.value.trim();
        if (q.length < 2) { results.style.display = 'none'; return; }

        timer = window.setTimeout(function () {
            note(SEARCHING);
            fetch(URL + '?q=' + encodeURIComponent(q), {headers: {'X-Requested-With': 'XMLHttpRequest'}})
                .then(function (r) { return r.json(); })
                .then(function (users) {
                    if (!users.length) { note(NOBODY); return; }
                    results.innerHTML = '';
                    users.forEach(function (u) {
                        var row = document.createElement('button');
                        row.type = 'button';
                        row.className = 'list-group-item list-group-item-action py-2';
                        var name = document.createElement('strong');
                        name.textContent = u.name;
                        var detail = document.createElement('span');
                        detail.className = 'text-muted small ms-2';
                        detail.textContent = u.email + (u.active ? '' : ' · ' + INACTIVE);
                        row.appendChild(name);
                        row.appendChild(detail);
                        row.addEventListener('click', function () { choose(u); });
                        results.appendChild(row);
                    });
                    results.style.display = 'block';
                })
                .catch(function () { note(FAILED, 'text-danger'); });
        }, 250);
    });

    document.addEventListener('click', function (event) {
        if (!results.contains(event.target) && event.target !== input) {
            results.style.display = 'none';
        }
    });
})();
</script>
