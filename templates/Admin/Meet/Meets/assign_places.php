<?php
/**
 * Put one pool against many meets at once.
 *
 * Meets repeat. The same invitational is held at the same pool every year, so a venue missing from
 * one is missing from ten with nearly the same name — and nearly every meet here arrived by import,
 * which carries results and not venues. Opening them one at a time to type the same answer is the
 * work this screen exists to remove.
 *
 * The pool picker is the one the wizards use, so a pool nobody has recorded yet can be created here
 * without losing the search or the ticks.
 *
 * @var \App\View\AppView $this
 * @var list<\App\Model\Entity\Meet> $meets
 * @var int $limit          How many rows one search will show.
 * @var int $missingCount   Meets with no pool at all, whatever this search found.
 * @var string $search
 * @var string $scope       `missing` or `all`.
 * @var array $placeTypes
 * @var array $swimCourses
 */
$this->assign('title', __('Set the pool on several meets'));
$capped = count($meets) > $limit;
$rows = $capped ? array_slice($meets, 0, $limit) : $meets;
?>
<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0"><?= __('Set the pool on several meets') ?></h1>
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left me-1"></i>' . __('Back to meets'),
        ['action' => 'index'],
        ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false],
    ) ?>
</div>

<?php if ($missingCount > 0): ?>
    <p class="text-muted">
        <?= __n(
            'One meet still has no pool against it.',
            '{0} meets still have no pool against them.',
            $missingCount,
            $missingCount,
        ) ?>
    </p>
<?php endif; ?>

<?php // The search is its own form: a GET that reloads the list. The assign form is below it,
      // because a form inside a form is discarded by the browser without a word. ?>
<form method="get" class="card mb-3">
    <div class="card-body d-flex flex-wrap gap-2 align-items-end">
        <div class="flex-grow-1" style="min-width:16rem;">
            <?= $this->Form->control('q', [
                'type' => 'text',
                'label' => __('Find meets whose name contains'),
                'value' => $search,
                'id' => 'meet-search',
                'placeholder' => __('for example: Invitational'),
                'autocomplete' => 'off',
            ]) ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="meet-scope"><?= __('Show') ?></label>
            <select class="form-select" id="meet-scope" name="scope">
                <option value="missing"<?= $scope === 'missing' ? ' selected' : '' ?>><?= __('Only meets with no pool') ?></option>
                <option value="all"<?= $scope === 'all' ? ' selected' : '' ?>><?= __('All meets') ?></option>
            </select>
        </div>
        <div>
            <button type="submit" class="btn btn-primary mb-3"><i class="bi bi-search me-1"></i><?= __('Search') ?></button>
        </div>
    </div>
</form>

<?php if (!$rows): ?>
    <div class="card"><div class="card-body text-center text-muted py-4">
        <?= $search !== ''
            ? __('No meets match that.')
            : __('Every meet has a pool against it.') ?>
    </div></div>
<?php else: ?>
<?= $this->Form->create(null, ['url' => ['action' => 'assignPlaces'], 'id' => 'assign-form']) ?>
<?= $this->Form->hidden('q', ['value' => $search]) ?>
<?= $this->Form->hidden('scope', ['value' => $scope]) ?>

