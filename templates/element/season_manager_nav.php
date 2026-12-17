<?php
/**
 * Season Manager navigation tabs.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var string $activeSection  One of: manage, registrations, governing-body, news, packages, practices, attendance, meets, events, roles, awards, finances
 * @var string|null $navGovBodyName  The season's governing body, when it has one.
 */

use App\Lib\LocalDate;

$base = '/admin/season/season-manager';
$govBody = $navGovBodyName ?? null;
$nav = [
    'manage'        => ['icon' => 'bi-speedometer2',   'label' => __('Overview')],
    'registrations' => ['icon' => 'bi-people-fill',    'label' => __('Registrations')],
];
// Filing the season's swimmers follows on from registering them, so the tab sits next to the one
// it draws its list from. It carries the body's own name, and is absent when the season falls
// outside every governing-body year -- there is nothing to file against.
if ($govBody) {
    $nav['governing-body'] = ['icon' => 'bi-clipboard-check2', 'label' => h($govBody)];
}
$nav += [
    'news'          => ['icon' => 'bi-newspaper',      'label' => __('News')],
    'packages'      => ['icon' => 'bi-tags',           'label' => __('Packages')],
    'practices'     => ['icon' => 'bi-calendar3',      'label' => __('Practices')],
    'attendance'    => ['icon' => 'bi-clipboard-check', 'label' => __('Attendance')],
    'meets'         => ['icon' => 'bi-trophy',         'label' => __('Meets')],
    'events'        => ['icon' => 'bi-calendar-event', 'label' => __('Events')],
    // Coaches, executives and committee members on one tab, because choosing between them is
    // the decision that matters: only executives get the administration panel.
    'roles'         => ['icon' => 'bi-person-badge',   'label' => __('Roles')],
    'awards'        => ['icon' => 'bi-award',          'label' => __('Awards')],
    'finances'      => ['icon' => 'bi-cash-stack',     'label' => __('Finances')],
];
?>
<div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
    <div>
        <?= $this->Html->link('<i class="bi bi-arrow-left"></i>', '/admin/season/seasons', ['class' => 'btn btn-outline-secondary btn-sm me-1', 'escapeTitle' => false, 'title' => __('All Seasons')]) ?>
        <span class="fw-semibold fs-5"><?= h($season->name) ?></span>
        <small class="text-muted ms-2"><?= h(LocalDate::day($season->start_date)) ?> – <?= h(LocalDate::day($season->end_date)) ?></small>
    </div>
    <div>
        <?= $this->Html->link('<i class="bi bi-magic me-1"></i>' . __('Edit Wizard'), $this->Back->from('/admin/season/seasons/edit-wizard/' . $season->id . '/1'), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
    </div>
</div>
<ul class="nav nav-tabs mb-3">
    <?php foreach ($nav as $section => $item):
        $icon  = $item['icon'];
        $label = $item['label'];
    ?>
    <?php
    /*
     * The Overview carries a badge when the season needs attention.
     *
     * On the tab rather than on the page it points at, because whoever needs to see it is
     * somewhere else -- looking at registrations, or assigning coaches -- and would otherwise only
     * find out by going back to a page they have no reason to open.
     */
    $flagged = $section === 'manage' && ($seasonWarningCount ?? 0) > 0;
    ?>
    <li class="nav-item">
        <a class="nav-link<?= $activeSection === $section ? ' active' : '' ?><?= $flagged ? ' text-warning-emphasis fw-semibold' : '' ?>"
           href="<?= $base . '/' . str_replace('_', '-', $section) . '/' . $season->id ?>">
            <i class="bi <?= $flagged ? 'bi-exclamation-triangle-fill' : $icon ?> me-1"></i><?= $label ?>
            <?php if ($flagged): ?>
                <span class="badge text-bg-warning ms-1"><?= $seasonWarningCount ?></span>
            <?php endif; ?>
        </a>
    </li>
    <?php endforeach; ?>
</ul>
