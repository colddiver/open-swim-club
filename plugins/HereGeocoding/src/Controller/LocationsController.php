<?php
declare(strict_types=1);

namespace HereGeocoding\Controller;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use HereGeocoding\Service\HereGeocoderService;

/**
 * LocationsController — AJAX endpoints for geocoder autocomplete.
 *
 * Routes (see plugin routes.php):
 *   GET  /here-geocoding/locations/autocomplete?q=text[&country=CAN]
 *   POST /here-geocoding/locations/save
 *
 * @property \HereGeocoding\Controller\Component\HereGeocoderComponent $HereGeocoder
 */
class LocationsController extends AppController
{
    public function initialize(): void
    {
        parent::initialize();
        $this->loadComponent('HereGeocoding.HereGeocoder');
    }

    /**
     * Proxy the HERE geocode API and return JSON suggestions.
     *
     * Returns items array directly from the HERE API response, shaped as:
     * { items: [ { id, title, resultType, address: {...}, position: {...} } ] }
     *
     * The API key is never exposed to the browser — all HERE calls are server-side.
     */
    public function autocomplete(): void
    {
        $this->request->allowMethod(['get']);
        $this->Authorization->skipAuthorization();

        $this->viewBuilder()->setClassName('Json');

        $q       = trim((string)$this->request->getQuery('q', ''));
        $lang    = $this->lang;
        $country = trim((string)$this->request->getQuery('country', ''));

        $items = [];
        if (strlen($q) >= 2) {
            if (!$this->withinAllowance()) {
                $this->response = $this->response->withStatus(429);
                $this->set(['items' => [], 'configured' => true]);
                $this->viewBuilder()->setOption('serialize', ['items', 'configured']);

                return;
            }
            $items = $this->HereGeocoder->search($q, $lang, 10, $country);
        }

        // Include whether the API key is configured — safe to expose (no key value).
        $configured = !empty(Configure::read('Geocoding.here.apikey'));

        $this->set(compact('items', 'configured'));
        $this->viewBuilder()->setOption('serialize', ['items', 'configured']);
    }

    /**
     * Whether this person may ask HERE for something more this minute, counting this.
     *
     * Every keystroke after a pause is a metered request on the club's key, and so is each address
     * saved. The widget waits 300 ms between them, but that is the browser's courtesy: a script calling
     * this directly was limited by nothing. Counted for the account, not the session, of which a script
     * has as many as it likes. `HereGeocoding.searchesPerMinute` (default 60) is far past what typing
     * produces.
     */
    private function withinAllowance(): bool
    {
        $limit = (int)Configure::read('HereGeocoding.searchesPerMinute', 60);
        if ($limit <= 0) {
            return true;
        }
        $who = (string)($this->request->getAttribute('identity')?->getIdentifier() ?? $this->request->clientIp());
        $key = 'here_geocoding_' . md5($who) . '_' . intdiv(time(), 60);
        $asked = (int)Cache::read($key);
        if ($asked >= $limit) {
            return false;
        }
        Cache::write($key, $asked + 1);

        return true;
    }

    /** The answer to somebody who asked too often. */
    private function refuse(): void
    {
        $this->response = $this->response->withStatus(429);
        $this->set(['error' => __('Too many addresses in a short time. Wait a minute and try again.')]);
        $this->viewBuilder()->setOption('serialize', ['error']);
    }

    /**
     * Persist a selected HERE item as a Location record for all configured
     * locales and return the internal location_id.
     *
     * Expected body: { "here_id": "here:af:streetsection:..." }. Everything else about the address
     * is looked up from HERE, not taken from the browser.
     *
     * Returns: { "id": 42, "title": "..." }
     */
    public function save(): void
    {
        $this->request->allowMethod(['post']);
        $this->Authorization->skipAuthorization();

        $this->viewBuilder()->setClassName('Json');

        if (!$this->withinAllowance()) {
            $this->refuse();

            return;
        }
        $hereId = (string)($this->request->getData('here_id') ?? '');

        if (empty($hereId)) {
            $this->response = $this->response->withStatus(400);
            $this->set(['error' => __('Could not save address.')]);
            $this->viewBuilder()->setOption('serialize', ['error']);
            return;
        }

        $configuredLocales = Configure::read('App.configuredLocales', ['en']);

        $location = $this->HereGeocoder->fetchAndSave($hereId, $configuredLocales);

        if ($location === null) {
            $this->response = $this->response->withStatus(422);
            $this->set(['error' => __('Could not save address.')]);
            $this->viewBuilder()->setOption('serialize', ['error']);
            return;
        }

        HereGeocoderService::rememberPicked($this->request->getSession(), (int)$location->id);
        $id    = $location->id;
        $title = $location->title ?? '';
        $this->set(compact('id', 'title'));
        $this->viewBuilder()->setOption('serialize', ['id', 'title']);
    }

    /**
     * Persist a MANUAL address (no here_id / coordinates) when HERE can't find
     * the real one, and return the internal location_id.
     *
     * Expected POST fields: street, city, state, postal_code, country_code.
     * Returns: { "id": 42, "title": "..." }
     */
    public function saveManual(): void
    {
        $this->request->allowMethod(['post']);
        $this->Authorization->skipAuthorization();

        $this->viewBuilder()->setClassName('Json');

        if (!$this->withinAllowance()) {
            $this->refuse();

            return;
        }
        $parts = [
            'street'       => (string)($this->request->getData('street') ?? ''),
            'city'         => (string)($this->request->getData('city') ?? ''),
            'state'        => (string)($this->request->getData('state') ?? ''),
            'postal_code'  => (string)($this->request->getData('postal_code') ?? ''),
            'country_code' => (string)($this->request->getData('country_code') ?? ''),
        ];

        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $location = $this->HereGeocoder->createManualLocation($parts, $configuredLocales);

        if ($location === null) {
            $this->response = $this->response->withStatus(422);
            $this->set(['error' => __('Enter at least a street or city.')]);
            $this->viewBuilder()->setOption('serialize', ['error']);

            return;
        }

        HereGeocoderService::rememberPicked($this->request->getSession(), (int)$location->id);
        $id    = $location->id;
        $title = $location->title ?? $location->label ?? '';
        $this->set(compact('id', 'title'));
        $this->viewBuilder()->setOption('serialize', ['id', 'title']);
    }
}
