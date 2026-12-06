<?php
/**
 * Which meet the host's package is for: one already here on its dates, or a new one.
 *
 * @var \App\View\AppView $this
 * @var string $token
 * @var array<string, mixed> $proposal MeetDetailsFromFile::proposal()
 * @var list<array{meet: \App\Model\Entity\Meet, score: float, reasons: list<string>, swimmers: int, events: int, sameEvents: int}> $candidates
 * @var string $chosen
 * @var string|null $documentName
 * @var list<string> $ignored
 */
$this->assign('title', $title ?? '');

$day = fn(\Cake\I18n\Date|\DateTimeInterface|null $d): string => $d !== null
    ? (new \Cake\I18n\Date($d->format('Y-m-d')))->i18nFormat(\IntlDateFormatter::LONG)
    : '—';
$span = function (\Cake\I18n\Date|\DateTimeInterface|null $from, \Cake\I18n\Date|\DateTimeInterface|null $to) use ($day): string {
    $a = $day($from);
    $b = $to !== null ? $day($to) : $a;

    return $a === $b ? $a : $a . ' – ' . $b;
};

$options = [];
foreach ($candidates as $c) {
    $m = $c['meet'];
    $facts = [
        $span($m->start_datetime, $m->end_datetime),
        __n('{0} swimmer entered', '{0} swimmers entered', $c['swimmers'], $c['swimmers']),
        __n('{0} event', '{0} events', $c['events'], $c['events']),
    ];
    $options[] = [
        'value' => (string)$m->id,
        'text' => '<strong>' . h($m->name) . '</strong> <span class="text-muted small">' . h(implode(' · ', $facts)) . '</span>'
            . '<br><span class="small">' . h(__('It has {0}.', implode(', ', $c['reasons']))) . '</span>',
    ];
}
$options[] = [
    'value' => 'new',
    'text' => '<strong>' . h(__('A new meet, made from the file')) . '</strong>'
        . '<br><span class="small">' . h(__('Somebody else hosts it and the club enters it, with the file’s dates, pool, deadline, fees and limits.')) . '</span>',
];
?>
<div class="row">
    <div class="col-lg-9">
        <div class="card mb-3">
            <div class="card-header fw-semibold"><?= __('The host’s file') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4"><?= __('Meet') ?></dt>
                    <dd class="col-sm-8"><?= h($proposal['name']) ?></dd>
                    <dt class="col-sm-4"><?= __('Dates') ?></dt>
                    <dd class="col-sm-8"><?= h($span($proposal['start'], $proposal['end'])) ?></dd>
                    <dt class="col-sm-4"><?= __('Pool') ?></dt>
                    <dd class="col-sm-8"><?= h($proposal['facility'] !== '' ? $proposal['facility'] : '—') ?>
                        <?php if ($proposal['address'] !== ''): ?><span class="text-muted small">(<?= h($proposal['address']) ?>)</span><?php endif; ?></dd>
                    <dt class="col-sm-4"><?= __('Events') ?></dt>
                    <dd class="col-sm-8"><?= h(__n('{0} events in one session', '{0} events in {1} sessions', $proposal['sessions'], $proposal['events'], $proposal['sessions'])) ?></dd>
                    <dt class="col-sm-4"><?= __('Registration Deadline') ?></dt>
                    <dd class="col-sm-8"><?= h($day($proposal['deadline'])) ?>
                        <span class="text-muted small"><?= __('the host’s, as it was when the file was made') ?></span></dd>
                    <?php if ($documentName !== null): ?>
                    <dt class="col-sm-4"><?= __('Document') ?></dt>
                    <dd class="col-sm-8"><?= h($documentName) ?></dd>
                    <?php endif; ?>
                    <?php if ($ignored): ?>
                    <dt class="col-sm-4"><?= __('Left out') ?></dt>
                    <dd class="col-sm-8 small text-muted"><?= h(implode(', ', $ignored)) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>

        <div class="card">
            <div class="card-header fw-semibold"><?= __('Which meet is it?') ?></div>
            <div class="card-body">
                <p class="small">
                    <?php if ($candidates): ?>
                        <?= __('These meets are on or next to the file’s dates, the likeliest first. Two meets on one weekend do happen, so check it is the same meet. Its events are added and corrected from the file; an event a swimmer has entered keeps its swim.') ?>
                    <?php else: ?>
                        <?= __('No meet here is on or next to the file’s dates.') ?>
                    <?php endif; ?>
                </p>
                <?= $this->Form->create(null, ['url' => ['action' => 'match', $token]]) ?>
                <?= $this->Form->control('meet', [
                    'type' => 'radio',
                    'label' => false,
                    'options' => $options,
                    'value' => $chosen,
                    'escape' => false,
                ]) ?>
                <div id="new-meet-options" class="ms-4 mb-3">
                    <?= $this->Form->control('publish', [
                        'type' => 'checkbox',
                        'label' => __('Publish it, so members can register for it themselves'),
                    ]) ?>
                </div>
                <?= $this->Form->button(__('Use this meet'), ['class' => 'btn btn-primary']) ?>
                <?= $this->Html->link(__('Cancel'), ['action' => 'start'], ['class' => 'btn btn-link']) ?>
                <?= $this->Form->end() ?>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var box = document.getElementById('new-meet-options');
    function sync() {
        var picked = document.querySelector('input[name="meet"]:checked');
        box.classList.toggle('d-none', !picked || picked.value !== 'new');
    }
    document.querySelectorAll('input[name="meet"]').forEach(function (r) { r.addEventListener('change', sync); });
    sync();
})();
</script>
