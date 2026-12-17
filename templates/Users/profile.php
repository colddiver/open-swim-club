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
 * @var bool $getsNewsletters
 * @var array $swimServiceLinks    service_identifier => UserSwimService[]
 * @var \App\Service\Swim\SwimServiceInterface[] $availableServices
 */

use App\Lib\LocalDate;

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
            '/seasons/register' . ($currentSeason ? '/' . $currentSeason->id : ''),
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
                    ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]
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
                    ['class' => 'btn btn-outline-primary btn-sm ms-auto', 'escapeTitle' => false, 'title' => __('Edit')]
                ) ?>
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-5 text-muted"><?= __('Email') ?></dt>
                    <dd class="col-7 text-break"><?= $this->Html->link(h($user->email), 'mailto:' . $user->email, ['escapeTitle' => false]) ?></dd>

                    <dt class="col-5 text-muted"><?= __('Newsletters') ?></dt>
                    <dd class="col-7">
                        <?= $getsNewsletters ? __('Yes') : __('No') ?>
                        · <?= $this->Html->link(__('Change'), '/email-preferences') ?>
                    </dd>

                    <dt class="col-5 text-muted"><?= __('Phone') ?></dt>
                    <dd class="col-7"><?= h($user->phone ?? '—') ?></dd>

                    <dt class="col-5 text-muted"><?= __('Address') ?></dt>
                    <dd class="col-7"><?= $user->address_line ? hd($user->address_line) : '—' ?></dd>

                    <dt class="col-5 text-muted"><?= __('Date of Birth') ?></dt>
                    <dd class="col-7"><?= h(LocalDate::day($user->date_of_birth) ?: '—') ?></dd>

                    <dt class="col-5 text-muted"><?= __('Gender') ?></dt>
                    <dd class="col-7"><?= hd($user->swim_gender->name ?? '—') ?></dd>

                    <dt class="col-5 text-muted"><?= __('Age group') ?></dt>
                    <dd class="col-7"><?= h($user->age_group ?? '—') ?></dd>

                    <dt class="col-5 text-muted"><?= __('Member since') ?></dt>
                    <dd class="col-7"><?= h(LocalDate::day($user->created) ?: '—') ?></dd>
                </dl>
            </div>
        </div>

        <?= $this->element('role_summary', ['held' => $heldRoles ?? [], 'manage' => false]) ?>

        <?php
        // Two-factor authentication (audit finding F10), in a card of its own.
        //
        // It used to be four lines squeezed under the buttons in the Account card, which is a poor
        // place to offer a member something they have never heard of: the one group for whom it is
        // a choice was the group least likely to find it. Mandatory accounts get told where they
        // stand; everybody else gets an explanation and one button.
        //
        // Hidden entirely where the site has 2FA switched off -- development, mostly -- because
        // every control here leads to an authenticator component that is not loaded.
        $twoFaEnabled = \Cake\Core\Configure::read('OneTimePasswordAuthenticator.login') !== false;
        $twoFaOn = (bool)$user->secret_verified;
        $twoFaMandatory = \App\Auth\Staff::is($user);
        $resetUrl = ['prefix' => false, 'plugin' => false, 'controller' => 'Users', 'action' => 'resetOneTimePasswordAuthenticator', $user->id];
        ?>
        <?php if ($twoFaEnabled): ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold">
                    <i class="bi bi-shield-check me-1" aria-hidden="true"></i><?= __('Two-factor authentication') ?>
                </span>
                <?php if ($twoFaOn): ?>
                    <span class="badge text-bg-success ms-auto"><?= __('On') ?></span>
                <?php elseif ($twoFaMandatory): ?>
                    <span class="badge text-bg-warning ms-auto"><?= __('Required') ?></span>
                <?php else: ?>
                    <span class="badge text-bg-secondary ms-auto"><?= __('Off') ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($twoFaOn): ?>
                    <p class="small text-muted">
                        <?= __('Signing in asks for a six-digit code from your authenticator app as well as your password. Someone who learns your password still cannot get in without your phone.') ?>
                    </p>
                    <?php if ($twoFaMandatory): ?>
                        <p class="small text-muted">
                            <?= __('It is required for your role, so it cannot be turned off — but you can reset it if you change phones.') ?>
                        </p>
                        <?= $this->Form->postLink(
                            '<i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>' . __('Reset for a new device'),
                            $resetUrl,
                            [
                                'class' => 'btn btn-outline-secondary btn-sm',
                                'escapeTitle' => false,
                                'confirm' => __('Reset two-factor? You will set it up again the next time you sign in.'),
                            ],
                        ) ?>
                    <?php else: ?>
                        <?= $this->Form->postLink(
                            '<i class="bi bi-shield-x me-1" aria-hidden="true"></i>' . __('Turn off two-factor'),
                            $resetUrl,
                            [
                                'class' => 'btn btn-outline-secondary btn-sm',
                                'escapeTitle' => false,
                                'confirm' => __('Turn off two-factor authentication for your account?'),
                            ],
                        ) ?>
                    <?php endif; ?>
                <?php elseif ($twoFaMandatory): ?>
                    <p class="small text-muted mb-0">
                        <?= __('Your role requires it. The next time you sign in you will be walked through setting it up, and you cannot skip that step.') ?>
                    </p>
                <?php else: ?>
                    <p class="small text-muted">
                        <?= __('You can add a second step to signing in: after your password, a six-digit code from a free app on your phone that changes every thirty seconds. It means somebody who learns your password still cannot reach your account.') ?>
                    </p>
                    <p class="small text-muted">
                        <?= __('It takes about a minute to set up, and you can turn it off again whenever you like.') ?>
                    </p>
                    <?= $this->Html->link(
                        '<i class="bi bi-shield-plus me-1" aria-hidden="true"></i>' . __('Turn on two-factor'),
                        ['action' => 'twoFactorSetup'],
                        ['class' => 'btn btn-primary btn-sm', 'escapeTitle' => false],
                    ) ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>


        <?php /* Account actions */ ?>
        <div class="card shadow-sm">
            <div class="card-header fw-semibold"><?= __('Account') ?></div>
            <div class="card-body d-grid gap-2">
                <?= $this->Html->link(
                    '<i class="bi bi-person-gear me-1" aria-hidden="true"></i>' . __('Edit personal info'),
                    ['action' => 'updateAccount'],
                    ['class' => 'btn btn-outline-primary btn-sm', 'escapeTitle' => false]
                ) ?>
                <?= $this->Html->link(
                    '<i class="bi bi-shield-lock me-1" aria-hidden="true"></i>' . __('Change password'),
                    \CakeDC\Users\Utility\UsersUrl::actionUrl('changePassword'),
                    ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]
                ) ?>

            </div>
        </div>

    </div><!-- /left column -->

    <?php /* ══════ RIGHT COLUMN — tabbed ══════════════════════════════════ */ ?>
    <div class="col-lg-8">

        <?php /* Tab navigation */ ?>
        <?php // The tabs themselves live in an element: /admin/users/view shows
              // the identical three tabs for the member an administrator is looking
              // at, and only the lazy-section endpoint differs between the two. ?>
        <?= $this->element('profile/tabs', [
            'user'              => $user,
            'membershipStats'   => $membershipStats,
            'sectionBase'       => '/users/profile-section',
            'selfService'       => true,
            'swimServiceLinks'  => $swimServiceLinks,
            'availableServices' => $availableServices,
            'swimFetchEnabled'  => $swimFetchEnabled,
        ]) ?>

    </div><!-- /right column -->
