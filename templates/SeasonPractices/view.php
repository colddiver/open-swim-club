<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonPractice $practice
 * @var bool  $isLoggedIn
 * @var string|null $swimmersHidden Why who swims here is not shown to this reader, or null when it is
 * @var bool  $isSuperuser
 * @var bool  $canEditWorkout
 * @var array<string|int, mixed>|string|null $workoutUrl    Add/Edit Workout, null when not allowed.
 * @var array<string|int, mixed>|null        $boardBuildUrl Build from the board photo, null when not offered.
 * @var int|null $workoutDistance The workout's total in metres, null without a workout.
 * @var array<int, \App\Model\Entity\ContentPhoto> $photos
 * @var bool  $canAddPhotos
 * @var \App\Service\PracticeAccess $access
 * @var int[] $lanes
 * @var int|null $laneCapacity Swimmers a lane holds before it is flagged; null = not set, never flagged.
 * @var int   $defaultCourseId
 * @var bool  $needsCourseSelection
 * @var array<string, string> $variationLabels What a practice swims that a meet does not.
 */

use App\Lib\LocalDate;

$dateLabel = LocalDate::parts($practice->date, 'yMMMMEEEEd');
$this->assign('title', __('Practice') . ($dateLabel ? ' — ' . $dateLabel : ''));

$isCancelled = $practice->is_cancelled ?? false;
$isModified  = $practice->is_not_regular_datetime ?? false;
$practiceId  = $practice->id;
$csrfToken   = $this->request->getAttribute('csrfToken');

$eventGrid = [
    'FR' => [25, 50, 100, 200, 400, 800, 1500],
    'BK' => [25, 50, 100, 200],
    'BR' => [25, 50, 100, 200],
    'FL' => [25, 50, 100, 200],
    'IM' => [100, 200, 400],
];
$strokeLabels = [
    'FR' => __('Freestyle'),
    'BK' => __('Backstroke'),
    'BR' => __('Breaststroke'),
    'FL' => __('Butterfly'),
    'IM' => __('Individual Medley'),
];
?>

<div class="container-fluid py-3" style="max-width:1200px;margin:0 auto;padding:0 12px">

<!-- Top bar: back + edit -->
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <?= $this->Html->link(
            '<i class="bi bi-arrow-left me-1"></i>' . __('All Practices'),
            ['controller' => 'SeasonPractices', 'action' => 'index'],
            ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]
        ) ?>
    </div>
    <?php if (!empty($isSuperuser)): ?>
    <?= $this->Html->link(
        '<i class="bi bi-pencil me-1"></i>' . __('Edit'),
        '/admin/season/practices/edit/' . $practice->id . '?redirect=' . urlencode('/season-practices/view/' . $practice->id),
        ['class' => 'btn btn-sm btn-primary', 'escapeTitle' => false]
    ) ?>
    <?php endif; ?>
</div>

<?php if ($isCancelled): ?>
<div class="alert alert-danger">
    <i class="bi bi-x-circle me-1"></i><?= __('This practice has been cancelled.') ?>
</div>
<?php elseif ($isModified): ?>
<div class="alert alert-warning">
    <i class="bi bi-exclamation-triangle me-1"></i><?= __('This practice has a modified schedule.') ?>
</div>
<?php endif; ?>

