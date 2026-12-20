<?php
/**
 * Meets falling inside the season's governing body year.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var \Cake\Collection\CollectionInterface $meets
 * @var object|null $year   Governing body year, when the season has one.
 * @var object $from
 * @var object $to
 * @var array  $counts      ['swimmers' => [id => n], 'volunteers' => [id => n]]
 */

use App\Lib\LocalDate;

$this->assign('title', __('Meets') . ' — ' . hd($season->name));
$base = '/admin/season/season-manager';

$today = \Cake\I18n\Date::now()->format('Y-m-d');
$d = fn($v) => LocalDate::day($v) ?: '—';
?>
<?= $this->element('season_manager_nav', ['season' => $season, 'activeSection' => 'meets']) ?>

<div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
    <p class="text-muted small mb-0">
        <?php if ($year): ?>
            <?= __('Meets between {0} and {1}, the {2} season.',
                h($d($from)), h($d($to)), '<strong>' . hd($year->year_label ?? '') . '</strong>') ?>
            <br>
            <?= __('This runs past the end of the club season on purpose — summer meets still belong to it.') ?>
        <?php elseif ($from && $to): ?>
            <?= __('Meets between {0} and {1}.', h($d($from)), h($d($to))) ?>
            <br>
            <?= __('This season has no governing body year recorded, so its own dates are used. Meets after the season ends will not appear here until one is set.') ?>
        <?php else: ?>
            <?= __('This season has neither a governing body year nor dates, so there is no window to list meets in. They can still be managed under Meets in the admin menu.') ?>
        <?php endif; ?>
    </p>
    <?= $this->Html->link(
        '<i class="bi bi-plus-lg"></i> ' . __('New Meet'),
        $this->Back->from('/admin/meet/meets/wizard/1'),
        ['class' => 'btn btn-primary btn-sm', 'escapeTitle' => false]
    ) ?>
</div>

<div class="card">
    <div class="card-body p-0">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Date') ?></th>
                    <th><?= __('Meet') ?></th>
                    <th><?= __('Where') ?></th>
                    <th class="text-center"><?= __('Hosting') ?></th>
                    <th class="text-center"><?= __('Registered') ?></th>
                    <th class="text-end"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php if ($meets->isEmpty()): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">
                    <?= __('No meets in this window yet.') ?>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($meets as $meet):
                $isPast = $meet->start_datetime && $meet->start_datetime->format('Y-m-d') < $today;
                $sw = $counts['swimmers'][$meet->id]   ?? 0;
                $vo = $counts['volunteers'][$meet->id] ?? 0;
            ?>
            <tr<?= $isPast ? ' class="text-muted"' : '' ?>>
                <td class="text-nowrap"><?= h($d($meet->start_datetime)) ?></td>
                <td class="fw-semibold"><?= hd($meet->name ?? '—') ?></td>
                <td class="small text-muted"><?= hd($meet->place->name ?? '—') ?></td>
                <td class="text-center">
                    <?php if ($meet->is_externally_hosted): ?>
                        <span class="badge text-bg-light border"><?= __('External') ?></span>
                    <?php else: ?>
                        <span class="badge text-bg-primary"><?= __('Hosted by us') ?></span>
                    <?php endif; ?>
                    <?php if (!$meet->is_published): ?>
                        <span class="badge text-bg-warning"><?= __('Draft') ?></span>
                    <?php endif; ?>
                </td>
                <td class="text-center small">
                    <?php if ($sw || $vo): ?>
                        <span class="badge text-bg-secondary" title="<?= h(__('Swimmers')) ?>"><i class="bi bi-person-fill me-1"></i><?= $sw ?></span>
                        <span class="badge text-bg-secondary" title="<?= h(__('Volunteers')) ?>"><i class="bi bi-people me-1"></i><?= $vo ?></span>
                    <?php else: ?>
                        <span class="text-muted">—</span>
                    <?php endif; ?>
                </td>
                <td class="text-end text-nowrap">
                    <?php if ($meet->isManaged()): ?>
                    <?= $this->Html->link('<i class="bi bi-sliders"></i>', '/admin/meet/meets/manage/' . $meet->id,
                        ['class' => 'btn btn-sm btn-outline-info', 'escapeTitle' => false, 'title' => __('Manage')]) ?>
                    <?php endif; ?>
                    <?= $this->Html->link('<i class="bi bi-eye"></i>', $this->Back->from('/admin/meet/meets/view/' . $meet->id),
                        ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('View')]) ?>
                    <?= $this->Html->link('<i class="bi bi-pencil"></i>',
                        $this->Back->from('/admin/meet/meets/edit-wizard/' . $meet->id . '/1'),
                        ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Edit')]) ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
