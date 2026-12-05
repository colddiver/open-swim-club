<?php
declare(strict_types=1);

namespace App\Service;

use App\Controller\Admin\PlacesController;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Whether the place somebody is about to create already exists.
 *
 * ## Why this is needed
 *
 * The quick-add modal is reachable from every wizard, and the fastest way through it is to type a
 * name and press save. Nothing looked to see whether the club already had that pool, so the same
 * water accumulated under several names -- and the season wizard made it worse than anywhere else,
 * because its picker only lists places already marked for season practices. A pool that exists but
 * is not marked simply is not there, so the honest response to an empty search is to create one.
 *
 * ## What counts as the same place
 *
 * Two tests, either of which is enough to ask the question:
 *
 * - **Close by.** Within {@see self::NEAR_METRES} of an existing place. Pools are large buildings
 *   and a geocoder puts two spellings of one address a few metres apart, so distance catches the
 *   case a name never will: the same pool entered as "Aquatic Centre" and "Centre aquatique".
 * - **Same name.** Case-blind, in any language, and either name containing the other -- "Dalplex"
 *   against "Dalplex Pool". Names are how people find things, so two places a reader cannot tell
 *   apart are a problem even when they are genuinely different buildings.
 *
 * Neither is a refusal. Two pools can share a roof, and a club may have a good reason; the caller
 * warns, offers what it found, and lets somebody who means it go ahead.
 */
class DuplicatePlaces
{
    use LocatorAwareTrait;

    /**
     * How close is close enough to ask.
     *
     * A hundred metres is about the footprint of an aquatic centre and its car park, which is the
     * distance a geocoder will spread two renderings of one address over. Tighter and the pair that
     * matters slips through; much looser and two genuinely separate pools on one campus start
     * accusing each other.
     */
    public const NEAR_METRES = 100;

    /** Mean radius of the earth, in metres. */
    private const EARTH_RADIUS = 6371000;

    /**
     * Existing places that look like the one described.
     *
     * @param list<string> $names The proposed name in each language.
     * @param int|null $locationId The geocoded location it is being given, if any.
     * @param int|null $exceptId A place to ignore, when editing rather than creating.
     * @return list<array<string, mixed>> Newest match first; empty when nothing looks alike.
     */
    public function like(array $names, ?int $locationId = null, ?int $exceptId = null): array
    {
        $names = array_values(array_filter(array_map('trim', $names), fn($n) => $n !== ''));
        $target = $locationId !== null ? $this->coordinatesOf($locationId) : null;

        $found = [];
        foreach ($this->places() as $place) {
            if ($exceptId !== null && (int)$place->get('id') === $exceptId) {
                continue;
            }

            $distance = $target !== null ? $this->distanceFrom($place, $target) : null;
            $sameName = $this->sharesAName($place, $names);
            if ($distance === null && !$sameName) {
                continue;
            }
            if ($distance !== null && $distance > self::NEAR_METRES && !$sameName) {
                continue;
            }

            $location = $place->get('location');
            $found[] = [
                'id' => (int)$place->get('id'),
                'name' => (string)$place->get('name'),
                'location_label' => PlacesController::addressOf($location),
                'pool_length' => $place->get('pool_length'),
                'pool_length_unit' => $place->get('pool_length_unit'),
                'lanes' => $place->get('lanes'),
                // What it is already marked for, which is what decides the remedy the caller
                // offers: a pool missing only a flag wants marking, not recreating.
                'for_practices' => (bool)$place->get('is_used_for_season_practices'),
                'for_events' => (bool)$place->get('is_used_for_club_events'),
                // Why it was matched, so the reader is told rather than left to guess.
                'metres' => $distance !== null && $distance <= self::NEAR_METRES ? (int)round($distance) : null,
                'same_name' => $sameName,
            ];
        }

        usort($found, fn(array $a, array $b) => ($a['metres'] ?? PHP_INT_MAX) <=> ($b['metres'] ?? PHP_INT_MAX));

        return $found;
    }

    /**
     * @return iterable<\Cake\Datasource\EntityInterface>
     */
    private function places(): iterable
    {
        return $this->fetchTable('Places')->find('translations')->contain(['Locations'])->all();
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    private function coordinatesOf(int $locationId): ?array
    {
        // Through the association PlacesTable already declares, not by alias: `Locations` belongs
        // to the HereGeocoding plugin, and the site's locator refuses a bare alias with no class.
        $location = $this->fetchTable('Places')->getAssociation('Locations')->find()
            ->select(['lat', 'lng'])
            ->where(['Locations.id' => $locationId])
            ->first();

        $lat = $location?->get('lat');
        $lng = $location?->get('lng');

        return $lat === null || $lng === null ? null : ['lat' => (float)$lat, 'lng' => (float)$lng];
    }

    /**
     * Metres between a place and a point, or null when the place has no coordinates to compare.
     *
     * @param \Cake\Datasource\EntityInterface $place The existing place.
     * @param array{lat: float, lng: float} $target Where the new one is going.
     */
    private function distanceFrom(EntityInterface $place, array $target): ?float
    {
        $location = $place->get('location');
        $lat = $location?->get('lat');
        $lng = $location?->get('lng');
        if ($lat === null || $lng === null) {
            return null;
        }

        // Haversine. Done here rather than in SQL because the table holds a handful of rows and a
        // spatial query would need the coordinates indexed to earn itself back.
        $latFrom = deg2rad((float)$lat);
        $latTo = deg2rad($target['lat']);
        $dLat = $latTo - $latFrom;
        $dLng = deg2rad($target['lng'] - (float)$lng);

        $a = sin($dLat / 2) ** 2 + cos($latFrom) * cos($latTo) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS * asin(min(1.0, sqrt($a)));
    }

    /**
     * @param \Cake\Datasource\EntityInterface $place The existing place.
     * @param list<string> $names The proposed names.
     */
    private function sharesAName(EntityInterface $place, array $names): bool
    {
        $existing = [(string)$place->get('name')];
        foreach ((array)$place->get('_translations') as $translation) {
            $existing[] = (string)($translation->get('name') ?? '');
        }

        foreach ($existing as $mine) {
            $mine = trim($mine);
            if ($mine === '') {
                continue;
            }
            foreach ($names as $theirs) {
                if (
                    mb_stripos($mine, $theirs) !== false
                    || mb_stripos($theirs, $mine) !== false
                ) {
                    return true;
                }
            }
        }

        return false;
    }
}
