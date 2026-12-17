<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\PlaceType[]|\Cake\Collection\CollectionInterface $placeTypes
 * @var \App\Model\Entity\Place[]|\Cake\Collection\CollectionInterface $places
 * @var \Cake\Collection\CollectionInterface $locations
 * @var array $placeCountByLocation  location_id → place count
 */
$this->assign('title', __('Place Manager'));
?>

<!-- ── Place Types ─────────────────────────────────────────────────────── -->
<div class="card mb-4">
    <div class="card-header fw-semibold d-flex align-items-center">
        <span><?= __('Place Types') ?></span>
        <?= $this->Html->link(
            '<i class="bi bi-plus-lg"></i> ' . __('New Type'),
            '/admin/place-types/add',
            ['class' => 'btn btn-primary btn-sm ms-auto', 'escapeTitle' => false]
        ) ?>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Name') ?></th>
                    <th class="text-end"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($placeTypes->toArray())): ?>
                <tr><td colspan="2" class="text-center text-muted py-3"><?= __('No place types defined.') ?></td></tr>
            <?php else: ?>
            <?php foreach ($placeTypes as $ft): ?>
                <tr>
                    <td>
                        <?php if ($ft->is_system_type): ?>
                        <span class="badge text-bg-secondary me-1" title="<?= h(__('Built-in type — cannot be deleted')) ?>"><?= __('System') ?></span>
                        <?php endif; ?>
                        <?= h($ft->name) ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?= $this->Html->link(
                            '<i class="bi bi-pencil"></i>',
                            '/admin/place-types/edit/' . $ft->id,
                            ['class' => 'btn btn-outline-primary btn-sm', 'escapeTitle' => false, 'title' => __('Edit')]
                        ) ?>
                        <?php if ($ft->is_system_type): ?>
                        <button type="button" class="btn btn-outline-danger btn-sm" disabled
                                title="<?= h(__('System type — cannot be deleted')) ?>">
                            <i class="bi bi-trash"></i>
                        </button>
                        <?php else: ?>
                        <?= $this->Form->postLink(
                            '<i class="bi bi-trash"></i>',
                            '/admin/place-types/delete/' . $ft->id,
                            [
                                'class'   => 'btn btn-outline-danger btn-sm',
                                'escapeTitle'  => false,
                                'title'   => __('Delete'),
                                'confirm' => __('Delete place type "{0}"? This cannot be undone.', $ft->name),
                            ]
                        ) ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ── Places ─────────────────────────────────────────────────────────── -->
<div class="card mb-4">
    <div class="card-header fw-semibold d-flex align-items-center">
        <span><?= __('Places') ?></span>
        <?= $this->Html->link(
            '<i class="bi bi-plus-lg"></i> ' . __('New Place'),
            '/admin/places/add',
            ['class' => 'btn btn-primary btn-sm ms-auto', 'escapeTitle' => false]
        ) ?>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Name') ?></th>
                    <th><?= __('Type') ?></th>
                    <th><?= __('Pool') ?></th>
                    <th><?= __('City') ?></th>
                    <th><?= __('Used for') ?></th>
                    <th class="text-end"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php if ($places->isEmpty()): ?>
                <tr><td colspan="6" class="text-center text-muted py-3"><?= __('No places yet.') ?></td></tr>
            <?php else: ?>
            <?php foreach ($places as $place): ?>
                <tr>
                    <td><?= h($place->name) ?></td>
                    <td><?= h($place->place_type->name ?? '—') ?></td>
                    <td>
                        <?php if ($place->pool_length): ?>
                            <?= h($place->pool_length) ?> <?= h($place->pool_length_unit === 'yd' ? __('yd') : __('m')) ?>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td><?= h($place->location->city ?? '—') ?></td>
                    <td class="text-nowrap">
                        <?php if ($place->is_used_for_season_practices): ?>
                            <span class="badge text-bg-primary"><?= __('Practices') ?></span>
                        <?php endif; ?>
                        <?php if ($place->is_used_for_club_events): ?>
                            <span class="badge text-bg-secondary"><?= __('Events') ?></span>
                        <?php endif; ?>
                        <?php if (!$place->is_used_for_season_practices && !$place->is_used_for_club_events): ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?= $this->Html->link(
                            '<i class="bi bi-eye"></i>',
                            '/admin/places/view/' . $place->id,
                            ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false, 'title' => __('View')]
                        ) ?>
                        <?= $this->Html->link(
                            '<i class="bi bi-pencil"></i>',
                            '/admin/places/edit/' . $place->id,
                            ['class' => 'btn btn-outline-primary btn-sm', 'escapeTitle' => false, 'title' => __('Edit')]
                        ) ?>
                        <?= $this->Form->postLink(
                            '<i class="bi bi-trash"></i>',
                            '/admin/places/delete/' . $place->id,
                            [
                                'class'   => 'btn btn-outline-danger btn-sm',
                                'escapeTitle'  => false,
                                'title'   => __('Delete'),
                                'confirm' => __('Delete place "{0}"? This cannot be undone.', $place->name),
                            ]
                        ) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ── Locations ─────────────────────────────────────────────────────────── -->
<div class="card mb-4">
    <div class="card-header fw-semibold">
        <?= __('Locations') ?>
        <small class="text-muted fw-normal ms-2"><?= __('Geocoded via HERE API — created automatically when an address is looked up.') ?></small>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Title') ?></th>
                    <th><?= __('City') ?></th>
                    <th><?= __('Type') ?></th>
                    <th><?= __('Used by') ?></th>
                    <th class="text-end"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php if ($locations->isEmpty()): ?>
                <tr><td colspan="5" class="text-center text-muted py-3"><?= __('No locations yet.') ?></td></tr>
            <?php else: ?>
            <?php foreach ($locations as $location): ?>
                <?php
                    $placeCount = (int)($placeCountByLocation[$location->id] ?? 0);
                    $usageText  = $placeCount
                        ? __n('{0} place', '{0} places', $placeCount, $placeCount)
                        : '<span class="text-muted">—</span>';
                ?>
                <tr>
                    <td><?= h($location->title) ?></td>
                    <td><?= h($location->city) ?></td>
                    <td><span class="badge text-bg-secondary"><?= h($location->result_type) ?></span></td>
                    <td><?= $usageText ?></td>
                    <td class="text-end text-nowrap">
                        <?= $this->Html->link(
                            '<i class="bi bi-eye"></i>',
                            '/admin/locations/view/' . $location->id,
                            ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false, 'title' => __('View')]
                        ) ?>
                        <?= $this->Html->link(
                            '<i class="bi bi-pencil"></i>',
                            '/admin/locations/edit/' . $location->id,
                            ['class' => 'btn btn-outline-primary btn-sm', 'escapeTitle' => false, 'title' => __('Edit')]
                        ) ?>
                        <?= $this->Form->postLink(
                            '<i class="bi bi-trash"></i>',
                            '/admin/locations/delete/' . $location->id,
                            [
                                'class'   => 'btn btn-outline-danger btn-sm',
                                'escapeTitle' => false,
                                'title'   => __('Delete'),
                                'confirm' => __('Delete location "{0}"? This cannot be undone.', $location->title),
                            ]
                        ) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
