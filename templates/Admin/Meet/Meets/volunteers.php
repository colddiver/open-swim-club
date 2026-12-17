<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var \App\Model\Entity\MeetSession[] $sessions
 * @var \App\Model\Entity\MeetVolunteer[] $volunteers
 * @var array $bySessionRole   [session_id => [role_id => MeetVolunteer[]]]
 * @var \App\Model\Entity\MeetVolunteer[] $unassigned
 */

use App\Lib\LocalDate;

$this->assign('title', $title ?? '');
?>

<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'volunteers']) ?>

<div class="d-flex align-items-center justify-content-between mb-3">
    <span class="badge text-bg-secondary"><?= __('{0} registered', count($volunteers)) ?></span>
    <a href="<?= h($this->Back->from('/admin/email/campaigns/add?recipient_type=volunteers&meet_id=' . $meet->id)) ?>"
       class="btn btn-sm btn-outline-info">
        <i class="bi bi-envelope me-1"></i><?= __('Email Volunteers') ?>
    </a>
</div>

<?php if (empty($volunteers) && empty($sessions)): ?>
<div class="alert alert-secondary"><?= __('No volunteers have registered for this meet.') ?></div>
<?php return; ?>
<?php endif; ?>

<?php foreach ($sessions as $sess):
    $requirements    = $sess->meet_session_role_requirements ?? [];
    $sessRoleMap     = $bySessionRole[$sess->id] ?? [];

    // Tally totals for the header badge
    $totalNeeded = 0;
    $totalFilled = 0;
    foreach ($requirements as $req) {
        $totalNeeded += (int)$req->required_count;
        $totalFilled += count($sessRoleMap[$req->meet_role_id] ?? []);
    }
    // Volunteers assigned to roles with no requirement still count as filled
    $reqRoleIds = array_column($requirements, 'meet_role_id');
    foreach ($sessRoleMap as $roleId => $vols) {
        if (!in_array($roleId, $reqRoleIds)) {
            $totalFilled += count($vols);
        }
    }

    $badgeClass = $totalNeeded > 0
        ? ($totalFilled >= $totalNeeded ? 'success' : ($totalFilled > 0 ? 'warning' : 'danger'))
        : 'secondary';
