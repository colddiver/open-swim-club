<?php
/**
 * Home page
 *
 * @var \App\View\AppView $this
 * @var \Cake\ORM\ResultSet $news
 * @var \Cake\ORM\ResultSet $practices
 * @var \Cake\ORM\ResultSet $events
 * @var string $lang
 * @var bool $isSuperuser
 */
$this->assign('title', __('Home'));
/**
 * @var \Cake\ORM\ResultSet|\App\Model\Entity\Meet[] $upcomingMeets
 */
?>

<!-- ── Main grid ──────────────────────────────────────────────────────────── -->
<?php $zones = $widgetZones ?? []; ?>
<div class="row g-4">

    <!-- ── News (main column) ─────────────────────────────────────────────── -->
    <div class="col-lg-7">

        <?php if (!empty($zones['main-top'])): ?>
        <div class="widget-zone widget-zone--main-top mb-4">
            <?php foreach ($zones['main-top'] as $html): ?><?= $html ?><?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 fw-semibold mb-0">
                <i class="bi bi-megaphone me-1 text-primary"></i><?= __('Club News') ?>
            </h2>
            <?= $this->Html->link(__('All News'), ['controller' => 'ClubNewsArticles', 'action' => 'index'],
                ['class' => 'btn btn-sm btn-outline-secondary']) ?>
        </div>

        <?php if ($news->count() === 0): ?>
        <p class="text-muted"><?= __('No news articles at the moment.') ?></p>
        <?php endif; ?>

        <?php foreach ($news as $article): ?>
        <div class="card mb-3 border-0 shadow-sm">
            <div class="card-body">
                <h3 class="h6 fw-semibold mb-1">
                    <?= $this->Html->link(h($article->title ?? ''),
                        ['controller' => 'ClubNewsArticles', 'action' => 'view', $article->id],
                        ['class' => 'text-decoration-none stretched-link', 'escape' => false]) ?>
                </h3>
                <div class="news-excerpt small text-secondary mb-2">
                    <?= mb_strimwidth(strip_tags((string)($article->message ?? '')), 0, 200, '…') ?>
                </div>
                <p class="text-muted small mb-0">
                    <i class="bi bi-clock me-1"></i>
                    <?php if (!empty($article->modified)): ?>
                        <?= $article->modified->i18nFormat('MMM d, y') ?>
                    <?php endif; ?>
                    <?php if (!empty($article->modifiedBy)): ?>
                        &middot; <?= h($article->modifiedBy->first_name . ' ' . $article->modifiedBy->last_name) ?>
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- ── Sidebar ────────────────────────────────────────────────────────── -->
    <div class="col-lg-5">

        <?php if (!empty($zones['sidebar-top'])): ?>
        <div class="widget-zone widget-zone--sidebar-top mb-4">
            <?php foreach ($zones['sidebar-top'] as $html): ?><?= $html ?><?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Upcoming Practices -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-transparent d-flex align-items-center">
                <span class="fw-semibold small">
                    <i class="bi bi-water me-1 text-primary"></i><?= __('Upcoming Practices') ?>
                </span>
                <?= $this->Html->link(__('All'), ['controller' => 'SeasonPractices', 'action' => 'index'],
                    ['class' => 'btn btn-sm btn-outline-secondary py-0 ms-auto']) ?>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($practices) || $practices->count() === 0): ?>
                <div class="list-group-item text-muted small"><?= __('No upcoming practices.') ?></div>
                <?php endif; ?>
                <?php foreach ($practices as $practice): ?>
                <?php
                    $isCancelled = !empty($practice->is_cancelled);
                    $isModified  = !empty($practice->is_not_regular_datetime);
                    // Cancelled → red; irregular schedule (not cancelled) → yellow.
                    $rowClass = $isCancelled ? ' list-group-item-danger'
                              : ($isModified ? ' list-group-item-warning' : '');
                ?>
                <?php $practiceUrl = $this->Url->build(['controller' => 'SeasonPractices', 'action' => 'view', $practice->id]); ?>
                <?php // Stretched link rather than wrapping the row: the pool's website
                      // is a link too, and an anchor inside an anchor is invalid. ?>
                <div class="list-group-item list-group-item-action py-2 small position-relative<?= $rowClass ?>">
                    <div class="d-flex justify-content-between">
                        <span class="fw-semibold<?= $isCancelled ? ' text-danger text-decoration-line-through' : ($isModified ? ' text-warning-emphasis' : '') ?>">
                            <?php if ($isCancelled): ?>
                            <i class="bi bi-x-octagon-fill text-danger me-1"></i>
                            <?php elseif ($isModified): ?>
                            <i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>
                            <?php endif; ?>
                            <a href="<?= h($practiceUrl) ?>" class="stretched-link text-reset text-decoration-none"><?= h($practice->name) ?></a>
                        </span>
                    </div>
                    <?php if (!empty($practice->place->name)): ?>
                    <?php $poolUrl = trim((string)($practice->place->url ?? '')); ?>
                    <div class="text-muted">
                        <i class="bi bi-geo-alt me-1" aria-hidden="true"></i>
                        <?php if ($poolUrl): ?>
                        <a href="<?= h($poolUrl) ?>" target="_blank" rel="noopener"
                           class="position-relative text-muted" style="z-index:2"
                           title="<?= h(__('Pool website')) ?>"><?= h($practice->place->name) ?><i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i></a>
                        <?php else: ?>
                        <?= h($practice->place->name) ?>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php if ($isCancelled): ?>
                    <span class="badge text-bg-danger text-uppercase"><?= __('Cancelled') ?></span>
                    <?php else: ?>
                        <?php if ($isModified): ?>
                        <span class="badge text-bg-warning text-uppercase mb-1"><?= __('Irregular schedule') ?></span><br>
                        <?php endif; ?>
                        <?php if (!empty($practice->club_coaches)): ?>
                        <span class="text-muted">
                            <?php
                            $names = [];
                            foreach ($practice->club_coaches as $coach) {
                                $names[] = h($coach->userName ?? '');
                            }
                            echo (count($names) > 1 ? __('Coaches') : __('Coach')) . ': ' . implode(', ', array_filter($names));
                            ?>
                        </span>
                        <?php else: ?>
                        <span class="text-muted"><?= __('Coach: TBD') ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Upcoming Meets -->
        <?php if (!empty($upcomingMeets) && (is_array($upcomingMeets) ? count($upcomingMeets) : $upcomingMeets->count()) > 0): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-transparent d-flex align-items-center">
                <span class="fw-semibold small">
                    <i class="bi bi-trophy me-1 text-primary"></i><?= __('Upcoming Meets') ?>
                </span>
                <?= $this->Html->link(__('All'), ['controller' => 'Meets', 'action' => 'index'],
                    ['class' => 'btn btn-sm btn-outline-secondary py-0 ms-auto']) ?>
            </div>
            <div class="list-group list-group-flush">
                <?php foreach ($upcomingMeets as $upMeet): ?>
                <?php
                    $isExt     = !empty($upMeet->is_externally_hosted);
                    $isClubReg = !empty($upMeet->has_club_registration);
                    $isDraft   = empty($upMeet->is_published);
                    // A draft has no public page — /meets/view refuses anything
                    // unpublished — so its title is text rather than a link.
                    $meetUrl   = $isDraft
                        ? null
                        : $this->Url->build(['controller' => 'Meets', 'action' => 'view', $upMeet->id]);
                    $placeUrl  = trim((string)($upMeet->place->url ?? ''));
                    $extUrl    = trim((string)($upMeet->url ?? ''));
                    $course    = $upMeet->swim_course->name ?? null;
                    $placeName = $upMeet->place->name ?? null;
                ?>
                <?php // The row stays clickable through a stretched link rather than
                      // wrapping everything in an anchor: the pool and the meet's own
                      // site are links too, and an anchor inside an anchor is invalid
                      // and silently unclickable. ?>
                <div class="list-group-item py-2 small position-relative<?= $meetUrl ? ' list-group-item-action' : '' ?>">
                    <div class="d-flex justify-content-between align-items-start">
                        <span class="fw-semibold">
                            <?php if ($meetUrl): ?>
                            <a href="<?= h($meetUrl) ?>" class="stretched-link text-reset text-decoration-none"><?= h($upMeet->name) ?></a>
                            <?php else: ?>
                            <?= h($upMeet->name) ?>
                            <?php endif; ?>
                            <?php if (!empty($upMeet->is_test)): ?>
                            <span class="badge text-bg-warning ms-1"><?= __('Test meet') ?></span>
                            <?php endif; ?>
                        </span>
                        <span class="text-muted ms-2 text-nowrap">
                            <?php if (!empty($upMeet->start_datetime)): ?>
                                <?= $upMeet->start_datetime->i18nFormat('MMM d') ?>
                            <?php endif; ?>
                        </span>
                    </div>
                    <?php if ($placeName || $course): ?>
                    <div class="text-muted">
                        <i class="bi bi-geo-alt me-1" aria-hidden="true"></i>
                        <?php if ($placeName && $placeUrl): ?>
                        <a href="<?= h($placeUrl) ?>" target="_blank" rel="noopener"
                           class="position-relative text-muted" style="z-index:2"
                           title="<?= h(__('Pool website')) ?>"><?= h($placeName) ?><i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i></a>
                        <?php elseif ($placeName): ?>
                        <?= h($placeName) ?>
                        <?php endif; ?>
                        <?php if ($course): ?><?= $placeName ? ' · ' : '' ?><?= h($course) ?><?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php if ($extUrl): ?>
                    <div>
                        <a href="<?= h($extUrl) ?>" target="_blank" rel="noopener"
                           class="position-relative" style="z-index:2">
                            <i class="bi bi-link-45deg me-1" aria-hidden="true"></i><?= __('Meet information') ?>
                        </a>
                    </div>
                    <?php endif; ?>
                    <div class="text-muted">
                        <?php if ($isDraft): ?>
                            <span class="badge text-bg-warning fw-normal"><?= __('Tentative') ?></span>
                            <span class="ms-1"><?= __('Details to follow') ?></span>
                        <?php elseif ($isExt && !$isClubReg): ?>
                            <span class="badge text-bg-secondary fw-normal"><?= __('External') ?></span>
                        <?php elseif ($isExt && $isClubReg): ?>
                            <span class="badge text-bg-info fw-normal"><?= __('Club Reg.') ?></span>
                        <?php else: ?>
                            <span class="badge text-bg-success fw-normal"><?= __('Open') ?></span>
                        <?php endif; ?>
                        <?php if (!$isDraft && !empty($upMeet->registration_deadline)): ?>
                            &middot; <?= __('Deadline:') ?> <?= $upMeet->registration_deadline->i18nFormat('MMM d') ?>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Upcoming Events -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-transparent d-flex align-items-center">
                <span class="fw-semibold small">
                    <i class="bi bi-calendar-event me-1 text-primary"></i><?= __('Upcoming Events') ?>
                </span>
                <?= $this->Html->link(__('All'), ['controller' => 'ClubEvents', 'action' => 'index'],
                    ['class' => 'btn btn-sm btn-outline-secondary py-0 ms-auto']) ?>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($events) || $events->count() === 0): ?>
                <div class="list-group-item text-muted small"><?= __('No upcoming events.') ?></div>
                <?php endif; ?>
                <?php foreach ($events as $event): ?>
                <?php
                    $placeName = $event->place->name ?? null;
                    $placeUrl  = trim((string)($event->place->url ?? ''));
                    $placeText = $placeName ?: trim((string)($event->legacy_location ?? ''));
                ?>
                <?php // Same layout as Upcoming Meets, and a stretched link for the
                      // same reason: the place can be a link of its own. ?>
                <div class="list-group-item list-group-item-action py-2 small position-relative">
                    <div class="d-flex justify-content-between align-items-start">
                        <span class="fw-semibold">
                            <a href="<?= $this->Url->build(['controller' => 'ClubEvents', 'action' => 'view', $event->id]) ?>"
                               class="stretched-link text-reset text-decoration-none"><?= h($event->name) ?></a>
                        </span>
                        <span class="text-muted ms-2 text-nowrap">
                            <?php
                            if ($lang === 'fr') {
                                echo h(ucfirst($event->date->i18nFormat('EEE d MMM')));
                            } else {
                                echo h($event->date->i18nFormat('EEE, MMM d'));
                            }
                            ?>
                        </span>
                    </div>
                    <?php if ($placeText): ?>
                    <div class="text-muted">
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
                    <div>
                        <span class="badge text-bg-secondary fw-normal">
                            <?php if (!empty($event->club_event_type->icon)): ?>
                            <i class="bi bi-<?= h($event->club_event_type->icon) ?> me-1"></i>
                            <?php endif; ?>
                            <?= h($event->club_event_type->name ?? '') ?>
                        </span>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if (!empty($zones['sidebar-bottom'])): ?>
        <div class="widget-zone widget-zone--sidebar-bottom mt-4">
            <?php foreach ($zones['sidebar-bottom'] as $html): ?><?= $html ?><?php endforeach; ?>
        </div>
        <?php endif; ?>

    </div><!-- /sidebar -->
</div>
