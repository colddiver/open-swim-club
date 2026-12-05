<?php
/**
 * Public meets listing
 *
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\ResultSetInterface $meets
 * @var array $entryCounts   meet_id => int
 * @var array $swimmerCounts meet_id => int
 */
$this->assign('title', __('Meets'));
$fields = [
    // One date column: a meet is a day, or a span of days. The hour it starts is
    // in the meet's own page and does not belong in a list you scan.
    'start_datetime'     => ['label' => __('Date'), 'escape' => false,
        'format' => function ($meet) {
            $from = $meet->start_datetime;
            $to   = $meet->end_datetime;
            if (!$from) {
                return '—';
            }
            $day = fn($d) => h($d->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE]));
            if (!$to || $to->format('Y-m-d') === $from->format('Y-m-d')) {
                return $day($from);
            }

            return $day($from) . ' – ' . $day($to);
        }],
    'name'               => ['label' => __('Name'), 'hd' => true, 'link' => true],
    // The property is swim_course, not course: this column asked for one that
    // does not exist, and SwimCourses was not contained either, so it was blank
    // for all 88 meets — every one of which has a course.
    'swim_course.name'   => ['label' => __('Course'), 'sortable' => false],
    '_entries'           => ['label' => __('Entries'), 'sortable' => false, 'escape' => false,
        'format' => function($meet) use ($entryCounts) {
            $cnt = $entryCounts[$meet->id] ?? 0;
            return $cnt > 0 ? '<span class="badge text-bg-primary">' . $cnt . '</span>' : '<span class="text-muted">—</span>';
        }],
    '_swimmers'          => ['label' => __('Swimmers'), 'sortable' => false, 'escape' => false,
        'format' => function($meet) use ($swimmerCounts) {
            $cnt = $swimmerCounts[$meet->id] ?? 0;
            return $cnt > 0 ? '<span class="badge text-bg-secondary">' . $cnt . '</span>' : '<span class="text-muted">—</span>';
        }],
];
?>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('Meets', $fields, $meets, [
        'paginate'   => true,
        'actions'    => ['results'],
        'actionUrls' => ['results' => '/meets/results/{id}'],
    ]) ?>
</div></div>
