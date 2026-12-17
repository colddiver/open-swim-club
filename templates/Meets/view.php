<?php
/**
 * Public meet detail page
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var bool $isExternal
 * @var bool $isClubReg
 * @var object|null $identity
 * @var bool $isPaidMember
 * @var bool $canRegister
 * @var string $lang
 */

use App\Lib\LocalDate;

$this->assign('title', h($meet->name));
?>

<div class="row g-4">

    <!-- ── Main content ───────────────────────────────────────────────────── -->
    <div class="col-lg-8">

        <!-- Header -->
        <div class="d-flex justify-content-between align-items-start mb-3">
            <div>
                <h1 class="h3 fw-semibold mb-1"><?= h($meet->name) ?></h1>
                <?php if (!empty($meet->place_type)): ?>
                <span class="badge text-bg-secondary">
                    <?= $meet->place_type->id == 2
                        ? '<i class="bi bi-tsunami me-1"></i>'
                        : '<i class="bi bi-water me-1"></i>' ?>
                    <?= h($meet->place_type->name ?? '') ?>
                </span>
                <?php endif; ?>
            </div>
            <?= $this->Html->link(
                '<i class="bi bi-arrow-left me-1"></i>' . __('All Meets'),
                ['action' => 'index'],
                ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]
            ) ?>
        </div>

        <!-- Dates -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <div class="row g-3">
                    <?php if (!empty($meet->start_datetime)): ?>
                    <div class="col-sm-6">
                        <div class="text-muted small"><?= __('Start') ?></div>
                        <div class="fw-semibold"><?= LocalDate::parts($meet->start_datetime, 'yMMMEdjm') ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($meet->end_datetime)): ?>
                    <div class="col-sm-6">
                        <div class="text-muted small"><?= __('End') ?></div>
                        <div class="fw-semibold"><?= LocalDate::parts($meet->end_datetime, 'yMMMEdjm') ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($meet->registration_deadline)): ?>
                    <div class="col-sm-6">
                        <div class="text-muted small"><?= __('Registration Deadline') ?></div>
                        <div><?= LocalDate::parts($meet->registration_deadline, 'yMMMEdjm') ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($meet->registration_change_deadline)): ?>
                    <div class="col-sm-6">
                        <div class="text-muted small"><?= __('Change Deadline') ?></div>
                        <div><?= LocalDate::parts($meet->registration_change_deadline, 'yMMMEdjm') ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Place / Location -->
        <?php if (!empty($meet->place)): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body pb-1">
                <div class="text-muted small mb-1"><i class="bi bi-geo-alt me-1"></i><?= __('Location') ?></div>
                <?php if (!empty($meet->place)): ?>
                <div class="fw-semibold"><?= h($meet->place->name ?? '') ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Description -->
        <?php if (!empty($meet->description)): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body prose">
                <?= $meet->description ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Meet Package -->
        <?php if (!empty($meet->meet_package_file) && !empty($meet->meet_package_dir)): ?>
        <?php $pkgUrl = '/files/meets/meet_package_file/' . rawurlencode($meet->meet_package_dir) . '/' . rawurlencode($meet->meet_package_file) ?>
        <div class="mb-4">
            <a href="<?= h($pkgUrl) ?>" target="_blank" rel="noopener noreferrer"
               class="btn btn-outline-primary">
                <i class="bi bi-file-earmark-arrow-down me-1"></i>
                <?= __('Download Meet Package') ?>
            </a>
        </div>
        <?php endif; ?>

        <!-- Sessions & Events -->
        <?php if (!empty($meet->meet_sessions)): ?>
        <div class="mb-4">
            <h2 class="h6 fw-semibold text-muted text-uppercase mb-2 small">
                <i class="bi bi-calendar3 me-1"></i><?= __('Sessions') ?>
            </h2>
            <div class="accordion" id="sessions-accordion">
            <?php foreach ($meet->meet_sessions as $idx => $session): ?>
            <?php
                $collapseId = 'session-' . $session->id;
                $hasEvents  = !empty($session->meet_session_events);
                $hasNotes   = !empty($session->event_notes);
            ?>
            <div class="accordion-item border-0 shadow-sm mb-2 rounded">
                <h3 class="accordion-header">
                    <button class="accordion-button<?= $idx > 0 ? ' collapsed' : '' ?> rounded"
                            type="button" data-bs-toggle="collapse"
                            data-bs-target="#<?= $collapseId ?>" aria-expanded="<?= $idx === 0 ? 'true' : 'false' ?>">
                        <span class="fw-semibold me-2"><?= h($session->name) ?></span>
                        <?php if (!empty($session->date)): ?>
                        <span class="text-muted fw-normal small ms-auto me-2">
                            <?= LocalDate::parts($session->date, 'MMMEd') ?>
                            <?php if (!empty($session->start_time)): ?>
                                &middot; <?= LocalDate::time($session->start_time) ?>
                            <?php endif; ?>
                        </span>
                        <?php endif; ?>
                    </button>
                </h3>
                <div id="<?= $collapseId ?>"
                     class="accordion-collapse collapse<?= $idx === 0 ? ' show' : '' ?>">
                    <div class="accordion-body pt-2">

                        <!-- Session times -->
                        <?php if (!empty($session->warm_up_start_time) || !empty($session->end_time)): ?>
                        <div class="d-flex gap-4 small text-muted mb-3">
                            <?php if (!empty($session->warm_up_start_time)): ?>
                            <span>
                                <i class="bi bi-clock me-1"></i>
                                <?= __('Warm-up:') ?>
                                <?= LocalDate::time($session->warm_up_start_time) ?>
                                <?php if (!empty($session->warm_up_end_time)): ?>
                                    &ndash; <?= LocalDate::time($session->warm_up_end_time) ?>
                                <?php endif; ?>
                            </span>
                            <?php endif; ?>
                            <?php if (!empty($session->end_time)): ?>
                            <span>
                                <i class="bi bi-flag me-1"></i>
                                <?= __('End:') ?> <?= LocalDate::time($session->end_time) ?>
                            </span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <!-- Events table -->
                        <?php if ($hasEvents): ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-striped mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-muted fw-normal small" style="width:3rem">#</th>
                                        <th class="text-muted fw-normal small"><?= __('Event') ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($session->meet_session_events as $se): ?>
                                <tr>
                                    <td class="text-muted small">
                                        <?= !empty($se->event_number) ? h($se->event_code) : '&mdash;' ?>
                                    </td>
                                    <td class="small">
                                        <?= h($se->swim_event?->label ?? '') ?>
                                        <?php if (empty($se->is_open)): ?>
                                        <span class="badge text-bg-warning fw-normal ms-1"><?= __('Closed') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <p class="text-muted small mb-0"><?= __('Events to be announced.') ?></p>
                        <?php endif; ?>

                        <!-- Event notes -->
                        <?php if ($hasNotes): ?>
                            <div class="alert alert-light border small mb-3 py-2 mt-3">
                                <?= $this->RichText->html($session->event_notes) ?>
                            </div>
                        <?php endif; ?>

                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Manager contact -->
        <?php if (!empty($meet->manager_name) || !empty($meet->manager_email)): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <div class="text-muted small mb-1"><i class="bi bi-person me-1"></i><?= __('Meet Manager') ?></div>
                <?php if (!empty($meet->manager_name)): ?>
                <div class="fw-semibold"><?= h($meet->manager_name) ?></div>
                <?php endif; ?>
                <?php if (!empty($meet->manager_email)): ?>
                <div>
                    <a href="mailto:<?= h($meet->manager_email) ?>" class="text-decoration-none">
                        <?= h($meet->manager_email) ?>
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

    </div><!-- /col-lg-8 -->

    <!-- ── Registration sidebar ───────────────────────────────────────────── -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-transparent d-flex align-items-center">
                <span class="fw-semibold small">
                    <i class="bi bi-pencil-square me-1 text-primary"></i><?= __('Registration') ?>
                </span>
            </div>
            <div class="card-body">

                <?php if (!$isExternal): ?>
                    <!-- ── Internally hosted: open to all ── -->
                    <p class="small text-muted mb-3">
                        <?= __('This meet is open to all swimmers. No account is required to register.') ?>
                    </p>
                    <?= $this->Html->link(
                        '<i class="bi bi-pencil-square me-1"></i>' . __('Register'),
                        "/meets/register/{$meet->id}",
                        ['class' => 'btn btn-primary w-100', 'escapeTitle' => false]
                    ) ?>

                <?php elseif ($isClubReg): ?>
                    <!-- ── Externally hosted + club-managed ── -->
                    <p class="small text-muted mb-3">
                        <?= __('Registration for this meet is managed by the club. Only paid members of the current season may register.') ?>
                    </p>
                    <?php if ($canRegister): ?>
                        <?= $this->Html->link(
                            '<i class="bi bi-pencil-square me-1"></i>' . __('Register'),
                            "/meets/register/{$meet->id}",
                            ['class' => 'btn btn-primary w-100', 'escapeTitle' => false]
                        ) ?>
                    <?php elseif (!$identity): ?>
                        <div class="alert alert-info small p-2 mb-3">
                            <?= __('You must be logged in with an active membership to register for this meet.') ?>
                        </div>
                        <?= $this->Html->link(
                            '<i class="bi bi-box-arrow-in-right me-1"></i>' . __('Log in to register'),
                            '/login?redirect=' . urlencode("/meets/register/{$meet->id}"),
                            ['class' => 'btn btn-outline-primary w-100', 'escapeTitle' => false]
                        ) ?>
                    <?php else: ?>
                        <div class="alert alert-warning small p-2">
                            <?= __('An active paid membership for the current season is required to register for this meet.') ?>
                        </div>
                    <?php endif; ?>

                <?php else: ?>
                    <!-- ── Externally hosted + individual ── -->
                    <p class="small text-muted mb-3">
                        <?= __("Swimmers register directly on the meet's external website.") ?>
                    </p>
                    <?php
                    $urls = [];
                    if (!empty($meet->_translations)) {
                        foreach ($meet->_translations as $locale => $translation) {
                            $url = $translation->url ?? null;
                            if (!empty($url)) {
                                $urls[$locale] = $url;
                            }
                        }
                    }
                    if (empty($urls) && !empty($meet->url)) {
                        $urls[''] = $meet->url;
                    }
                    ?>
                    <?php if (!empty($urls)): ?>
                        <?php foreach ($urls as $locale => $url): ?>
                        <a href="<?= h(\App\Lib\WebAddress::safe($url)) ?>" target="_blank" rel="noopener noreferrer"
                           class="btn btn-outline-primary w-100 mb-2">
                            <i class="bi bi-box-arrow-up-right me-1"></i>
                            <?php if ($locale): ?>
                                <?= __('Register') ?> <span class="badge bg-secondary ms-1"><?= strtoupper(h($locale)) ?></span>
                            <?php else: ?>
                                <?= __('Register on external site') ?>
                            <?php endif; ?>
                        </a>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="text-muted small"><?= __('Registration link coming soon.') ?></p>
                    <?php endif; ?>

                <?php endif; ?>

                <!-- Base fee hint -->
                <?php
                $baseFee = null;
                if (!empty($meet->meet_fees)) {
                    foreach ($meet->meet_fees as $fee) {
                        if ($fee->fee_type === 'base') {
                            $baseFee = $fee->amount;
                            break;
                        }
                    }
                }
                ?>
                <?php if ($baseFee !== null && !$isExternal): ?>
                <p class="text-muted small mt-3 mb-0">
                    <i class="bi bi-cash me-1"></i>
                    <?= __('Base registration fee: {0}', '$' . number_format((float)$baseFee, 2)) ?>
                </p>
                <?php endif; ?>

            </div>
        </div>

        <?php $sidebarLoc = $meet->place?->location ?? null; ?>
        <?php if (!empty($sidebarLoc)): ?>
        <div class="card border-0 shadow-sm mb-4 overflow-hidden">
            <div class="card-header bg-transparent">
                <span class="fw-semibold small"><i class="bi bi-geo-alt me-1 text-primary"></i><?= __('Location') ?></span>
            </div>
            <?= $this->element('location_map', ['location' => $sidebarLoc, 'zoom' => 15, 'height' => '220px']) ?>
        </div>
        <?php endif; ?>

        <?= $this->element('whos_coming', [
            'participants'     => $participants,
            'myParticipant'    => $myParticipant,
            'mayReadNames'     => $mayReadNames,
            'identity'         => $identity,
            'participateUrl'   => "/meets/participate/{$meet->id}",
            'loginRedirectUrl' => "/meets/view/{$meet->id}",
            'needsAttendance'  => $participationNeedsAttendance,
            'attendanceFlag'   => 'is_attending',
        ]) ?>

    </div>

</div>
