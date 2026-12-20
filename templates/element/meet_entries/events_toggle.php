<?php
/**
 * How many events a swimmer is entered in, as a button that shows which: the list is in the row
 * `events_row` writes under this one, with the same id.
 *
 * @var \App\View\AppView $this
 * @var string $id What tells this swimmer's list from the others on the page.
 * @var int $count
 */
?>
<?php if ($count > 0): ?>
<button type="button" class="btn btn-sm btn-outline-secondary py-0 text-nowrap js-events-toggle"
        aria-expanded="false" aria-controls="events-<?= h($id) ?>">
    <?= __n('{0} event', '{0} events', $count, $count) ?><i class="bi bi-chevron-down ms-1" aria-hidden="true"></i>
</button>
<?php else: ?>
<span class="text-muted">—</span>
<?php endif; ?>
