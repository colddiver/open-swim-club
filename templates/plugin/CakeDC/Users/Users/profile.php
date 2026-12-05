<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 * @var bool $isCurrentUser
 * @var bool $policyOutdated
 * @var bool $hasMembershipThisSeason
 * @var \App\Model\Entity\ClubPrivacyPolicy|null $latestPolicy
 * @var mixed $currentSeason
 * @var string $avatarPlaceholder
 */
$this->assign('title', __('My Profile'));
$photoUrl = $user->photo_url;
?>

<?php /* ── Banner alerts ─────────────────────────────────────────────────── */ ?>
<?php if ($policyOutdated): ?>
<div class="alert alert-warning alert-dismissible d-flex align-items-center gap-2 mb-3" role="alert">
    <i class="bi bi-shield-exclamation fs-5" aria-hidden="true"></i>
    <div>
        <?= __('Our privacy policy has been updated since you last accepted it.') ?>
        <?= $this->Html->link(
            __('Review & accept the new policy'),
            ['action' => 'updateAccount', '#' => 'privacy'],
            ['class' => 'alert-link ms-1']
        ) ?>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= __('Close') ?>"></button>
</div>
<?php endif; ?>

<?php if ($currentSeason && !$hasMembershipThisSeason): ?>
<div class="alert alert-info alert-dismissible d-flex align-items-center gap-2 mb-3" role="alert">
    <i class="bi bi-person-badge fs-5" aria-hidden="true"></i>
    <div>
        <?= __('You do not have a membership for the current season ({0}).', h($currentSeason->name ?? '')) ?>
        <?= $this->Html->link(
            __('Register now'),
            ['controller' => 'SeasonMemberships', 'action' => 'add'],
            ['class' => 'alert-link ms-1']
        ) ?>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= __('Close') ?>"></button>
</div>
<?php endif; ?>

