<?php
/**
 * Tabs across the swim-time service screens, left to right in the order they are used:
 * turn a service on, say which club is ours, find our swimmers, fetch their times, then
 * deal with what members submitted themselves.
 *
 * The screens stay separate controllers — they have little in common beyond the
 * workflow — and this element is what makes them read as one view. Per-meet importing is
 * deliberately absent: it belongs to a meet, and lives on the meet's own tabs.
 *
 * Counts are read here rather than threaded through four controllers, because they are
 * two indexed counts and they exist for this element alone.
 *
 * @var \App\View\AppView $this
 * @var string $active  services | clubs | swimmers | times | queue
 */
use Cake\ORM\TableRegistry;

$linked  = 0;
$pending = 0;
try {
    $linked  = TableRegistry::getTableLocator()->get('UserSwimServices')->find()->count();
    $pending = TableRegistry::getTableLocator()->get('UserImportSessions')->find()
        ->where(['status' => 'pending_review'])->count();
} catch (\Throwable) {
    // A half-migrated database should not break the navigation.
}

$tabs = [
    'services' => ['url' => '/admin/swim/services',      'icon' => 'bi-toggles',
                   'label' => __('Services'),     'badge' => null],
    'clubs'    => ['url' => '/admin/swim/service-clubs', 'icon' => 'bi-award',
                   'label' => __('Club Codes'),   'badge' => null],
    'swimmers' => ['url' => '/admin/swim/swimmers',      'icon' => 'bi-person-lines-fill',
                   'label' => __('Swimmers'),     'badge' => $linked ?: null],
    'times'    => ['url' => '/admin/swim/import-review?view=swimmers', 'icon' => 'bi-clock-history',
                   'label' => __('Fetch Times'),  'badge' => null],
    'queue'    => ['url' => '/admin/swim/import-review?view=queue',    'icon' => 'bi-inbox',
                   'label' => __('Review Queue'), 'badge' => $pending ?: null,
                   'badge_class' => 'bg-warning text-dark'],
];
?>
<ul class="nav nav-tabs mb-4 flex-nowrap overflow-auto" role="tablist">
<?php foreach ($tabs as $key => $tab): ?>
    <li class="nav-item">
        <a class="nav-link text-nowrap<?= $active === $key ? ' active' : '' ?>"
           href="<?= $this->Url->build($tab['url']) ?>"
           <?= $active === $key ? 'aria-current="page"' : '' ?>>
            <i class="bi <?= h($tab['icon']) ?> me-1" aria-hidden="true"></i><?= $tab['label'] ?>
            <?php if (!empty($tab['badge'])): ?>
                <span class="badge <?= h($tab['badge_class'] ?? 'bg-secondary') ?> ms-1"><?= (int)$tab['badge'] ?></span>
            <?php endif; ?>
        </a>
    </li>
<?php endforeach; ?>
</ul>
