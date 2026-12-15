<?php
/**
 * Step 3: read a pool's lane-rental schedule into practices (Docs/ai-assistance.md, section 7.2).
 *
 * Before a reading, a card takes the schedule, pasted or as a file. After one, the practices it
 * proposes are listed with the words each came from: Add puts them beside the step's own,
 * Replace puts them in its place, Dismiss puts them away. The buttons submit the step's own form,
 * so what was typed on the step is kept. The card has no form of its own inside the step's, so
 * its fields never post with the step.
 *
 * @var \App\View\AppView $this
 * @var array{proposal: array{days: array<int, mixed>, items: list<array{text: string, quote: string}>, notes: list<string>},
 *   notes: list<array{text: string, quote: string}>, dropped: int}|null $scheduleProposals
 */
$proposals = $scheduleProposals ?? null;
?>
<?php if ($proposals !== null): ?>
<div class="alert alert-info" id="schedule-proposals" role="region" aria-label="<?= h(__('From the pool schedule')) ?>">
    <div class="d-flex align-items-center gap-2 mb-1">
        <i class="bi bi-calendar-week" aria-hidden="true"></i>
        <span class="fw-semibold"><?= __('From the pool schedule') ?></span>
        <?= $this->Html->link(__('How this works'), '/help/setting-up-a-season', ['class' => 'small ms-auto']) ?>
    </div>
    <?php if ($proposals['proposal']['items'] === []): ?>
    <p class="small mb-2"><?= __('A model read the schedule and found no weekly practice for the club in it.') ?></p>
    <?php else: ?>
    <p class="small mb-2">
        <?= __('A model read the schedule. Each practice shows the words it came from; check them before you add them, and check the schedule after.') ?>
    </p>
    <ul class="small mb-2">
        <?php foreach ($proposals['proposal']['items'] as $item): ?>
        <li><?= h($item['text']) ?> <span class="text-muted fst-italic">“<?= h($item['quote']) ?>”</span></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php $warnings = $proposals['proposal']['notes']; ?>
    <?php foreach ($proposals['notes'] as $note): ?>
    <?php $warnings[] = __('The schedule also says: {0} (“{1}”)', $note['text'], $note['quote']); ?>
    <?php endforeach; ?>
    <?php if ($proposals['dropped'] > 0): ?>
    <?php $warnings[] = __('{0} row(s) were left out because the words given for them are not in the schedule, or their times could not be right.', $proposals['dropped']); ?>
    <?php endif; ?>
    <?php if ($warnings !== []): ?>
    <ul class="small mb-2 text-warning-emphasis">
        <?php foreach ($warnings as $warning): ?>
        <li><?= h($warning) ?></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <div class="d-flex gap-2">
        <?php if ($proposals['proposal']['items'] !== []): ?>
        <button type="button" class="btn btn-sm btn-primary" data-schedule-action="ai_add">
            <i class="bi bi-plus-lg"></i> <?= __('Add to the schedule') ?>
        </button>
        <button type="button" class="btn btn-sm btn-outline-primary" data-schedule-action="ai_replace">
            <?= __('Replace the schedule with these') ?>
        </button>
        <?php endif; ?>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-schedule-action="ai_dismiss"><?= __('Dismiss') ?></button>
    </div>
</div>
<script>
document.querySelectorAll('[data-schedule-action]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var form = document.getElementById('wizard-step3');
        document.getElementById('wizard-action').value = btn.dataset.scheduleAction;
        form.noValidate = true;
        form.requestSubmit();
    });
});
</script>
<?php else: ?>
<div class="card mb-3" id="schedule-reader">
    <div class="card-header d-flex align-items-center">
        <span><i class="bi bi-calendar-week me-1" aria-hidden="true"></i><?= __('Read a pool schedule') ?></span>
        <button type="button" class="btn btn-sm btn-outline-primary ms-auto" data-bs-toggle="collapse"
                data-bs-target="#schedule-reader-body" aria-expanded="false" aria-controls="schedule-reader-body">
            <?= __('Read a schedule') ?>
        </button>
    </div>
    <div class="collapse" id="schedule-reader-body">
        <div class="card-body">
            <p class="small text-muted">
                <?= __('Paste the pool’s lane-rental schedule, or choose its file (PDF, Word or text). A model lists the club’s weekly bookings in it as practices, with the words each came from; you add them to this step or not. Only the schedule and the names of the club’s pools and groups are sent.') ?>
                <?= $this->Html->link(__('How this works'), '/help/setting-up-a-season') ?>
            </p>
            <label class="form-label" for="schedule-text"><?= __('The schedule') ?></label>
            <textarea id="schedule-text" class="form-control mb-2" rows="5"></textarea>
            <label class="form-label" for="schedule-file"><?= __('Or its file') ?></label>
            <input type="file" id="schedule-file" class="form-control mb-2" accept=".pdf,.docx,.txt">
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-primary" id="schedule-read"><?= __('Read it') ?></button>
                <span id="schedule-status" class="small" role="status"></span>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var btn = document.getElementById('schedule-read');
    var status = document.getElementById('schedule-status');
    btn.addEventListener('click', function () {
        var fd = new FormData();
        fd.append('_csrfToken', <?= json_encode((string)$this->request->getAttribute('csrfToken')) ?>);
        fd.append('text', document.getElementById('schedule-text').value);
        var file = document.getElementById('schedule-file').files[0];
        if (file) fd.append('file', file);
        window.oscBusy.button(btn, true);
        status.className = 'small text-muted';
        window.oscBusy.status(status, <?= json_encode(__('A model is reading the schedule. This can take a minute.')) ?>);
        fetch(<?= json_encode($this->Url->build('/admin/season/seasons/wizard-read-schedule')) ?>, {
            method: 'POST', body: fd, headers: {'Accept': 'application/json'}
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (data.ai === 'ok') {
                // Keep what was typed on the step, then show the proposals.
                var form = document.getElementById('wizard-step3');
                document.getElementById('wizard-action').value = 'ai_stay';
                form.noValidate = true;
                form.requestSubmit();
                return;
            }
            window.oscBusy.button(btn, false);
            status.className = 'small text-danger';
            status.textContent = data.error || <?= json_encode(__('The schedule was not read.')) ?>;
        }).catch(function () {
            window.oscBusy.button(btn, false);
            status.className = 'small text-danger';
            status.textContent = <?= json_encode(__('The schedule was not read.')) ?>;
        });
    });
})();
</script>
<?php endif; ?>