<?php /* ── Two-column layout ─────────────────────────────────────────────── */ ?>
<div class="row g-4">

    <?php /* ══════ LEFT COLUMN — Personal info ══════════════════════════════ */ ?>
    <div class="col-lg-4">

        <?php /* Photo card */ ?>
        <div class="card shadow-sm mb-4">
            <div class="card-body text-center py-4">
                <?php if ($photoUrl): ?>
                    <img src="<?= h($photoUrl) ?>"
                         alt="<?= h($user->full_name) ?>"
                         class="rounded-circle mb-3 border"
                         style="width:130px;height:130px;object-fit:cover;">
                <?php else: ?>
                    <i class="bi bi-person-circle text-secondary mb-3 d-block" style="font-size:100px;line-height:1;" aria-hidden="true"></i>
                <?php endif; ?>

                <h5 class="mb-0 fw-semibold"><?= h($user->full_name) ?></h5>
                <p class="text-muted small mb-3">@<?= h($user->username) ?></p>

                <?= $this->Html->link(
                    '<i class="bi bi-camera me-1" aria-hidden="true"></i>' . __('Change photo'),
                    ['action' => 'updateAccount', '#' => 'photo'],
                    ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]
                ) ?>
            </div>
        </div>

        <?php /* Personal info card */ ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Personal Info') ?></span>
                <?= $this->Html->link(
                    '<i class="bi bi-pencil" aria-hidden="true"></i>',
                    ['action' => 'updateAccount'],
                    ['class' => 'btn btn-outline-primary btn-sm ms-auto', 'escape' => false, 'title' => __('Edit')]
                ) ?>
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-5 text-muted"><?= __('Email') ?></dt>
                    <dd class="col-7 text-break"><?= $this->Html->link(h($user->email), 'mailto:' . $user->email, ['escape' => false]) ?></dd>

                    <dt class="col-5 text-muted"><?= __('Phone') ?></dt>
                    <dd class="col-7"><?= h($user->phone ?? '—') ?></dd>

                    <dt class="col-5 text-muted"><?= __('Address') ?></dt>
                    <dd class="col-7"><?= $user->location ? hd($user->location->label) : '—' ?></dd>

                    <dt class="col-5 text-muted"><?= __('Date of Birth') ?></dt>
                    <dd class="col-7"><?= h($user->date_of_birth?->format('Y-m-d') ?? '—') ?></dd>

                    <dt class="col-5 text-muted"><?= __('Gender') ?></dt>
                    <dd class="col-7"><?= hd($user->gender->name ?? '—') ?></dd>

                    <dt class="col-5 text-muted"><?= __('Age group') ?></dt>
                    <dd class="col-7"><?= h($user->age_group ?? '—') ?></dd>

                    <?php if (!empty($user->snc_registration)): ?>
                    <dt class="col-5 text-muted"><?= __('SNC #') ?></dt>
                    <dd class="col-7"><?= h($user->snc_registration) ?></dd>
                    <?php endif; ?>

                    <dt class="col-5 text-muted"><?= __('Member since') ?></dt>
                    <dd class="col-7"><?= h($user->created?->format('Y-m-d') ?? '—') ?></dd>
                </dl>
            </div>
        </div>

        <?php /* Account actions */ ?>
        <div class="card shadow-sm">
            <div class="card-header fw-semibold"><?= __('Account') ?></div>
            <div class="card-body d-grid gap-2">
                <?= $this->Html->link(
                    '<i class="bi bi-person-gear me-1" aria-hidden="true"></i>' . __('Edit personal info'),
                    ['action' => 'updateAccount'],
                    ['class' => 'btn btn-outline-primary btn-sm', 'escape' => false]
                ) ?>
                <?= $this->Html->link(
                    '<i class="bi bi-shield-lock me-1" aria-hidden="true"></i>' . __('Change password'),
                    \CakeDC\Users\Utility\UsersUrl::actionUrl('changePassword'),
                    ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]
                ) ?>
            </div>
        </div>

    </div><!-- /left column -->

    <?php /* ══════ RIGHT COLUMN — Site activity ══════════════════════════════ */ ?>
    <div class="col-lg-8">

        <?php /* ── Memberships ──────────────────────────────────────────── */ ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header fw-semibold d-flex align-items-center">
                <?= __('Memberships') ?>
                <span class="badge text-bg-secondary ms-auto"><?= count($user->season_memberships ?? []) ?></span>
            </div>
            <?php if (!empty($user->season_memberships)): ?>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Season') ?></th>
                            <th><?= __('Package') ?></th>
                            <th><?= __('Waiver') ?></th>
                            <th><?= __('Paid') ?></th>
                            <th><?= __('Status') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($user->season_memberships as $m): ?>
                        <tr>
                            <td><?= hd($m->season->name ?? '—') ?></td>
                            <td><?= hd($m->season_membership_package->name ?? '—') ?></td>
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

        <?php /* ── Club roles ───────────────────────────────────────────── */ ?>
        <?php if (!empty($user->club_executives) || !empty($user->club_coaches) || !empty($user->club_committee_members)): ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header fw-semibold"><?= __('Club Roles') ?></div>
            <div class="card-body p-0">

                <?php if (!empty($user->club_executives)): ?>
                <div class="px-3 pt-3 pb-1">
                    <p class="fw-semibold mb-1 small text-uppercase text-muted"><?= __('Executive') ?></p>
                    <table class="table table-sm mb-2">
                        <thead class="table-light"><tr><th><?= __('Season') ?></th><th><?= __('Role') ?></th></tr></thead>
                        <tbody>
                            <?php foreach ($user->club_executives as $e): ?>
                            <tr>
                                <td><?= hd($e->season->name ?? '—') ?></td>
                                <td><?= hd($e->club_executive_role->name ?? '—') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

                <?php if (!empty($user->club_coaches)): ?>
                <div class="px-3 pt-2 pb-1">
                    <p class="fw-semibold mb-1 small text-uppercase text-muted"><?= __('Coaching') ?></p>
                    <table class="table table-sm mb-2">
                        <thead class="table-light"><tr><th><?= __('Season') ?></th><th><?= __('Fee') ?></th></tr></thead>
                        <tbody>
                            <?php foreach ($user->club_coaches as $c): ?>
                            <tr>
                                <td><?= hd($c->season->name ?? '—') ?></td>
                                <td><?= $c->fee ? $this->Number->currency($c->fee) : '—' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

                <?php if (!empty($user->club_committee_members)): ?>
                <div class="px-3 pt-2 pb-1">
                    <p class="fw-semibold mb-1 small text-uppercase text-muted"><?= __('Committees') ?></p>
                    <table class="table table-sm mb-2">
                        <thead class="table-light"><tr><th><?= __('Season') ?></th><th><?= __('Committee') ?></th><th><?= __('Chair') ?></th></tr></thead>
                        <tbody>
                            <?php foreach ($user->club_committee_members as $cm): ?>
                            <tr>
                                <td><?= hd($cm->season->name ?? '—') ?></td>
                                <td><?= hd($cm->club_committee->name ?? '—') ?></td>
                                <td><?= ($cm->is_chair ?? false) ? '<i class="bi bi-star-fill text-warning" aria-label="' . __('Yes') . '"></i>' : '' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

            </div>
        </div>
        <?php endif; ?>

        <?php /* ── Store orders ─────────────────────────────────────────── */ ?>
        <?php
        $orderItems = [];
        foreach ($user->store_orders ?? [] as $order) {
            foreach ($order->store_order_items ?? [] as $item) {
                $item->_order = $order;
                $orderItems[] = $item;
            }
        }
        ?>
        <?php if (!empty($orderItems)): ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header fw-semibold d-flex align-items-center">
                <?= __('Store Orders') ?>
                <span class="badge text-bg-secondary ms-auto"><?= count($orderItems) ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Product') ?></th>
                            <th><?= __('Qty') ?></th>
                            <th><?= __('Unit Price') ?></th>
                            <th><?= __('Date') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orderItems as $item): ?>
                        <tr>
                            <td><?= hd($item->store_product_variant->store_product->name ?? '—') ?></td>
                            <td><?= h($item->quantity ?? 1) ?></td>
                            <td><?= $item->unit_price ? $this->Number->currency($item->unit_price) : '—' ?></td>
                            <td><?= h($item->created?->format('Y-m-d') ?? '—') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php /* ── Event participation ───────────────────────────────────── */ ?>
        <?php if (!empty($user->club_event_participants)): ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header fw-semibold d-flex align-items-center">
                <?= __('Club Events') ?>
                <span class="badge text-bg-secondary ms-auto"><?= count($user->club_event_participants) ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Event') ?></th>
                            <th><?= __('Needed ride') ?></th>
                            <th><?= __('Provided ride') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($user->club_event_participants as $ep): ?>
                        <tr>
                            <td><?= hd($ep->club_event->name ?? '—') ?></td>
                            <td><?= ($ep->is_needing_transportation ?? false) ? '<i class="bi bi-check-circle-fill text-success" aria-label="' . __('Yes') . '"></i>' : '' ?></td>
                            <td><?= ($ep->is_providing_transportation ?? false) ? '<i class="bi bi-check-circle-fill text-success" aria-label="' . __('Yes') . '"></i>' : '' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php /* ── Awards ───────────────────────────────────────────────── */ ?>
        <?php if (!empty($user->club_award_recipients)): ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header fw-semibold d-flex align-items-center">
                <?= __('Awards') ?>
                <span class="badge text-bg-secondary ms-auto"><?= count($user->club_award_recipients) ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Season') ?></th>
                            <th><?= __('Award') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($user->club_award_recipients as $ar): ?>
                        <tr>
                            <td><?= hd($ar->season->name ?? '—') ?></td>
                            <td><?= hd($ar->club_award->name ?? '—') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php /* ── Social accounts ─────────────────────────────────────── */ ?>
        <?php if (!empty($user->social_accounts)): ?>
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

    </div><!-- /right column -->
</div>
