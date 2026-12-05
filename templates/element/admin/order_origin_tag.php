<?php
/**
 * Where a store order came from.
 *
 * The club sells the same shirt three ways -- over the counter through the
 * shop, as an add-on to a season registration, and with a meet entry -- and
 * they are handled differently: registration orders are paid with the
 * registration and handed over later, shop orders are paid on the spot. A list
 * of orders is much easier to work through when it says which is which.
 *
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\EntityInterface $order
 */
$registration = $order->get('meet_swimmer_registration');
$isMeet       = $registration !== null || $order->get('meet_swimmer_registration_id') !== null;
$isSeason     = !$isMeet && $order->get('season_membership_id') !== null;

$meetName = $registration?->meet_swimmer?->meet?->name;

if ($isMeet) {
    $class = 'text-bg-info';
    $icon  = 'bi-stopwatch';
    $label = __('Meet entry');
    $title = $meetName ? (string)$meetName : (string)__('Bought with a meet entry');
} elseif ($isSeason) {
    $class = 'text-bg-primary';
    $icon  = 'bi-person-check';
    $label = __('Registration');
    $title = (string)__('Bought with a season registration');
} else {
    $class = 'text-bg-secondary';
    $icon  = 'bi-bag';
    $label = __('Shop');
    $title = (string)__('Bought through the store');
}
?>
<span class="badge <?= $class ?>" title="<?= h($title) ?>">
    <i class="bi <?= $icon ?> me-1" aria-hidden="true"></i><?= $label ?>
</span>
