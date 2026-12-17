<?php
/**
 * What the season Overview is complaining about, shown against the registration it is about.
 *
 * Two shapes for two places. On a list, a triangle carrying the issues in its tooltip, because a
 * hundred rows have no room for prose. On the registration's own page, the issue spelled out with
 * what to do about it, because that is the page somebody opens in order to fix it.
 *
 * @var \App\View\AppView $this
 * @var array<int, array{key: string, title: string, action: string}>|null $entries
 * @var bool $spellOut Write the issues out rather than hiding them in a tooltip.
 * @var \App\Model\Entity\SeasonMembership|null $membership Offer the fix, where there is one.
 */
$entries = $entries ?? [];
if (!$entries) {
    return;
}
$spellOut = $spellOut ?? false;
?>
<?php if ($spellOut): ?>
<div class="alert alert-warning">
    <?php foreach ($entries as $i => $entry): ?>
    <div class="<?= $i > 0 ? 'mt-3 pt-3 border-top' : '' ?>">
        <div class="fw-semibold">
            <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>
            <?= h($entry['title']) ?>
        </div>
        <div class="small mb-0"><?= h($entry['action']) ?></div>
        <?php
        /*
         * Ticked paid with no money against it is a dead end for the member, not only a wrong
         * figure: the wizard sees a finished registration and shows them the confirmation page, so
         * the card-payment step is gone. Offer the way out from here, since this is the page the
         * overview sent the reader to.
         */
        ?>
        <?php if ($entry['key'] === 'paid-without-payment' && ($membership ?? null)): ?>
        <div class="small mt-2">
            <?= __('If they were waiting for a rebate to be applied before paying, this is why '
                . 'they cannot: a registration marked paid no longer offers the card-payment step.') ?>
        </div>
        <?= $this->Form->postLink(
            '<i class="bi bi-arrow-counterclockwise me-1"></i>' . __('Let them pay by card again'),
            '/admin/season/memberships/reopen-for-payment/' . $membership->id,
            [
                'class' => 'btn btn-sm btn-warning mt-2',
                'escapeTitle' => false,
                'confirm' => __('Reopen this registration so the member can pay the balance by '
                    . 'card? Their package and any rebate stay as they are.'),
            ],
        ) ?>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php else: ?>
<?php $summary = implode(' · ', array_column($entries, 'title')); ?>
<i class="bi bi-exclamation-triangle-fill text-warning-emphasis"
   title="<?= h($summary) ?>" aria-label="<?= h($summary) ?>"></i>
<?php endif; ?>
