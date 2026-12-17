<?php
/**
 * Shared add/edit form for email triggers.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\EmailTrigger $trigger
 * @var string[] $configuredLocales
 * @var array $events           full EmailEventRegistry catalog (key => meta)
 * @var array<string,string> $eventOptions
 * @var array<int,string> $templates       id => name
 * @var array $templateContents id => [locale => ['subject'=>string,'body'=>string]]
 * @var array $rolePreviews     role => ['contextual'=>bool,'season_id'=>?int,'recipients'=>[]]
 * @var array<int,string> $selectedRoles
 * @var array<int,string> $allRoles
 */
$roleLabels = [
    'actor'      => __('Actor (who made the change)'),
    'subject'    => __('Subject (the registrant / member)'),
    'executives' => __('Club executives (current season)'),
    'coaches'    => __('Coaches (current season)'),
    'superusers' => __('Superusers (who run the site)'),
];
$isEdit = !$trigger->isNew();
?>
<?= $this->Form->create($trigger) ?>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-header fw-semibold"><i class="bi bi-gear me-1"></i><?= __('Rule') ?></div>
            <div class="card-body">
                <?= $this->Form->control('event_key', [
                    'type'    => 'select',
                    'options' => $eventOptions,
                    'empty'   => __('-- Choose an event --'),
                    'label'   => __('When this event happens'),
                    'id'      => 'trigger-event',
                ]) ?>
                <div class="mb-3"></div>

                <label class="form-label"><?= __('Send this email template') ?></label>
                <div class="btn-group btn-group-sm d-flex mb-2" role="group">
                    <input type="radio" class="btn-check" name="template_mode" id="tm-existing" value="existing" checked>
                    <label class="btn btn-outline-primary" for="tm-existing"><?= __('Use existing') ?></label>
                    <input type="radio" class="btn-check" name="template_mode" id="tm-new" value="new">
                    <label class="btn btn-outline-primary" for="tm-new"><i class="bi bi-plus-lg"></i> <?= __('Create new') ?></label>
                </div>

                <div id="tpl-existing">
                    <?= $this->Form->control('email_template_id', [
                        'type'    => 'select',
                        'options' => $templates,
                        'empty'   => __('-- Choose a template --'),
                        'label'   => false,
                        'id'      => 'email-template-id',
                    ]) ?>
                    <div class="form-text mb-2">
                        <i class="bi bi-info-circle me-1"></i><?= __('The subject and body below are this template\'s content. Edits made here are saved back to the template (used wherever it is referenced).') ?>
                    </div>

                    <?php
                    $etShow = $isEdit && $trigger->email_template_id;
                    ?>
                    <div id="et-content" class="border rounded p-2 <?= $etShow ? '' : 'd-none' ?>">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-semibold text-muted"><?= __('Template content') ?></span>
                            <a id="et-full-edit" target="_blank" class="small <?= $etShow ? '' : 'd-none' ?>"
                               href="<?= $etShow ? '/admin/email/templates/edit/' . (int)$trigger->email_template_id : '#' ?>">
                                <i class="bi bi-box-arrow-up-right"></i> <?= __('Full editor (HTML shell)') ?>
                            </a>
                        </div>
                        <input type="hidden" id="et-template-id" name="existing_template[template_id]"
                               value="<?= $etShow ? (int)$trigger->email_template_id : '' ?>">
                        <?php foreach ($configuredLocales as $locale):
                            $curSubject = $etShow ? ($templateContents[$trigger->email_template_id][$locale]['subject'] ?? '') : '';
                            $curBody    = $etShow ? ($templateContents[$trigger->email_template_id][$locale]['body'] ?? '') : '';
                        ?>
                        <div class="mb-2">
                            <label class="form-label form-label-sm" for="et-subject-<?= h($locale) ?>"><?= __('Subject') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span></label>
                            <input type="text" class="form-control form-control-sm" id="et-subject-<?= h($locale) ?>"
                                   name="existing_template[subject][<?= h($locale) ?>]" maxlength="300" value="<?= h($curSubject) ?>">
                        </div>
                        <div class="mb-2">
                            <label class="form-label form-label-sm" for="et-body-<?= h($locale) ?>"><?= __('Body') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span></label>
                            <textarea class="form-control rtEditor" id="et-body-<?= h($locale) ?>"
                                      name="existing_template[body][<?= h($locale) ?>]" rows="6"><?= h($curBody) ?></textarea>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div id="tpl-new" class="d-none border rounded p-2">
                    <div class="mb-2">
                        <label class="form-label form-label-sm fw-semibold" for="nt-name"><?= __('New template name') ?></label>
                        <input type="text" class="form-control form-control-sm" id="nt-name" name="new_template[name]" maxlength="200" placeholder="<?= __('e.g. Welcome email') ?>">
                    </div>
                    <?php foreach ($configuredLocales as $locale): ?>
                    <div class="mb-2">
                        <label class="form-label form-label-sm" for="new_template-subject-<?= h($locale) ?>"><?= __('Subject') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span></label>
                        <input id="new_template-subject-<?= h($locale) ?>" type="text" class="form-control form-control-sm" name="new_template[subject][<?= h($locale) ?>]" maxlength="300">
                    </div>
                    <div class="mb-2">
                        <label class="form-label form-label-sm" for="new_template-body-<?= h($locale) ?>"><?= __('Body') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span></label>
                        <textarea id="new_template-body-<?= h($locale) ?>" class="form-control rtEditor" name="new_template[body][<?= h($locale) ?>]" rows="4"></textarea>
                    </div>
                    <?php endforeach; ?>
                    <div class="form-text"><?= __('A standard branded shell is applied automatically — just write the subject and body. Tokens like {{user.first_name}} work here too.') ?></div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header fw-semibold"><i class="bi bi-translate me-1"></i><?= __('Name') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity' => $trigger, 'field' => 'name', 'label' => __('Name'),
                    'type' => 'text', 'required' => false, 'maxlength' => 200,
                ]) ?>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header fw-semibold"><i class="bi bi-sliders me-1"></i><?= __('Advanced') ?></div>
            <div class="card-body">
                <?= $this->Form->control('conditions', [
                    'type'  => 'textarea',
                    'rows'  => 2,
                    'label' => __('Condition (optional JSON field-gate)'),
                    'value' => $trigger->conditions,
                ]) ?>
                <div class="form-text"><?= __('Only fire when the entity matches, e.g. <code>{"is_complete":true,"is_paid":true}</code>. Leave blank to always fire.') ?></div>

                <div class="form-check form-switch mt-3">
                    <?= $this->Form->hidden('is_active', ['value' => '0']) ?>
                    <?= $this->Form->checkbox('is_active', ['checked' => (bool)$trigger->is_active, 'class' => 'form-check-input', 'id' => 'trigger-active', 'hiddenField' => false]) ?>
                    <label class="form-check-label" for="trigger-active"><?= __('Active (sends emails when on)') ?></label>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header fw-semibold"><i class="bi bi-people me-1"></i><?= __('Recipients') ?></div>
            <div class="card-body">
                <p class="text-muted small">
                    <?= __('Choose who receives the email. Group roles are always pinned to the <strong>current/active season</strong> — never all seasons.') ?>
                </p>
                <?php if ($trigger->getError('recipient_roles')): ?>
                <div class="alert alert-danger small py-2"><?= h(implode(' ', $trigger->getError('recipient_roles'))) ?></div>
                <?php endif; ?>
                <?php foreach ($allRoles as $role):
                    $checked = in_array($role, $selectedRoles, true);
                    $preview = $rolePreviews[$role] ?? null;
                ?>
                <div class="border rounded p-2 mb-2">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="recipient_roles[]"
                               value="<?= h($role) ?>" id="role-<?= h($role) ?>" <?= $checked ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="role-<?= h($role) ?>">
                            <?= h($roleLabels[$role] ?? $role) ?>
                        </label>
                    </div>
                    <?php if ($preview !== null && !$preview['contextual']): ?>
                        <?php $recips = $preview['recipients']; ?>
                        <div class="small mt-1 ms-4">
                            <span class="badge text-bg-info"><?= __n('{0} recipient', '{0} recipients', count($recips), count($recips)) ?></span>
                            <?php if (!empty($recips)): ?>
                                <span class="text-muted"><?= h(implode(', ', array_slice(array_map(fn($r) => $r['name'], $recips), 0, 12))) ?><?= count($recips) > 12 ? '…' : '' ?></span>
                            <?php else: ?>
                                <span class="text-muted"><?= __('nobody in the current season') ?></span>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="small mt-1 ms-4 text-muted"><?= __('Resolved per event (the specific person involved).') ?></div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>

                <div class="mt-3">
                    <label class="form-label fw-semibold" for="recipient-emails"><?= __('Also send to (email addresses)') ?></label>
                    <?php $emailError = $trigger->getError('recipient_emails'); ?>
                    <input type="text" class="form-control<?= $emailError ? ' is-invalid' : '' ?>" id="recipient-emails" name="recipient_emails_raw"
                           value="<?= h((string)($this->request->getData('recipient_emails_raw') ?? implode(', ', (array)$trigger->recipient_emails_list))) ?>"
                           placeholder="club@example.com, registrar@example.com">
                    <?php if ($emailError): ?>
                    <div class="invalid-feedback"><?= h(implode(' ', $emailError)) ?></div>
                    <?php endif; ?>
                    <div class="form-text"><?= __('Optional fixed addresses (e.g. a club inbox), comma-separated. Added on top of the roles above.') ?></div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header fw-semibold"><i class="bi bi-braces me-1"></i><?= __('Available Tokens') ?></div>
            <div class="card-body">
                <p class="text-muted small mb-2"><?= __('Click a token to copy it, then paste it into the template subject or body.') ?></p>

                <div class="small fw-semibold text-muted mb-1"><?= __('For this event') ?></div>
                <div id="event-token-list" class="mb-3">
                    <span class="text-muted small"><?= __('Choose an event above.') ?></span>
                </div>

                <div class="small fw-semibold text-muted mb-1"><?= __('Always available') ?></div>
                <?php foreach ([
                    'site.name' => __('Your club / site name'),
                    'site.url'  => __('Your site\'s home URL'),
                    'site.year' => __('Current year'),
                ] as $t => $d): ?>
                <div class="d-flex justify-content-between align-items-start mb-1">
                    <code class="token-copy small border rounded px-1" role="button" title="<?= __('Click to copy') ?>" data-token="{{<?= $t ?>}}">{{<?= $t ?>}}</code>
                    <span class="text-muted small ms-2 text-end"><?= h($d) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="d-flex gap-2">
    <?= $this->Form->button('<i class="bi bi-save me-1"></i>' . __('Save Trigger'), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
    <?= $this->Html->link(__('Cancel'), ['action' => 'index'], ['class' => 'btn btn-outline-secondary']) ?>
</div>

<?= $this->Form->end() ?>

<?= $this->element('rich-text-editor') ?>

<script>
(function () {
    var events    = <?= json_encode($events, JSON_UNESCAPED_UNICODE) ?>;
    var sel       = document.getElementById('trigger-event');
    var tokenList = document.getElementById('event-token-list');


    function syncEvent() {
        var meta = events[sel.value];

        // Populate the "for this event" tokens (key → description).
        if (tokenList) {
            var entries = meta ? Object.entries(meta.tokens || {}) : [];
            if (!entries.length) {
                tokenList.innerHTML = '<span class="text-muted small">' + <?= json_encode(h(__('Choose an event above.'))) ?> + '</span>';
            } else {
                tokenList.innerHTML = entries.map(function (e) {
                    return '<div class="d-flex justify-content-between align-items-start mb-1">' +
                        '<code class="token-copy small border rounded px-1" role="button" title="' + <?= json_encode(h(__('Click to copy'))) ?> + '" data-token="{{' + e[0] + '}}">{{' + e[0] + '}}</code>' +
                        '<span class="text-muted small ms-2 text-end">' + escHtml(e[1]) + '</span>' +
                        '</div>';
                }).join('');
            }
        }

        // Grey out recipient roles this event does not support.
        var allowed = meta ? (meta.recipients || []) : ['actor', 'subject', 'executives', 'coaches'];
        ['actor', 'subject', 'executives', 'coaches'].forEach(function (role) {
            var cb = document.getElementById('role-' + role);
            if (!cb) return;
            var ok = allowed.indexOf(role) !== -1;
            cb.disabled = !ok;
            cb.closest('.border').style.opacity = ok ? '1' : '0.45';
            if (!ok) { cb.checked = false; }
        });
    }
    if (sel) { sel.addEventListener('change', syncEvent); syncEvent(); }

    // Click-to-copy tokens (delegated — also covers the dynamically rendered chips).
    document.addEventListener('click', function (e) {
        var el = e.target.closest('.token-copy');
        if (!el) return;
        if (navigator.clipboard) { navigator.clipboard.writeText(el.dataset.token || ''); }
        var orig = el.style.outline;
        el.style.outline = '2px solid #0d6efd';
        setTimeout(function () { el.style.outline = orig; }, 600);
    });

    // Template mode: toggle between picking an existing template and creating one.
    var existingBox = document.getElementById('tpl-existing');
    var newBox      = document.getElementById('tpl-new');
    function syncTemplateMode() {
        var mode = (document.querySelector('input[name="template_mode"]:checked') || {}).value || 'existing';
        var isNew = mode === 'new';
        if (existingBox) existingBox.classList.toggle('d-none', isNew);
        if (newBox)      newBox.classList.toggle('d-none', !isNew);
    }
    document.querySelectorAll('input[name="template_mode"]').forEach(function (r) {
        r.addEventListener('change', syncTemplateMode);
    });
    syncTemplateMode();

    // ── Existing-template inline content: show the selected template's subject +
    //    body in the rich-text editor, and let the admin tweak it in place. ──────
    var templateContents = <?= json_encode($templateContents, JSON_UNESCAPED_UNICODE) ?>;
    var locales          = <?= json_encode(array_values($configuredLocales)) ?>;
    var tplSel  = document.getElementById('email-template-id');
    var etBox   = document.getElementById('et-content');
    var etIdInp = document.getElementById('et-template-id');
    var etFull  = document.getElementById('et-full-edit');

    function quillFor(textarea) {
        if (!window.Quill || !textarea) return null;
        var ed = textarea.previousElementSibling;
        while (ed && !(ed.classList && ed.classList.contains('ql-container'))) {
            ed = ed.previousElementSibling;
        }
        return ed ? Quill.find(ed) : null;
    }

    function setBody(locale, html) {
        var ta = document.getElementById('et-body-' + locale);
        if (!ta) return;
        var q = quillFor(ta);
        if (q) {
            q.setContents(q.clipboard.convert({ html: html || '' }));
            ta.value = (q.root.innerHTML === '<p><br></p>') ? '' : q.root.innerHTML;
        } else {
            ta.value = html || '';
        }
    }

    function loadTemplate(id) {
        var data = id ? templateContents[id] : null;
        if (!data) {
            if (etBox)   etBox.classList.add('d-none');
            if (etFull)  etFull.classList.add('d-none');
            if (etIdInp) etIdInp.value = '';
            return;
        }
        locales.forEach(function (loc) {
            var c    = data[loc] || { subject: '', body: '' };
            var subj = document.getElementById('et-subject-' + loc);
            if (subj) subj.value = c.subject || '';
            setBody(loc, c.body || '');
        });
        if (etIdInp) etIdInp.value = id;
        if (etBox)   etBox.classList.remove('d-none');
        if (etFull) {
            etFull.href = '/admin/email/templates/edit/' + id;
            etFull.classList.remove('d-none');
        }
    }

    if (tplSel) {
        tplSel.addEventListener('change', function () { loadTemplate(this.value); });
    }
}());
</script>