<div class="row g-3">

    <!-- ── Left sidebar: details + buttons ───────────────────────────────── -->
    <div class="col-12 col-md-4 col-lg-3">

        <div class="card mb-3">
            <div class="card-header fw-semibold"><?= __('Practice Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <?php if (!empty($practice->date)): ?>
                    <dt class="col-5"><?= __('Date') ?></dt>
                    <dd class="col-7"><?= h(LocalDate::parts($practice->date, 'yMMMMEEEEd')) ?></dd>
                    <?php endif; ?>

                    <?php if (!empty($practice->start_time)): ?>
                    <dt class="col-5"><?= __('Time') ?></dt>
                    <dd class="col-7">
                        <?= h(LocalDate::time($practice->start_time)) ?>
                        <?php if (!empty($practice->end_time)): ?>
                        – <?= h(LocalDate::time($practice->end_time)) ?>
                        <?php endif; ?>
                    </dd>
                    <?php endif; ?>

                    <?php if (!empty($practice->place)): ?>
                    <dt class="col-5"><?= __('Location') ?></dt>
                    <dd class="col-7"><?= h($practice->place->name) ?></dd>
                    <?php endif; ?>

                    <?php
                    /*
                     * The pool's own facts, which the page has always had and never shown.
                     *
                     * The controller reads `pool_length` to decide whether the stopwatch defaults
                     * to short or long course and then drops it. Whether you are swimming in a 25
                     * or a 50 is the difference between knowing which pool you are walking into
                     * and not. FB-0039.
                     */
                    $poolLength = $practice->place->pool_length ?? null;
                    $poolLanes  = $practice->place->lanes ?? null;
                    $poolUnit   = $practice->place->pool_length_unit ?? 'm';
                    ?>
                    <?php if ($poolLength || $poolLanes): ?>
                    <dt class="col-5"><?= __('Pool') ?></dt>
                    <dd class="col-7">
                        <?php
                        $poolFacts = [];
                        if ($poolLength) {
                            $poolFacts[] = h($poolLength) . ' ' . h($poolUnit);
                        }
                        if ($poolLanes) {
                            $poolFacts[] = __('{0} lanes', h($poolLanes));
                        }
                        echo implode(' · ', $poolFacts);
                        ?>
                    </dd>
                    <?php endif; ?>

                    <?php if (!empty($practice->season)): ?>
                    <dt class="col-5"><?= __('Season') ?></dt>
                    <dd class="col-7"><?= h($practice->season->name) ?></dd>
                    <?php endif; ?>

                    <?php
                    /*
                     * `club_coaches`, not `coaches`, and the name is on the user.
                     *
                     * This block read `$practice->coaches` -- no such property; the association is
                     * `ClubCoaches`, whose property is `club_coaches` -- so it never rendered. Had
                     * it rendered it would have been blank, because a `club_coaches` row holds a
                     * `user_id` and the first and last names live on the user. The one screen a
                     * swimmer opens to find out who is coaching has never said. FB-0039.
                     */
                    $practiceCoaches = $practice->club_coaches ?? [];
                    ?>
                    <?php if (!empty($practiceCoaches)): ?>
                    <dt class="col-5"><?= count($practiceCoaches) > 1 ? __('Coaches') : __('Coach') ?></dt>
                    <dd class="col-7">
                        <?php foreach ($practiceCoaches as $coach): ?>
                        <?php // First name first, as everywhere else on this screen. FB-0019. ?>
                        <div><?= h(trim(($coach->user->first_name ?? '') . ' ' . ($coach->user->last_name ?? ''))) ?></div>
                        <?php endforeach; ?>
                    </dd>
                    <?php endif; ?>

                    <?php
                    // Whether this practice is yours. The coaching screens have always shown these
                    // badges; the screen the swimmer reads did not. FB-0039.
                    $practiceGroups = $practice->club_practice_groups ?? [];
                    ?>
                    <?php if (!empty($practiceGroups)): ?>
                    <dt class="col-5"><?= count($practiceGroups) > 1 ? __('Groups') : __('Group') ?></dt>
                    <dd class="col-7">
                        <?php foreach ($practiceGroups as $group): ?>
                        <span class="badge fw-normal mb-1" style="background:<?= h($group->color ?? '#6c757d') ?>">
                            <?= h($group->name ?? '') ?>
                        </span>
                        <?php endforeach; ?>
                    </dd>
                    <?php endif; ?>

                    <?php $shownDistance = $workoutDistance ?? ($practice->distance ?: null); ?>
                    <?php if ($shownDistance): ?>
                    <dt class="col-5"><?= __('Distance') ?></dt>
                    <dd class="col-7"><?= $this->Number->format($shownDistance) ?> m</dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>

        <?php if ($access->canManageAttendance()): ?>
        <button class="btn btn-success w-100 py-3 fw-semibold fs-6 mb-3"
                data-bs-toggle="modal" data-bs-target="#attendanceModal">
            <i class="bi bi-person-check me-2"></i><?= __('Attendance') ?>
        </button>
        <?php elseif ($access->isLeader()): ?>
            <?php // A leader who is simply early is told when, rather than left wondering. ?>
            <p class="text-muted small mb-3">
                <i class="bi bi-clock-history me-1"></i><?= h($access->attendanceUnavailableReason()) ?>
            </p>
        <?php endif; ?>

        <?php if ($access->canUseStopwatch()): ?>
        <button class="btn btn-primary w-100 py-3 fw-semibold fs-6 mb-3"
                data-bs-toggle="modal" data-bs-target="#stopwatchModal">
            <i class="bi bi-stopwatch me-2"></i><?= __('Stopwatch') ?>
        </button>
        <?php elseif ($isLoggedIn): ?>
            <p class="text-muted small mb-3">
                <i class="bi bi-stopwatch me-1"></i><?= h($access->stopwatchUnavailableReason()) ?>
            </p>
        <?php endif; ?>

        <?php if ($access->canEnterTimes()): ?>
        <button class="btn btn-outline-primary w-100 py-3 fw-semibold fs-6 mb-3"
                data-bs-toggle="modal" data-bs-target="#enterTimesModal">
            <i class="bi bi-pencil-square me-2"></i><?= __('Enter times') ?>
        </button>
        <?php elseif ($access->isLeader()): ?>
            <p class="text-muted small mb-3">
                <i class="bi bi-pencil-square me-1"></i><?= h($access->enterTimesUnavailableReason()) ?>
            </p>
        <?php endif; ?>

        <?php if ($isLoggedIn): ?>
            <?php // So anyone can see at a glance whether the club's clock is set correctly:
                  // every window on this page is judged against this time, not the browser's. ?>
            <p class="text-muted mb-3" style="font-size:.75rem">
                <?= __('Club time now: {0}', h($access->nowLabel())) ?>
            </p>
        <?php endif; ?>

        <?php
        /*
         * Where the pool actually is.
         *
         * `Places` carries a `location_id` into the geocoded address, and `location_map` already
         * draws that -- the meet page has used it for this exact purpose all along. The practice
         * page showed the pool's name and stopped, which is no help at all to a swimmer who has
         * not been to that pool before. Nothing renders when the place was never geocoded.
         * FB-0039.
         */
        $practiceLocation = $practice->place->location ?? null;
        $addressLine = $practiceLocation ? ($practiceLocation->label ?? trim(implode(', ', array_filter([
            trim(($practiceLocation->house_number ?? '') . ' ' . ($practiceLocation->street ?? '')),
            $practiceLocation->city ?? null,
            $practiceLocation->state ?? null,
            $practiceLocation->postal_code ?? null,
        ])))) : '';
        ?>
        <?php if ($practiceLocation && ($addressLine !== '' || (!empty($practiceLocation->lat) && !empty($practiceLocation->lng)))): ?>
        <div class="card mb-3 overflow-hidden">
            <div class="card-header fw-semibold">
                <i class="bi bi-geo-alt me-1 text-primary" aria-hidden="true"></i><?= __('Location') ?>
            </div>
            <?php if ($addressLine !== ''): ?>
            <div class="card-body py-2">
                <p class="small mb-0"><?= h($addressLine) ?></p>
            </div>
            <?php endif; ?>
            <?= $this->element('location_map', ['location' => $practiceLocation, 'zoom' => 15, 'height' => '200px']) ?>
        </div>
        <?php endif; ?>

    </div><!-- /sidebar -->

    <!-- ── Main content ──────────────────────────────────────────────────── -->
    <div class="col-12 col-md-8 col-lg-9">

        <!-- Workout card -->
        <?php $workout = $practice->club_workout ?? null; ?>
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Workout') ?></span>
                <?php if ($workoutDistance): ?>
                <span class="badge text-bg-primary ms-2"><?= __('Total {0} m', $this->Number->format($workoutDistance)) ?></span>
                <?php endif; ?>
                <?php if ($workoutUrl !== null): ?>
                <?= $this->Html->link(
                    $workout
                        ? '<i class="bi bi-pencil me-1"></i>' . __('Edit Workout')
                        : '<i class="bi bi-plus-lg me-1"></i>' . __('Add Workout'),
                    $workoutUrl,
                    ['class' => 'btn btn-sm ms-auto ' . ($workout ? 'btn-outline-secondary' : 'btn-outline-primary'), 'escapeTitle' => false]
                ) ?>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($workout): ?>
                <?php if (!empty($workout->description)): ?>
                <div class="mb-3">
                    <?= $this->RichText->html($workout->description) ?>
                </div>
                <?php endif; ?>
                <?php
                    $workoutData = [];
                    if (!empty($workout->workout_json)) {
                        $workoutData = json_decode($workout->workout_json, true) ?? [];
                    }
                ?>
                <?php if (!empty($workoutData)): ?>
                <?= $this->element('workoutview', ['workoutData' => $workoutData]) ?>
                <?php endif; ?>
                <?php if (empty($workout->description) && empty($workoutData)): ?>
                <p class="text-muted mb-0 small"><?= h($workout->distance) ?> m — <?= __('No details available.') ?></p>
                <?php endif; ?>
                <?php else: ?>
                <p class="text-muted mb-0 small"><?= __('No workout associated with this practice.') ?></p>
                <?php if ($boardBuildUrl !== null): ?>
                <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                    <?= $this->Html->link(
                        '<i class="bi bi-stars me-1" aria-hidden="true"></i>' . __('Build the workout from the board photo'),
                        $boardBuildUrl,
                        ['class' => 'btn btn-sm btn-primary', 'escapeTitle' => false]
                    ) ?>
                    <span class="small text-muted"><?= __('The photo is read into the workout builder; you check it and save.') ?></span>
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php /* ── Photos of the session ──────────────────────────────────────────── */ ?>
        <?php
        /*
         * The board, photographed.
         *
         * A coach writes the workout on the whiteboard and it is wiped by the next group, so this
         * is usually the only record of what was actually swum. Taken on a phone at the side of
         * the pool, which is why the crop is free rather than square: a whiteboard is wide.
         */
        ?>
        <?php if ($canAddPhotos || $photos): ?>
        <div class="card mb-3">
            <div class="card-header fw-semibold">
                <i class="bi bi-camera me-1" aria-hidden="true"></i><?= __('Photos') ?>
            </div>
            <div class="card-body">
                <?php if ($canAddPhotos): ?>
                <?= $this->element('photo_gallery_upload', [
                    'ownerType' => 'SeasonPractices',
                    'ownerId' => $practice->id,
                    'photos' => $photos,
                    'freeCrop' => true,
                    'label' => __('Photos of this practice'),
                    'hint' => __('The workout off the board, taken on your phone — JPG, PNG or WebP'),
                    'uploadUrl' => '/content-photos/upload/SeasonPractices/' . $practice->id,
                    'deleteUrl' => '/content-photos/delete/',
                    'reorderUrl' => '/content-photos/reorder/SeasonPractices/' . $practice->id,
                    'lightbox' => true,
                    // A step before the delete corner is reachable at all. FB-0036 asked for it;
                    // the widget's own comment says why it is opt-in.
                    'manageGate' => true,
                ]) ?>
                <?php else: ?>
                <?php
                /*
                 * The anchor keeps its href on purpose.
                 *
                 * With JavaScript this is the trigger the viewer opens from, and the click is
                 * intercepted. Without it, the page does exactly what it did before FB-0040: the
                 * photograph opens in a new tab. The viewer is an improvement on that, not a
                 * replacement for it.
                 */
                ?>
                <div class="d-flex flex-wrap gap-2" data-lightbox-group="practice-photos">
                    <?php foreach ($photos as $photo): ?>
                    <a href="<?= h($photo->url) ?>" target="_blank" rel="noopener"
                       data-lightbox-src="<?= h($photo->url) ?>"
                       data-lightbox-caption="<?= h($photo->caption ?? '') ?>">
                        <img src="<?= h($photo->url) ?>"
                             alt="<?= h($photo->caption ?? __('Photo of this practice')) ?>"
                             class="img-thumbnail"
                             style="width:120px; height:120px; object-fit:cover">
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php // FB-0040: one viewer, whichever gallery is above it. ?>
                <?= $this->element('photo_lightbox', ['label' => __('Practice photo')]) ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($swimmersHidden !== null): ?>
        <p class="text-muted small"><i class="bi bi-people me-1" aria-hidden="true"></i><?= h($swimmersHidden) ?></p>
        <?php else: ?>
        <!-- Attendance + Practice Times side by side -->
        <div class="row g-3">

            <!-- Attendance panel -->
            <div class="col-12 col-sm-6">
                <div class="card h-100" id="att-side-panel">
                    <div class="card-header d-flex align-items-center fw-semibold">
                        <span><?= __('Attendance') ?></span>
                        <span id="att-panel-count" class="badge text-bg-secondary ms-auto" style="display:none"></span>
                    </div>
                    <div id="att-panel-body">
                        <div class="text-muted text-center py-3 small">—</div>
                    </div>
                </div>
            </div>

            <!-- Practice Times panel -->
            <div class="col-12 col-sm-6">
                <div class="card h-100" id="practice-times-card">
                    <div class="card-header d-flex align-items-center">
                        <span><?= __('Practice Times') ?></span>
                        <span id="practice-times-count" class="badge text-bg-secondary ms-auto" style="display:none"></span>
                    </div>
                    <div id="practice-times-body">
                        <div class="text-center text-muted py-3 small">
                            <div class="spinner-border spinner-border-sm me-1"></div>
                            <?= __('Loading…') ?>
                        </div>
                    </div>
                </div>
            </div>

        </div><!-- /inner row -->
        <?php endif; ?>

    </div><!-- /main content -->

</div><!-- /row -->
</div><!-- /container-fluid -->

<?php if ($access->canManageAttendance()): ?>

<!-- ═══════════════════════════════════════════════════════════════════════════
     ATTENDANCE MODAL
     ═══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="attendanceModal" tabindex="-1" aria-labelledby="attendanceModalLabel">
    <div class="modal-dialog modal-fullscreen-sm-down modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-success text-white py-2">
                <h5 class="modal-title" id="attendanceModalLabel">
                    <i class="bi bi-person-check me-1"></i><?= __('Attendance') ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body p-0 d-flex flex-column" style="min-height:0">

                <!-- Search bar (sticky at top) -->
                <div class="p-2 border-bottom bg-light">
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="text" id="att-search" class="form-control form-control-lg"
                               placeholder="<?= h(__('Search member name…')) ?>" autocomplete="off">
                        <button class="btn btn-outline-secondary" type="button" id="att-search-clear"
                                style="display:none"><i class="bi bi-x-lg"></i></button>
                    </div>
                    <div id="att-search-results" class="list-group mt-1 shadow-sm" style="display:none; position:relative; z-index:10"></div>
                    <div id="att-guest-row" style="display:none" class="mt-1">
                        <button type="button" class="btn btn-outline-secondary btn-sm w-100" id="att-add-guest-btn">
                            <i class="bi bi-person-plus me-1"></i>
                            <span id="att-guest-label"><?= __('Add as a guest — then tap a lane') ?></span>
                        </button>
                    </div>
                    <div id="att-hint" class="small mt-1 text-muted"><?= h(__('Search for a swimmer, or type any name to add a guest. Then tap a lane, or No lane.')) ?></div>
                    <div id="att-msg" class="small"></div>
                    <?php /* Which lanes are over, in words, above the pool: on a phone the lanes
                             scroll sideways and a red lane 5 can be off the screen. */ ?>
                    <div id="att-crowding" class="small text-danger fw-semibold" role="status"></div>
                </div>

                <!-- Pool view (scrollable, grows with content) -->
                <div class="flex-grow-1 overflow-auto p-2" id="att-pool-wrapper"
                     style="background:#ddeeff">
                    <div class="d-flex gap-2 align-items-start" id="att-lanes-container"
                         style="min-height:160px">
                        <div class="text-center text-muted py-4 w-100">
                            <div class="spinner-border spinner-border-sm me-1"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php endif; // attendance modal ?>

<?php if ($access->canUseStopwatch()): ?>

<!-- ═══════════════════════════════════════════════════════════════════════════
     STOPWATCH MODAL
     ═══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="stopwatchModal" tabindex="-1" aria-labelledby="stopwatchModalLabel">
    <div class="modal-dialog modal-fullscreen-sm-down modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white py-2">
                <h5 class="modal-title" id="stopwatchModalLabel">
                    <i class="bi bi-stopwatch me-1"></i><?= __('Stopwatch') ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        id="sw-modal-close"></button>
            </div>

            <div class="modal-body p-0 d-flex flex-column" style="min-height:0">

                <!-- ── Stopwatch face ─────────────────────────────────────── -->
                <div id="sw-face" class="d-flex flex-column align-items-center justify-content-center p-3"
                     style="background:#111; color:#fff; user-select:none">

                    <!-- Main time display -->
                    <div id="sw-display"
                         style="font-family:monospace; font-size:clamp(3.5rem,15vw,6rem); font-weight:700;
                                letter-spacing:2px; line-height:1; color:#0ff">
                        00:00.00
                    </div>

                    <!-- Current lap time -->
                    <div id="sw-current-lap" class="text-secondary mt-1"
                         style="font-family:monospace; font-size:1.4rem">
                        &nbsp;
                    </div>

                    <!-- Lap list -->
                    <div id="sw-laps" class="mt-2 w-100 overflow-auto" style="max-height:120px; font-size:.85rem">
                    </div>

                    <!-- Controls -->
                    <div class="d-flex gap-3 mt-4 w-100">
                        <button id="sw-start-stop" class="btn btn-success flex-fill fw-bold"
                                style="font-size:1.4rem; height:4rem">
                            <i class="bi bi-play-fill"></i> <?= __('Start') ?>
                        </button>
                        <button id="sw-lap" class="btn btn-secondary flex-fill fw-bold"
                                style="font-size:1.4rem; height:4rem" disabled>
                            <i class="bi bi-flag"></i> <?= __('Lap') ?>
                        </button>
                    </div>
                    <div class="d-flex gap-3 mt-2 w-100">
                        <button id="sw-reset" class="btn btn-outline-light flex-fill"
                                style="font-size:1rem; height:2.8rem; display:none">
                            <i class="bi bi-arrow-counterclockwise"></i> <?= __('Reset') ?>
                        </button>
                        <button id="sw-save-btn" class="btn btn-warning flex-fill fw-bold"
                                style="font-size:1rem; height:2.8rem; display:none">
                            <i class="bi bi-floppy me-1"></i><?= __('Save time') ?>
                        </button>
                    </div>
                </div>

                <!-- ── Save form (hidden until Save is clicked) ───────────── -->
                <div id="sw-save-form" class="flex-grow-1 overflow-auto p-3" style="display:none">

                    <h6 class="fw-semibold mb-3"><?= __('Save Time Entry') ?></h6>

                    <!-- Total time (read-only from stopwatch, editable) -->
                    <div class="mb-3">
                        <label class="form-label fw-semibold small" for="sw-form-time-display"><?= __('Time') ?></label>
                        <div class="input-group">
                            <input type="text" id="sw-form-time-display" class="form-control font-monospace fw-bold"
                                   placeholder="0:00.00" readonly>
                            <input type="hidden" id="sw-form-time-cs">
                        </div>
                        <div class="small text-muted mt-1" id="sw-laps-summary"></div>
                    </div>

                    <!-- Swimmer search -->
                    <div class="mb-3">
                        <label class="form-label fw-semibold small"><?= __('Swimmer') ?></label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-person-fill"></i></span>
                            <input type="text" id="sw-swimmer-search" class="form-control"
                                   placeholder="<?= h(__('Search by name…')) ?>" autocomplete="off">
                        </div>
                        <div id="sw-swimmer-results" class="list-group mt-1" style="display:none"></div>
                        <input type="hidden" id="sw-swimmer-id">
                        <div id="sw-swimmer-selected" class="small text-success mt-1" style="display:none"></div>
                    </div>

                    <!-- Stroke selection -->
                    <div class="mb-2">
                        <label class="form-label fw-semibold small"><?= __('Stroke') ?></label>
                        <div class="d-flex flex-wrap gap-2" id="sw-strokes">
                            <?php foreach ($strokeLabels as $code => $label): ?>
                            <button type="button" class="btn btn-outline-primary sw-stroke-btn"
                                    data-code="<?= h($code) ?>"><?= h($label) ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Distance selection -->
                    <div class="mb-2" id="sw-distance-row" style="display:none">
                        <label class="form-label fw-semibold small"><?= __('Distance') ?></label>
                        <div class="d-flex flex-wrap gap-2" id="sw-distances"></div>
                    </div>

                    <?php if ($needsCourseSelection): ?>
                    <!-- Course selection (50m pool) -->
                    <div class="mb-3">
                        <label class="form-label fw-semibold small"><?= __('Course') ?></label>
                        <div class="d-flex gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="sw-course" id="sw-course-sc"
                                       value="1" <?= $defaultCourseId === 1 ? 'checked' : '' ?>>
                                <label class="form-check-label" for="sw-course-sc"><?= __('Short Course (25m)') ?></label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="sw-course" id="sw-course-lc"
                                       value="2" <?= $defaultCourseId === 2 ? 'checked' : '' ?>>
                                <label class="form-check-label" for="sw-course-lc"><?= __('Long Course (50m)') ?></label>
                            </div>
                        </div>
                    </div>
                    <?php else: ?>
                    <input type="hidden" id="sw-course-fixed" value="<?= h($defaultCourseId) ?>">
                    <?php endif; ?>

                    <?= $this->element('practice_times/variation_fields', ['prefix' => 'sw', 'variationLabels' => $variationLabels]) ?>

                    <?php if ($access->canManageAttendance()): ?>
                    <!-- Lane, for a swimmer not yet marked present: saving marks them present. -->
                    <div class="mb-3" id="sw-lane-row" style="display:none">
                        <label class="form-label fw-semibold small" for="sw-lane"><?= __('Lane') ?></label>
                        <select id="sw-lane" class="form-select">
                            <option value=""><?= __('No lane') ?></option>
                            <?php foreach ($lanes as $laneNo): ?>
                            <option value="<?= h($laneNo) ?>"><?= __('Lane {0}', $laneNo) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text"><?= __('Not marked present yet. Saving the time marks them present in this lane.') ?></div>
                    </div>
                    <?php endif; ?>

                    <!-- Submit -->
                    <div id="sw-form-msg" class="small mb-2"></div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-secondary" id="sw-form-cancel">
                            <i class="bi bi-arrow-left me-1"></i><?= __('Back') ?>
                        </button>
                        <button type="button" class="btn btn-primary flex-fill fw-semibold" id="sw-form-submit">
                            <i class="bi bi-floppy me-1"></i><?= __('Save') ?>
                        </button>
                    </div>
                </div>

            </div><!-- /modal-body -->
        </div>
    </div>
</div>

<?php endif; // stopwatch modal ?>

<?php if ($access->canEnterTimes()): ?>
<?= $this->element('practice_times/enter_times_modal', compact(
    'strokeLabels', 'variationLabels', 'needsCourseSelection', 'defaultCourseId',
)) ?>
<?php endif; ?>

<script>
(function () {
'use strict';

const CSRF         = <?= json_encode($csrfToken) ?>;
const PRACTICE     = <?= $practiceId ?>;
const EVENT_GRID   = <?= json_encode($eventGrid) ?>;
const STROKE_LABELS= <?= json_encode($strokeLabels) ?>;
const HAS_LANES    = <?= json_encode(!empty($lanes)) ?>;
const IS_LOGGED_IN = <?= json_encode($isLoggedIn) ?>;

// Names one save of times until the server says it has them, so that pressing Save again after the
// answer was lost does not write them twice.
function newSaveKey() {
    return Array.from(crypto.getRandomValues(new Uint32Array(4)), n => n.toString(16)).join('-');
}

function apiPost(url, data) {
    data['_csrfToken'] = CSRF;
    return fetch(url, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
        body: Object.entries(data).map(([k,v]) => encodeURIComponent(k)+'='+encodeURIComponent(v)).join('&'),
    }).then(r => {
        // A session that expired mid-visit now answers a fetch with 401, not an HTML login page
        // (audit finding F11): send the whole window where an idle sign-out goes.
        if (r.status === 401) { window.location.href = '/logout?reason=idle'; return new Promise(() => {}); }
        return r.json();
    });
}

// Reads the response as text first, then parses. r.json() on an error page or on
// output with a stray PHP warning ahead of it throws a bare SyntaxError that says
// nothing about what actually came back — which is how a failing endpoint turned
// into a spinner that span forever with no clue anywhere.
function apiGet(url) {
    return fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}})
        .then(r => {
            if (r.status === 401) { window.location.href = '/logout?reason=idle'; return new Promise(() => {}); }
            return r.text().then(text => {
            let data = null;
            try { data = JSON.parse(text); } catch (e) { /* not JSON — reported below */ }

            if (data === null) {
                const snippet = text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 200);
                throw new Error('HTTP ' + r.status + ' — ' + (snippet || <?= json_encode(__('empty response')) ?>));
            }
            // A handled refusal (attendance not open yet, not permitted) arrives as
            // valid JSON with an error key; surface its reason rather than
            // rendering an empty panel as though nothing were wrong.
            if (!r.ok || (data && data.error)) {
                throw new Error(data && data.error ? data.error : 'HTTP ' + r.status);
            }
            return data;
        });
    });
}

