<?php
/**
 * Search our members, to pair one with a name a service already has.
 *
 * @var \App\View\AppView $this
 * @var string $id
 * @var string $serviceId
 * @var string $serviceName  The service's spelling, carried through to the link.
 * @var int|null $impliedYear Birth year the service implies, used to flag agreement.
 */
$seed = trim((string)(explode(' ', trim($serviceName))[count(explode(' ', trim($serviceName))) - 1] ?? ''));
?>
<div class="member-pick position-relative"
     data-service="<?= h($serviceId) ?>"
     data-service-name="<?= h($serviceName) ?>"
     data-implied="<?= h((string)($impliedYear ?? '')) ?>"
     data-seed="<?= h($seed) ?>">
    <input type="search" class="form-control form-control-sm pick-input"
           id="<?= h($id) ?>" autocomplete="off"
           placeholder="<?= h(__('Find member…')) ?>"
           aria-label="<?= h(__('Find the member for {0}', $serviceName)) ?>">
    <div class="list-group position-absolute shadow-sm pick-list"
         style="z-index:5; min-width:22rem; display:none"></div>
</div>
