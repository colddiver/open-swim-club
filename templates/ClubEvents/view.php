<?php
/**
 * Public event detail view
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubEvent $event
 * @var object|null $locationEntity
 * @var iterable $participants
 * @var object|null $myParticipant
 * @var object|null $identity
 * @var bool $isSuperuser
 * @var string $lang
 */
$this->assign('title', $event->name ?? __('Event'));
?>

<div class="row g-4">

    <!-- ── Main content ───────────────────────────────────────────────────── -->
    <div class="col-lg-8">

        <!-- Header -->
        <div class="d-flex justify-content-between align-items-start mb-3">
            <h1 class="h3 fw-semibold mb-0"><?= h($event->name) ?></h1>
            <div class="d-flex gap-2 ms-3 flex-shrink-0">
                <?php if (!empty($isSuperuser)): ?>
                <?= $this->Html->link(
                    '<i class="bi bi-pencil me-1"></i>' . __('Edit'),
                    '/admin/club/events/edit/' . $event->id,
                    ['class' => 'btn btn-sm btn-primary', 'escape' => false]
                ) ?>
                <?php endif; ?>
                <?= $this->Html->link(
                    '<i class="bi bi-arrow-left me-1"></i>' . __('All Events'),
                    ['controller' => 'ClubEvents', 'action' => 'index'],
                    ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]
                ) ?>
            </div>
        </div>

        <!-- Details card -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <dl class="row mb-0">
                    <?php if (!empty($event->date)): ?>
                    <dt class="col-sm-4 text-muted fw-normal small"><?= __('Date') ?></dt>
                    <dd class="col-sm-8">
                        <?php if ($lang === 'fr'): ?>
                            <?= h(ucfirst($event->date->i18nFormat('EEEE d MMMM y'))) ?>
                        <?php else: ?>
                            <?= h($event->date->i18nFormat('EEEE, MMMM d, y')) ?>
                        <?php endif; ?>
                    </dd>
                    <?php endif; ?>

                    <?php if (!empty($event->start_time)): ?>
                    <dt class="col-sm-4 text-muted fw-normal small"><?= __('Time') ?></dt>
                    <dd class="col-sm-8">
                        <?= h($event->start_time) ?>
                        <?php if (!empty($event->end_time)): ?>&ndash; <?= h($event->end_time) ?><?php endif; ?>
                    </dd>
                    <?php endif; ?>

                    <?php if (!empty($event->club_event_type)): ?>
                    <dt class="col-sm-4 text-muted fw-normal small"><?= __('Type') ?></dt>
                    <dd class="col-sm-8"><?= h($event->club_event_type->name ?? '') ?></dd>
                    <?php endif; ?>

                    <?php if (!empty($event->cost)): ?>
                    <dt class="col-sm-4 text-muted fw-normal small"><?= __('Cost') ?></dt>
                    <dd class="col-sm-8"><?= $this->Number->currency($event->cost) ?></dd>
                    <?php endif; ?>

                    <?php if ($event->is_tentative ?? false): ?>
                    <dt class="col-sm-4 text-muted fw-normal small"><?= __('Status') ?></dt>
                    <dd class="col-sm-8"><span class="badge text-bg-warning"><?= __('Tentative') ?></span></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>

        <!-- External link -->
        <?php if (!empty($event->url)): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <a href="<?= h($event->url) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-box-arrow-up-right me-1"></i><?= __('More Information') ?>
                </a>
            </div>
        </div>
        <?php endif; ?>

        <!-- Description -->
        <?php if (!empty($event->description)): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body prose">
                <?= html_entity_decode($event->description, ENT_QUOTES | ENT_HTML5, 'UTF-8') ?>
            </div>
        </div>
        <?php endif; ?>

    </div><!-- /col-lg-8 -->

    <!-- ── Right sidebar ─────────────────────────────────────────────────── -->
    <div class="col-lg-4">

        <!-- Location / map -->
        <?php if (!empty($locationEntity)): ?>
        <?php
        $parts = array_filter([
            trim(($locationEntity->house_number ?? '') . ' ' . ($locationEntity->street ?? '')),
            $locationEntity->city        ?? null,
            $locationEntity->state       ?? null,
            $locationEntity->postal_code ?? null,
            $locationEntity->country_name ?? null,
        ]);
        $addressLine = !empty($parts) ? implode(', ', $parts) : ($locationEntity->label ?? null);
        ?>
        <div class="card border-0 shadow-sm mb-4 overflow-hidden">
            <div class="card-header bg-transparent">
                <span class="fw-semibold small"><i class="bi bi-geo-alt me-1 text-primary"></i><?= __('Location') ?></span>
            </div>
            <?php if ($addressLine): ?>
            <div class="card-body pb-2">
                <p class="mb-0 small"><?= h($addressLine) ?></p>
            </div>
            <?php endif; ?>
            <?= $this->element('location_map', ['location' => $locationEntity, 'zoom' => 15, 'height' => '220px']) ?>
        </div>
        <?php endif; ?>

        <?= $this->element('whos_coming', [
            'participants'     => $participants,
            'myParticipant'    => $myParticipant,
            'identity'         => $identity,
            'participateUrl'   => "/club-events/participate/{$event->id}",
            'loginRedirectUrl' => "/club-events/view/{$event->id}",
            'needsAttendance'  => true,
        ]) ?>
    </div>

</div>