?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header d-flex align-items-center">
        <div>
            <span class="fw-semibold"><?= hd($sess->name ?? '') ?></span>
            <?php if ($sess->date): ?>
            <span class="text-muted small ms-2"><?= h($sess->date->i18nFormat(IntlDateFormatter::MEDIUM)) ?></span>
            <?php endif; ?>
            <?php if ($sess->start_time): ?>
            <span class="text-muted small ms-1"><?= h(LocalDate::time($sess->start_time)) ?></span>
            <?php endif; ?>
        </div>
        <?php if ($totalNeeded > 0): ?>
        <span class="badge text-bg-<?= $badgeClass ?> ms-auto">
            <?= __('{0} of {1} filled', $totalFilled, $totalNeeded) ?>
        </span>
        <?php elseif ($totalFilled > 0): ?>
        <span class="badge text-bg-secondary ms-auto"><?= __('{0} assigned', $totalFilled) ?></span>
        <?php endif; ?>
    </div>

    <?php if (empty($requirements) && empty($sessRoleMap)): ?>
    <div class="card-body text-muted small"><?= __('No role requirements configured and no volunteers assigned to this session.') ?></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-sm table-bordered mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width:18%"><?= __('Role') ?></th>
                    <th><?= __('Volunteer') ?></th>
                    <th><?= __('Email') ?></th>
                    <th><?= __('Phone') ?></th>
                    <th><?= __('Comments') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php
            // Track which role_ids we've rendered (to handle extras below)
            $renderedRoleIds = [];

            foreach ($requirements as $req):
                $roleId      = $req->meet_role_id;
                $roleName    = hd($req->meet_role?->name ?? '—');
                $needed      = (int)$req->required_count;
                $assigned    = $sessRoleMap[$roleId] ?? [];
                $renderedRoleIds[] = $roleId;
                // Rows = max(needed, actual assigned) so we never hide overflow
                $rowCount    = max($needed, count($assigned));
                for ($slot = 0; $slot < $rowCount; $slot++):
                    $vol      = $assigned[$slot] ?? null;
                    $isEmpty  = $vol === null;
                    $isExtra  = $slot >= $needed; // assigned beyond required count
            ?>
            <tr class="<?= $isEmpty ? 'table-light text-muted' : '' ?>">
                <?php if ($slot === 0):
                    $filledCount  = count($assigned);
                    $roleBadge    = $filledCount >= $needed ? 'success' : 'danger';
                ?>
                <td rowspan="<?= $rowCount ?>" class="align-middle fw-semibold small">
                    <?= $roleName ?>
                    <div class="mt-1">
                        <span class="badge text-bg-<?= $roleBadge ?>">
                            <?= __('{0} of {1} needed', $filledCount, $needed) ?>
                        </span>
                    </div>
                </td>
                <?php endif; ?>
                <?php if ($vol): ?>
                <td class="fw-semibold<?= $isExtra ? ' text-warning-emphasis' : '' ?>">
                    <?= h(trim(($vol->first_name ?? '') . ' ' . ($vol->last_name ?? ''))) ?>
                    <?php if ($isExtra): ?>
                    <i class="bi bi-exclamation-circle ms-1 text-warning" title="<?= h(__('Exceeds required count')) ?>"></i>
                    <?php endif; ?>
                </td>
                <td class="text-muted small"><?= h($vol->email ?? '') ?></td>
                <td class="text-muted small"><?= h($vol->phone ?? '') ?></td>
                <td class="text-muted small"><?= h($vol->comments ?? '') ?></td>
                <?php else: ?>
                <td class="text-muted fst-italic">—</td>
                <td></td><td></td><td></td>
                <?php endif; ?>
            </tr>
            <?php endfor; endforeach; ?>

            <?php
            // Extra: volunteers assigned to roles that have no requirement entry
            foreach ($sessRoleMap as $roleId => $vols):
                if (in_array($roleId, $renderedRoleIds)) continue;
                // Pick role name from the first volunteer's assignment
                $roleName = '—';
                foreach ($volunteers as $v) {
                    foreach ($v->meet_volunteer_assignments ?? [] as $a) {
                        if ($a->meet_role_id === $roleId) {
                            $roleName = hd($a->meet_role?->name ?? '—');
                            break 2;
                        }
                    }
                }
                foreach ($vols as $i => $vol):
            ?>
            <tr>
                <?php if ($i === 0): ?>
                <td rowspan="<?= count($vols) ?>" class="align-middle fw-semibold small">
                    <?= $roleName ?>
                </td>
                <?php endif; ?>
                <td class="fw-semibold"><?= h(trim(($vol->first_name ?? '') . ' ' . ($vol->last_name ?? ''))) ?></td>
                <td class="text-muted small"><?= h($vol->email ?? '') ?></td>
                <td class="text-muted small"><?= h($vol->phone ?? '') ?></td>
                <td class="text-muted small"><?= h($vol->comments ?? '') ?></td>
            </tr>
            <?php endforeach; endforeach; ?>

            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php endforeach; ?>

<?php if (!empty($unassigned)): ?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold text-muted"><?= __('No Session Assigned') ?></span>
        <span class="badge text-bg-secondary ms-auto"><?= count($unassigned) ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Volunteer') ?></th>
                    <th><?= __('Email') ?></th>
                    <th><?= __('Phone') ?></th>
                    <th><?= __('Role(s)') ?></th>
                    <th><?= __('Comments') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($unassigned as $vol): ?>
            <tr>
                <td class="fw-semibold"><?= h(trim(($vol->first_name ?? '') . ' ' . ($vol->last_name ?? ''))) ?></td>
                <td class="text-muted small"><?= h($vol->email ?? '') ?></td>
                <td class="text-muted small"><?= h($vol->phone ?? '') ?></td>
                <td class="small">
                    <?php foreach ($vol->meet_volunteer_assignments ?? [] as $asgn): ?>
                    <span class="badge text-bg-light text-dark border me-1">
                        <?= hd($asgn->meet_role?->name ?? '—') ?>
                    </span>
                    <?php endforeach; ?>
                </td>
                <td class="text-muted small"><?= h($vol->comments ?? '') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