// ── Time formatting ────────────────────────────────────────────────────────

function msToDisplay(ms) {
    const cs   = Math.floor(ms / 10);
    const hund = cs % 100;
    const secs = Math.floor(cs / 100) % 60;
    const mins = Math.floor(cs / 6000) % 60;
    const hrs  = Math.floor(cs / 360000);
    let s = (hrs > 0 ? hrs + ':' : '')
          + (hrs > 0 ? String(mins).padStart(2,'0') : String(mins))
          + ':' + String(secs).padStart(2,'0')
          + '.' + String(hund).padStart(2,'0');
    return s;
}

function msToCentiseconds(ms) { return Math.floor(ms / 10); }

/*
 * Saved times come back in centiseconds, the unit every time column holds (App\Lib\SwimTime).
 * They were run through msToDisplay(), which is for the watch's own milliseconds, and every time
 * on this page read ten times too fast: a 31.00 showed as 0:03.10.
 */
function csToDisplay(cs) { return msToDisplay(cs * 10); }

// The variation chips and note shared by the stopwatch and the form for entering times by hand.
function variationValue(prefix) {
    const checked = document.querySelector('input[name="' + prefix + '-variation"]:checked');
    return checked ? checked.value : '';
}

function resetVariationFields(prefix) {
    const none = document.getElementById(prefix + '-variation-none');
    if (none) none.checked = true;
    const note = document.getElementById(prefix + '-note');
    if (note) note.value = '';
}

