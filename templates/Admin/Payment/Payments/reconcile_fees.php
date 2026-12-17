<?php
/**
 * @var \App\View\AppView $this
 * @var array $result
 * @var bool $all
 * @var bool $apply
 * @var string|null $after The payment the pass before this one ended on.
 */
$address = fn(?string $after): string => '/admin/payment/payments/reconcile-fees'
    . rtrim('?' . http_build_query(array_filter(['all' => $all ? 1 : null, 'after' => $after])), '?');
$this->assign('title', __('Reconcile processing fees'));

$money = fn(?float $v): string => $v === null
    ? '<span class="text-warning-emphasis">' . h(__('unknown')) . '</span>'
    : h($this->Number->currency($v));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left"></i> ' . __('Back'),
        '/admin/payment/payments',
        ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false],
    ) ?>
    <div class="btn-group btn-group-sm" role="group">
        <?= $this->Html->link(
            __('Only those missing a fee'),
            '/admin/payment/payments/reconcile-fees',
            ['class' => 'btn btn-outline-secondary' . ($all ? '' : ' active')],
        ) ?>
        <?= $this->Html->link(
            __('Re-check every payment'),
            '/admin/payment/payments/reconcile-fees?all=1',
            ['class' => 'btn btn-outline-secondary' . ($all ? ' active' : '')],
        ) ?>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <p class="mb-2">
            <?= __('Stripe does not put its cut on the payment itself — it lives on the settlement behind it, which takes a moment to appear. Anything recorded before then has no fee against it. This asks the provider for each one and writes down the answer.') ?>
        </p>
        <p class="small text-muted mb-0">
            <?= __('Nothing is written until you press the button below. A payment the provider cannot account for is left as it is, not recorded as costing nothing.') ?>
        </p>
    </div>
</div>

<?php if ($result['error'] !== null): ?>
<div class="alert alert-danger"><?= h($result['error']) ?></div>
<?php elseif ($result['checked'] === 0): ?>
<div class="alert alert-success">
    <i class="bi bi-check-circle me-1" aria-hidden="true"></i>
    <?= $all
        ? __('Nothing to check.')
        : __('Every Stripe payment already carries a fee.') ?>
</div>
<?php else: ?>

<div class="row g-3 mb-3">
    <div class="col-sm-4">
        <div class="card h-100"><div class="card-body py-2">
            <div class="small text-muted"><?= __('Checked') ?></div>
            <div class="fs-5"><?= h($result['checked']) ?></div>
        </div></div>
    </div>
    <div class="col-sm-4">
        <div class="card h-100"><div class="card-body py-2">
            <div class="small text-muted"><?= $apply ? __('Costed') : __('Would be costed') ?></div>
            <div class="fs-5"><?= h($result['costed']) ?> <span class="text-muted fs-6">(<?= h($this->Number->currency($result['total'])) ?>)</span></div>
        </div></div>
    </div>
    <div class="col-sm-4">
        <div class="card h-100"><div class="card-body py-2">
            <div class="small text-muted"><?= __('Provider could not say') ?></div>
            <div class="fs-5"><?= h($result['unknown']) ?></div>
        </div></div>
    </div>
</div>

<?php if ($result['next'] !== null): ?>
<div class="alert alert-info py-2 small d-flex align-items-center gap-2">
    <span><?= __('{0} more after these.', $result['remaining'] - $result['checked']) ?></span>
    <?= $this->Html->link(
        $apply ? __('Go on to the next ones') : __('Skip to the next ones'),
        $address($result['next']),
        ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'data-osc-busy' => true],
    ) ?>
</div>
<?php endif; ?>

<div class="card mb-3">
    <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <thead>
                <tr>
                    <th><?= __('Payment') ?></th>
                    <th><?= __('Provider reference') ?></th>
                    <th class="text-end"><?= __('Amount') ?></th>
                    <th class="text-end"><?= __('Fee now') ?></th>
                    <th class="text-end"><?= $apply ? __('Fee recorded') : __('Fee would be') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($result['rows'] as $row): ?>
                <tr>
                    <td class="small">
                        <?= $this->Html->link(
                            substr((string)$row['id'], 0, 8),
                            '/admin/payment/payments/view/' . $row['id'],
                        ) ?>
                        <?php if ($row['outcome'] === 'unknown'): ?>
                        <span class="badge text-bg-warning ms-1"><?= __('not found') ?></span>
                        <?php elseif ($row['outcome'] === 'cleared'): ?>
                        <span class="badge text-bg-warning ms-1"><?= __('false zero cleared') ?></span>
                        <?php elseif ($row['outcome'] === 'unchanged'): ?>
                        <span class="badge text-bg-light ms-1"><?= __('unchanged') ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="small"><code><?= h($row['reference']) ?></code></td>
                    <td class="text-end"><?= h($this->Number->currency($row['amount'])) ?></td>
                    <td class="text-end"><?= $money($row['before']) ?></td>
                    <td class="text-end fw-semibold"><?= $money($row['after']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!$apply && $result['costed'] > 0): ?>
<?= $this->Form->postLink(
    '<i class="bi bi-check2 me-1" aria-hidden="true"></i>'
        . __n('Record this fee', 'Record these {0} fees', $result['costed'], $result['costed']),
    $address($after),
    [
        'class' => 'btn btn-primary',
        'escapeTitle' => false,
        'confirm' => __('Write these fees to the books?'),
    ],
) ?>
<?php elseif (!$apply): ?>
<p class="text-muted"><?= __('Nothing here can be costed — the provider could not account for any of them.') ?></p>
<?php endif; ?>

<?php if ($result['unknown'] > 0): ?>
<div class="alert alert-warning mt-3 small mb-0">
    <strong><?= __('Some payments came back unaccounted for.') ?></strong>
    <?= __('That usually means this site is pointed at a different provider account from the one that took them — a copy of the database running against a test key, say. Their recorded fees have been left alone.') ?>
</div>
<?php endif; ?>

<?php endif; ?>
