<?php
declare(strict_types=1);

namespace HereGeocoding\Controller\Component;

use Cake\Controller\Component;
use HereGeocoding\Model\Entity\Location;
use HereGeocoding\Service\HereGeocoderService;

/**
 * HereGeocoderComponent
 *
 * Thin controller-side wrapper around {@see HereGeocoderService}, which holds
 * the actual HERE Geocoding & Search API + Locations persistence logic. Kept so
 * existing controllers (LocationsController's autocomplete/select actions) can
 * keep calling `$this->HereGeocoder->...` unchanged; the bulk post-import
 * geocoding screen talks to the service directly.
 *
 * The API key must be set in site_settings (key: here_api_key) — AppController
 * loads it into Configure::write('Geocoding.here.apikey', ...) on each request.
 */
class HereGeocoderComponent extends Component
{
    private HereGeocoderService $service;

    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->service = new HereGeocoderService();
    }

    /**
     * @see HereGeocoderService::search()
     */
    public function search(string $query, string $lang = 'en', int $limit = 10, string $countryCode = ''): array
    {
        return $this->service->search($query, $lang, $limit, $countryCode);
    }

    /**
     * @see HereGeocoderService::lookup()
     */
    public function lookup(string $hereId, string $lang = 'en'): ?array
    {
        return $this->service->lookup($hereId, $lang);
    }

    /**
     * @see HereGeocoderService::fetchAndSave()
     */
    public function fetchAndSave(string $hereId, array $configuredLocales, ?string $fullPostalCode = null): ?Location
    {
        return $this->service->fetchAndSave($hereId, $configuredLocales, $fullPostalCode);
    }

    /**
     * @see HereGeocoderService::createManualLocation()
     */
    public function createManualLocation(array $parts, array $configuredLocales): ?Location
    {
        return $this->service->createManualLocation($parts, $configuredLocales);
    }
}
