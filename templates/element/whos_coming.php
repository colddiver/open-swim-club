<?php
/**
 * Who's Coming widget — attendance + carpooling.
 *
 * Works for both meets and club events. The two differ in one way:
 *   $needsAttendance = true  → a row in the DB means the user explicitly said
 *                              "I'm going" (external-individual meets & club events).
 *                              Ride flags are optional on top of that.
 *   $needsAttendance = false → a row means the user opted in to carpooling only;
 *                              attendance is already tracked by site registration
 *                              (internally-hosted meets and club-managed-external meets).
 *
 * Meet participants carry an `is_attending` flag; club_event_participants has no such column,
 * so a club event leaves `$attendanceFlag` out and every row counts as going.
 *
 * @var \App\View\AppView $this
 * @var iterable         $participants      All participant records for this event/meet, with Users contained
 * @var object|null      $myParticipant     Current user's participant record (or null)
 * @var object|null      $identity          Authenticated user identity (or null)
 * @var string           $participateUrl    POST URL for the participate action
 * @var string           $loginRedirectUrl  URL to redirect back to after login
 * @var bool             $mayReadNames      Whether this reader is told who, or only how many (WhosComing)
 * @var bool             $needsAttendance   Whether explicit "I'm going" is required
 * @var string|null      $attendanceFlag    The field saying a row is going, if the rows have one
 */

$attendanceFlag ??= null;

$goingList     = [];
$offerRideList = [];
$needRideList  = [];

foreach ($participants as $p) {
    $isAttending = $attendanceFlag === null || (bool)$p->get($attendanceFlag);
    if ($needsAttendance && !$isAttending) continue;
    $fullName = h(trim(($p->user->first_name ?? '') . ' ' . ($p->user->last_name ?? '')));
    $goingList[] = $fullName;
    if (!empty($p->is_providing_transportation)) $offerRideList[] = $fullName;
    if (!empty($p->is_needing_transportation))   $needRideList[]  = $fullName;
}

$iAmGoing = $myParticipant && (!$needsAttendance || $attendanceFlag === null || (bool)$myParticipant->get($attendanceFlag));
?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-transparent d-flex align-items-center">
        <span class="fw-semibold small">
            <i class="bi bi-people me-1 text-primary"></i>
            <?= __("Who's Coming") ?>
            <?php if (!empty($goingList)): ?>
            <span class="badge text-bg-secondary ms-1"><?= count($goingList) ?></span>
            <?php endif; ?>
        </span>
    </div>
    <div class="card-body">

        <?php if ($goingList !== [] && !$mayReadNames): ?>
        <p class="small mb-2">
            <?= __n('{0} person is going.', '{0} people are going.', count($goingList), count($goingList)) ?>
            <span class="text-muted"><?= __('Club members can see who, and who is sharing a ride.') ?></span>
        </p>
        <?php elseif (!empty($goingList)): ?>
        <p class="small mb-2"><?= implode(', ', $goingList) ?></p>
        <?php else: ?>
        <p class="text-muted small mb-2"><?= __("No one has indicated they're going yet.") ?></p>
        <?php endif; ?>

        <?php if ($mayReadNames && $offerRideList !== []): ?>
        <p class="small mb-1">
            <i class="bi bi-car-front me-1 text-success"></i>
            <strong><?= __('Offering a ride:') ?></strong> <?= implode(', ', $offerRideList) ?>
        </p>
        <?php endif; ?>
        <?php if ($mayReadNames && $needRideList !== []): ?>
        <p class="small mb-2">
            <i class="bi bi-sign-stop me-1 text-warning"></i>
            <strong><?= __('Looking for a ride:') ?></strong> <?= implode(', ', $needRideList) ?>
        </p>
        <?php endif; ?>

        <?php if ($identity): ?>
        <hr class="my-3">

        <?php if ($needsAttendance && !$iAmGoing): ?>
            <!-- Step 1: declare attendance -->
            <?= $this->Form->create(null, ['url' => $participateUrl, 'method' => 'post']) ?>
            <input type="hidden" name="is_attending" value="1">
            <button type="submit" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-check2 me-1"></i><?= __("I'm going") ?>
            </button>
            <?= $this->Form->end() ?>

        <?php else: ?>
            <!-- Ride preference form -->
            <?= $this->Form->create(null, ['url' => $participateUrl, 'method' => 'post']) ?>
            <?php if ($needsAttendance): ?>
            <input type="hidden" name="is_attending" value="1">
            <?php endif; ?>

            <div class="d-flex flex-wrap gap-3 mb-3">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox"
                           name="is_providing_transportation" id="ride-offer-<?= md5($participateUrl) ?>" value="1"
                           <?= !empty($myParticipant?->is_providing_transportation) ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="ride-offer-<?= md5($participateUrl) ?>">
                        <i class="bi bi-car-front me-1 text-success"></i><?= __('I can offer a ride') ?>
                    </label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox"
                           name="is_needing_transportation" id="ride-need-<?= md5($participateUrl) ?>" value="1"
                           <?= !empty($myParticipant?->is_needing_transportation) ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="ride-need-<?= md5($participateUrl) ?>">
                        <i class="bi bi-sign-stop me-1 text-warning"></i><?= __('I need a ride') ?>
                    </label>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary"><?= __('Save') ?></button>
            <?= $this->Form->end() ?>

            <?php if ($needsAttendance && $iAmGoing): ?>
                <?= $this->Form->create(null, ['url' => $participateUrl, 'method' => 'post']) ?>
                <?php /* submitting without is_attending triggers deletion */ ?>
                <button type="submit" class="btn btn-sm btn-outline-secondary">
                    <?= __("I'm not going") ?>
                </button>
                <?= $this->Form->end() ?>
            <?php endif; ?>
            </div>

        <?php endif; ?>

        <?php else: ?>
        <p class="text-muted small mb-0">
            <?= $this->Html->link(__('Log in'), '/login?redirect=' . urlencode($loginRedirectUrl)) ?>
            <?= __("to indicate you're going or share ride options.") ?>
        </p>
        <?php endif; ?>

    </div>
</div>
