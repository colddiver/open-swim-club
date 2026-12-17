<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\EmailTemplate[] $templates
 * @var \App\Model\Entity\Season[] $seasons
 * @var array<int, string> $meets Meet id => name and date, newest first, for the picker.
 * @var string[] $configuredLocales
 * @var int|null $currentSeasonId The season the recipient filter starts on.
 * @var array<string, string> $recipientGroups Group key => label.
 * @var list<string> $defaultGroups The groups ticked to begin with.
 * @var array<string, mixed>|null $prefill
 *   A campaign started from a club event (CampaignEvents::prefill(): club_event_id, season_id, name,
 *   subjects, bodies), or drafted by the assistant (EmailDraft::prefill(), with from_assistant).
 */
$this->assign('title', __('Send Group Email'));
$csrfToken = $this->request->getAttribute('csrfToken');

// Pre-select template if coming from Templates index
$preTemplateId = (int)($this->request->getQuery('template_id') ?? 0);

// Season options
$seasonOptions = [];
foreach ($seasons as $s) {
    $seasonOptions[$s->id] = h($s->name ?? $s->id);
}
?>

<div class="mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left me-1"></i>' . __('Back'),
        ['prefix' => 'Admin/Email', 'controller' => 'Logs', 'action' => 'index'],
        ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]
    ) ?>
</div>

<form method="post"
      action="<?= $this->Url->build(['action' => 'add']) ?>"
      id="campaign-form">
    <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
    <?php if (!empty($prefill['club_event_id'])): ?>
    <?= $this->Form->hidden('club_event_ids[]', ['value' => $prefill['club_event_id'], 'id' => 'prefill-club-event']) ?>
    <div class="alert alert-info d-flex align-items-center">
        <i class="bi bi-calendar-event me-2" aria-hidden="true"></i>
        <span><?= __('Written from the event {0}. Choose a template, check the wording, and send: the event will show that it was announced.', '<strong>' . h($prefill['name']) . '</strong>') ?></span>
    </div>
    <?php elseif (!empty($prefill['from_assistant'])): ?>
    <div class="alert alert-info d-flex align-items-center">
        <i class="bi bi-stars me-2" aria-hidden="true"></i>
        <span><?= __('Drafted by the assistant. Choose the recipients and a template, read the wording and change what you like: nothing is sent until you send it.') ?></span>
    </div>
    <?php endif; ?>