// Configured lanes (shared by side panel and attendance widget)
const LANES = <?= json_encode(array_values($lanes)) ?>;

/*
 * A lane holding more than this is flagged red, in the side panel and in the pool the coach taps.
 * Flagged, not refused: the coach decides on deck whether a seventh swimmer goes in.
 */
const LANE_CAPACITY = <?= json_encode($laneCapacity) ?>;
const LANE_OVER     = <?= json_encode(__('Over capacity: {0} swimmers in a lane meant for {1}')) ?>;
const LANE_NOW_OVER = <?= json_encode(__('{0} now has {1} swimmers, more than the {2} a lane should hold.')) ?>;
const laneIsOver = (laneKey, n) => LANE_CAPACITY !== null && laneKey !== '' && n > LANE_CAPACITY;
// "3/6" where the practice says how many a lane holds, plain "3" where it does not.
const laneTally  = (laneKey, n) => (laneKey === '' || LANE_CAPACITY === null) ? String(n) : n + '/' + LANE_CAPACITY;
const LANES_OVER    = <?= json_encode(__('Over capacity: {0}')) ?>;

/*
 * The lanes to draw: the practice's configured lanes, then any other lane somebody was recorded
 * in, then "No lane". Drawing only the configured ones made a swimmer vanish from both the panel
 * and the pool when a practice's lanes were changed after attendance was taken -- still counted in
 * the badge, shown nowhere, and impossible to move.
 */
function laneKeysFor(roster) {
    const configured = LANES.map(String);
    const extra = Object.keys(roster)
        .filter(k => k !== '' && !configured.includes(k) && roster[k].length)
        .sort((a, b) => Number(a) - Number(b));
    return [...configured, ...extra, ''];
}

/*
 * Strings for the script, as JSON rather than as `h(__(...))`.
 *
 * `h()` turns the apostrophe in "en tant qu'invité" into `&#39;`, and `textContent` assigns text
 * rather than markup — so it does not decode the entity, and French readers saw the entity itself
 * on the button. JSON-encoding produces a correct JavaScript string literal and escapes what
 * actually needs escaping here, which is the quoting, not the HTML.
 *
 * They are whole sentences with a `{0}` placeholder, not fragments concatenated at the call site:
 * a translator given "Add" and "as guest" separately cannot put a French sentence in French order.
 */
/*
 * Renamed. It used to say "Add ... as guest" and mean it: one press and the guest was filed, with
 * no lane and no way to give them one. It now picks the name up the way a search result does, so
 * the label has to promise the tap that follows rather than an add that has already happened.
 */
const ADD_AS_GUEST   = <?= json_encode(__('Add “{0}” as a guest — then tap a lane')) ?>;
const SEARCH_HINT    = <?= json_encode(__('Search for a swimmer, or type any name to add a guest. Then tap a lane, or No lane.')) ?>;
const LAPS_RECORDED  = <?= json_encode(__('{0} laps recorded')) ?>;
const TIME_COUNT_ONE = <?= json_encode(__('{0} time')) ?>;
const TIME_COUNT_MANY= <?= json_encode(__('{0} times')) ?>;

const AGE_LABEL   = <?= json_encode(__('Age {0}')) ?>;
const LANE_USUAL  = <?= json_encode(__('usually lane {0}')) ?>;
const LANES_USUAL = <?= json_encode(__('usually lanes {0}')) ?>;

// First name first, everywhere on this screen: on the pool deck a coach knows "Jo", and often not
// which Jo's surname goes with which face. FB-0019.
function swimmerName(first, last) {
    return (first || '') + (last ? ' ' + last : '');
}

function swimmerInitials(first, last) {
    return ((first || '?').charAt(0) + (last || '').charAt(0)).toUpperCase();
}

/*
 * One suggestion: face, name, age and the lanes they usually swim in at this pool.
 *
 * The club has several swimmers sharing a first name and has had two sharing both, so a list of
 * names cannot be picked from with any confidence. Kept to two lines and a 36px thumbnail, because
 * this is read on a phone at the side of a pool. FB-0020.
 */
function swimmerSuggestion(r, attrs) {
    const name  = swimmerName(r.first_name, r.last_name);
    const lanes = r.usual_lanes || [];
    const bits  = [];
    if (r.age !== null && r.age !== undefined) {
        bits.push(AGE_LABEL.replace('{0}', r.age));
    }
    if (lanes.length) {
        bits.push((lanes.length > 1 ? LANES_USUAL : LANE_USUAL).replace('{0}', lanes.join(', ')));
    }
    const face = r.photo_url
        ? `<img src="${escHtml(r.photo_url)}" alt="" width="36" height="36"
                class="rounded-circle flex-shrink-0" style="object-fit:cover">`
        : `<span class="rounded-circle flex-shrink-0 d-flex align-items-center justify-content-center
                       bg-body-secondary text-secondary-emphasis fw-bold"
                 style="width:36px;height:36px;font-size:.75rem">${escHtml(swimmerInitials(r.first_name, r.last_name))}</span>`;

    return `<button class="list-group-item list-group-item-action d-flex align-items-center gap-2 py-2"
                    ${attrs} data-name="${escHtml(name)}">
                ${face}
                <span class="text-start">
                    <span class="d-block fw-semibold">${escHtml(name)}</span>
                    ${bits.length ? `<span class="d-block small text-muted">${escHtml(bits.join(' · '))}</span>` : ''}
                </span>
            </button>`;
}

// ════════════════════════════════════════════════════════════════════════════
// LEFT ATTENDANCE PANEL
// ════════════════════════════════════════════════════════════════════════════

function loadAttPanel() {
    apiGet('/season-practices/attendance-data/' + PRACTICE).then(data => {
        renderAttPanel(data.members || [], data.guests || []);
    }).catch(err => {
        // Previously swallowed, which left the panel's spinner turning with no
        // indication that anything had gone wrong.
        const body = document.getElementById('att-panel-body');
        if (body) {
            body.innerHTML = '<div class="text-danger small p-2">'
                + <?= json_encode(__('Could not load attendance.')) ?> + ' ' + escHtml(err.message || '') + '</div>';
        }
    });
}

function renderAttPanel(members, guests) {
    const body    = document.getElementById('att-panel-body');
    const countEl = document.getElementById('att-panel-count');
    if (!body) return;

    const total = members.length + guests.length;
    countEl.textContent   = total;
    countEl.style.display = total ? '' : 'none';

    if (!total) {
        body.innerHTML = '<div class="text-muted text-center py-3 small">—</div>';
        return;
    }

    // Group by lane
    const buckets = {};
    LANES.map(String).forEach(k => { buckets[k] = []; });
    buckets[''] = [];
    members.forEach(m => {
        const k = (m.lane !== null && m.lane !== undefined) ? String(m.lane) : '';
        (buckets[k] = buckets[k] || []).push({ name: swimmerName(m.first_name, m.last_name), photo_url: m.photo_url || null, isGuest: false });
    });
    guests.forEach(g => {
        const k = (g.lane !== null && g.lane !== undefined) ? String(g.lane) : '';
        (buckets[k] = buckets[k] || []).push({ name: g.name, photo_url: null, isGuest: true });
    });

    function avatarHtml(person) {
        const initials = person.name.trim().split(/[\s,]+/).filter(Boolean).slice(0, 2).map(p => p[0].toUpperCase()).join('');
        if (person.photo_url) {
            return `<img src="${escHtml(person.photo_url)}" alt="${escHtml(person.name)}"
                        class="rounded-circle flex-shrink-0"
                        style="width:36px;height:36px;object-fit:cover"
                        onerror="this.replaceWith(this._fallback||document.createTextNode(''))">`;
        }
        const bg = person.isGuest ? '#f0ad4e' : '#6c8ebf';
        return `<div class="rounded-circle flex-shrink-0 d-flex align-items-center justify-content-center fw-semibold text-white"
                     style="width:36px;height:36px;font-size:.75rem;background:${bg}">${escHtml(initials)}</div>`;
    }

    let html = '<div class="p-2 d-flex flex-column gap-2">';
    laneKeysFor(buckets).forEach(k => {
        const people = buckets[k];
        if (!people || !people.length) return;
        const lbl = k ? <?= json_encode(__('Lane')) ?> + ' ' + k : <?= json_encode(__('No lane')) ?>;
        const over = laneIsOver(k, people.length);
        const overTitle = over
            ? ` title="${escHtml(LANE_OVER.replace('{0}', people.length).replace('{1}', LANE_CAPACITY))}"`
            : '';
        html += `<div class="card border-0 ${over ? 'bg-danger-subtle' : 'bg-light'}">
            <div class="card-header bg-transparent py-1 px-2 small fw-semibold ${over ? 'text-danger' : 'text-muted'} d-flex align-items-center">
                <span>${over ? '<i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>' : ''}${escHtml(lbl)}</span>
                <span class="badge ${over ? 'text-bg-danger' : 'text-bg-secondary'} ms-auto"${overTitle}>${laneTally(k, people.length)}</span>
            </div>
            <div class="card-body p-2 d-flex flex-column gap-1">`;
        people.forEach(p => {
            html += `<div class="d-flex align-items-center gap-2">
                ${avatarHtml(p)}
                <span class="small text-truncate" title="${escHtml(p.name)}">${escHtml(p.name)}</span>
            </div>`;
        });
        html += `</div></div>`;
    });
    html += '</div>';
    body.innerHTML = html;
}

