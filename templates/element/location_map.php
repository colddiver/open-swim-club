<?php
/**
 * Leaflet map element — renders an interactive map for a geocoded location.
 *
 * Usage:
 *   <?= $this->element('location_map', ['location' => $loc]) ?>
 *   <?= $this->element('location_map', ['location' => $loc, 'zoom' => 13, 'height' => '250px']) ?>
 *
 * Parameters:
 * @var \HereGeocoding\Model\Entity\Location $location  Location entity (must have lat + lng).
 * @var int    $zoom    Leaflet zoom level (default 15).
 * @var string $height  CSS height of the map container (default '300px').
 */

if (empty($location->lat) || empty($location->lng)) {
    return;
}

$zoom   = $zoom   ?? 15;
$height = $height ?? '300px';

// Unique DOM id, counted on the view: a `static` here restarted with every render of the element,
// so two maps on one page would both have been `lmap-1`.
$mapCounter = (int)$this->get('_locationMapCount') + 1;
$this->set('_locationMapCount', $mapCounter);
$mapId = 'lmap-' . $mapCounter;

// Popup label: prefer the HERE pre-formatted label, fall back to assembled parts
$popupHtml = h($location->label ?? trim(implode(', ', array_filter([
    trim(($location->house_number ?? '') . ' ' . ($location->street ?? '')),
    $location->city         ?? null,
    $location->state        ?? null,
    $location->postal_code  ?? null,
    $location->country_name ?? null,
]))));

// ── Inject Leaflet assets exactly once per page ──────────────────────────────
// CSS goes to the <head> block; JS is written inline here (before the map div)
// so L is guaranteed to exist when the init script below runs.
if (!($this->getVars()['_leafletAssetsLoaded'] ?? false)) {
    $this->set('_leafletAssetsLoaded', true);
    $this->Html->css(
        'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css',
        ['block' => true]
    );
    echo '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>' . "\n";
}
?>
<div id="<?= $mapId ?>" style="height:<?= h($height) ?>;z-index:0"></div>
<script>
(function () {
    var map = L.map(<?= json_encode($mapId) ?>, { scrollWheelZoom: false })
               .setView([<?= (float)$location->lat ?>, <?= (float)$location->lng ?>], <?= (int)$zoom ?>);

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a>'
    }).addTo(map);

    <?php if ($popupHtml): ?>
    L.marker([<?= (float)$location->lat ?>, <?= (float)$location->lng ?>])
     .addTo(map)
     .bindPopup(<?= json_encode($popupHtml) ?>)
     .openPopup();
    <?php else: ?>
    L.marker([<?= (float)$location->lat ?>, <?= (float)$location->lng ?>]).addTo(map);
    <?php endif; ?>
})();
</script>
