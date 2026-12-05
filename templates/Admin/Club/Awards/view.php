<?php
/**
 * An award and everyone who has received it, newest season first.
 *
 * Recipients are recorded from the season manager's Awards tab, one season at a time. This page is
 * the long view, and the one that answers "has she ever won this?".
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubAward $award
 * @var \Cake\Collection\CollectionInterface $recipients
 * @var string|null $backUrl
 */
$this->assign('title', hd($award->name ?? ''));
$self = '/admin/club/awards/view/' . $award->id;
?>
<div class="d-flex align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $backUrl ?? '/admin/club/awards', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2 ms-auto">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/club/awards/edit/' . $award->id . '?' . http_build_query(['back' => $self]), ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/club/awards/delete/' . $award->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this award?')]) ?>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header fw-semibold"><?= hd($award->name ?? '') ?></div>
    <div class="card-body">
        <?php if (trim(strip_tags((string)$award->description)) !== ''): ?>
        <div><?= html_entity_decode($award->description ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></div>
        <?php else: ?>
        <span class="text-muted"><?= __('No description.') ?></span>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header fw-semibold"><?= __('Recipients ({0})', $recipients->count()) ?></div>
    <div class="card-body p-0">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Season') ?></th>
                    <th><?= __('Recipient') ?></th>
                    <th><?= __('Message') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($recipients->isEmpty()): ?>
                <tr><td colspan="3" class="text-center text-muted py-4"><?= __('Nobody has received this award yet. Recipients are added from the Awards tab of a season.') ?></td></tr>
                <?php endif; ?>
                <?php foreach ($recipients as $recipient): ?>
                <tr>
                    <td class="text-nowrap">
                        <?= $this->Html->link(
                            h($recipient->season->name ?? __('Season {0}', $recipient->season_id)),
                            '/admin/season/season-manager/awards/' . $recipient->season_id,
                        ) ?>
                    </td>
                    <td><?= $this->Html->link(h($recipient->user->full_name ?? '—'), '/admin/users/view/' . $recipient->user_id) ?></td>
                    <td class="small"><?= html_entity_decode((string)$recipient->message, ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