if (IS_LOGGED_IN) {

// ════════════════════════════════════════════════════════════════════════════
<?php if ($access->canManageAttendance()): ?>
// Emitted only when the modal is, because this section grabs elements inside it and
// wires listeners on them at load — with the modal gone it would throw on the first one.
// ATTENDANCE WIDGET
// ════════════════════════════════════════════════════════════════════════════

const attModal    = document.getElementById('attendanceModal');
const attSearch   = document.getElementById('att-search');
const attClear    = document.getElementById('att-search-clear');
const attResults  = document.getElementById('att-search-results');
const attGuest    = document.getElementById('att-guest-row');
const attGuestLbl = document.getElementById('att-guest-label');
const attMsg      = document.getElementById('att-msg');
const attContainer= document.getElementById('att-lanes-container');

/*
 * Whatever is waiting for a lane to be tapped, or null. Three shapes:
 *
 *   { kind:'member',   membershipId, label }        a registered swimmer from the search
 *   { kind:'newGuest', name,         label }        a name typed in that matched nobody
 *   { kind:'move',     type, recordId, label }      somebody already here, being moved
 *
 * One slot rather than three, because they are the same gesture from the coach's side: pick a
 * person, tap where they swam. The guest used to skip the tap entirely and get filed under no
 * lane with no way back, which is the bug this shape removes.
 */
let attPendingSwimmer = null;

// ── Pool view ──────────────────────────────────────────────────────────────

let attLastMembers = [], attLastGuests = [];

function attLoad() {
    apiGet('/season-practices/attendance-data/' + PRACTICE).then(data => {
        attLastMembers = data.members || [];
        attLastGuests  = data.guests  || [];
        attRenderPool(attLastMembers, attLastGuests);
        renderAttPanel(attLastMembers, attLastGuests);
    }).catch(err => {
        attContainer.innerHTML = '<div class="text-danger small p-2">'
            + <?= json_encode(__('Failed to load.')) ?> + ' ' + escHtml(err.message || '') + '</div>';
    });
}

function attRenderPool(members, guests) {
    // Build per-lane roster
    const rosterMap = {};
    LANES.map(String).forEach(k => { rosterMap[k] = []; });
    rosterMap[''] = [];

    members.forEach(m => {
        const key = (m.lane !== null && m.lane !== undefined) ? String(m.lane) : '';
        if (!rosterMap[key]) rosterMap[key] = [];
        rosterMap[key].push({ id: m.id, label: swimmerName(m.first_name, m.last_name), type: 'member' });
    });
    guests.forEach(g => {
        const key = (g.lane !== null && g.lane !== undefined) ? String(g.lane) : '';
        if (!rosterMap[key]) rosterMap[key] = [];
        rosterMap[key].push({ id: g.id, label: g.name, type: 'guest' });
    });

    // The no-lane column is always there. It used to appear only once somebody was already in it,
    // which meant the one case it exists for -- "I know they were here, I do not know where they
    // swam" -- was the one case you could not record, because there was nothing to tap.
    const laneKeys = laneKeysFor(rosterMap);
    const hasPending = attPendingSwimmer !== null;

    attContainer.innerHTML = '';

    const crowdingEl = document.getElementById('att-crowding');
    if (crowdingEl) {
        const overList = LANES.map(String)
            .filter(k => laneIsOver(k, (rosterMap[k] || []).length))
            .map(k => <?= json_encode(__('Lane')) ?> + ' ' + k + ' (' + rosterMap[k].length + '/' + LANE_CAPACITY + ')');
        crowdingEl.innerHTML = overList.length
            ? '<i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>'
                + escHtml(LANES_OVER.replace('{0}', overList.join(', ')))
            : '';
    }

    laneKeys.forEach(laneKey => {
        const roster   = rosterMap[laneKey] || [];
        const colLabel = laneKey ? <?= json_encode(__('Lane')) ?> + ' ' + laneKey : <?= json_encode(__('No lane')) ?>;

        const col = document.createElement('div');
        col.dataset.lane = laneKey;

        const clickable = hasPending;
        const over      = laneIsOver(laneKey, roster.length);
        col.style.cssText = [
            'flex-shrink:0',
            'width:86px',
            'min-height:140px',
            'border-radius:8px',
            'cursor:' + (clickable ? 'pointer' : 'default'),
            'display:flex',
            'flex-direction:column',
            'overflow:hidden',
            'border:2.5px solid ' + (over ? '#dc3545' : (clickable ? 'rgba(255,255,255,.9)' : 'rgba(255,255,255,.5)')),
            'background:' + (clickable ? 'rgba(255,255,255,.75)' : 'rgba(255,255,255,.45)'),
            'transition:border-color .15s,background .15s,transform .1s',
            'opacity:' + (clickable ? '1' : '.8'),
        ].join(';');

        const hdr = document.createElement('div');
        hdr.style.cssText = 'padding:5px 4px 4px;text-align:center;font-size:.72rem;font-weight:700;letter-spacing:.5px;'
            + (over ? 'background:#dc3545;color:#fff;' : 'background:rgba(0,0,0,.07);color:#555;');
        hdr.textContent = colLabel;
        // How full the lane is, against what it should hold -- the no-lane column has no capacity.
        if (laneKey !== '') {
            const tally = document.createElement('div');
            tally.style.cssText = 'font-weight:600;letter-spacing:0;';
            tally.textContent = laneTally(laneKey, roster.length);
            if (over) {
                tally.title = LANE_OVER.replace('{0}', roster.length).replace('{1}', LANE_CAPACITY);
            }
            hdr.appendChild(tally);
        }
        col.appendChild(hdr);

        const body = document.createElement('div');
        body.style.cssText = 'flex:1;padding:5px 4px;display:flex;flex-direction:column;gap:4px;';

        roster.forEach(person => {
            const chip = document.createElement('div');
            chip.style.cssText = 'display:flex;align-items:center;gap:2px;background:'
                + (person.type === 'guest' ? '#fde8c8' : '#c8e6fd')
                + ';border-radius:4px;padding:3px 4px;font-size:.68rem;line-height:1.2;';

            const nameSpan = document.createElement('span');
            nameSpan.style.cssText = 'flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;';
            nameSpan.title = person.label;
            nameSpan.textContent = person.label;

            const rmBtn = document.createElement('button');
            rmBtn.style.cssText = 'border:none;background:none;padding:0 1px;line-height:1;font-size:.8rem;color:#666;cursor:pointer;flex-shrink:0;';
            rmBtn.innerHTML = '&times;';
            rmBtn.title = <?= json_encode(__('Remove')) ?>;
            rmBtn.addEventListener('click', e => {
                e.stopPropagation();
                rmBtn.disabled = true;
                apiPost('/season-practices/remove-attendee/' + PRACTICE,
                        { type: person.type, record_id: person.id })
                    .then(() => attLoad())
                    .catch(() => { rmBtn.disabled = false; });
            });

            // Tapping a name picks that person up; the next lane tapped is where they go. This is
            // the only way to correct a lane after the fact, and the only way to move a guest at
            // all -- including the ones filed under no lane before guests could have one.
            nameSpan.style.cursor = 'pointer';
            nameSpan.addEventListener('click', e => {
                e.stopPropagation();
                attPendingSwimmer = {
                    kind: 'move',
                    type: person.type,
                    recordId: person.id,
                    label: person.label,
                };
                attClearSearch();
                attRenderPool(attLastMembers, attLastGuests);
            });

            chip.appendChild(nameSpan);
            chip.appendChild(rmBtn);
            body.appendChild(chip);
        });

        col.appendChild(body);

        if (clickable) {
            col.addEventListener('mouseenter', () => {
                col.style.borderColor = '#0d6efd';
                col.style.background  = 'rgba(235,243,255,.95)';
                col.style.transform   = 'scale(1.04)';
            });
            col.addEventListener('mouseleave', () => {
                col.style.borderColor = 'rgba(255,255,255,.9)';
                col.style.background  = 'rgba(255,255,255,.75)';
                col.style.transform   = '';
            });
            col.addEventListener('click', () => attAssignToLane(laneKey));
        }

        attContainer.appendChild(col);
    });
}

/*
 * Put whoever is pending into `laneKey` -- '' being the practice with no lane.
 *
 * Three intents land here and each needs a different endpoint, but the coach made one gesture, so
 * the success and failure handling is shared rather than written out three times.
 */
function attAssignToLane(laneKey) {
    if (!attPendingSwimmer) return;
    const pending = attPendingSwimmer;
    const label   = pending.label;

    let request;
    if (pending.kind === 'newGuest') {
        request = apiPost('/season-practices/add-guest/' + PRACTICE,
                          { name: pending.name, lane: laneKey });
    } else if (pending.kind === 'move') {
        request = apiPost('/season-practices/move-attendee/' + PRACTICE,
                          { type: pending.type, record_id: pending.recordId, lane: laneKey });
    } else {
        request = apiPost('/season-practices/toggle-attendance/' + PRACTICE,
                          { season_membership_id: pending.membershipId, lane: laneKey });
    }

    request
        .then(d => {
            if (d.error) {
                attMsg.innerHTML = '<span class="text-danger">' + escHtml(d.error) + '</span>';
                return;
            }
            attPendingSwimmer = null;
            attClearSearch();

            // Says where they went, because "added!" alone left a coach who had just tapped the
            // wrong column with nothing to notice it by.
            const where = laneKey
                ? <?= json_encode(__('Lane')) ?> + ' ' + laneKey
                : <?= json_encode(__('no lane')) ?>;
            const verb = pending.kind === 'move'
                ? <?= json_encode(__('moved to {0}')) ?>
                : <?= json_encode(__('added to {0}')) ?>;
            attMsg.innerHTML = '<span class="text-success">' + escHtml(label) + ' '
                + escHtml(verb.replace('{0}', where)) + '</span>';

            // Said at the moment it happens, and left up: a lane going over is what the coach
            // needs to notice, and two seconds is too short to notice anything by the pool.
            // Everybody already in that lane, less the person who just went in if they were
            // counted there before (moved within the lane, or a member re-tapped), plus them.
            const inLaneKey = p => p.lane !== null && p.lane !== undefined && String(p.lane) === laneKey;
            const isPending = (p, type) =>
                (pending.kind === 'move' && pending.type === type && String(p.id) === String(pending.recordId))
                || (pending.kind === 'member' && type === 'member'
                    && String(p.season_membership_id) === String(pending.membershipId));
            const inLane = attLastMembers.filter(p => inLaneKey(p) && !isPending(p, 'member')).length
                + attLastGuests.filter(p => inLaneKey(p) && !isPending(p, 'guest')).length
                + 1;
            if (laneIsOver(laneKey, inLane)) {
                attMsg.innerHTML += '<div class="text-danger fw-semibold"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>'
                    + escHtml(LANE_NOW_OVER.replace('{0}', where).replace('{1}', inLane).replace('{2}', LANE_CAPACITY)) + '</div>';
            } else {
                setTimeout(() => { attMsg.innerHTML = ''; }, 2000);
            }
            attLoad();
        })
        .catch(() => {
            attMsg.innerHTML = '<span class="text-danger"><?= h(__('Error')) ?></span>';
        });
}

function attClearSearch() {
    attSearch.value = '';
    attClear.style.display   = 'none';
    attResults.style.display = 'none';
    attResults.innerHTML     = '';
    attGuest.style.display   = 'none';
    attUpdatePrompt();
}

function attUpdatePrompt() {
    const hint = document.getElementById('att-hint');
    if (!hint) return;
    if (attPendingSwimmer) {
        hint.innerHTML = <?= json_encode(__('Now tap a lane for {0} — or No lane if you are not sure.')) ?>
            .replace('{0}', '<strong>' + escHtml(attPendingSwimmer.label) + '</strong>');
        hint.className = 'small mt-1 text-primary fw-semibold';
    } else {
        hint.textContent = SEARCH_HINT;
        hint.className = 'small mt-1 text-muted';
    }
}

// ── Search ─────────────────────────────────────────────────────────────────

let attSearchTimer = null;

attSearch.addEventListener('input', function () {
    clearTimeout(attSearchTimer);
    const q = this.value.trim();
    attClear.style.display = q ? '' : 'none';
    if (q.length < 2) {
        attResults.style.display = 'none';
        attResults.innerHTML = '';
        attGuest.style.display = 'none';
        return;
    }
    attSearchTimer = setTimeout(() => {
        apiGet('/season-practices/member-search/' + PRACTICE
               + '?exclude=attending&q=' + encodeURIComponent(q)).then(rows => {
            attGuestLbl.textContent = ADD_AS_GUEST.replace('{0}', q);
            attGuest.style.display = '';
            if (!rows.length) {
                attResults.style.display = 'none';
                attResults.innerHTML = '';
                return;
            }
            attResults.innerHTML = rows.map(r =>
                swimmerSuggestion(r, `data-membership-id="${r.membership_id}"`)
            ).join('');
            attResults.style.display = '';
            attResults.querySelectorAll('button').forEach(btn => {
                btn.addEventListener('click', function () {
                    attPendingSwimmer = {
                        kind: 'member',
                        membershipId: this.dataset.membershipId,
                        label: this.dataset.name,
                    };
                    attSearch.value = '';
                    attClear.style.display   = 'none';
                    attResults.style.display = 'none';
                    attResults.innerHTML     = '';
                    attGuest.style.display   = 'none';
                    attUpdatePrompt();
                    attRenderPool(attLastMembers, attLastGuests); // re-render lanes as clickable
                });
            });
        }).catch(err => {
            // Had no catch at all, so a failing search was an unhandled rejection:
            // the list simply never updated and searching looked broken with
            // nothing said anywhere.
            attResults.innerHTML = '<div class="text-danger small p-2">'
                + <?= json_encode(__('Search failed.')) ?> + ' ' + escHtml(err.message || '') + '</div>';
            attResults.style.display = '';
            attGuest.style.display = 'none';
        });
    }, 300);
});

attClear.addEventListener('click', () => {
    attPendingSwimmer = null;
    attClearSearch();
    attRenderPool(attLastMembers, attLastGuests);
    attSearch.focus();
});

/*
 * A guest now waits for a lane exactly as a registered swimmer does.
 *
 * This button used to file the guest the instant it was pressed, with no lane and no way to give
 * them one afterwards, so every guest ended up in a column off the end of the pool. Making it set
 * the pending slot instead means one gesture covers both: tap a lane if you know it, tap No lane
 * if you do not.
 */
document.getElementById('att-add-guest-btn').addEventListener('click', function () {
    const name = attSearch.value.trim();
    if (!name) return;
    attPendingSwimmer = { kind: 'newGuest', name: name, label: name };
    attClearSearch();
    attRenderPool(attLastMembers, attLastGuests);
});

attModal.addEventListener('show.bs.modal', attLoad);

// ════════════════════════════════════════════════════════════════════════════
<?php endif; // attendance widget ?>

<?php if ($access->canUseStopwatch()): ?>
// STOPWATCH WIDGET
// ════════════════════════════════════════════════════════════════════════════

const swDisplay     = document.getElementById('sw-display');
const swCurrentLap  = document.getElementById('sw-current-lap');
const swLapsList    = document.getElementById('sw-laps');
const swStartStop   = document.getElementById('sw-start-stop');
const swLapBtn      = document.getElementById('sw-lap');
const swResetBtn    = document.getElementById('sw-reset');
const swSaveBtn     = document.getElementById('sw-save-btn');
const swFace        = document.getElementById('sw-face');
const swSaveForm    = document.getElementById('sw-save-form');

let sw = { running: false, startTs: 0, elapsed: 0, laps: [], lastLapElapsed: 0, raf: null };

function swTick() {
    const total = sw.elapsed + (performance.now() - sw.startTs);
    swDisplay.textContent = msToDisplay(total);
    if (sw.laps.length > 0) {
        const lapElapsed = total - sw.lastLapElapsed;
        swCurrentLap.textContent = 'Lap ' + (sw.laps.length + 1) + ': ' + msToDisplay(lapElapsed);
    }
    sw.raf = requestAnimationFrame(swTick);
}

swStartStop.addEventListener('click', function () {
    if (!sw.running) {
        // Start
        sw.startTs  = performance.now();
        sw.running  = true;
        swLapBtn.disabled        = false;
        swResetBtn.style.display = 'none';
        swSaveBtn.style.display  = 'none';
        this.innerHTML = '<i class="bi bi-stop-fill"></i> <?= h(__('Stop')) ?>';
        this.className = 'btn btn-danger flex-fill fw-bold';
        this.style.cssText = 'font-size:1.4rem; height:4rem';
        swTick();
    } else {
        // Stop
        sw.elapsed += performance.now() - sw.startTs;
        sw.running = false;
        cancelAnimationFrame(sw.raf);
        swDisplay.textContent = msToDisplay(sw.elapsed);
        swCurrentLap.textContent = '';
        swLapBtn.disabled        = true;
        swResetBtn.style.display = '';
        swSaveBtn.style.display  = '';
        this.innerHTML = '<i class="bi bi-play-fill"></i> <?= h(__('Start')) ?>';
        this.className = 'btn btn-success flex-fill fw-bold';
        this.style.cssText = 'font-size:1.4rem; height:4rem';
    }
});

swLapBtn.addEventListener('click', function () {
    if (!sw.running) return;
    const total   = sw.elapsed + (performance.now() - sw.startTs);
    const lapTime = total - sw.lastLapElapsed;
    sw.laps.push({ cumulative: total, lapTime: lapTime });
    sw.lastLapElapsed = total;
    swRenderLaps();
});

function swRenderLaps() {
    if (!sw.laps.length) { swLapsList.innerHTML = ''; return; }
    swLapsList.innerHTML = sw.laps.map((l, i) =>
        `<div class="d-flex justify-content-between text-secondary" style="font-family:monospace; font-size:.8rem; padding:1px 0">
            <span>Lap ${i+1}</span>
            <span>${msToDisplay(l.lapTime)}</span>
            <span class="text-secondary" style="opacity:.6">${msToDisplay(l.cumulative)}</span>
         </div>`
    ).reverse().join('');
}

swResetBtn.addEventListener('click', function () {
    if (sw.running) return;
    sw = { running: false, startTs: 0, elapsed: 0, laps: [], lastLapElapsed: 0, raf: null };
    swDisplay.textContent = '00:00.00';
    swCurrentLap.textContent = '';
    swLapsList.innerHTML = '';
    swSaveBtn.style.display  = 'none';
    swResetBtn.style.display = 'none';
    swStartStop.innerHTML = '<i class="bi bi-play-fill"></i> <?= h(__('Start')) ?>';
    swStartStop.className = 'btn btn-success flex-fill fw-bold';
});

// ── Save form ──────────────────────────────────────────────────────────────

swSaveBtn.addEventListener('click', function () {
    // Populate form
    const cs = msToCentiseconds(sw.elapsed);
    document.getElementById('sw-form-time-cs').value = cs;
    document.getElementById('sw-form-time-display').value = msToDisplay(sw.elapsed);

    // Laps summary
    const lapSummary = document.getElementById('sw-laps-summary');
    if (sw.laps.length) {
        lapSummary.textContent = LAPS_RECORDED.replace('{0}', sw.laps.length);
    } else {
        lapSummary.textContent = '';
    }

    // Reset state
    document.getElementById('sw-swimmer-id').value = '';
    document.getElementById('sw-swimmer-search').value = '';
    document.getElementById('sw-swimmer-selected').style.display = 'none';
    document.getElementById('sw-swimmer-results').style.display = 'none';
    document.getElementById('sw-form-msg').innerHTML = '';
    document.getElementById('sw-form-submit').disabled = false;
    swSelectedStroke = null;
    swSelectedDistance = null;
    document.querySelectorAll('.sw-stroke-btn').forEach(b => {
        b.classList.remove('btn-primary', 'active');
        b.classList.add('btn-outline-primary');
    });
    document.getElementById('sw-distance-row').style.display = 'none';
    resetVariationFields('sw');
    swHideLane();

    swFace.style.display     = 'none';
    swSaveForm.style.display = '';
});

document.getElementById('sw-form-cancel').addEventListener('click', function () {
    swSaveForm.style.display = 'none';
    swFace.style.display     = '';
});

// Swimmer search
let swSearchTimer = null;
let swSelectedStroke = null;
let swSelectedDistance = null;

document.getElementById('sw-swimmer-search').addEventListener('input', function () {
    clearTimeout(swSearchTimer);
    const q = this.value.trim();
    if (q.length < 2) {
        document.getElementById('sw-swimmer-results').style.display = 'none';
        return;
    }
    swSearchTimer = setTimeout(() => {
        apiGet('/season-practices/member-search/' + PRACTICE + '?q=' + encodeURIComponent(q)).then(rows => {
            const el = document.getElementById('sw-swimmer-results');
            if (!rows.length) { el.style.display = 'none'; return; }
            // The stopwatch does not exclude the swimmers already in the pool: those are
            // precisely the ones there is a time to record for.
            el.innerHTML = rows.map(r =>
                swimmerSuggestion(r, `data-user-id="${r.user_id}"`)
            ).join('');
            el.style.display = '';
            el.querySelectorAll('button').forEach(btn => {
                btn.addEventListener('click', function () {
                    document.getElementById('sw-swimmer-id').value = this.dataset.userId;
                    document.getElementById('sw-swimmer-search').value = '';
                    const sel = document.getElementById('sw-swimmer-selected');
                    sel.textContent = '✓ ' + this.dataset.name;
                    sel.style.display = '';
                    el.style.display = 'none';
                    const row = rows.find(r => String(r.user_id) === this.dataset.userId);
                    if (row && !row.attending) { swShowLane(row.usual_lanes || []); } else { swHideLane(); }
                });
            });
        }).catch(err => {
            const el = document.getElementById('sw-swimmer-results');
            el.innerHTML = '<div class="text-danger small p-2">'
                + <?= json_encode(__('Search failed.')) ?> + ' ' + escHtml(err.message || '') + '</div>';
            el.style.display = '';
        });
    }, 300);
});

/*
 * A coach saving a time for somebody not marked present marks them present, so they are offered a
 * lane -- their usual one here, if they have one. A member holding the stopwatch is not: taking
 * attendance is not theirs, and the row is not on their form.
 */
function swShowLane(usual) {
    const row = document.getElementById('sw-lane-row');
    if (!row) return;
    const select = document.getElementById('sw-lane');
    select.value = '';
    if (usual.length && select.querySelector('option[value="' + usual[0] + '"]')) {
        select.value = String(usual[0]);
    }
    row.style.display = '';
}

function swHideLane() {
    const row = document.getElementById('sw-lane-row');
    if (row) row.style.display = 'none';
}

// Returns the currently selected course length (25 or 50)
function getSelectedCourseLength() {
    <?php if ($needsCourseSelection): ?>
    const cid = parseInt(document.querySelector('input[name="sw-course"]:checked')?.value || '1');
    <?php else: ?>
    const cid = parseInt(document.getElementById('sw-course-fixed').value);
    <?php endif; ?>
    return cid === 2 ? 50 : 25;
}

// Render distance buttons, disabling 25m when long course is active
function renderDistanceButtons(distances) {
    const isLC = getSelectedCourseLength() === 50;
    const dd   = document.getElementById('sw-distances');
    dd.innerHTML = distances.map(d => {
        const disabled = (d === 25 && isLC) ? ' disabled title="' + <?= json_encode(__('Not available in long course')) ?> + '"' : '';
        return `<button type="button" class="btn btn-outline-secondary sw-dist-btn"${disabled} data-dist="${d}">${d}m</button>`;
    }).join('');
    dd.querySelectorAll('.sw-dist-btn').forEach(db => {
        db.addEventListener('click', function () {
            swSelectedDistance = parseInt(this.dataset.dist);
            dd.querySelectorAll('.sw-dist-btn').forEach(b => {
                b.classList.remove('btn-secondary', 'active');
                b.classList.add('btn-outline-secondary');
            });
            this.classList.remove('btn-outline-secondary');
            this.classList.add('btn-secondary', 'active');
        });
    });
}

// Stroke selection
document.querySelectorAll('.sw-stroke-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        swSelectedStroke   = this.dataset.code;
        swSelectedDistance = null;
        document.querySelectorAll('.sw-stroke-btn').forEach(b => {
            b.classList.remove('btn-primary', 'active');
            b.classList.add('btn-outline-primary');
        });
        this.classList.remove('btn-outline-primary');
        this.classList.add('btn-primary', 'active');

        // Show distances for this stroke
        const distances = EVENT_GRID[swSelectedStroke] || [];
        const dr = document.getElementById('sw-distance-row');
        const dd = document.getElementById('sw-distances');
        renderDistanceButtons(distances);
        dr.style.display = '';
    });
});

