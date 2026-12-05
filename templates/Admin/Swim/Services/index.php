<?php
/**
 * @var \App\View\AppView $this
 * @var array<int, array{identifier: string, enabled: bool, own_clubs: array, own_codes: array, club_count: int, link_count: int, club_search: bool}> $services
 * @var bool $memberFetchEnabled
 */
$this->assign('title', __('Swim Time Services'));
?>
<?= $this->element('swim_services/nav', ['active' => 'services']) ?>
<?php
?>
<p class="text-muted small" style="max-width: 66ch">
    <?= __('Which services this site can import swim times from. A service that is turned off is never contacted — not by members, coaches, or the import screens.') ?>
</p>

<div class="card mb-4">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= __('Members\' own time fetching') ?></span>
        <?php if ($memberFetchEnabled): ?>
            <span class="badge text-bg-success ms-auto"><?= __('On') ?></span>
        <?php else: ?>
            <span class="badge text-bg-secondary ms-auto"><?= __('Off') ?></span>
        <?php endif; ?>
    </div>
    <div class="card-body d-flex align-items-start gap-3 flex-wrap">
        <p class="small text-muted mb-0" style="max-width: 58ch">
            <?= __('Lets a member link their own swimmer identity and pull their times from their profile page. Turning this off leaves the import screens working for admins and coaches; members keep the identities already linked to them and still see their times, but can no longer add or remove one — that becomes yours to do from the reconciliation screen.') ?>
        </p>
        <?= $this->Form->postLink(
            $memberFetchEnabled ? __('Turn off') : __('Turn on'),
            '/admin/swim/services/toggle-member-fetch',
            ['class' => 'btn btn-sm ms-auto ' . ($memberFetchEnabled ? 'btn-outline-danger' : 'btn-primary'),
             'confirm' => $memberFetchEnabled
                 ? __('Stop members fetching their own times?')
                 : __('Let members fetch their own times?')]
        ) ?>
    </div>
</div>

<div class="card">
    <div class="card-header fw-semibold"><?= __('Services') ?></div>
    <div class="card-body p-0">
        <table class="table table-hover mb-0 align-middle">
            <thead>
                <tr>
                    <th><?= __('Service') ?></th>
                    <th class="text-center"><?= __('Status') ?></th>
                    <th><?= __('Our club on this service') ?></th>
                    <th class="text-end"><?= __('Linked swimmers') ?></th>
                    <th class="text-end"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($services as $svc): ?>
                <tr>
                    <td class="fw-semibold font-monospace"><?= hd(strtoupper($svc['identifier'])) ?></td>
                    <td class="text-center">
                        <?php if ($svc['enabled']): ?>
                            <span class="badge text-bg-success"><?= __('On') ?></span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary"><?= __('Off') ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <?php if (!empty($svc['own_clubs'])): ?>
                            <?php foreach ($svc['own_clubs'] as $ownClub): ?>
                            <div>
                                <span class="font-monospace fw-semibold"><?= hd($ownClub->club_code) ?></span>
                                <?php if ($ownClub->club_name): ?>
                                    <span class="text-muted"><?= hd($ownClub->club_name) ?></span>
                                <?php endif; ?>
                                <?php if ($ownClub->external_club_id): ?>
                                    <span class="text-muted"><?= __('id {0} on this service', hd($ownClub->external_club_id)) ?></span>
                                <?php else: ?>
                                    <span class="text-warning-emphasis"><?= __('no id on this service') ?></span>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span class="text-warning-emphasis">
                                <i class="bi bi-exclamation-triangle"></i>
                                <?= __('none set — every time counts for club records') ?>
                            </span>
                        <?php endif; ?>
                        <?= $this->Html->link(__('Manage'), '/admin/swim/service-clubs',
                            ['class' => 'small']) ?>
                    </td>
                    <td class="text-end small"><?= $this->Number->format($svc['link_count']) ?></td>
                    <td class="text-end">
                        <?= $this->Form->postLink(
                            $svc['enabled'] ? __('Turn off') : __('Turn on'),
                            '/admin/swim/services/toggle-service/' . urlencode($svc['identifier']),
                            ['class' => 'btn btn-sm ' . ($svc['enabled'] ? 'btn-outline-danger' : 'btn-outline-primary'),
                             'confirm' => $svc['enabled']
                                 ? __('Turn off {0}? Nothing will contact it until you turn it back on.', strtoupper($svc['identifier']))
                                 : __('Turn on {0}?', strtoupper($svc['identifier']))]
                        ) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
