<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 */

use App\Lib\LocalDate;
use App\Lib\SwimTime;

$this->assign('title', hd($meet->name ?? ''));

$eventCount = 0;
foreach ($meet->meet_sessions ?? [] as $ms) {
    $eventCount += count($ms->meet_session_events ?? []);
}
$feeTypeLabels = [
    'base'        => __('Base (per swimmer)'),
    'per_event'   => __('Per Individual Event'),
    'per_relay'   => __('Per Relay Event'),
    'per_session' => __('Per Session'),
    'per_combo'   => __('Per Combo Entry'),
    'late'        => __('Late Registration'),
    'deck_entry'  => __('Deck Entry'),
    'spectator'   => __('Spectator'),
];
$ageRuleLabels = [
    'age_on_dec31'         => __('Age on December 31st of the meet year (default)'),
    'age_on_start_date'    => __('Age on the meet start date'),
    'age_on_specific_date' => __('Age on a specific date'),
];
?>
<?= $this->element('meet_management/test_meet_notice', ['meet' => $meet]) ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $returnTo, ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?php if (!$meet->is_externally_hosted): ?>
        <?= $this->Html->link('<i class="bi bi-sliders"></i> ' . __('Manage Meet'), '/admin/meet/meets/manage/' . $meet->id, ['class' => 'btn btn-info text-white', 'escapeTitle' => false]) ?>
        <?php endif; ?>
        <?php // The public page refuses anything unpublished, so linking to it
              // regardless sent every meet on the site to "Meet not found or not
              // available" — none of the imported ones are published. ?>
        <?php if ($meet->is_published): ?>
        <?= $this->Html->link('<i class="bi bi-eye"></i> ' . __('Public View'), '/meets/view/' . $meet->id, ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false, 'target' => '_blank']) ?>
        <?php else: ?>
        <button type="button" class="btn btn-outline-secondary" disabled
                title="<?= h(__('This meet is not published, so it has no public page. Publish it in the wizard to make one.')) ?>">
            <i class="bi bi-eye-slash"></i> <?= __('Not published') ?>
        </button>
        <?php endif; ?>
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/meet/meets/edit/' . $meet->id), ['class' => 'btn btn-outline-primary', 'escapeTitle' => false]) ?>
        <?= $this->Html->link('<i class="bi bi-list-check"></i> ' . __('Edit with Wizard'), $this->Back->from('/admin/meet/meets/edit-wizard/' . $meet->id . '/1'), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/meet/meets/delete/' . $meet->id . '?redirect=' . urlencode($returnTo), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this meet?')]) ?>
    </div>
</div>

<?php if (!$meet->is_published && $eventCount > 0): ?>
<?php // An unpublished meet is listed on the home page as tentative, details to follow. Once the
      // host's program is in, it no longer is: offered, not done, since publishing opens it to members. ?>
<div class="alert alert-warning d-flex align-items-center gap-3">
    <i class="bi bi-hourglass-split fs-4"></i>
    <div><?= __('This meet is still tentative: it is not published, so the home page lists it with details to follow. Its events are in now.') ?></div>
    <?= $this->Form->postLink('<i class="bi bi-megaphone"></i> ' . __('Publish it'), $this->Back->along('/admin/meet/meets/publish/' . $meet->id), [
        'class'   => 'btn btn-warning ms-auto text-nowrap',
        'escapeTitle'  => false,
        'confirm' => __('Publish this meet? It gets its public page, and members can see it and register.'),
    ]) ?>
