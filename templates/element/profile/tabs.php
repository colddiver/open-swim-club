<?php
/**
 * The three profile tabs -- Club, Stats & Personal Bests, Meet History.
 *
 * Shared by the member's own /users/profile and the administrator's
 * /admin/users/view, which show the same record from two sides. The heavy
 * sections inside are fetched lazily against $sectionBase, so the same markup
 * serves either audience simply by pointing at a different endpoint.
 *
 * @var \App\View\AppView $this
 * @var object $user              With season_memberships contained.
 * @var array  $membershipStats   Keyed by membership id; see UsersController::profile().
 * @var string $sectionBase       URL prefix the lazy sections are fetched from,
 *                                e.g. '/users/profile-section' or
 *                                '/admin/users/profile-section/{id}'.
 * @var bool   $selfService       Whether to include the controls that act on the
 *                                viewer's own account -- linking a swim service,
 *                                unlinking a social account. False for an admin
 *                                reading somebody else's profile, where those
 *                                buttons would be both useless and misleading.
 * @var array  $swimServiceLinks  Self-service only.
 * @var array  $availableServices Self-service only.
 * @var bool   $swimFetchEnabled  Self-service only.
 */
$selfService       = $selfService       ?? true;
$membershipStats   = $membershipStats   ?? [];
$sectionBase       = rtrim($sectionBase ?? '/users/profile-section', '/');
$swimServiceLinks  = $swimServiceLinks  ?? [];
$availableServices = $availableServices ?? [];
$swimFetchEnabled  = $swimFetchEnabled  ?? false;
?>
        <ul class="nav nav-tabs mb-3" id="profileTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tab-club-btn" data-bs-toggle="tab"
                        data-bs-target="#tab-club" type="button" role="tab"
                        aria-controls="tab-club" aria-selected="true">
                    <i class="bi bi-people me-1" aria-hidden="true"></i><?= __('Club') ?>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-times-btn" data-bs-toggle="tab"
                        data-bs-target="#tab-times" type="button" role="tab"
                        aria-controls="tab-times" aria-selected="false">
                    <i class="bi bi-stopwatch me-1" aria-hidden="true"></i><?= __('Stats & Personal Bests') ?>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-meets-btn" data-bs-toggle="tab"
                        data-bs-target="#tab-meets" type="button" role="tab"
                        aria-controls="tab-meets" aria-selected="false">
                    <i class="bi bi-calendar-event me-1" aria-hidden="true"></i><?= __('Meet History') ?>
                </button>
            </li>
        </ul>

        <div class="tab-content" id="profileTabsContent">

            <?php /* ── Tab 1: Club ──────────────────────────────────────────── */ ?>
            <div class="tab-pane fade show active" id="tab-club" role="tabpanel" aria-labelledby="tab-club-btn">

                <?php /* Memberships */ ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header fw-semibold d-flex align-items-center">
                        <span><?= __('Memberships') ?></span>
                        <span class="badge text-bg-secondary ms-auto"><?= count($user->season_memberships ?? []) ?></span>
                    </div>
                    <?php if (!empty($user->season_memberships)): ?>
                    <?php $fmtN = fn($v) => rtrim(rtrim(number_format((float)$v, 2), '0'), '.'); ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th><?= __('Season') ?></th>
                                    <th><?= __('Package') ?></th>
                                    <th><?= __('Attendance') ?></th>
                                    <th><?= __('Waiver') ?></th>
                                    <th><?= __('Paid') ?></th>
                                    <th><?= __('Status') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($user->season_memberships as $m): ?>
                                <tr style="cursor:pointer" onclick="window.location='/seasons/view/<?= (int)$m->season_id ?>'">
                                    <td>
                                        <a href="/seasons/view/<?= (int)$m->season_id ?>" class="text-reset text-decoration-none">
                                            <?= hd($m->season->name ?? '—') ?>
                                        </a>
                                    </td>
                                    <td><?= hd($m->season_membership_package->name ?? '—') ?></td>
                                    <td>
                                        <?php $st = $membershipStats[$m->id] ?? null; ?>
                                        <?php if (!$st): ?>
                                            <span class="text-muted small">—</span>
                                        <?php else: $e = $st['eval']; ?>
                                            <div class="small<?= $e['over_weekly'] ? ' text-warning-emphasis fw-semibold' : '' ?>">
                                                <i class="bi bi-calendar-check me-1" aria-hidden="true"></i><?= $fmtN($st['avg_per_week']) ?>/<?= __('wk') ?><?php if ($st['weekly_limit'] !== null): ?> <span class="text-muted">/ <?= $fmtN($st['weekly_limit']) ?></span><?php endif; ?>
                                                <?php if ($e['over_weekly']): ?><i class="bi bi-exclamation-triangle-fill text-warning ms-1" title="<?= __('Above your weekly allowance') ?>"></i><?php endif; ?>
                                            </div>
                                            <?php if ($e['left'] !== null): ?>
                                            <span class="badge <?= $e['over_total'] ? 'text-bg-danger' : 'text-bg-success' ?>"
                                                  title="<?= h(__('You have {0} practice(s) left in your season package.', $fmtN($e['left']))) ?>">
                                                <?= __('{0} left', $fmtN($e['left'])) ?>
                                            </span>
                                            <?php else: ?>
                                            <span class="badge text-bg-light text-muted"><?= __('Unlimited') ?></span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= ($m->is_waiver_accepted ?? false) ? '<i class="bi bi-check-circle-fill text-success" aria-label="' . __('Yes') . '"></i>' : '<i class="bi bi-x-circle text-muted" aria-label="' . __('No') . '"></i>' ?></td>
                                    <td><?= ($m->is_paid ?? false) ? '<i class="bi bi-check-circle-fill text-success" aria-label="' . __('Yes') . '"></i>' : '<i class="bi bi-x-circle text-muted" aria-label="' . __('No') . '"></i>' ?></td>
                                    <td>
                                        <?php if ($m->is_cancelled ?? false): ?>
                                            <span class="badge text-bg-danger"><?= __('Cancelled') ?></span>
                                        <?php elseif ($m->is_complete ?? false): ?>
                                            <span class="badge text-bg-success"><?= __('Complete') ?></span>
                                        <?php else: ?>
                                            <span class="badge text-bg-warning text-dark"><?= __('Pending') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="card-body text-muted small"><?= __('No memberships on file.') ?></div>
                    <?php endif; ?>
                </div>

                <?php /* Club roles (AJAX) */ ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header fw-semibold"><?= __('Club Roles') ?></div>
                    <div class="profile-section-body" data-section-url="<?= h($sectionBase) ?>/club-roles">
                        <div class="card-body text-center text-muted py-3">
                            <div class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></div>
                            <?= __('Loading…') ?>
                        </div>
                    </div>
                </div>

                <?php /* Store orders (AJAX) */ ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header fw-semibold"><?= __('Store Orders') ?></div>
                    <div class="profile-section-body" data-section-url="<?= h($sectionBase) ?>/store-orders">
                        <div class="card-body text-center text-muted py-3">
                            <div class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></div>
                            <?= __('Loading…') ?>
                        </div>
                    </div>
                </div>

                <?php /* Club events (AJAX) */ ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header fw-semibold"><?= __('Club Events') ?></div>
                    <div class="profile-section-body" data-section-url="<?= h($sectionBase) ?>/events">
                        <div class="card-body text-center text-muted py-3">
                            <div class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></div>
                            <?= __('Loading…') ?>
                        </div>
                    </div>
                </div>

                <?php /* Awards (AJAX) */ ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header fw-semibold"><?= __('Awards') ?></div>
                    <div class="profile-section-body" data-section-url="<?= h($sectionBase) ?>/awards">
                        <div class="card-body text-center text-muted py-3">
                            <div class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></div>
                            <?= __('Loading…') ?>
                        </div>
                    </div>
                </div>

                <?php /* Social accounts */ ?>
                <?php if ($selfService && !empty($user->social_accounts)): ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header fw-semibold"><?= __d('cake_d_c/users', 'Social Accounts') ?></div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th><?= __d('cake_d_c/users', 'Provider') ?></th>
                                    <th><?= __d('cake_d_c/users', 'Username') ?></th>
                                    <th><?= __d('cake_d_c/users', 'Link') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($user->social_accounts as $sa):
                                    $displayName = !empty($sa->username) ? h($sa->username) : h($sa->provider);
                                ?>
                                <tr>
                                    <td><?= h($sa->provider) ?></td>
                                    <td><?= h($sa->username ?? '—') ?></td>
                                    <td>
                                        <?= ($sa->link && $sa->link !== '#')
                                            ? $this->Html->link($displayName, $sa->link, ['target' => '_blank', 'rel' => 'noopener'])
                                            : '—' ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>

            </div><!-- /tab-club -->

            <?php /* ── Tab 2: Meets & Times ─────────────────────────────────── */ ?>
            <div class="tab-pane fade" id="tab-times" role="tabpanel" aria-labelledby="tab-times-btn">

                <?php
                // With fetching switched off the card disappears unless the member already
                // has identities, and those become read-only: linking and unlinking are
                // both the club's to do while it is off, and unlinking would delete every
                // time imported under that identity.
                $swimOffer = $swimFetchEnabled && !empty($availableServices);
                ?>
                <?php if ($selfService && ($swimOffer || !empty($swimServiceLinks))): ?>
                <div class="card shadow-sm mb-4" id="section-swim-services">
                    <div class="card-header fw-semibold d-flex align-items-center">
                        <span><?= __('External Swim Services') ?></span>
                        <span class="text-muted small fw-normal ms-auto"><?= __('e.g. Masters Swimming Ontario') ?></span>
                    </div>
                    <div class="card-body">
                        <div id="swim-identities-list" class="list-group mb-3">
                        <?php foreach ($swimServiceLinks as $svcId => $links): ?>
                            <?php foreach ($links as $link): ?>
                            <div class="list-group-item px-2 py-2 d-flex align-items-center gap-2 flex-wrap"
                                 id="swim-identity-<?= h($svcId) ?>-<?= h($link->external_id) ?>">
                                <i class="bi bi-person-check-fill text-success"></i>
                                <span class="small fw-semibold"><?= h($link->display_name ?? $link->external_id) ?></span>
                                <span class="badge bg-secondary"><?= h(strtoupper($svcId)) ?></span>
                                <span class="text-muted font-monospace" style="font-size:.75rem"><?= h($link->external_id) ?></span>
                                <div class="ms-auto d-flex gap-1">
                                    <?php if ($swimOffer): ?>
                                    <button type="button" class="btn btn-sm btn-outline-success swim-fetch-btn"
                                            data-service="<?= h($svcId) ?>"
                                            data-external-id="<?= h($link->external_id) ?>">
                                        <i class="bi bi-cloud-download"></i>
                                    </button>
                                    <?php endif; ?>
                                    <?php if ($swimFetchEnabled): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger swim-unlink-btn"
                                            data-service="<?= h($svcId) ?>"
                                            data-external-id="<?= h($link->external_id) ?>"
                                            data-name="<?= h($link->display_name ?? $link->external_id) ?>"
                                            title="<?= h(__('Remove and delete imported times')) ?>">
                                        <i class="bi bi-x-circle"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                        </div>

                        <div id="swim-fetch-result" class="small mb-2"></div>

                        <?php if (!$swimOffer): ?>
                            <p class="small text-muted mb-0">
                                <?= __('External swim services are currently turned off, so times cannot be fetched and these identities cannot be changed here. Ask the club to add or remove one.') ?>
                            </p>
                        <?php else: ?>
                        <p class="small text-muted mb-1"><?= __('Link an identity from an external service:') ?></p>
                        <div class="input-group mb-2">
                            <?php if (count($availableServices) > 1): ?>
                            <select id="swim-service-select" class="form-select form-select-sm" style="max-width:8rem">
                                <?php foreach ($availableServices as $svc): ?>
                                <option value="<?= h($svc->getIdentifier()) ?>"><?= h(strtoupper($svc->getIdentifier())) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php else: ?>
                            <?php $defaultSvc = array_key_first($availableServices) ?>
                            <span class="input-group-text small"><?= h(strtoupper((string)$defaultSvc)) ?></span>
                            <input type="hidden" id="swim-service-select" value="<?= h((string)$defaultSvc) ?>">
                            <?php endif; ?>
                            <input type="text" id="swim-search-input" class="form-control form-control-sm"
                                placeholder="<?= h(__('Search by name…')) ?>" autocomplete="off">
                            <button class="btn btn-outline-secondary btn-sm" type="button" id="swim-search-btn">
                                <i class="bi bi-search"></i>
                            </button>
                        </div>
                        <div id="swim-search-results" class="list-group" style="display:none"></div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php /* Stats + Personal bests (combined AJAX) */ ?>
                <div class="profile-section-body" data-section-url="<?= h($sectionBase) ?>/swimmer-profile">
                    <div class="text-center text-muted py-3">
                        <div class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></div>
                        <?= __('Loading…') ?>
                    </div>
                </div>

                <?php /* Practice times, beside the official ones */ ?>
                <div class="card shadow-sm mt-4 mb-4">
                    <div class="card-header fw-semibold d-flex align-items-center">
                        <span><?= __('Practice times') ?></span>
                        <span class="text-muted small fw-normal ms-auto"><?= __('Not official: never a personal best or a record') ?></span>
                    </div>
                    <div class="profile-section-body" data-section-url="<?= h($sectionBase) ?>/practice-times">
                        <div class="text-center text-muted py-3">
                            <div class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></div>
                            <?= __('Loading…') ?>
                        </div>
                    </div>
                </div>

            </div><!-- /tab-times -->

            <?php /* ── Tab 3: Meet History ──────────────────────────────────── */ ?>
            <div class="tab-pane fade" id="tab-meets" role="tabpanel" aria-labelledby="tab-meets-btn">
                <div class="card shadow-sm" id="section-meet-history">
                    <div class="card-header fw-semibold d-flex align-items-center">
                        <span><?= __('Meet History') ?></span>
                        <span id="meet-history-counts" class="d-flex gap-2 ms-auto"></span>
                    </div>
                    <div class="profile-section-body" data-section-url="<?= h($sectionBase) ?>/meet-history">
                        <div class="text-center text-muted py-3">
                            <div class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></div>
                            <?= __('Loading…') ?>
                        </div>
                    </div>
                </div>
            </div><!-- /tab-meets -->

        </div><!-- /tab-content -->