// When course changes, re-render distance buttons so 25m enable/disable is updated
<?php if ($needsCourseSelection): ?>
document.querySelectorAll('input[name="sw-course"]').forEach(radio => {
    radio.addEventListener('change', function () {
        if (swSelectedStroke) {
            swSelectedDistance = null;
            renderDistanceButtons(EVENT_GRID[swSelectedStroke] || []);
        }
    });
});
<?php endif; ?>

// Submit time entry
let swSaveKey = newSaveKey();
swResetBtn.addEventListener('click', function () { swSaveKey = newSaveKey(); });
document.getElementById('sw-form-submit').addEventListener('click', function () {
    const userId     = document.getElementById('sw-swimmer-id').value;
    const totalTime  = parseInt(document.getElementById('sw-form-time-cs').value);
    const msgEl      = document.getElementById('sw-form-msg');
    <?php if ($needsCourseSelection): ?>
    const courseId   = parseInt(document.querySelector('input[name="sw-course"]:checked')?.value || '1');
    <?php else: ?>
    const courseId   = parseInt(document.getElementById('sw-course-fixed').value);
    <?php endif; ?>

    if (!userId)           { msgEl.innerHTML = '<span class="text-danger"><?= h(__('Please select a swimmer.')) ?></span>'; return; }
    if (!swSelectedStroke) { msgEl.innerHTML = '<span class="text-danger"><?= h(__('Please select a stroke.')) ?></span>'; return; }
    if (!swSelectedDistance){ msgEl.innerHTML = '<span class="text-danger"><?= h(__('Please select a distance.')) ?></span>'; return; }

    this.disabled = true;
    msgEl.innerHTML = '<span class="text-muted"><?= h(__('Saving…')) ?></span>';

    // Build laps array — each lap = 2 lengths (timer is at one end of the pool)
    const courseLength = courseId === 2 ? 50 : 25; // LC = 50 m, SC = 25 m
    const lapsPayload = {};
    sw.laps.forEach((l, i) => {
        lapsPayload['laps[' + i + '][distance]']        = (i + 1) * 2 * courseLength;
        lapsPayload['laps[' + i + '][lap_time]']        = msToCentiseconds(l.lapTime);
        lapsPayload['laps[' + i + '][cumulative_time]'] = msToCentiseconds(l.cumulative);
    });

    const laneRow = document.getElementById('sw-lane-row');
    apiPost('/season-practices/save-time-entry/' + PRACTICE, {
        user_id:        userId,
        stroke_code:    swSelectedStroke,
        distance:       swSelectedDistance,
        swim_course_id: courseId,
        total_time:     totalTime,
        variation:      variationValue('sw'),
        note:           document.getElementById('sw-note').value,
        save_key:       swSaveKey,
        lane:           laneRow && laneRow.style.display !== 'none' ? document.getElementById('sw-lane').value : '',
        ...lapsPayload,
    }).then(d => {
        if (d.error) {
            msgEl.innerHTML = '<span class="text-danger">' + escHtml(d.error) + '</span>';
            this.disabled = false;
        } else {
            msgEl.innerHTML = '<span class="text-success"><?= h(__('Saved!')) ?></span>';
            setTimeout(() => {
                swSaveForm.style.display = 'none';
                swFace.style.display = '';
                swResetBtn.click();
                loadPracticeTimes();
                if (d.marked_present) loadAttPanel();
            }, 1200);
        }
    }).catch(err => {
        msgEl.innerHTML = '<span class="text-danger">' + escHtml(err.message) + '</span>';
        this.disabled = false;
    });
});