<div class="row g-3">

    <!-- ── Left: compose ─────────────────────────────────────────────────── -->
    <div class="col-lg-8">

        <!-- Template + subject -->
        <div class="card mb-3">
            <div class="card-header fw-semibold"><i class="bi bi-envelope me-1"></i><?= __('Message') ?></div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="campaign-template"><?= __('Template') ?> <span class="text-danger">*</span></label>
                    <select name="email_template_id" id="campaign-template" class="form-select" required>
                        <option value=""><?= __('— Select a template —') ?></option>
                        <?php foreach ($templates as $t): ?>
                        <option value="<?= $t->id ?>"
                                data-category="<?= h($t->category) ?>"
                                <?php foreach ($configuredLocales as $locale): ?>
                                data-subject-<?= h($locale) ?>="<?= h($t->subjectForLocale($locale)) ?>"
                                data-body-<?= h($locale) ?>="<?= h($t->translation($locale)->default_body ?? '') ?>"
                                <?php endforeach; ?>
                                <?= $preTemplateId === $t->id ? 'selected' : '' ?>>
                            <?= h($t->name) ?> <span class="text-muted">(<?= h($t->category) ?>)</span>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?= $this->element('ai_draft_panel', [
                    'surface' => \App\Service\Ai\Drafting\Surfaces::CAMPAIGN,
                    'help' => 'sending-a-newsletter',
                    'fields' => ['subject', 'body'],
                    'hint' => __('For example: registration for the spring session opens March 1, fees unchanged, link to the store'),
                ]) ?>

                <?php
                // AI translation between the languages, as on any form with translation rows:
                // Translate empty fields, Translate beside each body, and "Update … to match" after
                // an edit (webroot/js/ai-translate.js). Fills the fields; Send is still the person's.
                $aiTranslates = count($configuredLocales) > 1
                    && \App\Service\Ai\AiSettings::load()->isEnabled('translation');
                if ($aiTranslates) {
                    echo $this->element('ai_translate_script', ['locales' => array_values($configuredLocales)]);
                }
                ?>
                <!-- Per-locale subject overrides -->
                <div class="mb-3"<?= $aiTranslates ? ' data-ai-row' : '' ?>>
                    <label class="form-label fw-semibold"><?= __('Subject Override') ?></label>
                    <?php foreach ($configuredLocales as $locale): ?>
                    <div class="mb-2" data-ai-holder>
                    <div class="input-group">
                        <span class="input-group-text fw-semibold"><?= strtoupper(h($locale)) ?></span>
                        <input type="text"
                               name="subject_override[<?= h($locale) ?>]"
                               id="campaign-subject-<?= h($locale) ?>"
                               class="form-control campaign-subject-input"
                               maxlength="300"
                               data-ai-field="subject" data-ai-locale="<?= h($locale) ?>" data-ai-type="text"
                               value="<?= h($prefill['subjects'][$locale] ?? '') ?>"
                               placeholder="<?= __('Leave blank to use template subject') ?>">
                    </div>
                    </div>
                    <?php endforeach; ?>
                    <div class="form-text text-muted"><?= __('Leave blank to use the template\'s default subject for each language.') ?></div>
                </div>

                <!-- Per-locale body content (Quill editors) -->
                <div class="alert alert-danger d-none" id="body-image-error" role="alert"></div>
                <div id="body-fields"<?= $aiTranslates ? ' data-ai-row' : '' ?>>
                <?php foreach ($configuredLocales as $locale): ?>
                    <div class="mb-3" data-ai-holder>
                        <div class="d-flex align-items-baseline">
                        <label class="form-label fw-semibold" for="body-content-<?= h($locale) ?>">
                            <?= __('Message Body') ?>
                            <span class="badge text-bg-secondary ms-1"><?= strtoupper(h($locale)) ?></span>
                        </label>
                        <?php if ($aiTranslates): ?>
                        <button type="button" class="btn btn-link btn-sm py-0 ms-auto" data-ai-translate-one="body-content-<?= h($locale) ?>" hidden>
                            <i class="bi bi-translate me-1" aria-hidden="true"></i><span></span>
                        </button>
                        <?php endif; ?>
                        </div>
                        <textarea name="body_content_<?= h($locale) ?>"
                                  id="body-content-<?= h($locale) ?>"
                                  class="form-control rtEditor"
                                  data-ai-field="body" data-ai-locale="<?= h($locale) ?>" data-ai-type="rich"
                                  rows="12"><?= h($prefill['bodies'][$locale] ?? '') ?></textarea>
                        <div class="form-text"><?= __('This content is injected into <code>{{body}}</code> in the template shell.') ?></div>
                        <div class="form-text">
                            <i class="bi bi-image me-1" aria-hidden="true"></i><?= __('Pictures: use the image button, or paste or drag one in — it is saved to the Media Library so every recipient can see it. An image token from the Media Library, such as <code>{{img.logo}}</code>, works too.') ?>
                        </div>
                        <div class="form-text">
                            <i class="bi bi-paperclip me-1" aria-hidden="true"></i><?= __('Emails cannot carry attachments. Upload the file to the Media Library and link to it instead.') ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>

                <!-- Newsletter period fields (shown only for newsletter category) -->
                <div id="newsletter-period" class="d-none">
                    <hr>
                    <p class="fw-semibold mb-2"><i class="bi bi-calendar-range me-1"></i><?= __('Newsletter Period') ?></p>
                    <p class="text-muted small"><?= __('Events, news, and practice changes within this date range will be resolved into the <code>{{period.*}}</code> tokens.') ?></p>
                    <div class="row g-2">
                        <div class="col-sm-6">
                            <?= $this->Form->control('period_start', [
                                'type' => 'date',
                                'label' => __('Start Date'),
                            ]) ?>
                        </div>
                        <div class="col-sm-6">
                            <?= $this->Form->control('period_end', [
                                'type' => 'date',
                                'label' => __('End Date'),
                            ]) ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div><!-- /left -->

    <!-- ── Right: recipients + send ─────────────────────────────────────── -->
    <div class="col-lg-4">

        <!-- Recipient group -->
        <div class="card mb-3">
            <div class="card-header fw-semibold"><i class="bi bi-people me-1"></i><?= __('Recipients') ?></div>
            <div class="card-body">

                <div id="recipient-groups">
                    <?= $this->Form->control('recipient_groups', [
                        'type'     => 'select',
                        'multiple' => 'checkbox',
                        'options'  => $recipientGroups,
                        'default'  => $defaultGroups,
                        'label'    => __('Groups'),
                    ]) ?>
                    <div class="form-text mb-3 mt-n2"><?= __('Tick as many as you like. Someone in more than one group gets the email once.') ?></div>
                </div>

                <!-- Season sub-filter -->
                <div id="filter-season">
                    <?= $this->Form->control('recipient_filter.season_id', [
                        'label'   => __('Season'),
                        'options' => $seasonOptions,
                        'empty'   => __('— All seasons —'),
                        'default' => $currentSeasonId,
                        'escape'  => false,
                    ]) ?>
                </div>

                <!-- Meet sub-filter -->
                <div id="filter-meet" class="d-none">
                    <div>
                        <label class="form-label"><?= __('Meet') ?> <span class="text-danger">*</span></label>
                        <?php /* Not the picker's own `required`: its submit guard would block the season groups too. */ ?>
                        <?= $this->element('user_autocomplete', [
                            'name'        => 'recipient_filter[meet_id]',
                            'users'       => $meets,
                            'placeholder' => __('Search meets by name or date…'),
                        ]) ?>
                    </div>
                    <div class="mb-3" id="filter-swimmer-status">
                        <label class="form-label" for="recipient_filter-status"><?= __('Registration Status') ?></label>
                        <select id="recipient_filter-status" name="recipient_filter[status]" class="form-select">
                            <option value=""><?= __('All statuses') ?></option>
                            <option value="confirmed"><?= __('Confirmed') ?></option>
                            <option value="pending"><?= __('Pending') ?></option>
                            <option value="cancelled"><?= __('Cancelled') ?></option>
                        </select>
                    </div>
                </div>

                <!-- Recipient count preview -->
                <div class="mb-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm w-100" id="btn-preview-count">
                        <i class="bi bi-person-check me-1"></i><?= __('Preview Recipient Count') ?>
                    </button>
                    <div id="recipient-count-result" class="mt-2 text-muted small"></div>
                </div>

                <div class="alert alert-info small py-2">
                    <i class="bi bi-shield-lock me-1"></i>
                    <?= __('All recipients are sent via BCC — they cannot see each other\'s addresses.') ?>
                </div>

            </div>
        </div>

        <!-- Test send -->
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><i class="bi bi-send-check me-1"></i><?= __('Send a Test') ?></span>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-3">
                    <?= __('Send the email as currently composed to a single address. The subject will be prefixed with <strong>[TEST]</strong>.') ?>
                </p>

                <!-- Mode toggle -->
                <div class="btn-group w-100 mb-3" role="group" aria-label="<?= __('Test recipient type') ?>">
                    <input type="radio" class="btn-check" name="test-mode" id="test-mode-email" value="email" checked>
                    <label class="btn btn-outline-secondary btn-sm" for="test-mode-email">
                        <i class="bi bi-envelope me-1"></i><?= __('Email Address') ?>
                    </label>
                    <input type="radio" class="btn-check" name="test-mode" id="test-mode-user" value="user">
                    <label class="btn btn-outline-secondary btn-sm" for="test-mode-user">
                        <i class="bi bi-person me-1"></i><?= __('Registered User') ?>
                    </label>
                </div>

                <!-- Email address pane -->
                <div id="test-pane-email">
                    <div class="input-group mb-2">
                        <input type="email" id="test-email-input" class="form-control"
                               placeholder="you@example.com" maxlength="200">
                        <button type="button" class="btn btn-outline-secondary" id="btn-send-test">
                            <i class="bi bi-send me-1"></i><?= __('Send') ?>
                        </button>
                    </div>
                    <p class="text-muted small mb-0"><?= __('A group email cannot use recipient tokens such as {{user.first_name}}: it goes to everyone at once. Send refuses an email that has one.') ?></p>
                </div>

                <!-- Registered user pane -->
                <div id="test-pane-user" class="d-none">
                    <div class="position-relative mb-2">
                        <input type="text" id="test-user-search" class="form-control"
                               placeholder="<?= __('Type a name or email…') ?>"
                               autocomplete="off">
                        <div id="test-user-dropdown"
                             class="list-group position-absolute w-100 d-none shadow-sm"
                             style="z-index:1050;top:100%;left:0;max-height:220px;overflow-y:auto;"></div>
                    </div>

                    <!-- Selected user badge -->
                    <div id="test-user-selected" class="d-none mb-2">
                        <div class="d-flex align-items-center gap-2 p-2 bg-light rounded border">
                            <i class="bi bi-person-check-fill text-primary"></i>
                            <div class="flex-grow-1 small">
                                <div id="test-user-name" class="fw-semibold"></div>
                                <div id="test-user-email-display" class="text-muted"></div>
                                <div id="test-user-locale-display" class="text-muted fst-italic"></div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary py-0" id="btn-clear-user"
                                    title="<?= __('Clear selection') ?>">
                                <i class="bi bi-x"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Hidden fields for selected user data -->
                    <input type="hidden" id="selected-user-email"     value="">
                    <input type="hidden" id="selected-user-firstname" value="">
                    <input type="hidden" id="selected-user-lastname"  value="">
                    <input type="hidden" id="selected-user-locale"    value="">

                    <button type="button" class="btn btn-outline-secondary w-100" id="btn-send-test-user">
                        <i class="bi bi-send me-1"></i><?= __('Send Test to Selected User') ?>
                    </button>
                    <p class="text-muted small mt-1 mb-0"><?= __('The email is sent in their preferred language.') ?></p>
                </div>

                <div id="test-send-result" class="small mt-2"></div>
            </div>
        </div>

        <!-- Send -->
        <div class="card">
            <div class="card-body">
                <button type="button" class="btn btn-primary w-100" data-bs-toggle="modal" data-bs-target="#confirmSendModal">
                    <i class="bi bi-send me-1"></i><?= __('Send Email') ?>
                </button>
                <div class="text-muted small text-center mt-2">
                    <?= __('You will be asked to confirm before sending.') ?>
                </div>
            </div>
        </div>

    </div><!-- /right -->

