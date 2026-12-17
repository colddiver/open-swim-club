<?php
/**
 * Changes to who the executives are that wait for a superuser: to decide, for one, and to take back,
 * for an executive.
 *
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\ClubExecutiveRequest> $requests
 * @var int|null $seasonId The season whose page this is on, or null where they are all listed.
 */

use App\Auth\Staff;

$seasonId ??= null;
$decides = Staff::isSuperuser($this->request->getAttribute('identity'));
$base = '/admin/club/executive-requests';
?>
<?= $this->Form->create(null, ['url' => $base . ($decides ? '/approve' : '/withdraw')]) ?>
<?= $seasonId ? $this->Form->hidden('season_id', ['value' => $seasonId]) : '' ?>
<div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead class="table-light">
            <tr>
                <th style="width:2rem"><span class="visually-hidden"><?= __('Choose') ?></span></th>
                <th><?= __('Asked for') ?></th>
                <?php if (!$seasonId): ?>
                <th><?= __('Season') ?></th>
                <?php endif; ?>
                <th><?= __('Asked by') ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($requests as $request): ?>
            <tr>
                <td>
                    <?= $this->Form->checkbox('ids[]', [
                        'value' => $request->id, 'checked' => true, 'hiddenField' => false, 'id' => 'ask-' . $request->id,
                    ]) ?>
                </td>
                <td><label for="ask-<?= $request->id ?>"><?= hd($request->what) ?></label></td>
                <?php if (!$seasonId): ?>
                <td><?= hd($request->season->name) ?></td>
                <?php endif; ?>
                <td class="small text-muted">
                    <?= h($request->createdBy->full_name ?? '—') ?>,
                    <?= h($request->created?->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE])) ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<div class="p-2 d-flex gap-2">
    <?php if ($decides): ?>
    <button type="submit" class="btn btn-sm btn-primary" data-osc-busy><?= __('Approve') ?></button>
    <button type="submit" class="btn btn-sm btn-outline-danger" formaction="<?= $this->Url->build($base . '/refuse') ?>">
        <?= __('Refuse') ?>
    </button>
    <?php else: ?>
    <button type="submit" class="btn btn-sm btn-outline-secondary"><?= __('Withdraw') ?></button>
    <?php endif; ?>
</div>
<?= $this->Form->end() ?>
