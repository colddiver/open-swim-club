<?php
/**
 * Printable pickup checklist for a group order (PDF).
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StoreGroupOrder $order
 * @var string $context
 * @var array  $members  Output of GroupOrdersController::_membersWithItems()
 */

use App\Lib\LocalDate;

$deadline = LocalDate::moment($order->deadline, \IntlDateFormatter::LONG);
$generated = (new \Cake\I18n\DateTime())->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]);
$allReceived = fn(array $items): bool => count(array_filter($items, fn($i) => !$i['received'])) === 0;
?>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #000; }
    h1 { font-size: 15pt; margin: 0 0 2mm; }
    .sub { font-size: 8.5pt; color: #555; margin: 0 0 4mm; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 0.4mm solid #999; padding: 2mm 2.5mm; text-align: left; vertical-align: top; }
    th { background: #f0f0f0; font-size: 8.5pt; text-transform: uppercase; letter-spacing: 0.3pt; }
    .box { display: inline-block; width: 5mm; height: 5mm; border: 0.5mm solid #333; text-align: center; line-height: 5mm; font-weight: bold; }
    .muted { color: #666; font-size: 8.5pt; }
    .unpaid { color: #b00; font-weight: bold; font-size: 8pt; }
    .sig { border-bottom: 0.3mm solid #aaa; display: block; min-height: 5mm; }
    .item { margin: 0 0 0.8mm; }
</style>

<h1><?= __('Pickup Checklist') ?><?= $context !== '' ? ' — ' . h($context) : '' ?></h1>
<p class="sub">
    <?php if ($deadline): ?><?= __('Order deadline: {0}', h($deadline)) ?> &nbsp;·&nbsp; <?php endif; ?>
    <?= __('Members: {0}', count($members)) ?> &nbsp;·&nbsp;
    <?= __('Generated: {0}', h($generated)) ?>
</p>

<?php if (empty($members)): ?>
<p><?= __('No individual orders to fulfil.') ?></p>
<?php else: ?>
<table>
    <thead>
        <tr>
            <th style="width:10mm;text-align:center"><?= __('Done') ?></th>
            <th style="width:48mm"><?= __('Member') ?></th>
            <th><?= __('Items') ?></th>
            <th style="width:40mm"><?= __('Signature') ?></th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($members as $m): ?>
        <tr>
            <td style="text-align:center"><span class="box"><?= $allReceived($m['items']) ? '&#10003;' : '' ?></span></td>
            <td>
                <strong><?= h($m['name']) ?></strong>
                <?php if (!empty($m['email'])): ?><br><span class="muted"><?= h($m['email']) ?></span><?php endif; ?>
            </td>
            <td>
                <?php foreach ($m['items'] as $it): ?>
                <div class="item">
                    <?= h($it['product']) ?><?= $it['variant'] !== '—' ? ' — ' . h($it['variant']) : '' ?>
                    <?php if ($it['qty'] > 1): ?> &times; <?= (int)$it['qty'] ?><?php endif; ?>
                    <?php if (!$it['paid']): ?> <span class="unpaid"><?= __('UNPAID') ?></span><?php endif; ?>
                </div>
                <?php endforeach; ?>
            </td>
            <td><span class="sig">&nbsp;</span></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
