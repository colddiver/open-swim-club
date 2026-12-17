<?php
/**
 * Who won what this season.
 *
 * A recipient's message is translated rich text, so adding or editing one opens the existing form
 * with the season already chosen, and it brings you back here. The awards themselves are
 * permanent and are edited from the card on the right.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var \Cake\Collection\CollectionInterface $recipients
 * @var \Cake\Collection\CollectionInterface $awards
 */
$this->assign('title', __('Awards') . ' — ' . hd($season->name));
$back = '/admin/season/season-manager/awards/' . $season->id;
$query = fn(array $params): string => '?' . http_build_query($params + ['back' => $back]);
?>
<?= $this->element('season_manager_nav', ['season' => $season, 'activeSection' => 'awards']) ?>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Recipients this season') ?></span>
                <?php if (!$awards->isEmpty()): ?>
                <?= $this->Html->link(
                    '<i class="bi bi-plus-lg"></i> ' . __('Add Recipient'),
                    '/admin/club/award-recipients/add' . $query(['season_id' => $season->id]),
                    ['class' => 'btn btn-sm btn-primary ms-auto', 'escapeTitle' => false],
                ) ?>
                <?php endif; ?>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Award') ?></th>
                            <th><?= __('Recipient') ?></th>
                            <th><?= __('Message') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recipients->isEmpty()): ?>
                        <tr><td colspan="4" class="text-center text-muted py-4"><?= __('No awards recorded for this season.') ?></td></tr>
                        <?php endif; ?>
                        <?php foreach ($recipients as $recipient): ?>
                        <tr>
                            <td class="fw-semibold">
                                <?= $this->Html->link(
                                    h($recipient->club_award->name ?? '—'),
                                    '/admin/club/awards/view/' . $recipient->club_award_id . $query([]),
                                    ['escapeTitle' => false, 'title' => __('Everyone who has received it')],
                                ) ?>
                            </td>
                            <td><?= h($recipient->user->full_name ?? '—') ?></td>
                            <td class="small text-muted"><?= h($this->Text->truncate(strip_tags((string)$recipient->message), 90)) ?></td>
                            <td class="text-end text-nowrap">
                                <?= $this->Html->link(
                                    '<i class="bi bi-pencil"></i>',
                                    '/admin/club/award-recipients/edit/' . $recipient->id . $query([]),
                                    ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false],
                                ) ?>
                                <?= $this->Form->postLink(
                                    '<i class="bi bi-trash"></i>',
                                    '/admin/club/award-recipients/delete/' . $recipient->id . $query([]),
                                    ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Remove this award from the season?')],
                                ) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Awards') ?></span>
                <?= $this->Html->link(
                    '<i class="bi bi-plus-lg"></i> ' . __('Add Award'),
                    '/admin/club/awards/add' . $query([]),
                    ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'escapeTitle' => false],
                ) ?>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <?php foreach ($awards as $award): ?>
                    <tr>
                        <td>
                            <?= $this->Html->link(
                                h($award->name),
                                '/admin/club/awards/view/' . $award->id . $query([]),
                                ['escapeTitle' => false, 'title' => __('Everyone who has received it')],
                            ) ?>
                        </td>
                        <td class="text-end">
                            <?= $this->Html->link(
                                '<i class="bi bi-pencil"></i>',
                                '/admin/club/awards/edit/' . $award->id . $query([]),
                                ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false],
                            ) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if ($awards->isEmpty()): ?>
                    <tr><td class="text-muted text-center py-2"><?= __('No awards defined yet. Add one, then record who received it.') ?></td></tr>
                    <?php endif; ?>
                </table>
            </div>
            <div class="card-footer small text-muted">
                <?= __('An award is created once and given again each season.') ?>
            </div>
        </div>
    </div>
</div>
