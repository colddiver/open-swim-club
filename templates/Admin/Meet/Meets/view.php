<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 */
$this->assign('title', hd($meet->name ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/meets', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?php if (!$meet->is_externally_hosted || $meet->has_club_registration): ?>
        <?= $this->Html->link('<i class="bi bi-sliders"></i> ' . __('Manage Meet'), '/admin/meet/meets/manage/' . $meet->id, ['class' => 'btn btn-info text-white', 'escape' => false]) ?>
        <?php endif; ?>
        <?php // The public page refuses anything unpublished, so linking to it
              // regardless sent every meet on the site to "Meet not found or not
              // available" — none of the imported ones are published. ?>
        <?php if ($meet->is_published): ?>
        <?= $this->Html->link('<i class="bi bi-eye"></i> ' . __('Public View'), '/meets/view/' . $meet->id, ['class' => 'btn btn-outline-secondary', 'escape' => false, 'target' => '_blank']) ?>
        <?php else: ?>
        <button type="button" class="btn btn-outline-secondary" disabled
                title="<?= h(__('This meet is not published, so it has no public page. Publish it in the wizard to make one.')) ?>">
            <i class="bi bi-eye-slash"></i> <?= __('Not published') ?>
        </button>
        <?php endif; ?>
        <?= $this->Html->link('<i class="bi bi-list-check"></i> ' . __('Edit with Wizard'), '/admin/meet/meets/edit-wizard/' . $meet->id . '/1', ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/meet/meets/delete/' . $meet->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this meet?')]) ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Meet Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($meet->name ?? '') ?></dd>
                    <dt class="col-sm-5"><?= __('Type') ?></dt>
                    <dd class="col-sm-7">
                        <?php if (!empty($meet->place_type)): ?>
                        <span class="badge text-bg-secondary">
                            <?= $meet->place_type->id == 2
                                ? '<i class="bi bi-tsunami me-1"></i>'
                                : '<i class="bi bi-water me-1"></i>' ?>
                            <?= h($meet->place_type->name ?? '') ?>
                        </span>
                        <?php else: ?>—<?php endif; ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Course') ?></dt>
                    <dd class="col-sm-7">
                        <?= $meet->has('swim_course') && $meet->swim_course
                            ? $this->Html->link(hd($meet->swim_course->name), '/admin/swim/courses/view/' . $meet->swim_course->id, ['escape' => false])
                            : '—' ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Start Date/Time') ?></dt>
                    <dd class="col-sm-7"><?= h($meet->start_datetime?->format('Y-m-d H:i') ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('End Date/Time') ?></dt>
                    <dd class="col-sm-7"><?= h($meet->end_datetime?->format('Y-m-d H:i') ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Reg. Deadline') ?></dt>
                    <dd class="col-sm-7"><?= h($meet->registration_deadline?->format('Y-m-d H:i') ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Change Deadline') ?></dt>
                    <dd class="col-sm-7"><?= h($meet->registration_change_deadline?->format('Y-m-d H:i') ?? '—') ?></dd>
                    <?php if (!empty($externalIds)): ?>
                    <dt class="col-sm-5"><?= __('Imported from') ?></dt>
                    <dd class="col-sm-7">
                        <?php foreach ($externalIds as $x): ?>
                        <span class="badge text-bg-light border me-1">
                            <?= h(strtoupper($x->service_identifier)) ?>
                            <span class="font-monospace ms-1"><?= h($x->external_id) ?></span>
                        </span>
                        <?php endforeach; ?>
                    </dd>
                    <?php endif; ?>
                    <dt class="col-sm-5"><?= __('Published') ?></dt>
                    <dd class="col-sm-7">
                        <?= $meet->is_published
                            ? '<span class="badge text-bg-success">' . __('Yes') . '</span>'
                            : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?>
                    </dd>
                    <?php if (!empty($meet->meet_package_file) && !empty($meet->meet_package_dir)): ?>
                    <?php $pkgUrl = '/files/meets/meet_package_file/' . rawurlencode($meet->meet_package_dir) . '/' . rawurlencode($meet->meet_package_file) ?>
                    <dt class="col-sm-5"><?= __('Meet Package') ?></dt>
                    <dd class="col-sm-7">
                        <a href="<?= h($pkgUrl) ?>" target="_blank" rel="noopener noreferrer"
                           class="text-decoration-none">
                            <i class="bi bi-file-earmark-arrow-down me-1"></i><?= h($meet->meet_package_file) ?>
                        </a>
                    </dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>

    <?php
    // Prefer place location, fall back to meet's own location_id
    $mapLocation = $meet->place?->location ?? $meet->location ?? null;
    if ($mapLocation):
        $mapParts = array_filter([
            trim(($mapLocation->house_number ?? '') . ' ' . ($mapLocation->street ?? '')),
            $mapLocation->city         ?? null,
            $mapLocation->state        ?? null,
            $mapLocation->postal_code  ?? null,
            $mapLocation->country_name ?? null,
        ]);
        $mapAddress = !empty($mapParts) ? implode(', ', $mapParts) : ($mapLocation->label ?? null);
    ?>
    <div class="col-md-6">
        <div class="card h-100 overflow-hidden">
            <div class="card-header fw-semibold">
                <i class="bi bi-geo-alt me-1 text-primary"></i>
                <?php if (!empty($meet->place)): ?>
                    <?= $this->Html->link(hd($meet->place->name ?? ''), '/admin/places/view/' . $meet->place->id, ['escape' => false]) ?>
                <?php else: ?>
                    <?= __('Location') ?>
                <?php endif; ?>
            </div>
            <div style="flex:1 1 0;min-height:0;overflow:hidden">
                <?= $this->element('location_map', ['location' => $mapLocation, 'zoom' => 15, 'height' => '100%']) ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$meet->is_externally_hosted): ?>
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Fees') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-6"><?= __('Place Hourly Cost') ?></dt>
                    <dd class="col-sm-6"><?= $meet->place_hourly_cost !== null ? $this->Number->currency($meet->place_hourly_cost) : '—' ?></dd>
                    <dt class="col-sm-6"><?= __('Per-Meet Sanction Fee') ?></dt>
                    <dd class="col-sm-6"><?= $meet->per_meet_sanction_fee !== null ? $this->Number->currency($meet->per_meet_sanction_fee) : '—' ?></dd>
                    <dt class="col-sm-6"><?= __('Per-Swimmer Fee') ?></dt>
                    <dd class="col-sm-6"><?= $meet->per_swimmer_fee !== null ? $this->Number->currency($meet->per_swimmer_fee) : '—' ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($meet->description): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= html_entity_decode($meet->description ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="col-12">
        <?= $this->List->relatedPanel('Meet Sessions', [
            'name'       => ['label' => __('Name'), 'hd' => true, 'link' => true],
            'date'       => ['label' => __('Date')],
            'start_time' => ['label' => __('Start Time')],
            'end_time'   => ['label' => __('End Time')],
        ], $meet->meet_sessions, [
            'adminPrefix' => true,
            'addNew'      => true,
        ]) ?>
    </div>

    <?php if (!empty($meet->store_group_orders)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold d-flex align-items-center">
                <?= __('Store Group Orders') ?>
                <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Group Order'), '/admin/store/group-orders/add', ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'escape' => false]) ?>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Deadline') ?></th>
                            <th><?= __('Status') ?></th>
                            <th><?= __('Created') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($meet->store_group_orders as $go): ?>
                        <tr>
                            <td><?= h($go->deadline?->format('Y-m-d H:i') ?? '—') ?></td>
                            <td><?= h($go->store_order_status?->name ?? '—') ?></td>
                            <td><?= h($go->created?->format('Y-m-d') ?? '—') ?></td>
                            <td class="text-end">
                                <?= $this->Html->link('<i class="bi bi-eye"></i>', '/admin/store/group-orders/view/' . $go->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php /* ── Club results ─────────────────────────────────────────────────────
     Who swam and what they did. Grouped by event and ordered by time, because
     that is the shape a result sheet has and the order everyone reads it in.
   ───────────────────────────────────────────────────────────────────────── */ ?>
<?php
$fmtTime = function ($cs): string {
    $cs = (int)$cs;
    if ($cs <= 0) {
        return '—';
    }
    $mins = intdiv($cs, 6000);
    $secs = ($cs % 6000) / 100.0;

    return $mins > 0 ? sprintf('%d:%05.2f', $mins, $secs) : sprintf('%.2f', $secs);
};
?>
<div class="card mt-3">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold">
            <i class="bi bi-stopwatch me-1" aria-hidden="true"></i><?= __('Results') ?>
        </span>
        <?php if (!empty($resultSwimmers)): ?>
        <span class="badge text-bg-secondary ms-auto">
            <?= __n('{0} swimmer', '{0} swimmers', count($resultSwimmers), count($resultSwimmers)) ?>
        </span>
        <?php endif; ?>
    </div>

    <?php if (empty($resultsByEvent)): ?>
    <div class="card-body text-center text-muted py-4">
        <?= __('No times have been recorded for this meet.') ?>
    </div>
    <?php else: ?>
    <div class="card-body p-0">
        <table class="table table-sm align-middle mb-0">
            <tbody>
            <?php foreach ($resultsByEvent as $event): ?>
                <tr class="table-light">
                    <td colspan="4" class="py-1 px-3 fw-semibold">
                        <?= h($event['distance']) ?>m <?= h($event['stroke']) ?>
                        <?php if ($event['sub_name']): ?>
                        <span class="text-muted fw-normal small ms-1"><?= h($event['sub_name']) ?></span>
                        <?php endif; ?>
                        <span class="badge text-bg-secondary fw-normal ms-2"><?= count($event['entries']) ?></span>
                    </td>
                </tr>
                <?php foreach ($event['entries'] as $e): ?>
                <tr>
                    <td class="ps-4" style="width:44px">
                        <?php if (!empty($e['place'])): ?>
                        <span class="text-muted small"><?= (int)$e['place'] ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?= $this->Html->link(
                            h(trim($e['first_name'] . ' ' . $e['last_name'])),
                            '/admin/users/view/' . $e['user_id'],
                            ['escape' => false]
                        ) ?>
                        <?php // Shown only when they swam for somebody else — the club's
                              // own code on every row would be noise. ?>
                        <?php if (!$e['is_own_club'] && !empty($e['club_code'])): ?>
                        <span class="badge text-bg-light border ms-1"><?= h($e['club_code']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end font-monospace" style="width:110px"><?= h($fmtTime($e['time'])) ?></td>
                    <td class="text-end" style="width:70px">
                        <?php if (!empty($e['is_personal_best'])): ?>
                        <span class="badge text-bg-success" title="<?= h(__('Personal best')) ?>"><?= __('PB') ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
