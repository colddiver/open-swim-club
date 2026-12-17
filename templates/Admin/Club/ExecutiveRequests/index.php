<?php
/**
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExecutiveRequest> $waiting
 * @var \Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExecutiveRequest> $decided
 */

use App\Model\Entity\ClubExecutiveRequest;

$this->assign('title', __('Changes to the executives'));
$outcomes = ClubExecutiveRequest::outcomes();
?>
<p class="text-muted">
    <?= __('An executive can open the whole administration area. So an executive asks for somebody to be added or removed, and a superuser decides.') ?>
</p>

<div class="card mb-4">
    <div class="card-header fw-semibold"><?= __('Waiting for a superuser') ?></div>
    <div class="card-body p-0">
        <?php if ($waiting->isEmpty()): ?>
        <p class="text-muted text-center my-4"><?= __('Nothing is waiting.') ?></p>
        <?php else: ?>
        <?= $this->element('executive_requests', ['requests' => $waiting]) ?>
        <?php endif; ?>
    </div>
</div>

<?php if (!$decided->isEmpty()): ?>
<div class="card">
    <div class="card-header fw-semibold"><?= __('Decided lately') ?></div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Asked for') ?></th>
                    <th><?= __('Season') ?></th>
                    <th><?= __('Asked by') ?></th>
                    <th><?= __('Outcome') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($decided as $request): ?>
                <tr>
                    <td>
                        <?= hd($request->what) ?>
                    </td>
                    <td><?= hd($request->season->name) ?></td>
                    <td><?= h($request->createdBy->full_name ?? '—') ?></td>
                    <td>
                        <?= h($outcomes[$request->status] ?? $request->status) ?>,
                        <?= h($request->decided_at?->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE])) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
