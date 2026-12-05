<?php
/**
 * Relay session partial — included by relay_management.php.
 * Expects $sess (MeetSession entity) and $medleyStrokes in scope.
 */
?>
<?php foreach ($sess->meet_session_events as $evt):
    $def     = $evt->swim_event?->swim_event_definition;
    $isRelay = !empty($def?->is_relay);
    if (!$isRelay) continue;

    $gender      = $evt->swim_event?->swim_gender;
    $genderName  = strtolower($gender?->name ?? '');
    $isMixed     = $genderName === 'mixed';
    $isMixedAttr = $isMixed ? '1' : '0';
    $teamSize    = $def?->swim_relay_size?->team_size ?? 4;
    $strokeName  = strtolower($def?->swim_stroke?->name ?? '');
    $isMedley    = str_contains($strokeName, 'medley');
    $dist        = $def?->distance !== null ? ((int)$def->distance) . 'm' : '';
    $evtLabel    = trim(implode(' ', array_filter([$dist, $def?->swim_stroke?->name ?? ''])));
    if ($gender) $evtLabel .= ' (' . $gender->name . ')';
?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-transparent d-flex align-items-center">
        <span class="fw-semibold">
            <span class="text-muted me-1"><?= __('Event') ?> <?= h($evt->event_number) ?></span>
            <?= h($evtLabel) ?>
            <span class="badge text-bg-warning ms-1"><?= __('Relay') ?></span>
            <?php if ($isMixed): ?><span class="badge text-bg-info ms-1"><?= __('Mixed') ?></span><?php endif; ?>
        </span>
        <!-- Add new team button -->
        <button class="btn btn-sm btn-outline-primary ms-auto"
                data-bs-toggle="collapse"
                data-bs-target="#add-team-form-<?= $evt->id ?>">
            <i class="bi bi-plus-circle me-1"></i><?= __('Add Team') ?>
        </button>
    </div>

    <!-- New team form (collapsed by default) -->
    <div class="collapse" id="add-team-form-<?= $evt->id ?>">
        <div class="card-body border-bottom bg-light">
            <form onsubmit="saveRelayTeam(this); return false;">
                <input type="hidden" name="meet_session_event_id" value="<?= $evt->id ?>">

                <!-- Team metadata -->
                <div class="row g-2 mb-3">
                    <div class="col-sm-4">
                        <label class="form-label small"><?= __('Team Name') ?> <span class="text-muted">(<?= __('optional') ?>)</span></label>
                        <input type="text" name="team_name" class="form-control form-control-sm" placeholder="<?= h(__('e.g. Team A')) ?>">
                    </div>
                    <div class="col-sm-3">
                        <label class="form-label small"><?= __('Club Code') ?></label>
                        <input type="text" name="club_code" class="form-control form-control-sm" placeholder="ABC">
                    </div>
                    <div class="col-sm-3">
                        <label class="form-label small"><?= __('Seed Time') ?> <span class="text-muted">(M:SS.HH)</span></label>
                        <?php // Read on the server by SwimTime::parse(), which takes what a coach types. ?>
                        <input type="text" name="seed_time" class="form-control form-control-sm"
                               placeholder="NT" pattern="^\d+:\d{2}[.,]\d{2}$|^\d+[.,]\d{2}$|^[Nn][Tt]$|^$">
                    </div>
                </div>

                <!-- Swimmer slots -->
                <label class="form-label small fw-semibold"><?= __('Swimmers') ?></label>
                <table class="table table-sm mb-3" style="max-width:420px">
                    <tbody>
                    <?php for ($pos = 1; $pos <= $teamSize; $pos++): ?>
                    <tr>
                        <td class="text-center text-muted align-middle" style="width:2.5rem">
                            <span class="fw-semibold"><?= $pos ?></span>
                            <?php if ($isMedley && isset($medleyStrokes[$pos])): ?>
                            <div class="text-muted" style="font-size:.7rem"><?= $medleyStrokes[$pos] ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="relay-slot-wrapper position-relative"
                                 data-gender="<?= h($genderName) ?>"
                                 data-mixed="<?= $isMixedAttr ?>"
                                 data-pos="<?= $pos ?>">
                                <input type="hidden" class="relay-member-id" value="">
                                <input type="text" class="form-control form-control-sm relay-member-search"
                                       placeholder="<?= __('Search by name or club…') ?>"
                                       autocomplete="off">
                                <div class="relay-typeahead-drop list-group shadow"
                                     style="display:none; position:absolute; z-index:1050; top:100%; left:0; right:0; max-height:180px; overflow-y:auto"></div>
                            </div>
                        </td>
                    </tr>
                    <?php endfor; ?>
                    </tbody>
                </table>

                <button type="submit" class="btn btn-sm btn-primary"><?= __('Save Team') ?></button>
            </form>
        </div>
    </div>

    <!-- Existing teams -->
    <div class="card-body">
        <?php if (empty($evt->meet_relay_teams)): ?>
        <p class="text-muted small mb-0">
            <?= __('No teams yet. Click "Add Team" to create the first relay team for this event.') ?>
        </p>
        <?php else: ?>
        <div class="row g-3">
            <?php foreach ($evt->meet_relay_teams as $team):
                // Index existing members by position
                $memberByPos = [];
                foreach ($team->meet_relay_team_members ?? [] as $m) {
                    $memberByPos[$m->position] = $m;
                }
            ?>
            <div class="col-lg-6" data-team-id="<?= $team->id ?>">
                <div class="card border shadow-none h-100">
                    <div class="card-header py-2 d-flex align-items-center">
                        <div>
                            <span class="fw-semibold">
                                <?= h($team->team_name ?? __('Team {0}', $team->id)) ?>
                            </span>
                            <?php if ($team->club_code): ?>
                            <span class="badge text-bg-secondary ms-1"><?= h($team->club_code) ?></span>
                            <?php endif; ?>
                            <?php if ($team->seed_time !== null): ?>
                            <span class="text-muted small ms-2 font-monospace">
                                <?= h(\App\Lib\SwimTime::format($team->seed_time)) ?>
                            </span>
                            <?php endif; ?>
                            <?php if ($isMixed): ?>
                            <span class="badge text-bg-info ms-1 mixed-count"></span>
                            <?php endif; ?>
                        </div>
                        <button class="btn btn-sm btn-outline-danger ms-auto"
                                onclick="deleteRelayTeam(<?= $team->id ?>)">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-sm mb-0">
                            <tbody>
                            <?php for ($pos = 1; $pos <= $teamSize; $pos++):
                                $member  = $memberByPos[$pos] ?? null;
                                $swimmer = $member?->meet_swimmer;
                                $currentId = $member?->meet_swimmer_id ?? '';
                                // Display label for pre-filled slot
                                $displayName = '';
                                if ($swimmer) {
                                    $displayName = trim(($swimmer->last_name ?? '') . ', ' . ($swimmer->first_name ?? ''));
                                    if ($swimmer->club_code) $displayName .= ' (' . $swimmer->club_code . ')';
                                }
                            ?>
                            <tr>
                                <td class="text-center text-muted align-middle" style="width:2.5rem">
                                    <span class="fw-semibold"><?= $pos ?></span>
                                    <?php if ($isMedley && isset($medleyStrokes[$pos])): ?>
                                    <div class="text-muted" style="font-size:.7rem"><?= $medleyStrokes[$pos] ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="relay-slot-wrapper position-relative"
                                         data-team-id="<?= $team->id ?>"
                                         data-pos="<?= $pos ?>"
                                         data-gender="<?= h($genderName) ?>"
                                         data-mixed="<?= $isMixedAttr ?>">
                                        <input type="hidden" class="relay-member-id" value="<?= h($currentId) ?>">
                                        <input type="text" class="form-control form-control-sm relay-member-search"
                                               value="<?= h($displayName) ?>"
                                               placeholder="<?= __('Search by name or club…') ?>"
                                               autocomplete="off">
                                        <div class="relay-typeahead-drop list-group shadow"
                                             style="display:none; position:absolute; z-index:1050; top:100%; left:0; right:0; max-height:180px; overflow-y:auto"></div>
                                    </div>
                                </td>
                            </tr>
                            <?php endfor; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>
