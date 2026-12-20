<?php
/**
 * Whether a package is for new or for returning swimmers, beside its name where one is chosen.
 *
 * In a line of text it is `$package->labelled_name`.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonMembershipPackage $package
 */
$audience = $package->audienceLabel();
if ($audience === null) {
    return;
}
?>
<span class="badge <?= $package->is_for_new_swimmers ? 'text-bg-success' : 'text-bg-primary' ?> ms-1"><?= h($audience) ?></span>