</div>

<?= $this->element('profile/section_loader') ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Section fetching lives in the profile/section_loader element, shared with
    // the administrator's view of a member; it publishes this for the widget
    // below, which refreshes the stats after importing times.
    var reloadSection = window.reloadProfileSection;

    // ── Swim service multi-identity widget ────────────────────────────────────
    var SVC_CSRF      = <?= json_encode($this->request->getAttribute('csrfToken')) ?>;
    var svcInput      = document.getElementById('swim-search-input');
    var svcBtn        = document.getElementById('swim-search-btn');
    var svcSelect     = document.getElementById('swim-service-select');
    var svcResults    = document.getElementById('swim-search-results');
    var identityList  = document.getElementById('swim-identities-list');
    var fetchResult   = document.getElementById('swim-fetch-result');

    // The search box is absent when an admin has switched fetching off, but existing
    // identities are still listed so they can be removed — so bail only when there is
    // neither a search box nor a list to wire up.
    if (!svcInput && !identityList) return;

    function apiPost(url, data) {
        data['_csrfToken'] = SVC_CSRF;
        return fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
            body: Object.entries(data).map(([k, v]) => encodeURIComponent(k) + '=' + encodeURIComponent(v)).join('&')
        }).then(function (r) { return r.json(); });
    }

    function selectedService() {
        return svcSelect ? svcSelect.value : '';
    }

    // ── Wire fetch button for one identity ───────────────────────────────────
    var NOT_READ = <?= json_encode(__('The service did not give these meets. Try again later: {0}')) ?>;

    function wireFetchBtn(btn) {
        btn.addEventListener('click', function () {
            var service    = this.dataset.service;
            var externalId = this.dataset.externalId;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
            fetchResult.innerHTML = '';
            apiPost('/users/fetch-service-times', {service_identifier: service, external_id: externalId})
            .then(function (data) {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-cloud-download"></i>';
                var notRead = data.not_read && data.not_read.length
                    ? ' <span class="text-warning small">' + escHtml(NOT_READ.replace('{0}', data.not_read.join(', '))) + '</span>'
                    : '';
                if (data.error) {
                    fetchResult.innerHTML = '<span class="text-danger small">' + escHtml(data.error) + '</span>';
                } else if (data.mode === 'direct') {
                    fetchResult.innerHTML = '<span class="text-success small">' + <?= json_encode(h(__('Done: {0} entries imported, {1} skipped.'))) ?>
                        .replace('{0}', data.created).replace('{1}', data.skipped) + '</span>';
                    reloadSection('/users/profile-section/swimmer-profile');
                } else if (data.mode === 'mixed') {
                    var msg = '';
                    if (data.direct_created > 0) {
                        msg += '<span class="text-success small">' + <?= json_encode(h(__('Imported: {0} entries from {1} meets.'))) ?>
                            .replace('{0}', data.direct_created).replace('{1}', data.direct_meets) + '</span>';
                        reloadSection('/users/profile-section/swimmer-profile');
                    }
                    if (data.staged_meets > 0) {
                        msg += (msg ? ' ' : '') + '<span class="text-info small">' + <?= json_encode(h(__('{0} new meets submitted for review.'))) ?>
                            .replace('{0}', data.staged_meets) + '</span>';
                    }
                    fetchResult.innerHTML = msg || '<span class="text-success small">' + <?= json_encode(h(__('No new times found.'))) ?> + '</span>';
                } else {
                    fetchResult.innerHTML = '<span class="text-info small">' + <?= json_encode(h(__('Submitted for review ({0} meets, {1} entries).'))) ?>
                        .replace('{0}', data.meets).replace('{1}', data.entries) + '</span>';
                }
                fetchResult.innerHTML += notRead;
            })
            .catch(function (err) {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-cloud-download"></i>';
                fetchResult.innerHTML = '<span class="text-danger small">' + escHtml(err.message || <?= json_encode(__('Request failed.')) ?>) + '</span>';
            });
        });
    }

    // ── Wire unlink button for one identity ──────────────────────────────────
    function wireUnlinkBtn(btn) {
        btn.addEventListener('click', function () {
            var service    = this.dataset.service;
            var externalId = this.dataset.externalId;
            var name       = this.dataset.name;
            var ask = <?= json_encode(__('Remove the identity “{0}”?') . "\n" . __('The times fetched through this identity will be deleted. Other times stay. This cannot be undone.')) ?>;
            if (!confirm(ask.replace('{0}', name))) return;
            btn.disabled = true;
            apiPost('/users/remove-service-link', {service_identifier: service, external_id: externalId})
            .then(function (d) {
                if (d.success) {
                    var row = document.getElementById('swim-identity-' + service + '-' + externalId);
                    if (row) row.remove();
                    fetchResult.innerHTML = '<span class="text-muted small"><?= h(__('Identity removed.')) ?></span>';
                    reloadSection('/users/profile-section/swimmer-profile');
                    reloadSection('/users/profile-section/swimmer-profile');
                } else {
                    btn.disabled = false;
                    fetchResult.innerHTML = '<span class="text-danger small">' + escHtml(d.error || <?= json_encode(__('Unlink failed.')) ?>) + '</span>';
                }
            })
            .catch(function (err) {
                btn.disabled = false;
                fetchResult.innerHTML = '<span class="text-danger small">' + escHtml(err.message) + '</span>';
            });
        });
    }

    document.querySelectorAll('.swim-fetch-btn').forEach(wireFetchBtn);
    document.querySelectorAll('.swim-unlink-btn').forEach(wireUnlinkBtn);

    // ── Search and link a new identity ───────────────────────────────────────
    function doSearch() {
        var q   = svcInput.value.trim();
        var svc = selectedService();
        if (q.length < 2 || !svc) return;
        svcResults.style.display = 'none';
        svcResults.innerHTML = '';
        fetch('/users/swimmer-search?service=' + encodeURIComponent(svc) + '&q=' + encodeURIComponent(q))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                svcResults.innerHTML = '';
                if (!data.length) {
                    svcResults.innerHTML = '<span class="list-group-item text-muted small">' + <?= json_encode(h(__('No results.'))) ?> + '</span>';
                }
                data.forEach(function (s) {
                    var a = document.createElement('a');
                    a.href = '#';
                    a.className = 'list-group-item list-group-item-action small py-1';
                    a.innerHTML = '<strong>' + escHtml(s.display_name) + '</strong>' +
                        (s.club_code ? ' <span class="text-muted">(' + escHtml(s.club_code) + ')</span>' : '') +
                        ' <span class="text-muted float-end" style="font-size:.75em">' + escHtml(s.id) + '</span>';
                    a.addEventListener('click', function (e) {
                        e.preventDefault();
                        linkIdentity(svc, s.id, s.display_name);
                    });
                    svcResults.appendChild(a);
                });
                svcResults.style.display = 'block';
            })
            .catch(function () {
                svcResults.innerHTML = '<span class="list-group-item text-danger small">' + <?= json_encode(h(__('Search failed.'))) ?> + '</span>';
                svcResults.style.display = 'block';
            });
    }

    function linkIdentity(service, id, name) {
        svcResults.style.display = 'none';
        svcInput.value = '';
        fetchResult.innerHTML = '<span class="text-muted small">' + <?= json_encode(h(__('Linking…'))) ?> + '</span>';
        apiPost('/users/update-service-link', {service_identifier: service, external_id: id, display_name: name})
        .then(function (d) {
            if (!d.success) {
                fetchResult.innerHTML = '<span class="text-danger small">' + escHtml(d.error || <?= json_encode(__('Could not save link.')) ?>) + '</span>';
                return;
            }
            fetchResult.innerHTML = '<span class="text-success small"><?= h(__('Linked!')) ?></span>';
            var rowId = 'swim-identity-' + service + '-' + id;
            if (!document.getElementById(rowId)) {
                var div = document.createElement('div');
                div.className = 'list-group-item px-2 py-2 d-flex align-items-center gap-2 flex-wrap';
                div.id = rowId;
                div.innerHTML =
                    '<i class="bi bi-person-check-fill text-success"></i>' +
                    '<span class="small fw-semibold">' + escHtml(name) + '</span>' +
                    '<span class="badge bg-secondary">' + escHtml(service.toUpperCase()) + '</span>' +
                    '<span class="text-muted font-monospace" style="font-size:.75rem">' + escHtml(id) + '</span>' +
                    '<div class="ms-auto d-flex gap-1">' +
                        '<button type="button" class="btn btn-sm btn-outline-success swim-fetch-btn"' +
                            ' data-service="' + escHtml(service) + '" data-external-id="' + escHtml(id) + '">' +
                            '<i class="bi bi-cloud-download"></i>' +
                        '</button>' +
                        '<button type="button" class="btn btn-sm btn-outline-danger swim-unlink-btn"' +
                            ' data-service="' + escHtml(service) + '" data-external-id="' + escHtml(id) + '" data-name="' + escHtml(name) + '">' +
                            '<i class="bi bi-x-circle"></i>' +
                        '</button>' +
                    '</div>';
                identityList.appendChild(div);
                wireFetchBtn(div.querySelector('.swim-fetch-btn'));
                wireUnlinkBtn(div.querySelector('.swim-unlink-btn'));
            }
        })
        .catch(function (err) {
            fetchResult.innerHTML = '<span class="text-danger small">' + escHtml(err.message) + '</span>';
        });
    }

    if (svcInput && svcBtn) {
        svcBtn.addEventListener('click', doSearch);
        svcInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); doSearch(); }
        });
    }
});
</script>
