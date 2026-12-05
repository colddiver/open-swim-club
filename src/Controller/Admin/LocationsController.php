<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use HereGeocoding\Model\Table\LocationsTable;

/**
 * Admin Locations Controller
 *
 * Read-only view + edit of geocoded locations saved from the HERE API.
 * Locations are created automatically when a place address is looked up;
 * this controller provides visibility and light editing of the stored data.
 *
 * @property \HereGeocoding\Controller\Component\HereGeocoderComponent $HereGeocoder
 */
class LocationsController extends AppController
{
    /**
     * Tables this controller reaches for, held as properties so its actions can read
     * `$this->Thing` rather than fetching one each time.
     *
     * Declared rather than conjured: PHP 8.2 deprecates creating a property that was never
     * declared, and in debug mode CakePHP renders each deprecation into the page before any header
     * is sent -- which then makes every redirect from the controller fail with "headers already
     * sent". The assignments themselves are unchanged.
     */
    protected LocationsTable $Locations;

    public function initialize(): void
    {
        parent::initialize();
        $this->Locations = $this->fetchTable('HereGeocoding.Locations');
    }

    public function index(): void
    {
        $locations = $this->paginate(
            $this->Locations->find('translations')
                ->orderBy(['Locations.id' => 'DESC'])
        );
        $this->set(compact('locations'));
    }

    public function view(int $id): void
    {
        $location = $this->Locations->find('translations')
            ->where(['Locations.id' => $id])
            ->firstOrFail();
        $this->set(compact('location'));
    }

    public function edit(int $id): ?\Cake\Http\Response
    {
        $location = $this->Locations->find('translations')
            ->where(['Locations.id' => $id])
            ->firstOrFail();

        if ($this->request->is(['patch', 'post', 'put'])) {
            $location = $this->Locations->patchEntity($location, $this->request->getData());
            if ($this->Locations->save($location)) {
                $this->Flash->success(__('Location has been saved.'));
                return $this->redirect('/admin/places');
            }
            $this->Flash->error(__('Location could not be saved. Please try again.'));
        }

        $configuredLocales = \Cake\Core\Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('location', 'configuredLocales'));
        return null;
    }

    /**
     * AJAX: re-fetch location data from HERE API by HERE ID and return a diff-ready payload.
     *
     * GET /admin/locations/refetch/{id}
     * Returns: { physical: {...}, translations: { en: {...}, fr: {...} } }
     */
    public function refetch(int $id): void
    {
        $this->request->allowMethod(['get']);
        $this->viewBuilder()->setClassName('Json');

        $location = $this->Locations->find('translations')
            ->where(['Locations.id' => $id])
            ->firstOrFail();

        if (empty($location->here_id)) {
            $this->response = $this->response->withStatus(400);
            $this->set(['error' => __('This location has no HERE ID — cannot re-fetch.')]);
            $this->viewBuilder()->setOption('serialize', ['error']);
            return;
        }

        $this->loadComponent('HereGeocoding.HereGeocoder');
        $configuredLocales = \Cake\Core\Configure::read('App.configuredLocales', ['en']);

        $physical     = null;
        $translations = [];

        foreach ($configuredLocales as $i => $locale) {
            $data = $this->HereGeocoder->lookup($location->here_id, $locale);
            if ($data === null) {
                continue;
            }
            if ($i === 0) {
                $addr     = $data['address']  ?? [];
                $pos      = $data['position'] ?? [];
                $physical = [
                    'result_type'  => $data['resultType']      ?? null,
                    'house_number' => $addr['houseNumber']      ?? null,
                    'postal_code'  => $addr['postalCode']       ?? null,
                    'country_code' => $addr['countryCode']      ?? null,
                    'state_code'   => $addr['stateCode']        ?? null,
                    'lat'          => isset($pos['lat']) ? (string)(float)$pos['lat'] : null,
                    'lng'          => isset($pos['lng']) ? (string)(float)$pos['lng'] : null,
                ];
            }
            $addr = $data['address'] ?? [];
            $translations[$locale] = [
                'title'        => $data['title']           ?? null,
                'label'        => $addr['label']           ?? null,
                'country_name' => $addr['countryName']     ?? null,
                'state'        => $addr['state']           ?? null,
                'county'       => $addr['county']          ?? null,
                'city'         => $addr['city']            ?? null,
                'district'     => $addr['district']        ?? null,
                'street'       => $addr['street']          ?? null,
            ];
        }

        if ($physical === null) {
            $this->response = $this->response->withStatus(422);
            $this->set(['error' => __('HERE API lookup failed. The HERE ID may be expired or invalid.')]);
            $this->viewBuilder()->setOption('serialize', ['error']);
            return;
        }

        $this->set(compact('physical', 'translations'));
        $this->viewBuilder()->setOption('serialize', ['physical', 'translations']);
    }

    public function delete(int $id): ?\Cake\Http\Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $location = $this->Locations->get($id);

        // Check if any facility still references this location.
        $inUse = $this->fetchTable('Places')->exists(['Places.location_id' => $id]);
        if ($inUse) {
            $this->Flash->error(__('This location is still linked to one or more places and cannot be deleted.'));
            return $this->redirect(['action' => 'view', $id]);
        }
        // Members share location rows too, and users.location_id has no foreign key to refuse this.
        if ($this->fetchTable('Users')->exists(['Users.location_id' => $id])) {
            $this->Flash->error(__('This location is a member\'s address and cannot be deleted.'));

            return $this->redirect(['action' => 'view', $id]);
        }

        if ($this->Locations->delete($location)) {
            $this->Flash->success(__('Location has been deleted.'));
        } else {
            $this->Flash->error(__('Location could not be deleted. Please try again.'));
        }
        return $this->redirect('/admin/places');
    }
}
