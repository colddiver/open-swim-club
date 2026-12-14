<?php
/**
 * One practice row, shared by the two views on the Season Manager practices
 * screen: grouped by weekday (where the time and place live in a slot header
 * above the row) and flat chronological (where each row must carry them).
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonPractice $practice
 * @var \App\Model\Entity\Season $season
 * @var string $today             Y-m-d
 * @var string $base              Season-manager URL prefix
 * @var array  $attendanceCounts  [practice_id => count]
 * @var array  $laneCounts        [practice_id => ['total' => int, 'lanes' => [lane => int], 'no_lane' => int]]
 * @var array  $seasonCoaches     [coach_id => name]
 * @var bool   $showSlot          Render weekday, time and place on the row.
 * @var string $returnUrl         Where delete comes back to.
 * @var array<int, mixed> $boardWaiting Practices with a board photo and no workout, by id.
 */
$showSlot  = $showSlot  ?? false;
$boardWaiting = $boardWaiting ?? [];
$returnUrl = $returnUrl ?? ($base . '/practices/' . $season->id);
?>
<?php
                $dateStr  = $practice->date->format('Y-m-d');
                $isPast   = $dateStr < $today;
                $isFuture = $dateStr >= $today;
                // Today's practice is not "past" -- it still counts as scheduled for coach
                // assignment -- but by the time anyone opens this screen it has nearly always
                // already been swum, so attendance for it is real and must show. FB-0016.
                $hasHappened = $dateStr <= $today;
                $coaches  = $practice->club_coaches ?? [];
                $noCoach  = $isFuture && empty($coaches) && !$practice->is_cancelled;
                $rowClass = $practice->is_cancelled ? 'text-muted text-decoration-line-through'
                          : ($noCoach ? 'table-warning' : '');
                /*
                 * A practice moved off the weekly pattern says so here, as it does on every other
                 * screen that lists practices -- the club's own practice list, the coaching
                 * screen, the home page. This one is where a registrar moves a practice in the
                 * first place, and it was the only one that never showed the result. FB-0035.
                 *
                 * A badge rather than a row colour: on this screen yellow already means "nobody is
                 * coaching this yet", and a colour that means two things is a colour people stop
                 * reading. Cancelled wins over irregular, because the hour a practice is not being
                 * held at is of no interest.
                 */
                $isIrregular = !empty($practice->is_not_regular_datetime) && !$practice->is_cancelled;
            ?>
            <tr class="<?= $rowClass ?>">
                <td class="text-nowrap ps-4" style="width:160px">
                    <?php if ($noCoach): ?>
                    <i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>
                    <?php endif; ?>
                    <?= h($practice->date->i18nFormat($showSlot ? 'EEE d MMM y' : \IntlDateFormatter::MEDIUM)) ?>
                    <?php if ($practice->is_cancelled): ?>
                    <span class="badge text-bg-danger ms-1"><?= __('Cancelled') ?></span>
                    <?php endif; ?>
                    <?php if (isset($boardWaiting[$practice->id])): ?>
                    <?= $this->Html->link(
                        '<i class="bi bi-camera me-1" aria-hidden="true"></i>' . __('Photo, no workout'),
                        ['prefix' => false, 'controller' => 'SeasonPractices', 'action' => 'view', $practice->id],
                        ['class' => 'badge text-bg-info text-decoration-none ms-1', 'escapeTitle' => false,
                         'title' => __('The board was photographed; build the workout from it on the practice page.')]
                    ) ?>
                    <?php endif; ?>
                    <?php if ($isIrregular): ?>
                    <span class="badge text-bg-warning ms-1"><i
                            class="bi bi-exclamation-triangle-fill me-1"
                            aria-hidden="true"></i><?= __('Irregular schedule') ?></span>
                    <?php endif; ?>
                </td>


                <?php if ($showSlot): ?>
                <td class="text-nowrap small" style="width:190px">
                    <?= h($practice->start_time->i18nFormat(\IntlDateFormatter::SHORT)) ?>
                    – <?= h($practice->end_time->i18nFormat(\IntlDateFormatter::SHORT)) ?>
                    <div class="text-muted"><?= h($practice->place->name ?? '—') ?></div>
                </td>
                <?php endif; ?>
                <td>
                    <?php /* ── Assigned coaches ── */ ?>
                    <?php foreach ($coaches as $coach):
                        $isPaid = !empty($coach->_joinData) && $coach->_joinData->is_paid;
                    ?>
                    <span class="badge <?= $isPaid ? 'bg-success' : 'bg-primary' ?> me-1 mb-1"
                          <?= ($isPaid && $isPast) ? 'title="' . __('Payment issued') . '"' : '' ?>>
                        <?= h($coach->user->full_name ?? '—') ?>
                        <?php if (!$practice->is_cancelled):
                            if ($isPast && $isPaid) {
                                $confirmMsg = __('A payment has already been issued for this coach for this practice. Removing them will NOT reverse the payment. Remove anyway?');
                            } elseif ($isPast) {
                                $confirmMsg = __('This is a past practice. Are you sure you want to remove this coach?');
                            } else {
                                $confirmMsg = null;
                            }
                            $unassignOpts = ['url' => $base . '/unassign-coach/' . $season->id . '?redirect=' . urlencode($returnUrl), 'style' => 'display:inline'];
                            if ($confirmMsg !== null) {
                                $unassignOpts['onsubmit'] = 'return confirm(' . json_encode($confirmMsg) . ')';
                            }
                        ?>
                        <?= $this->Form->create(null, $unassignOpts) ?>
                        <input type="hidden" name="practice_id" value="<?= $practice->id ?>">
                        <input type="hidden" name="coach_id"    value="<?= h($coach->id) ?>">
                        <button type="submit" class="btn btn-link p-0 ms-1 text-white lh-1"
                                style="font-size:.85em" title="<?= __('Remove') ?>">
                            <i class="bi bi-x-circle-fill"></i>
                        </button>
                        <?= $this->Form->end() ?>
                        <?php endif; ?>
                    </span>
                    <?php endforeach; ?>

                    <?php /* ── Add coach picker ── */ ?>
                    <?php if (!$practice->is_cancelled && !empty($seasonCoaches)):
                        $assignedIds = array_map(fn($c) => (string)$c->id, $coaches);
                        $available   = array_filter($seasonCoaches, fn($name, $cid) => !in_array((string)$cid, $assignedIds, true), ARRAY_FILTER_USE_BOTH);
                    ?>
                    <?php if (!empty($available)): ?>
                    <?= $this->Form->create(null, ['url' => $base . '/assign-coach/' . $season->id . '?redirect=' . urlencode($returnUrl), 'class' => 'd-inline-flex gap-1 align-items-center']) ?>
                    <input type="hidden" name="practice_id" value="<?= $practice->id ?>">
                    <select name="coach_id" class="form-select form-select-sm" style="max-width:160px" required>
                        <option value=""><?= __('+ Coach') ?></option>
                        <?php foreach ($available as $cid => $cname): ?>
                        <option value="<?= h($cid) ?>"><?= h($cname) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-lg"></i></button>
                    <?= $this->Form->end() ?>
                    <?php endif; ?>
                    <?php endif; ?>
                </td>

                <td class="text-center small" style="width:110px">
                    <?php if ($hasHappened):
                        // Members and guests: a guest takes a place in the water too.
                        $tally = $laneCounts[$practice->id] ?? ['total' => 0, 'lanes' => [], 'no_lane' => 0];
                        $count = $tally['total'];
                        // Swimmers per lane at this practice, or its pool's usual: null flags nothing.
                        $laneCapacity = \App\Service\LaneCrowding::laneCapacityOf($practice);
                        $over  = \App\Service\LaneCrowding::overCapacity($tally['lanes'], $laneCapacity);
                        $parts = [];
                        foreach ($tally['lanes'] as $lane => $lc) { $parts[] = __('Lane {0}: {1}', $lane, $lc); }
                        if ($tally['no_lane'] > 0) { $parts[] = __('No lane: {0}', $tally['no_lane']); }
                    ?>
                    <?php if ($count > 0 && $over === []): ?>
                    <span class="badge bg-secondary" title="<?= h(implode(' | ', $parts)) ?>"><i class="bi bi-people-fill me-1"></i><?= $count ?></span>
                    <?php elseif ($count > 0): ?>
                    <?php /* Over capacity says which lane on the row itself, not only in a tooltip: an
                             executive reading down a season wants to see "lane 5 again" without
                             hovering over every badge, and a phone has no hover at all. */ ?>
                    <span class="badge bg-danger" title="<?= h(implode(' | ', $parts)) ?>"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i><?= $count ?></span>
                    <div class="text-danger small lh-sm mt-1">
                        <?php foreach ($over as $lane => $lc): ?>
                        <div class="text-nowrap"><?= h(__('Lane {0}: {1}/{2}', $lane, $lc, $laneCapacity)) ?></div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <span class="text-muted small"><i class="bi bi-people text-muted"></i> 0</span>
                    <?php endif; ?>
                    <?php endif; ?>
                </td>

                <td class="text-end text-nowrap" style="width:170px">
                    <?= $this->Html->link('<i class="bi bi-eye"></i>', '/season-practices/view/' . $practice->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]) ?>
                    <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/season/practices/edit/' . $practice->id . '?redirect=' . urlencode($returnUrl), ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]) ?>
                    <?php
                    // Removing a date the recurring schedule should not have made
                    // -- a holiday, a pool closure. Mirrors what
                    // PracticesController::delete() will actually allow, so the
                    // button is absent rather than bouncing off a flash message:
                    // for anyone but a superuser, future dates with nobody marked
                    // present. A coach being assigned is fine, since the practice
                    // has not happened.
                    $identity   = $this->getRequest()->getAttribute('identity');
                    $isExempt   = (bool)$identity?->get('is_superuser') || $identity?->get('role') === 'superuser';
                    $attended   = (int)($attendanceCounts[$practice->id] ?? 0);
                    $blockedBy  = $isPast ? __('it has already taken place')
                                : ($attended > 0 ? __('people are marked present') : null);
                    $mayDelete  = $isExempt || $blockedBy === null;
                    $delWhy = __('Did you mean to cancel it instead? A cancelled practice is announced in the newsletter; a deleted one leaves no trace, and the newsletter will say every practice ran at its regular hours.');
                    $delConfirm = $attended > 0
                        ? __('This practice has {0} attendance record(s). Deleting it removes them too.', $attended) . "\n\n" . $delWhy
                        : __('Delete this practice permanently?') . "\n\n" . $delWhy;
                    ?>
                    <?php // Cancel first, and one click: it is what is nearly always
                          // meant, and the newsletter's practice-changes section is
                          // built from cancelled and moved practices, so a cancelled
                          // week reaches members and a deleted one cannot. ?>
                    <?= $this->Form->postLink(
                        $practice->is_cancelled
                            ? '<i class="bi bi-arrow-counterclockwise"></i>'
                            : '<i class="bi bi-slash-circle"></i>',
                        $base . '/toggle-cancelled/' . $season->id . '/' . $practice->id
                            . '?redirect=' . urlencode($returnUrl),
                        ['class' => 'btn btn-sm ' . ($practice->is_cancelled ? 'btn-outline-success' : 'btn-outline-warning'),
                         'escape' => false,
                         'title'  => $practice->is_cancelled ? __('Put this practice back on') : __('Cancel this practice')]
                    ) ?>
                    <?php if ($mayDelete): ?>
                    <?= $this->Form->postLink(
                        '<i class="bi bi-trash"></i>',
                        '/admin/season/practices/delete/' . $practice->id . '?redirect=' . urlencode($returnUrl),
                        ['class' => 'btn btn-sm btn-outline-danger', 'escape' => false,
                         'title' => __('Delete'), 'confirm' => $delConfirm]
                    ) ?>
                    <?php else: ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary" disabled
                            title="<?= h(__('Cannot be deleted: {0}.', $blockedBy)) ?>">
                        <i class="bi bi-trash"></i>
                    </button>
                    <?php endif; ?>
                </td>
            </tr>
