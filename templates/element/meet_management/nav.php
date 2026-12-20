<?php
/**
 * Meet Management navigation tabs.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var string $active  One of: manage, registrations, store_orders, volunteers,
 *                               psych_sheet, heat_sheet, relay_management, times,
 *                               finances, entry_files
 *
 * The meet entity should be loaded with PlaceTypes contained for the heat_sheet
 * tab to show the correct disabled state on non-pool meets.
 */
$isPool = (int)($meet->place_type_id ?? 0) === 1;
$base   = '/admin/meet/meets';
$tabs   = [
    'manage'           => ['icon' => 'bi-house',             'label' => __('Overview'),          'url' => 'manage'],
    'registrations'    => ['icon' => 'bi-person-lines-fill', 'label' => __('Registrations'),     'url' => 'registrations'],
    'relay_management' => ['icon' => 'bi-people-fill',       'label' => __('Relays'),            'url' => 'relay-management'],
    'store_orders'     => ['icon' => 'bi-bag',               'label' => __('Store Orders'),      'url' => 'store-orders'],
    'volunteers'       => ['icon' => 'bi-people',            'label' => __('Volunteers'),         'url' => 'volunteers'],
    'finances'         => ['icon' => 'bi-cash-stack',        'label' => __('Finances'),          'url' => 'finances'],
    'psych_sheet'      => ['icon' => 'bi-journal-text',      'label' => __('Psych Sheet'),       'url' => 'psych-sheet'],
    'heat_sheet'       => ['icon' => 'bi-fire',              'label' => __('Heat Sheet'),        'url' => 'heat-sheet'],
    'times'            => ['icon' => 'bi-stopwatch',         'label' => __('Times'),             'url' => 'times'],
    'entry_files'      => ['icon' => 'bi-file-earmark-arrow-up', 'label' => __('Entry Files'),   'url' => 'entry-files/index',
                           'base' => '/admin/meet'],
    // Lives under the Swim prefix because it talks to the external services, but it
    // belongs to this meet, so it appears here rather than in a separate menu.
    'import'           => ['icon' => 'bi-cloud-arrow-down',  'label' => __('Import Results'),
                           'url' => 'meet-import', 'base' => '/admin/swim'],
];
// For a meet another club hosts, the manager is for the club's entries and the file that sends them.
// Its finances, times and results are reached from the meet's page, and lead only to each other.
if ($meet->is_externally_hosted) {
    $apart = ['finances', 'times', 'import'];
    $tabs = array_intersect_key($tabs, array_flip(
        in_array($active, $apart, true) ? $apart : ['manage', 'registrations', 'relay_management', 'entry_files'],
    ));
}
?>
<div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
    <div>
        <h5 class="mb-0 fw-semibold">
            <a href="<?= h("{$base}/view/{$meet->id}") ?>" class="text-decoration-none text-secondary me-1">
                <i class="bi bi-arrow-left-short"></i>
            </a>
            <?= hd($meet->name ?? '') ?>
        </h5>
        <small class="text-muted">
            <?= h($meet->start_datetime?->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE]) ?? '') ?>
            <?php if ($meet->end_datetime): ?>
                – <?= h($meet->end_datetime->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE])) ?>
            <?php endif; ?>
        </small>
    </div>
</div>
<?= $this->element('meet_management/test_meet_notice', ['meet' => $meet]) ?>

<ul class="nav nav-tabs mb-4 flex-nowrap overflow-auto">
<?php foreach ($tabs as $key => $tab):
    $isDisabled = ($key === 'heat_sheet' && !$isPool);
    $linkClass  = 'nav-link text-nowrap'
        . ($active === $key   ? ' active'           : '')
        . ($isDisabled        ? ' disabled text-muted' : '');
?>
    <li class="nav-item">
        <a class="<?= $linkClass ?>"
           href="<?= $isDisabled ? '#' : h(($tab['base'] ?? $base) . "/{$tab['url']}/{$meet->id}") ?>"
           <?= $isDisabled ? 'title="' . h(__('Only available for Pool meets')) . '" aria-disabled="true"' : '' ?>>
            <i class="bi <?= h($tab['icon']) ?> me-1"></i><?= $tab['label'] ?>
            <?php if ($isDisabled): ?>
            <i class="bi bi-lock ms-1 small"></i>
            <?php endif; ?>
        </a>
    </li>
<?php endforeach; ?>
</ul>
