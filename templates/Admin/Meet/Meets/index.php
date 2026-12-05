<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet[]|\Cake\Collection\CollectionInterface $meets
 * @var array $entryCounts   meet_id => int
 * @var array $swimmerCounts meet_id => int
 * @var int $meetsWithoutPlace
 */
$this->assign('title', __('Meets'));
$fields = [
    'name'                  => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'start_datetime'        => ['label' => __('Start Date'), 'escape' => false, 'sortable' => true,
        'format' => fn($meet) => $meet->start_datetime ? h($meet->start_datetime->format('Y-m-d')) : '—'],
    'place.name'         => ['label' => __('Place'), 'sortable' => false],
    'place_type.name'    => ['label' => __('Type'), 'sortable' => false, 'escape' => false,
        'format' => function($meet) {
            if (empty($meet->place_type)) return '—';
            $icon = $meet->place_type->id == 2 ? 'bi-tsunami' : 'bi-water';
            return '<span class="badge text-bg-secondary"><i class="bi ' . $icon . ' me-1"></i>' . h($meet->place_type->name) . '</span>';
        }],
    'is_published'          => ['label' => __('Published'), 'bool' => true],
    '_entries'              => ['label' => __('Entries'), 'sortable' => false, 'escape' => false,
        'format' => function($meet) use ($entryCounts) {
            $cnt = $entryCounts[$meet->id] ?? 0;
            return $cnt > 0 ? '<span class="badge text-bg-primary">' . $cnt . '</span>' : '<span class="text-muted">—</span>';
        }],
    '_swimmers'             => ['label' => __('Swimmers'), 'sortable' => false, 'escape' => false,
        'format' => function($meet) use ($swimmerCounts) {
            $cnt = $swimmerCounts[$meet->id] ?? 0;
            return $cnt > 0 ? '<span class="badge text-bg-secondary">' . $cnt . '</span>' : '<span class="text-muted">—</span>';
        }],
];
?>
<?php // Nearly every meet here arrived by import, and an import carries results, not venues. A
      // club can therefore sit on ninety meets with no pool against them and never be told, because
      // the gap only shows one meet at a time. ?>
<?php if (($meetsWithoutPlace ?? 0) > 0): ?>
<div class="alert alert-warning d-flex flex-wrap gap-2 justify-content-between align-items-center">
    <span>
        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
        <?= __n(
            'One meet has no pool against it.',
            '{0} meets have no pool against them.',
            $meetsWithoutPlace,
            $meetsWithoutPlace,
        ) ?>
    </span>
    <?= $this->Html->link(
        __('Set them in one go'),
        ['action' => 'assignPlaces'],
        ['class' => 'btn btn-sm btn-warning'],
    ) ?>
</div>
<?php endif; ?>
<div class="d-flex justify-content-end gap-2 mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-water"></i> ' . __('Set pools in bulk'),
        ['action' => 'assignPlaces'],
        ['class' => 'btn btn-outline-secondary', 'escape' => false],
    ) ?>
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Meet'), '/admin/meet/meets/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('Meets', $fields, $meets, [
            'paginate'         => true,
            'search'           => 'name',
            'adminPrefix'      => true,
            'actions'          => ['results', 'manage', 'view', 'edit', 'delete'],
            'actionConditions' => [
                'manage' => fn($meet) => !$meet->is_externally_hosted || $meet->has_club_registration,
            ],
            'actionUrls'       => [
                'results' => '/meets/results/{id}',
            ],
        ]) ?>
    </div>
</div>