</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Meet Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($meet->name ?? '') ?></dd>
                    <dt class="col-sm-5"><?= __('Type') ?></dt>
                    <dd class="col-sm-7">
                        <?php if (!empty($meet->place_type)): ?>
                        <span class="badge text-bg-secondary">
                            <?= $meet->place_type->id == 2
                                ? '<i class="bi bi-tsunami me-1"></i>'
                                : '<i class="bi bi-water me-1"></i>' ?>
                            <?= h($meet->place_type->name ?? '') ?>
                        </span>
                        <?php else: ?>—<?php endif; ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Course') ?></dt>
                    <dd class="col-sm-7">
                        <?= $meet->has('swim_course') && $meet->swim_course
                            ? $this->Html->link(hd($meet->swim_course->name), $this->Back->from('/admin/swim/courses/view/' . $meet->swim_course->id), ['escapeTitle' => false])
                            : '—' ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Start Date/Time') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::moment($meet->start_datetime) ?: '—') ?></dd>
                    <dt class="col-sm-5"><?= __('End Date/Time') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::moment($meet->end_datetime) ?: '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Reg. Deadline') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::moment($meet->registration_deadline) ?: '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Change Deadline') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::moment($meet->registration_change_deadline) ?: '—') ?></dd>
                    <?php if (!empty($externalIds)): ?>
                    <dt class="col-sm-5"><?= __('Imported from') ?></dt>
                    <dd class="col-sm-7">
                        <?php foreach ($externalIds as $x): ?>
                        <span class="badge text-bg-light border me-1">
                            <?= h(strtoupper($x->service_identifier)) ?>
                            <span class="font-monospace ms-1"><?= h($x->external_id) ?></span>
                        </span>
                        <?php endforeach; ?>
                    </dd>
                    <?php endif; ?>
                    <dt class="col-sm-5"><?= __('Hosting') ?></dt>
                    <dd class="col-sm-7">
                        <?= h(match (true) {
                            !$meet->is_externally_hosted => __('Our club hosts it'),
                            (bool)$meet->has_club_registration => __('Another club hosts it; the club sends the entries'),
                            default => __('Another club hosts it; each swimmer enters with the host'),
                        }) ?>
                    </dd>
                    <?php if (!empty($meet->place) && empty($meet->place->location)): ?>
                    <dt class="col-sm-5"><?= __('Place') ?></dt>
                    <dd class="col-sm-7"><?= $this->Html->link(hd($meet->place->name ?? ''), $this->Back->from('/admin/places/view/' . $meet->place->id), ['escapeTitle' => false]) ?></dd>
                    <?php endif; ?>
                    <dt class="col-sm-5"><?= __('Age Calculation') ?></dt>
                    <dd class="col-sm-7">
                        <?= h($ageRuleLabels[$meet->age_rule] ?? (string)$meet->age_rule) ?>
                        <?php if ($meet->age_rule === 'age_on_specific_date' && $meet->age_rule_date): ?>
                        : <?= h($meet->age_rule_date->i18nFormat(\IntlDateFormatter::MEDIUM)) ?>
                        <?php endif; ?>
                    </dd>
                    <?php if ($meet->manager_name || $meet->manager_email): ?>
                    <dt class="col-sm-5"><?= __('Meet Manager') ?></dt>
                    <dd class="col-sm-7">
                        <?= h($meet->manager_name ?? '') ?>
                        <?php if ($meet->manager_email): ?>
                        <a href="mailto:<?= h($meet->manager_email) ?>" class="ms-1"><?= h($meet->manager_email) ?></a>
                        <?php endif; ?>
                    </dd>
                    <?php endif; ?>
                    <?php if ($meet->url): ?>
                    <dt class="col-sm-5"><?= __('Meet information') ?></dt>
                    <dd class="col-sm-7 text-break">
                        <a href="<?= h(\App\Lib\WebAddress::safe($meet->url)) ?>" target="_blank" rel="noopener noreferrer"><?= h($meet->url) ?><i class="bi bi-box-arrow-up-right ms-1"></i></a>
                    </dd>
                    <?php endif; ?>
                    <dt class="col-sm-5"><?= __('Published') ?></dt>
                    <dd class="col-sm-7">
                        <?= $meet->is_published
                            ? '<span class="badge text-bg-success">' . __('Yes') . '</span>'
                            : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?>
                    </dd>
                    <?php if (!empty($meet->meet_package_file) && !empty($meet->meet_package_dir)): ?>
                    <?php $pkgUrl = '/files/meets/meet_package_file/' . rawurlencode($meet->meet_package_dir) . '/' . rawurlencode($meet->meet_package_file) ?>
                    <dt class="col-sm-5"><?= __('Meet Package') ?></dt>
                    <dd class="col-sm-7">
                        <a href="<?= h($pkgUrl) ?>" target="_blank" rel="noopener noreferrer"
                           class="text-decoration-none">
                            <i class="bi bi-file-earmark-arrow-down me-1"></i><?= h($meet->meet_package_file) ?>
                        </a>
                    </dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>

    <?php
    // A meet is mapped through its place; it has no location of its own.
    $mapLocation = $meet->place?->location;
    if ($mapLocation):
        $mapParts = array_filter([
            trim(($mapLocation->house_number ?? '') . ' ' . ($mapLocation->street ?? '')),
            $mapLocation->city         ?? null,
            $mapLocation->state        ?? null,
            $mapLocation->postal_code  ?? null,
            $mapLocation->country_name ?? null,
        ]);
        $mapAddress = !empty($mapParts) ? implode(', ', $mapParts) : ($mapLocation->label ?? null);
    ?>
    <div class="col-md-6">
        <div class="card h-100 overflow-hidden">
            <div class="card-header fw-semibold">
                <i class="bi bi-geo-alt me-1 text-primary"></i>
                <?php if (!empty($meet->place)): ?>
                    <?= $this->Html->link(hd($meet->place->name ?? ''), $this->Back->from('/admin/places/view/' . $meet->place->id), ['escapeTitle' => false]) ?>
                <?php else: ?>
                    <?= __('Location') ?>
                <?php endif; ?>
            </div>
            <div style="flex:1 1 0;min-height:0;overflow:hidden">
                <?= $this->element('location_map', ['location' => $mapLocation, 'zoom' => 15, 'height' => '100%']) ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php
    // What the meet charges, as set up. What the club adds to it, and what was paid, are the
    // meet manager's and Entry Files' to show.
    $hasFees = $meet->per_meet_sanction_fee !== null || $meet->per_swimmer_fee !== null
        || !empty($meet->meet_fees);
    ?>
    <?php if ($hasFees): ?>
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Fees') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <?php foreach ($meet->meet_fees ?? [] as $fee): ?>
                    <dt class="col-sm-6"><?= h($fee->label ?: ($feeTypeLabels[$fee->fee_type] ?? $fee->fee_type)) ?></dt>
                    <dd class="col-sm-6"><?= $this->Number->currency($fee->amount) ?></dd>
                    <?php endforeach; ?>
                    <?php if ($meet->per_meet_sanction_fee !== null): ?>
                    <dt class="col-sm-6"><?= __('Per-Meet Sanction Fee') ?></dt>
                    <dd class="col-sm-6"><?= $this->Number->currency($meet->per_meet_sanction_fee) ?></dd>
                    <?php endif; ?>
                    <?php if ($meet->per_swimmer_fee !== null): ?>
                    <dt class="col-sm-6"><?= __('Per-Swimmer Fee') ?></dt>
                    <dd class="col-sm-6"><?= $this->Number->currency($meet->per_swimmer_fee) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($entered !== null): ?>
    <?php /* A meet another club hosts and the club enters: everything to do with its entries is here,
             not in the meet manager. Members register themselves online once the meet is published;
             the club enters the others itself; Entry Files makes the file the host receives. */ ?>
    <div class="col-12">
        <?php
        $deadline = $meet->registration_deadline;
        if (!$meet->is_published) {
            $online = __('Members cannot register online until the meet is published.');
        } elseif ($deadline !== null && $deadline->isPast()) {
            $online = __('Online registration closed on {0}.', $deadline->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]));
        } elseif ($deadline !== null) {
            $online = __('Members can register online until {0}.', $deadline->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]));
        } else {
            $online = __('Members can register online. The meet has no registration deadline: set one with Edit.');
        }
        $entryFiles = ['prefix' => 'Admin/Meet', 'controller' => 'EntryFiles'];
        $headerActions = $this->Html->link(
            '<i class="bi bi-person-plus me-1" aria-hidden="true"></i>' . h(__('Enter a swimmer yourself')),
            $entryFiles + ['action' => 'entries', $meet->id],
            ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false],
        ) . $this->Html->link(
            '<i class="bi bi-file-earmark-arrow-down me-1" aria-hidden="true"></i>' . h(__('Entry file')),
            $entryFiles + ['action' => 'index', $meet->id],
            ['class' => 'btn btn-sm btn-primary', 'escapeTitle' => false],
        );
        ?>
        <p class="mb-2"><i class="bi bi-globe me-1 text-muted" aria-hidden="true"></i><?= h($online) ?></p>
        <?php if ($owing['count'] > 0): ?>
        <div class="alert alert-warning py-2">
            <?= __n(
                '{0} swimmer the club entered has not paid yet ({1} in all).',
                '{0} swimmers the club entered have not paid yet ({1} in all).',
                $owing['count'],
                $owing['count'],
                $this->Number->currency($owing['total']),
            ) ?>
        </div>
        <?php endif; ?>
        <?= $this->element('meet_entries/entered', compact('meet', 'entered', 'payments', 'emailIsOn', 'headerActions')) ?>
        <div class="small mt-2 d-flex flex-wrap gap-3">
            <?= $this->Html->link('<i class="bi bi-person-lines-fill me-1" aria-hidden="true"></i>' . h(__('Online registrations, with those not completed')), '/admin/meet/meets/registrations/' . $meet->id, ['escapeTitle' => false]) ?>
            <?= $this->Html->link('<i class="bi bi-people-fill me-1" aria-hidden="true"></i>' . h(__('Relays')), '/admin/meet/meets/relay-management/' . $meet->id, ['escapeTitle' => false]) ?>
            <?= $this->Html->link('<i class="bi bi-cash-stack me-1" aria-hidden="true"></i>' . h(__('Finances')), '/admin/meet/meets/finances/' . $meet->id, ['escapeTitle' => false]) ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($meet->is_externally_hosted): ?>
    <?php /* Who is going and how they get there, as members say on the meet's public page. */ ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Who’s coming') ?></div>
            <?php
            $going = array_values(array_filter($participants, fn($p) => $meet->has_club_registration || $p->is_attending));
            ?>
            <?php if ($going): ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col"><?= __('Member') ?></th>
                            <th scope="col"><?= __('Needs a ride') ?></th>
                            <th scope="col"><?= __('Offers a ride') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($going as $p): ?>
                        <tr>
                            <td><?= $p->user ? $this->Html->link(h(trim($p->user->first_name . ' ' . $p->user->last_name)), $this->Back->from('/admin/users/view/' . $p->user_id), ['escapeTitle' => false]) : '—' ?></td>
                            <td><?= $p->is_needing_transportation ? '<i class="bi bi-check-lg text-success"></i>' : '' ?></td>
                            <td><?= $p->is_providing_transportation ? '<i class="bi bi-check-lg text-success"></i>' : '' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="card-body small text-muted">
                <?= $meet->has_club_registration
                    ? __('Nobody has asked for or offered a ride yet.')
                    : __('Nobody has said they are going yet. Members say so on the meet’s public page.') ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($meet->description): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->RichText->html($meet->description) ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="col-12">
        <?= $this->List->relatedPanel('Meet Sessions', [
            'name'       => ['label' => __('Name'), 'hd' => true],
            'date'       => ['label' => __('Date')],
            'start_time' => ['label' => __('Start Time')],
            'end_time'   => ['label' => __('End Time')],
        ], $meet->meet_sessions, [
            // Sessions have no screens of their own: the wizard keeps them.
            'adminPrefix' => true,
            'actions'     => [],
        ]) ?>
    </div>

    <?php if ($eventCount > 0): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('The program: {0} events', $eventCount) ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Event #') ?></th>
                            <th><?= __('Swim Event') ?></th>
                            <th><?= __('Ages') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($meet->meet_sessions as $i => $ms): ?>
                        <?php if (empty($ms->meet_session_events)) continue; ?>
                        <tr class="table-secondary">
                            <th colspan="3" class="fw-semibold">
                                <?= h(hd($ms->name ?? '') ?: __('Session {0}', $i + 1)) ?>
                                <?php if ($ms->date): ?>
                                <span class="fw-normal text-muted ms-2"><?= h($ms->date->i18nFormat(\IntlDateFormatter::MEDIUM)) ?><?= $ms->start_time ? ', ' . h($ms->start_time->i18nFormat(\IntlDateFormatter::SHORT)) : '' ?></span>
                                <?php endif; ?>
                            </th>
                        </tr>
                        <?php foreach ($ms->meet_session_events as $mse): ?>
                        <tr>
                            <td><?= h($mse->event_code ?? '—') ?></td>
                            <td><?= h($mse->swim_event?->label ?? '—') ?></td>
                            <?php
                            // A host writes "no limit" as 0 and 99 or more (109 in a masters file).
                            $ageMin = (int)$mse->age_min > 0 ? (int)$mse->age_min : null;
                            $ageMax = $mse->age_max !== null && (int)$mse->age_max < 99 ? (int)$mse->age_max : null;
                            ?>
                            <td><?= h(match (true) {
                                $ageMin === null && $ageMax === null => __('Open'),
                                $ageMax === null => __('{0} and over', $ageMin),
                                $ageMin === null => __('{0} and under', $ageMax),
                                default => $ageMin . '–' . $ageMax,
                            }) ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

