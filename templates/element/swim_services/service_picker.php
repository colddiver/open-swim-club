<?php
/**
 * Search a service's swimmers, to give one of our members an identity there.
 *
 * The other direction from member_picker: needed because a service roster carries no
 * identifiers, so a swimmer whose roster spelling differs from their registered one can
 * only be reached by searching the service itself.
 *
 * @var \App\View\AppView $this
 * @var string $id
 * @var string $serviceId
 * @var string $userId
 * @var string $memberName
 * @var string|null $birthYear
 * @var string|null $seed  Overrides the surname seed, e.g. a name that would not resolve.
 */
$parts    = preg_split('/\s+/', trim($memberName)) ?: [];
$fallback = $parts ? (string)end($parts) : '';
$seed     = trim((string)($seed ?? '')) !== '' ? (string)$seed : $fallback;
?>
<div class="service-pick position-relative"
     data-service="<?= h($serviceId) ?>"
     data-user-id="<?= h($userId) ?>"
     data-seed="<?= h($seed) ?>">
    <input type="search" class="form-control form-control-sm pick-input"
           id="<?= h($id) ?>" autocomplete="off"
           placeholder="<?= h(__('Search {0}…', strtoupper($serviceId))) ?>"
           aria-label="<?= h(__('Find {0} on {1}', $memberName, strtoupper($serviceId))) ?>">
    <div class="list-group position-absolute shadow-sm pick-list"
         style="z-index:5; min-width:22rem; display:none"></div>
</div>