<div class="card mb-3">
    <div class="card-body">
        <label class="form-label" for="pp-search"><?= __('Pool to set on the ticked meets') ?></label>
        <?php // Same widget and same modal as the meet and season wizards. ?>
        <div class="place-picker-widget position-relative" id="bulk-place-picker">
            <div class="input-group">
                <input type="text" class="form-control pp-search" id="pp-search"
                       placeholder="<?= h(__('Pool name, town, province, or street…')) ?>" autocomplete="off">
                <button class="btn btn-outline-secondary pp-new-btn" type="button">
                    <i class="bi bi-plus-lg me-1"></i><?= __('New pool') ?>
                </button>
            </div>
            <ul class="list-group position-absolute w-100 shadow pp-suggestions"
                style="display:none; z-index:1000; max-height:16rem; overflow-y:auto;"></ul>
            <input type="hidden" name="place_id" class="pp-id" id="pp-id" value="">
        </div>
        <div class="form-text">
            <?= __('Searches the name and the address, so “Halifax” finds every pool there and a street name finds the one on it.') ?>
            <?= __('Pick one that exists, or create it here — the search and your ticks are kept either way.') ?>
        </div>

        <div class="mt-3 d-flex flex-wrap gap-2 align-items-center">
            <button type="submit" class="btn btn-primary" id="assign-btn" disabled>
                <i class="bi bi-check2-square me-1"></i><?= __('Set this pool on the ticked meets') ?>
            </button>
            <span class="text-muted small" id="assign-count"></span>
        </div>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <caption class="visually-hidden"><?= __('Meets matching the search') ?></caption>
            <thead>
                <tr>
                    <th scope="col" style="width:2.5rem;">
                        <input type="checkbox" class="form-check-input" id="tick-all"
                               aria-label="<?= h(__('Tick every meet shown')) ?>">
                    </th>
                    <th scope="col"><?= __('Meet') ?></th>
                    <th scope="col"><?= __('Starts') ?></th>
                    <th scope="col"><?= __('Pool now') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $meet): ?>
                <tr>
                    <td>
                        <input type="checkbox" class="form-check-input meet-tick" name="meet_ids[]"
                               value="<?= (int)$meet->id ?>" id="meet-<?= (int)$meet->id ?>"
                               aria-label="<?= h(__('Include {0}', $meet->name)) ?>">
                    </td>
                    <td>
                        <label class="mb-0" for="meet-<?= (int)$meet->id ?>"><?= h($meet->name) ?></label>
                    </td>
                    <td class="text-muted small">
                        <?= $meet->start_datetime
                            ? h($meet->start_datetime->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE]))
                            : '—' ?>
                    </td>
                    <td class="small">
                        <?= $meet->place
                            ? h($meet->place->name)
                            : '<span class="badge text-bg-warning">' . h(__('None')) . '</span>' ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($capped): ?>
        <div class="card-footer text-muted small">
            <?= __('Showing the first {0}. Narrow the search to see the rest — a selection you cannot see is not one you should act on.', $limit) ?>
        </div>
    <?php endif; ?>
</div>
<?= $this->Form->end() ?>
<?php endif; ?>

<?= $this->element('place_quick_add_modal', ['placeTypes' => $placeTypes, 'swimCourses' => $swimCourses]) ?>
<script>
(function () {
    'use strict';
    var picker = document.getElementById('bulk-place-picker');
    if (!picker) { return; }
    window.PlacePicker.init(picker);

    var ticks   = Array.prototype.slice.call(document.querySelectorAll('.meet-tick'));
    var tickAll = document.getElementById('tick-all');
    var button  = document.getElementById('assign-btn');
    var count   = document.getElementById('assign-count');

    // Whole sentences with a placeholder, so the French reads as French rather than as words
    // glued together in English order.
    var ONE  = <?= json_encode(__('One meet ticked.')) ?>;
    var MANY = <?= json_encode(__('{0} meets ticked.')) ?>;

    // Both halves gate the button now. The picker announces `place:selected` whenever a pool is
    // chosen, however it was chosen -- picked from the list or created in the modal -- and clears
    // its hidden id when the search box is emptied, so there is a real event to listen to rather
    // than a value to poll. The server still refuses a submission with no pool: that answer has to
    // be right whatever the browser did.
    var placeId = document.getElementById('pp-id');

    function refresh() {
        var n = ticks.filter(function (t) { return t.checked; }).length;
        button.disabled = (n === 0 || !placeId.value);
        count.textContent = n === 0 ? '' : (n === 1 ? ONE : MANY.replace('{0}', String(n)));
        if (tickAll) {
            tickAll.checked = (n > 0 && n === ticks.length);
            tickAll.indeterminate = (n > 0 && n < ticks.length);
        }
    }

    ticks.forEach(function (t) { t.addEventListener('change', refresh); });
    if (tickAll) {
        tickAll.addEventListener('change', function () {
            ticks.forEach(function (t) { t.checked = tickAll.checked; });
            refresh();
        });
    }

    picker.addEventListener('place:selected', refresh);
    picker.querySelector('.pp-search').addEventListener('input', function () {
        // The picker empties its own id on an empty box; give the button a chance to follow.
        setTimeout(refresh, 0);
    });

    refresh();
})();
</script>