<?php /* ── Club results ─────────────────────────────────────────────────────
     Who swam and what they did. Grouped by event and ordered by time, because
     that is the shape a result sheet has and the order everyone reads it in.
   ───────────────────────────────────────────────────────────────────────── */ ?>
<div class="card mt-3">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold">
            <i class="bi bi-stopwatch me-1" aria-hidden="true"></i><?= __('Results') ?>
        </span>
        <?php if (!empty($resultSwimmers)): ?>
        <span class="badge text-bg-secondary ms-auto">
            <?= __n('{0} swimmer', '{0} swimmers', count($resultSwimmers), count($resultSwimmers)) ?>
        </span>
        <?php endif; ?>
        <?php if ($meet->is_externally_hosted): ?>
        <?= $this->Html->link('<i class="bi bi-cloud-arrow-down me-1"></i>' . h(__('Import Results')), '/admin/swim/meet-import/' . $meet->id, ['class' => 'btn btn-sm btn-outline-primary ' . (empty($resultSwimmers) ? 'ms-auto' : 'ms-2'), 'escapeTitle' => false]) ?>
        <?php endif; ?>
    </div>

    <?php if (empty($resultsByEvent)): ?>
    <div class="card-body text-center text-muted py-4">
        <?= __('No times have been recorded for this meet.') ?>
    </div>
    <?php else: ?>
    <div class="card-body p-0">
        <table class="table table-sm align-middle mb-0">
            <tbody>
            <?php foreach ($resultsByEvent as $event): ?>
                <tr class="table-light">
                    <td colspan="4" class="py-1 px-3 fw-semibold">
                        <?= h($event['distance']) ?>m <?= h($event['stroke']) ?>
                        <?php if ($event['is_relay']): ?>
                        <span class="badge text-bg-warning ms-1"><?= __('Relay') ?></span>
                        <?php endif; ?>
                        <?php if ($event['sub_name']): ?>
                        <span class="text-muted fw-normal small ms-1"><?= h($event['sub_name']) ?></span>
                        <?php endif; ?>
                        <span class="badge text-bg-secondary fw-normal ms-2"><?= count($event['entries']) ?></span>
                    </td>
                </tr>
                <?php foreach ($event['entries'] as $e): ?>
                <tr>
                    <td class="ps-4" style="width:44px">
                        <?php if (!empty($e['place'])): ?>
                        <span class="text-muted small"><?= (int)$e['place'] ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($event['is_relay']): ?>
                        <?= h($e['team_name'] ?: __('Team')) ?>
                        <?php endif; ?>
                        <?php foreach ($e['swimmers'] as $userId => $name): ?>
                        <?= $this->Html->link($name, $this->Back->from('/admin/users/view/' . $userId), ['class' => $event['is_relay'] ? 'small ms-1' : '']) ?>
                        <?php endforeach; ?>
                        <?php // Shown only when they swam for somebody else — the club's
                              // own code on every row would be noise. ?>
                        <?php if (!$e['is_own_club'] && !empty($e['club_code'])): ?>
                        <span class="badge text-bg-light border ms-1"><?= h($e['club_code']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end font-monospace" style="width:110px"><?= h((int)$e['time'] > 0 ? SwimTime::format((int)$e['time']) : '—') ?></td>
                    <td class="text-end" style="width:70px">
                        <?php if (!empty($e['is_personal_best'])): ?>
                        <span class="badge text-bg-success" title="<?= h(__('Personal best')) ?>"><?= __('PB') ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
