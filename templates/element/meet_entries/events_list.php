<?php
/**
 * What a swimmer is entered in, session by session, from EnteredEvents.
 *
 * @var \App\View\AppView $this
 * @var list<array{session: string, when: string, entries: list<array{code: string, label: string, time: string}>}> $sessions
 */
?>
<?php foreach ($sessions as $session): ?>
<table class="table table-sm mb-3 bg-transparent">
    <caption class="caption-top pt-0 pb-1 text-body">
        <span class="fw-semibold"><?= h($session['session']) ?></span>
        <?php if ($session['when'] !== ''): ?>
        <small class="text-muted ms-1"><?= h($session['when']) ?></small>
        <?php endif; ?>
    </caption>
    <thead class="visually-hidden">
        <tr>
            <th scope="col"><?= __('No.') ?></th>
            <th scope="col"><?= __('Swim event') ?></th>
            <th scope="col"><?= __('Seed time') ?></th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($session['entries'] as $entry): ?>
        <tr>
            <td class="text-muted" style="width: 3.5rem"><?= h($entry['code']) ?></td>
            <td><?= h($entry['label']) ?></td>
            <td class="text-end font-monospace"><?= h($entry['time']) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endforeach; ?>