// Reset stopwatch state when modal is closed
document.getElementById('sw-modal-close').addEventListener('click', function () {
    if (sw.running) { swStartStop.click(); } // stop if running
});

// ════════════════════════════════════════════════════════════════════════════
<?php endif; // stopwatch widget ?>

<?php // Closes the `if (IS_LOGGED_IN) {` opened further up, which is emitted
      // unconditionally — so this must be too. It used to sit inside the
      // stopwatch block above, and the stopwatch only renders from five minutes
      // before a practice to five minutes after. Outside that window the brace
      // simply vanished and the whole script failed to parse, which took the
      // attendance panel and both swimmer searches down with it: a spinner that
      // never resolved and a search box that did nothing. Attendance has no
      // closing time by design, so this broke exactly the after-the-fact tidying
      // up the rest of the code goes out of its way to allow. ?>
} // end if (IS_LOGGED_IN)

// PRACTICE TIMES CARD
// ════════════════════════════════════════════════════════════════════════════

let ptCan = {edit: false, delete: false};
let ptEntries = [];

function loadPracticeTimes() {
    const body = document.getElementById('practice-times-body');
    body.innerHTML = '<div class="text-center text-muted py-3 small">'
        + '<div class="spinner-border spinner-border-sm me-1"></div><?= h(__('Loading…')) ?></div>';

    apiGet('/season-practices/practice-times-data/' + PRACTICE).then(data => {
        ptCan = data.can || ptCan;
        ptEntries = data.entries || [];
        renderPracticeTimes(ptEntries);
    }).catch(() => {
        body.innerHTML = '<div class="p-3 text-danger small"><?= h(__('Failed to load times.')) ?></div>';
    });
}

