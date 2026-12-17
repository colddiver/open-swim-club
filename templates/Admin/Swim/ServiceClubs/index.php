<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SwimServiceClub[] $serviceClubs
 * @var array<string, array{n: int, eligible: int}> $counts
 * @var array<string, mixed> $availableServices
 */
$this->assign('title', __('Swim Time Services'));
?>
<?= $this->element('swim_services/nav', ['active' => 'clubs']) ?>
<?php
?>
<div class="d-flex justify-content-between align-items-start mb-3 gap-3">
    <p class="text-muted small mb-0" style="max-width: 60ch">
        <?= __('Imported times carry the club code the swimmer represented at that meet. A code marked as ours counts towards club records; anything else is still imported and still counts towards the swimmer\'s personal bests, but is left off the records board.') ?>
    </p>
    <div class="d-flex gap-2 flex-shrink-0">
        <?= $this->Form->postLink(
            '<i class="bi bi-arrow-repeat"></i> ' . __('Recompute'),
            '/admin/swim/service-clubs/recompute',
            ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false,
             'title' => __('Re-apply this list to existing times')]
        ) ?>
        <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('Add Club'),
            '/admin/swim/service-clubs/add',
            ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
    </div>
</div>

<?php if (empty($serviceClubs)): ?>
<div class="alert alert-warning">
    <?= __('No club is recorded yet, so every imported time counts towards club records. Add your club\'s code to change that.') ?>
</div>
<?php else: ?>
<div class="card"><div class="card-body p-0">
    <table class="table table-hover mb-0 align-middle">
        <thead>
            <tr>
                <th><?= __('Code') ?></th>
                <th><?= __('Club') ?></th>
                <th><?= __('Service') ?></th>
                <th class="text-center"><?= __('Counts for records') ?></th>
                <th class="text-end"><?= __('Times on file') ?></th>
                <th class="text-end"><?= __('Actions') ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($serviceClubs as $club): ?>
            <?php $stat = $counts[strtoupper((string)$club->club_code)] ?? null; ?>
            <tr>
                <td class="font-monospace fw-semibold"><?= hd($club->club_code) ?></td>
                <td>
                    <?= hd($club->club_name ?: '—') ?>
                    <?php if ($club->external_club_id): ?>
                        <span class="text-muted small">(<?= __('id {0}', hd($club->external_club_id)) ?>)</span>
                    <?php endif; ?>
                </td>
                <td class="small text-muted"><?= hd($club->service_identifier) ?></td>
                <td class="text-center">
                    <?php if ($club->is_own_club): ?>
                        <span class="badge text-bg-success"><?= __('Ours') ?></span>
                    <?php else: ?>
                        <span class="badge text-bg-secondary"><?= __('Another club') ?></span>
                    <?php endif; ?>
                </td>
                <td class="text-end small">
                    <?php if ($stat === null): ?>
                        <span class="text-muted">—</span>
                    <?php else: ?>
                        <?= $this->Number->format($stat['n']) ?>
                    <?php endif; ?>
                </td>
                <td class="text-end">
                    <?= $this->Html->link('<i class="bi bi-pencil"></i>',
                        '/admin/swim/service-clubs/edit/' . $club->id,
                        ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false, 'title' => __('Edit')]) ?>
                    <?= $this->Form->postLink('<i class="bi bi-trash"></i>',
                        '/admin/swim/service-clubs/delete/' . $club->id,
                        ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false,
                         'confirm' => __('Remove this club? Times under this code will be re-checked against the remaining list.'),
                         'title' => __('Remove')]) ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div></div>
<?php endif; ?>

<?php
// Codes seen on imported times that are not recorded above — the practical way to
// notice a club code the club has used but never declared.
$known = [];
foreach ($serviceClubs as $club) {
    $known[strtoupper((string)$club->club_code)] = true;
}
$unknown = array_diff_key($counts, $known);
unset($unknown['(none)']);
?>
<?php if (!empty($unknown)): ?>
<div class="card mt-4">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= __('Codes on imported times but not listed above') ?></span>
    </div>
    <div class="card-body">
        <p class="small text-muted">
            <?= __('These are treated as another club. Add one only if the club has competed under it.') ?>
        </p>
        <div class="d-flex flex-wrap gap-2">
            <?php foreach ($unknown as $code => $stat): ?>
                <span class="badge text-bg-light border font-monospace">
                    <?= hd($code) ?> · <?= $this->Number->format($stat['n']) ?>
                </span>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>
