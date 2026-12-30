<?php
/**
 * The packages on sale today, for `{{season.packages}}` (App\Service\Cms\SeasonPackageList): in a page's
 * text or over a widget's colour, so it takes the colours of what it stands in.
 *
 * @var \Cake\View\View $this
 * @var array<int, array<string, mixed>> $seasons Each its `season`, and its `packages`: `package`, `price`, `covers`
 */

use App\Lib\LocalDate;
use App\Service\Cms\Wording;
use Cake\I18n\I18n;

$wording = new Wording(I18n::getLocale());
$number = fn(mixed $n): string => rtrim(rtrim(number_format((float)$n, 2), '0'), '.');
?>
<?php if ($seasons === []): ?>
<p><?= __('No membership packages are on sale at the moment.') ?></p>
<?php endif; ?>
<?php foreach ($seasons as $one): ?>
<div class="table-responsive">
<table class="table align-middle" style="--bs-table-bg:transparent;--bs-table-color:inherit;color:inherit">
    <caption class="caption-top fw-semibold" style="color:inherit"><?= h($wording->of($one['season'], 'name')) ?></caption>
    <thead>
        <tr>
            <th scope="col"><?= __('Package') ?></th>
            <th scope="col" class="text-end"><?= __('Price') ?></th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($one['packages'] as $row): ?>
        <?php
        $package = $row['package'];
        $audience = $package->audienceLabel();
        $weekly = $package->weekly_practice_limit;
        $total = $package->total_practice_limit;
        ?>
        <tr>
            <td>
                <span class="fw-semibold"><?= h($wording->of($package, 'name')) ?></span>
                <?php if ($audience !== null): ?>
                (<?= h($audience) ?>)
                <?php endif; ?>
                <div class="small opacity-75">
                    <?php if ($weekly !== null && $total !== null): ?>
                    <?= __('Practices included: {0} a week, {1} in total', $number($weekly), $number($total)) ?>
                    <?php elseif ($weekly !== null): ?>
                    <?= __('Practices included: {0} a week', $number($weekly)) ?>
                    <?php elseif ($total !== null): ?>
                    <?= $row['covers'] !== null
                        ? __('Practices included over this period: {0}', $number($total))
                        : __('Practices included for the season: {0}', $number($total)) ?>
                    <?php else: ?>
                    <?= __('Unlimited practices') ?>
                    <?php endif; ?>
                    <?php if ($row['covers'] !== null): ?>
                    <br><?= __('Covers {0} to {1}', h(LocalDate::day($row['covers']['start'])), h(LocalDate::day($row['covers']['end']))) ?>
                    <?php endif; ?>
                </div>
            </td>
            <td class="text-end text-nowrap fw-semibold"><?= h($row['price']) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endforeach; ?>