const PT = {
    course:     {25: <?= json_encode(__('short course')) ?>, 50: <?= json_encode(__('long course')) ?>},
    pb:         <?= json_encode(__('Personal best {0}')) ?>,
    noPb:       <?= json_encode(__('No personal best yet')) ?>,
    club:       <?= json_encode(__('Club record {0}')) ?>,
    record:     <?= json_encode(__('{0} record {1}')) ?>,
    noCourse:   <?= json_encode(__('No course recorded, so not compared')) ?>,
    variation:  <?= json_encode(__('Not compared: not the full stroke')) ?>,
    edit:       <?= json_encode(__('Correct')) ?>,
    save:       <?= json_encode(__('Save')) ?>,
    cancel:     <?= json_encode(__('Cancel')) ?>,
    fullStroke: <?= json_encode(__('Full stroke')) ?>,
    confirmDel: <?= json_encode(__('Delete this time entry?')) ?>,
};
const VARIATIONS = <?= json_encode($variationLabels) ?>;

/* A time beside another: the other, and how far off it this one is. */
function ptVersus(template, other, extra) {
    const diff = other.difference;
    const sign = diff > 0 ? '+' : (diff < 0 ? '-' : '±');
    const cls  = diff <= 0 ? 'text-success' : 'text-body-secondary';
    const text = template.replace('{0}', extra !== undefined ? extra : csToDisplay(other.time))
        .replace('{1}', csToDisplay(other.time));
    return `<span class="text-nowrap">${escHtml(text)} <span class="${cls}">(${sign}${csToDisplay(Math.abs(diff))})</span></span>`;
}

function ptComparison(e) {
    if (e.variation) return `<span class="fst-italic">${escHtml(PT.variation)}</span>`;
    if (!e.comparable) return `<span class="fst-italic">${escHtml(PT.noCourse)}</span>`;
    const bits = [e.personal_best ? ptVersus(PT.pb, e.personal_best) : escHtml(PT.noPb)];
    if (e.club_record) bits.push(ptVersus(PT.club, e.club_record));
    (e.records || []).forEach(r => bits.push(ptVersus(PT.record, r, r.region)));
    return bits.join(' · ');
}

function renderPracticeTimes(entries) {
    const body    = document.getElementById('practice-times-body');
    const countEl = document.getElementById('practice-times-count');

    if (!entries.length) {
        countEl.style.display = 'none';
        body.innerHTML = '<div class="p-3 text-muted text-center small"><?= h(__('No times recorded yet.')) ?></div>';
        return;
    }

    countEl.textContent = (entries.length === 1 ? TIME_COUNT_ONE : TIME_COUNT_MANY)
        .replace('{0}', entries.length);
    countEl.style.display = '';

    // Group by event: stroke, distance, course, and what was swum if not the full stroke.
    const eventMap = {};
    const eventOrder = [];
    entries.forEach(e => {
        let key = e.distance + ' m ' + (STROKE_LABELS[e.stroke_code] || e.stroke_code);
        if (e.variation_label) key += ' — ' + e.variation_label;
        if (e.course) key += ' (' + PT.course[e.course] + ')';
        if (!eventMap[key]) { eventMap[key] = []; eventOrder.push(key); }
        eventMap[key].push(e);
    });

    let html = '<div class="list-group list-group-flush">';
    eventOrder.forEach(eventLabel => {
        html += `<div class="list-group-item list-group-item-light fw-semibold small py-1 px-3 text-muted">${escHtml(eventLabel)}</div>`;
        eventMap[eventLabel].forEach(e => {
            const hasSplits = e.splits && e.splits.length > 0;
            const splitsId  = 'pt-splits-' + e.id;
            html += `<div class="list-group-item px-3 py-2" id="pt-row-${e.id}">
              <div class="d-flex align-items-center gap-2">
                <span class="flex-grow-1 text-truncate">${escHtml(e.swimmer)}</span>
                <span class="font-monospace fw-semibold flex-shrink-0">${csToDisplay(e.time)}</span>`;
            if (hasSplits) {
                html += `<button class="btn btn-sm btn-outline-secondary flex-shrink-0"
                                 type="button" data-bs-toggle="collapse" data-bs-target="#${splitsId}"
                                 title="<?= h(__('Splits')) ?>"><i class="bi bi-chevron-down" style="font-size:.75rem"></i></button>`;
            }
            if (ptCan.edit) {
                html += `<button class="btn btn-sm btn-outline-secondary flex-shrink-0 pt-edit-btn"
                                 data-id="${e.id}" title="${escHtml(PT.edit)}"><i class="bi bi-pencil" style="font-size:.75rem"></i></button>`;
            }
            if (ptCan.delete) {
                html += `<button class="btn btn-sm btn-outline-danger flex-shrink-0 pt-delete-btn"
                                 data-id="${e.id}" title="<?= h(__('Delete')) ?>"><i class="bi bi-trash" style="font-size:.75rem"></i></button>`;
            }
            html += `</div>`;
            html += `<div class="small text-body-secondary mt-1">${ptComparison(e)}</div>`;
            if (e.note) {
                html += `<div class="small fst-italic text-body-secondary">${escHtml(e.note)}</div>`;
            }
            if (hasSplits) {
                html += `<div class="collapse" id="${splitsId}">
                  <table class="table table-sm table-borderless mb-0 mt-1 small">
                    <thead class="text-muted"><tr>
                      <th>#</th><th><?= h(__('Lap')) ?></th><th><?= h(__('Split')) ?></th><th><?= h(__('Cumulative')) ?></th>
                    </tr></thead><tbody>`;
                e.splits.forEach((s, i) => {
                    html += `<tr>
                      <td class="text-muted">${i + 1}</td>
                      <td class="text-muted">${s.distance}m</td>
                      <td class="font-monospace">${csToDisplay(s.lap_time)}</td>
                      <td class="font-monospace text-muted">${csToDisplay(s.cumulative_time)}</td>
                    </tr>`;
                });
                html += `</tbody></table></div>`;
            }
            html += `</div>`;
        });
    });
    html += '</div>';
    body.innerHTML = html;

    body.querySelectorAll('.pt-delete-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            if (!confirm(PT.confirmDel)) return;
            const b = this;
            b.disabled = true;
            apiPost('/season-practices/delete-time-entry/' + PRACTICE, {entry_id: b.dataset.id})
                .then(d => {
                    if (d.error) { alert(d.error); b.disabled = false; }
                    else { loadPracticeTimes(); }
                }).catch(() => { b.disabled = false; });
        });
    });
    body.querySelectorAll('.pt-edit-btn').forEach(btn => {
        btn.addEventListener('click', function () { ptEdit(Number(this.dataset.id)); });
    });
}

/*
 * Correcting a time in place: the time, what was swum, the note. The event stays as it was -- a time
 * under the wrong stroke is deleted and entered again.
 */
function ptEdit(id) {
    const e = ptEntries.find(x => x.id === id);
    const row = document.getElementById('pt-row-' + id);
    if (!e || !row) return;

    const options = [`<option value="">${escHtml(PT.fullStroke)}</option>`]
        .concat(Object.entries(VARIATIONS).map(([code, label]) =>
            `<option value="${escHtml(code)}"${e.variation === code ? ' selected' : ''}>${escHtml(label)}</option>`));
    row.innerHTML = `
      <div class="fw-semibold mb-1">${escHtml(e.swimmer)}</div>
      <div class="d-flex flex-wrap gap-2 align-items-start">
        <input type="text" class="form-control form-control-sm font-monospace pt-edit-time" style="max-width:8rem"
               value="${escHtml(csToDisplay(e.time))}" inputmode="decimal" aria-label="<?= h(__('Time')) ?>">
        <select class="form-select form-select-sm pt-edit-variation" style="max-width:10rem"
                aria-label="<?= h(__('Variation')) ?>">${options.join('')}</select>
        <input type="text" class="form-control form-control-sm pt-edit-note flex-grow-1" maxlength="500"
               value="${escHtml(e.note || '')}" aria-label="<?= h(__('Note')) ?>">
      </div>
      <div class="small mt-1 pt-edit-msg"></div>
      <div class="d-flex gap-2 mt-1">
        <button type="button" class="btn btn-sm btn-secondary pt-edit-cancel">${escHtml(PT.cancel)}</button>
        <button type="button" class="btn btn-sm btn-primary pt-edit-save">${escHtml(PT.save)}</button>
      </div>`;
    row.querySelector('.pt-edit-cancel').addEventListener('click', () => renderPracticeTimes(ptEntries));
    row.querySelector('.pt-edit-save').addEventListener('click', function () {
        this.disabled = true;
        apiPost('/season-practices/update-time-entry/' + PRACTICE, {
            entry_id:  id,
            time:      row.querySelector('.pt-edit-time').value,
            variation: row.querySelector('.pt-edit-variation').value,
            note:      row.querySelector('.pt-edit-note').value,
        }).then(d => {
            if (d.error) {
                row.querySelector('.pt-edit-msg').innerHTML = '<span class="text-danger">' + escHtml(d.error) + '</span>';
                this.disabled = false;
            } else {
                loadPracticeTimes();
            }
        }).catch(err => {
            row.querySelector('.pt-edit-msg').innerHTML = '<span class="text-danger">' + escHtml(err.message) + '</span>';
            this.disabled = false;
        });
    });
}

<?php if ($access->canEnterTimes()): ?>
<?= $this->element('practice_times/enter_times_script', compact('needsCourseSelection')) ?>
<?php endif; ?>

<?php if ($swimmersHidden === null): ?>
// Load on page load
loadPracticeTimes();
loadAttPanel();
<?php endif; ?>

})();
</script>

<?php
/**
 * Keep the session alive while a coach is running this practice (audit finding F11).
 *
 * Attendance and the stopwatch are used across a two-hour practice with long gaps between touches;
 * without this the idle timer would sign a coach out on the pool deck. `holdOpen()` pings the
 * keepalive endpoint while the page is visible and never shows the prompt. Gated on the same access
 * the two tools are gated on, so it only holds the page open for a leader during the practice's own
 * window -- not for a member idly reading a past practice. Deferred to `load` so the script the
 * layout puts at the end of <body> is defined by the time this runs.
 */
?>
<?php if ($access->canManageAttendance() || $access->canUseStopwatch() || $access->canEnterTimes()): ?>
<script>
window.addEventListener('load', function () {
    if (window.SessionTimeout) {
        window.SessionTimeout.holdOpen();
    }
});
</script>
<?php endif; ?>
