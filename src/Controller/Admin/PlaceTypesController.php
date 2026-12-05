<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Model\Table\PlaceTypesTable;

class PlaceTypesController extends AppController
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
    protected PlaceTypesTable $PlaceTypes;

    public function initialize(): void
    {
        parent::initialize();
        $this->PlaceTypes = $this->fetchTable('PlaceTypes');
    }

    public function add(): ?\Cake\Http\Response
    {
        $placeType = $this->PlaceTypes->newEmptyEntity();
        if ($this->request->is('post')) {
            $placeType = $this->PlaceTypes->patchEntity($placeType, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $placeType->set('created_by',  $userId, ['guard' => false]);
            $placeType->set('modified_by', $userId, ['guard' => false]);
            if ($this->PlaceTypes->save($placeType)) {
                $this->Flash->success(__('Place type has been saved.'));
                return $this->redirect('/admin/places');
            }
            $this->Flash->error(__('The place type could not be saved. Please try again.'));
        }
        $configuredLocales = \Cake\Core\Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('placeType', 'configuredLocales'));
        return null;
    }

    public function edit(int $id): ?\Cake\Http\Response
    {
        $placeType = $this->PlaceTypes->find('translations')
            ->where(['PlaceTypes.id' => $id])
            ->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $placeType = $this->PlaceTypes->patchEntity($placeType, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $placeType->set('modified_by', $userId, ['guard' => false]);
            if ($this->PlaceTypes->save($placeType)) {
                $this->Flash->success(__('Place type has been saved.'));
                return $this->redirect('/admin/places');
            }
            $this->Flash->error(__('The place type could not be saved. Please try again.'));
        }
        $configuredLocales = \Cake\Core\Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('placeType', 'configuredLocales'));
        return null;
    }

    public function delete(int $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $placeType = $this->PlaceTypes->get($id);

        if ($placeType->is_system_type) {
            $this->Flash->error(__('System place types cannot be deleted.'));
            return $this->redirect('/admin/places');
        }

        $inUse = $this->fetchTable('Places')->exists(['place_type_id' => $id]);
        if ($inUse) {
            $this->Flash->error(__('This place type is still assigned to one or more places and cannot be deleted.'));
            return $this->redirect('/admin/places');
        }

        if ($this->PlaceTypes->delete($placeType)) {
            $this->Flash->success(__('Place type has been deleted.'));
        } else {
            $this->Flash->error(__('The place type could not be deleted. Please try again.'));
        }
        return $this->redirect('/admin/places');
    }
}
