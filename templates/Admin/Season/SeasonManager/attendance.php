<?php
/**
 * Season Manager — Attendance vs package allowance.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var array $rows  [{name, package, weekly_limit, total_limit, avg_per_week, total_attended, eval}]
 */
$this->assign('title', __('Attendance — {0}', h($season->name ?? '')));
$fmt = fn($v) => $v === null ? '∞' : rtrim(rtrim(number_format((float)$v, 2), '0'), '.');
?>
<?= $this->element('season_manager_nav', ['season' => $season, 'activeSection' => 'attendance']) ?>

<p class="text-muted small">
    <?= __('Each swimmer\'s attendance measured against the practices included in their package. Average weekly attendance is prorated over the weeks elapsed so far.') ?>
</p>
<div class="d-flex flex-wrap gap-3 small text-muted mb-2">
    <span><span class="badge text-bg-warning">&nbsp;</span> <?= __('Over weekly allowance') ?></span>
    <span><span class="badge text-bg-danger">&nbsp;</span> <?= __('Over total allowance') ?></span>
</div>

<div class="card">
    <div class="card-body p-0">
        <table class="table table-hover table-sm mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th><?= __('Name') ?></th>
                    <th><?= __('Package') ?></th>
                    <th class="text-end"><?= __('Avg / week') ?></th>
                    <th class="text-end"><?= __('Weekly limit') ?></th>
                    <th class="text-end"><?= __('Total attended') ?></th>
                    <th class="text-end"><?= __('Total limit') ?></th>
                    <th class="text-end"><?= __('Practices left') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4"><?= __('No registered swimmers yet.') ?></td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $r): $e = $r['eval']; ?>
                <tr>
                    <td><?= hd($r['name']) ?></td>
                    <td><?= hd($r['package']) ?></td>
                    <td class="text-end<?= $e['over_weekly'] ? ' table-warning fw-semibold' : '' ?>">
                        <?= $fmt($r['avg_per_week']) ?>
                        <?php if ($e['over_weekly']): ?><i class="bi bi-exclamation-triangle-fill text-warning ms-1" title="<?= __('Exceeds weekly allowance') ?>"></i><?php endif; ?>
                    </td>
                    <td class="text-end text-muted"><?= $fmt($r['weekly_limit']) ?></td>
                    <td class="text-end<?= $e['over_total'] ? ' table-danger fw-semibold' : '' ?>">
                        <?= (int)$r['total_attended'] ?>
                        <?php if ($e['over_total']): ?><i class="bi bi-exclamation-octagon-fill text-danger ms-1" title="<?= __('Exceeds total allowance') ?>"></i><?php endif; ?>
                    </td>
                    <td class="text-end text-muted"><?= $fmt($r['total_limit']) ?></td>
                    <td class="text-end">
                        <?php if ($e['left'] === null): ?>
                        <span class="text-muted"><?= __('Unlimited') ?></span>
                        <?php else: ?>
                        <span class="badge <?= $r['total_attended'] >= $r['total_limit'] ? 'text-bg-danger' : 'text-bg-success' ?>"><?= $fmt($e['left']) ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
