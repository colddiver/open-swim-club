<?php
/**
 * The row under a swimmer's that lists their events, closed until `events_toggle` opens it.
 *
 * @var \App\View\AppView $this
 * @var string $id As given to events_toggle.
 * @var int $columns How many columns the table has.
 * @var list<array{byClub: bool, sessions: list<array{session: string, when: string, entries: list<array{code: string, label: string, time: string}>}>}> $lists
 */
if ($lists === []) {
    return;
}
?>
<tr id="events-<?= h($id) ?>" class="js-events-row" hidden>
    <td colspan="<?= (int)$columns ?>" class="bg-body-tertiary px-4 py-3">
        <?php foreach ($lists as $list): ?>
        <?php if (count($lists) > 1): ?>
        <p class="small fw-semibold mb-1"><?= $list['byClub'] ? __('Entered by the club') : __('Entered by themselves') ?></p>
        <?php endif; ?>
        <?= $this->element('meet_entries/events_list', ['sessions' => $list['sessions']]) ?>
        <?php endforeach; ?>
    </td>
</tr>
