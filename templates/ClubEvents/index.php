<?php
/**
 * Public events list
 *
 * @var \App\View\AppView $this
 * @var \Cake\ORM\ResultSet $events
 * @var bool $isSuperuser
 * @var string $lang
 */
$this->assign('title', __('Upcoming Events'));
?>

<div class="container py-4" style="max-width:720px">

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 mb-0">
        <i class="bi bi-calendar-event me-1 text-primary"></i><?= __('Upcoming Events') ?>
    </h1>
    <?php if (!empty($isSuperuser)): ?>
    <?= $this->Html->link('<i class="bi bi-gear me-1"></i>' . __('Manage Events'),
        '/admin/club/events',
        ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]) ?>
    <?php endif; ?>
</div>

<?php if ($events->count() === 0): ?>
<p class="text-muted"><?= __('No upcoming events.') ?></p>
<?php else: ?>
<div class="list-group">
    <?php foreach ($events as $event): ?>
    <?php
        $placeName = $event->place->name ?? null;
        $placeUrl  = trim((string)($event->place->url ?? ''));
        $placeText = $placeName ?: trim((string)($event->legacy_location ?? ''));
    ?>
    <?php // A stretched link rather than an enclosing anchor: the place can be
          // a link of its own, and an anchor inside an anchor is unclickable. ?>
    <div class="list-group-item list-group-item-action position-relative">
        <div class="d-flex justify-content-between align-items-start">
            <div>
                <div class="fw-semibold">
                    <a href="<?= $this->Url->build(['controller' => 'ClubEvents', 'action' => 'view', $event->id]) ?>"
                       class="stretched-link text-reset text-decoration-none"><?= h($event->name) ?></a>
                </div>
                <?php if ($placeText): ?>
                <div class="small text-muted">
                    <i class="bi bi-geo-alt me-1" aria-hidden="true"></i>
                    <?php if ($placeName && $placeUrl): ?>
                    <a href="<?= h($placeUrl) ?>" target="_blank" rel="noopener"
                       class="position-relative text-muted" style="z-index:2"
                       title="<?= h(__('Website')) ?>"><?= h($placeName) ?><i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i></a>
                    <?php else: ?>
                    <?= h($placeText) ?>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <?php if (!empty($event->club_event_type)): ?>
                <span class="badge text-bg-secondary fw-normal mt-1">
                    <?php if (!empty($event->club_event_type->icon)): ?>
                    <i class="bi bi-<?= h($event->club_event_type->icon) ?> me-1"></i>
                    <?php endif; ?>
                    <?= h($event->club_event_type->name ?? '') ?>
                </span>
                <?php endif; ?>
            </div>
            <div class="text-end text-muted small ms-3 text-nowrap">
                <?php if (!empty($event->date)): ?>
                <div>
                    <?php if ($lang === 'fr'): ?>
                        <?= h(ucfirst($event->date->i18nFormat('EEEE d MMM'))) ?>
                    <?php else: ?>
                        <?= h($event->date->i18nFormat('EEE, MMM d')) ?>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <?php if (!empty($event->start_time)): ?>
                <div><?= h($event->start_time) ?>
                    <?php if (!empty($event->end_time)): ?>– <?= h($event->end_time) ?><?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

</div>