</div><!-- /row -->
</form>

<!-- Confirm send modal -->
<div class="modal fade" id="confirmSendModal" tabindex="-1" aria-labelledby="confirmSendLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="confirmSendLabel"><i class="bi bi-send me-1"></i><?= __('Confirm Send') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="calendar-check" class="mb-3" aria-live="polite"></div>
                <p><?= __('You are about to send an email to everyone in the selected groups. This cannot be undone.') ?></p>
                <p id="confirm-count-line" class="fw-semibold text-primary"></p>
                <p class="text-muted small"><?= __('All recipients will be BCC\'d. They will not see each other\'s email addresses.') ?></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="button" class="btn btn-primary" id="btn-confirm-send">
                    <i class="bi bi-send me-1"></i><?= __('Confirm & Send') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<?= $this->element('rich-text-editor') ?>

<?php
// The check before sending (webroot/js/campaign-check.js): where to ask, and its words. The link to
// an event's page is added to each language's body in that language.
$linkTexts = [];
$uiLocale = \Cake\I18n\I18n::getLocale();
try {
    foreach ($configuredLocales as $bodyLocale) {
        \Cake\I18n\I18n::setLocale($bodyLocale);
        $linkTexts[$bodyLocale] = __('Let us know if you are coming');
    }
} finally {
    \Cake\I18n\I18n::setLocale($uiLocale);
}
$checkConfig = [
    'checkUrl' => $this->Url->build(['action' => 'checkCalendar']),
    'practiceUrl' => $this->Url->build(['action' => 'practiceChange']),
    'createUrl' => $this->Url->build(['prefix' => 'Admin/Club', 'controller' => 'Events', 'action' => 'add']),
    'practiceCreateUrl' => $this->Url->build(['prefix' => 'Admin/Season', 'controller' => 'Practices', 'action' => 'add']),
    'helpUrl' => $this->Url->build('/help/announcing-club-events'),
    'csrf' => $this->request->getAttribute('csrfToken'),
    'linkedEvent' => $prefill['club_event_id'] ?? null,
    'linkTexts' => $linkTexts,
    'reasons' => \App\Model\Table\AiSuggestionsTable::reasonOptions(),
    'practiceReasons' => \App\Model\Table\AiSuggestionsTable::reasonOptions('extra_practice'),
    'strings' => [
        'checking' => __('Checking the club calendar…'),
        'failed' => __('The calendar could not be checked. You can still send.'),
        'unavailable' => __('The model could not read this email just now. The dates below were found without it.'),
        'announcesTitle' => __('What this email announces'),
        'datesTitle' => __('Dates in this email'),
        'otherDates' => __('Other dates in this email'),
        'checkEach' => __('Read from the email by the model: check each one. Nothing is created or changed until you press a button.'),
        'help' => __('How this works'),
        'nothing' => __('Nothing in the club calendar on this day.'),
        'createOnDay' => __('Create an event on this day'),
        'announces' => __('This email announces it'),
        'meet' => __('Meet: {0}'),
        'afterwards' => __('Created one in the other tab? Close this and press Send again to see it here.'),
        'inCalendar' => __('{0} is in the calendar.'),
        'open' => __('Open the event'),
        'whichOne' => __('Is it one of these?'),
        'noneOfThese' => __('None of these events'),
        'missing' => __('This email announces an event that is not in the calendar.'),
        'create' => __('Create the event'),
        'dismissAs' => __('Or dismiss it as…'),
        'dismissed' => __('Dismissed. The email can go.'),
        'created' => __('Created: {0}'),
        'addLink' => __('Add a link to the event page'),
        'linkAdded' => __('Link added to the email'),
        'meetMissing' => __('This meet is not in the system.'),
        'practiceMissing' => __('This email announces an extra practice that is not in the practice schedule.'),
        'addPractice' => __('Add the practice'),
        'practiceAdded' => __('Practice added: {0}'),
        'practiceInSchedule' => __('In the practice schedule:'),
        'practicesThatDay' => __('On that day the schedule has these practices:'),
        'itIsThisOne' => __('It is this one'),
        'wizard' => __('Set it up in the meet wizard'),
        'newTimes' => __('New times: {0}'),
        'cancelIt' => __('Cancel it'),
        'changeTime' => __('Change its time'),
        'alreadyCancelled' => __('Already cancelled'),
        'alreadyAtTimes' => __('Already at those times'),
        'failedChange' => __('Could not change that practice.'),
        'waitingOne' => __('One event needs a decision before the email can go.'),
        'waitingMany' => __('{0} events need a decision before the email can go.'),
    ],
];
?>
<script type="application/json" id="campaign-check-config"><?= json_encode($checkConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<?= $this->Html->script('campaign-check') ?>

<?= $this->element('user_autocomplete_script', ['users' => $meets]) ?>
<script>
(function () {
    var templateSel  = document.getElementById('campaign-template');
    var groupBoxes   = document.querySelectorAll('[name="recipient_groups[]"]');
    var seasonGroups = <?= json_encode(\App\Service\Email\RecipientGroups::SEASON_GROUPS) ?>;
    var meetGroups   = <?= json_encode(\App\Service\Email\RecipientGroups::MEET_GROUPS) ?>;
    var filterSeason = document.getElementById('filter-season');
    var filterMeet   = document.getElementById('filter-meet');
    var filterStatus = document.getElementById('filter-swimmer-status');
    var periodDiv    = document.getElementById('newsletter-period');
    var countResult  = document.getElementById('recipient-count-result');
    var confirmLine  = document.getElementById('confirm-count-line');
    var lastCount    = null;

    var configuredLocales = <?= json_encode($configuredLocales) ?>;

    // ── Helpers ──────────────────────────────────────────────────────────────

    // The editor of a body textarea. Found within the field, not as the textarea's neighbour: the
    // rich-text element puts a note of its own between them, and a neighbour lookup found nothing,
    // so choosing a template left the message empty.
    function editorOf(ta) {
        return ta.parentNode.querySelector('.ql-container .ql-editor');
    }

    function syncQuillEditors() {
        document.querySelectorAll('textarea.rtEditor').forEach(function (ta) {
            var editor = editorOf(ta);
            if (editor) ta.value = editor.innerHTML;
        });
    }

    // ── Group sub-filters ────────────────────────────────────────────────────

    function chosenGroups() {
        return Array.prototype.filter.call(groupBoxes, function (b) { return b.checked; })
            .map(function (b) { return b.value; });
    }

    function syncGroupFilters() {
        var groups = chosenGroups();
        var any = function (list) { return groups.some(function (g) { return list.includes(g); }); };
        filterSeason.classList.toggle('d-none', !any(seasonGroups));
        filterMeet.classList.toggle('d-none',   !any(meetGroups));
        filterStatus.classList.toggle('d-none', !groups.includes('meet_swimmers'));
        lastCount = null;
        countResult.textContent = '';
    }

    groupBoxes.forEach(function (b) { b.addEventListener('change', syncGroupFilters); });
    syncGroupFilters();

    // ── Template change: show/hide period panel, pre-fill subjects and bodies ─

    // What the last template put in each body, so a later choice replaces that and nothing else:
    // a body the person wrote, or one written from an event, is never thrown away.
    var appliedBody = {};

    templateSel.addEventListener('change', function () {
        var opt = templateSel.options[templateSel.selectedIndex];
        periodDiv.classList.toggle('d-none', opt.dataset.category !== 'newsletter');

        // Pre-fill per-locale subject inputs (only if the input is currently empty)
        configuredLocales.forEach(function (locale) {
            var input = document.getElementById('campaign-subject-' + locale);
            if (input && !input.value) {
                input.value = opt.getAttribute('data-subject-' + locale) || '';
            }
            // Pre-fill Quill editor for this locale
            var ta = document.getElementById('body-content-' + locale);
            if (!ta) return;
            var bodyContent = opt.getAttribute('data-body-' + locale) || '';
            var editor = editorOf(ta);
            if (editor) {
                var current = editor.innerHTML === '<p><br></p>' ? '' : editor.innerHTML;
                if (current !== '' && current !== appliedBody[locale]) return;
                editor.innerHTML = bodyContent;
                ta.value = bodyContent;
                appliedBody[locale] = editor.innerHTML;
            }
        });
    });

    // Trigger on page load if template pre-selected
    if (templateSel.value) templateSel.dispatchEvent(new Event('change'));

    // ── Preview recipient count ───────────────────────────────────────────────

    document.getElementById('btn-preview-count').addEventListener('click', function () {
        var groups = chosenGroups();
        var filter = {};
        var seasonSel = document.querySelector('[name="recipient_filter[season_id]"]');
        var meetSel   = document.querySelector('[name="recipient_filter[meet_id]"]');
        var statusSel = document.querySelector('[name="recipient_filter[status]"]');
        if (seasonSel) filter.season_id = seasonSel.value;
        if (meetSel)   filter.meet_id   = meetSel.value;
        if (statusSel) filter.status    = statusSel.value;

        if (!groups.length) { countResult.textContent = <?= json_encode(__('Please tick at least one group first.')) ?>; return; }

        countResult.textContent = <?= json_encode(__('Loading…')) ?>;
        fetch('<?= $this->Url->build(['action' => 'recipientCount']) ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-CSRF-Token': document.querySelector('[name="_csrfToken"]').value
            },
            body: (function () {
                var p = new URLSearchParams({
                    'recipient_filter[season_id]': filter.season_id ?? '',
                    'recipient_filter[meet_id]':   filter.meet_id   ?? '',
                    'recipient_filter[status]':    filter.status    ?? '',
                });
                groups.forEach(function (g) { p.append('recipient_groups[]', g); });
                return p;
            }())
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            lastCount = data.count;
            countResult.textContent = <?= json_encode(__('{0} recipients found.')) ?>.replace('{0}', data.count);
            if (data.optedOut > 0) {
                countResult.textContent += ' ' + <?= json_encode(__('{0} in these groups asked not to get newsletters, and are left out.')) ?>
                    .replace('{0}', data.optedOut);
            }
        })
        .catch(function () { countResult.textContent = <?= json_encode(__('Could not fetch count.')) ?>; });
    });

    // ── Test send mode toggle ─────────────────────────────────────────────────

    document.querySelectorAll('[name="test-mode"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            var mode = document.querySelector('[name="test-mode"]:checked').value;
            document.getElementById('test-pane-email').classList.toggle('d-none', mode !== 'email');
            document.getElementById('test-pane-user').classList.toggle('d-none',  mode !== 'user');
            document.getElementById('test-send-result').innerHTML = '';
        });
    });

    // ── User search autocomplete ──────────────────────────────────────────────

    var userSearchTimer  = null;
    var userSearchInput  = document.getElementById('test-user-search');
    var userDropdown     = document.getElementById('test-user-dropdown');
    var userSelectedDiv  = document.getElementById('test-user-selected');

    userSearchInput.addEventListener('input', function () {
        clearTimeout(userSearchTimer);
        var q = userSearchInput.value.trim();
        if (q.length < 2) { userDropdown.classList.add('d-none'); return; }
        userSearchTimer = setTimeout(function () {
            fetch('<?= $this->Url->build(['action' => 'userSearch']) ?>?q=' + encodeURIComponent(q), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function (r) { return r.json(); })
            .then(function (users) {
                userDropdown.innerHTML = '';
                if (!users.length) {
                    userDropdown.innerHTML = '<div class="list-group-item py-1 text-muted small">' + <?= json_encode(h(__('No users found.'))) ?> + '</div>';
                } else {
                    users.forEach(function (u) {
                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'list-group-item list-group-item-action py-1 small';
                        btn.innerHTML = '<strong>' + escHtml(u.name) + '</strong>'
                                      + ' <span class="text-muted">(' + escHtml(u.email) + ')</span>';
                        btn.addEventListener('click', function () { selectUser(u); });
                        userDropdown.appendChild(btn);
                    });
                }
                userDropdown.classList.remove('d-none');
            })
            .catch(function () {});
        }, 300);
    });

    // Close dropdown when clicking outside
    document.addEventListener('click', function (e) {
        if (!userSearchInput.contains(e.target) && !userDropdown.contains(e.target)) {
            userDropdown.classList.add('d-none');
        }
    });

    function selectUser(u) {
        document.getElementById('selected-user-email').value     = u.email;
        document.getElementById('selected-user-firstname').value = u.first_name;
        document.getElementById('selected-user-lastname').value  = u.last_name;
        document.getElementById('selected-user-locale').value    = u.preferred_language;

        document.getElementById('test-user-name').textContent         = u.name;
        document.getElementById('test-user-email-display').textContent = u.email;
        document.getElementById('test-user-locale-display').textContent =
            <?= json_encode(__('Preferred language:')) ?> + ' ' + u.preferred_language.toUpperCase();

        userSelectedDiv.classList.remove('d-none');
        userSearchInput.value = '';
        userDropdown.classList.add('d-none');
        document.getElementById('test-send-result').innerHTML = '';
    }

    document.getElementById('btn-clear-user').addEventListener('click', function () {
        document.getElementById('selected-user-email').value     = '';
        document.getElementById('selected-user-firstname').value = '';
        document.getElementById('selected-user-lastname').value  = '';
        document.getElementById('selected-user-locale').value    = '';
        userSelectedDiv.classList.add('d-none');
        userSearchInput.value = '';
        document.getElementById('test-send-result').innerHTML = '';
    });

    // ── Images that would not survive the trip ───────────────────────────────
    // A picture still held inline (a data: URI) is one most email programs will
    // not show; the editor uploads them, so this is one that is still uploading,
    // or one that came from before. Say so here, while the message is still on
    // the screen — the server refuses too, but by then the form is gone.

    function embeddedImageProblem() {
        var imgs = document.querySelectorAll('#body-fields .ql-editor img[src^="data:"]');
        if (!imgs.length) return null;
        for (var i = 0; i < imgs.length; i++) {
            if (!imgs[i].hasAttribute('data-rte-uploading')) {
                return <?= json_encode(__('The message contains a pasted image that was never uploaded, and most email programs will not show it. Remove it, then add it again with the image button.')) ?>;
            }
        }
        return <?= json_encode(__('An image is still uploading. Wait for it to finish, then try again.')) ?>;
    }

    function showBodyImageError(message) {
        var el = document.getElementById('body-image-error');
        el.textContent = message || '';
        el.classList.toggle('d-none', !message);
        if (message) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    // ── Shared test-send logic ────────────────────────────────────────────────

    function buildTestBody() {
        syncQuillEditors();
        var body = new URLSearchParams();
        body.append('_csrfToken',       document.querySelector('[name="_csrfToken"]').value);
        body.append('email_template_id', templateSel.value);
        // Per-locale subject overrides
        document.querySelectorAll('.campaign-subject-input').forEach(function (inp) {
            body.append(inp.name, inp.value);
        });
        document.querySelectorAll('textarea[name^="body_content_"]').forEach(function (ta) {
            body.append(ta.name, ta.value);
        });
        var periodStart = document.querySelector('[name="period_start"]');
        var periodEnd   = document.querySelector('[name="period_end"]');
        if (periodStart) body.append('period_start', periodStart.value);
        if (periodEnd)   body.append('period_end',   periodEnd.value);
        return body;
    }

    function doSendTest(body, btn) {
        var resultDiv  = document.getElementById('test-send-result');
        if (!chosenGroups().length) {
            countResult.textContent = <?= json_encode(__('Please tick at least one group first.')) ?>;
            return;
        }
        var imageProblem = embeddedImageProblem();
        showBodyImageError(imageProblem);
        if (imageProblem) {
            resultDiv.innerHTML = '<span class="text-danger"><i class="bi bi-exclamation-circle me-1"></i>' + escHtml(imageProblem) + '</span>';
            return;
        }
        if (!templateSel.value) {
            resultDiv.innerHTML = '<span class="text-danger">' + <?= json_encode(h(__('Please select a template first.'))) ?> + '</span>';
            return;
        }
        btn.disabled = true;
        resultDiv.innerHTML = '<span class="text-muted">' + <?= json_encode(h(__('Sending…'))) ?> + '</span>';
        fetch('<?= $this->Url->build(['action' => 'sendTest']) ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            resultDiv.innerHTML = data.success
                ? '<span class="text-success"><i class="bi bi-check-circle me-1"></i>' + escHtml(data.message) + '</span>'
                : '<span class="text-danger"><i class="bi bi-exclamation-circle me-1"></i>' + escHtml(data.message) + '</span>';
        })
        .catch(function () {
            resultDiv.innerHTML = '<span class="text-danger">' + <?= json_encode(h(__('Request failed. Check your connection.'))) ?> + '</span>';
        })
        .finally(function () { btn.disabled = false; });
    }

    // Email mode
    document.getElementById('btn-send-test').addEventListener('click', function () {
        var testEmail = document.getElementById('test-email-input').value.trim();
        var resultDiv = document.getElementById('test-send-result');
        if (!testEmail) {
            resultDiv.innerHTML = '<span class="text-danger">' + <?= json_encode(h(__('Please enter an email address.'))) ?> + '</span>';
            return;
        }
        var body = buildTestBody();
        body.append('test_email', testEmail);
        doSendTest(body, this);
    });

    // Registered user mode
    document.getElementById('btn-send-test-user').addEventListener('click', function () {
        var email     = document.getElementById('selected-user-email').value;
        var resultDiv = document.getElementById('test-send-result');
        if (!email) {
            resultDiv.innerHTML = '<span class="text-danger">' + <?= json_encode(h(__('Please search for and select a user.'))) ?> + '</span>';
            return;
        }
        var body = buildTestBody();
        body.append('user_email',      email);
        body.append('user_first_name', document.getElementById('selected-user-firstname').value);
        body.append('user_last_name',  document.getElementById('selected-user-lastname').value);
        body.append('user_locale',     document.getElementById('selected-user-locale').value);
        doSendTest(body, this);
    });

    // ── Confirm modal ─────────────────────────────────────────────────────────

    document.getElementById('btn-confirm-send').addEventListener('click', function () {
        syncQuillEditors();
        document.getElementById('campaign-form').submit();
    });

    document.getElementById('confirmSendModal').addEventListener('show.bs.modal', function (e) {
        if (!chosenGroups().length) {
            e.preventDefault();
            countResult.textContent = <?= json_encode(__('Please tick at least one group first.')) ?>;
            return;
        }
        var imageProblem = embeddedImageProblem();
        showBodyImageError(imageProblem);
        if (imageProblem) {
            e.preventDefault();
            return;
        }
        confirmLine.textContent = lastCount !== null
            ? <?= json_encode(__('Recipients: {0}')) ?>.replace('{0}', lastCount)
            : '';
        window.CampaignCheck.run(buildTestBody());
    });

}());
</script>
