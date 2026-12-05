<?php
declare(strict_types=1);

namespace App\Controller\Admin\Swim;

use App\Controller\AppController;
use App\Model\Table\SwimEventsTable;

class EventsController extends AppController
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
    protected SwimEventsTable $SwimEvents;

    public function initialize(): void
    {
        parent::initialize();
        $this->SwimEvents = $this->fetchTable('SwimEvents');
    }

    public function index()
    {
        $swimEvents = $this->paginate($this->SwimEvents->find()->contain([
            'SwimEventDefinitions' => [
                'SwimStrokes'    => fn($q) => $q->find('translations'),
                'SwimEventTypes' => fn($q) => $q->find('translations'),
            ],
            'SwimGenders' => fn($q) => $q->find('translations'),
        ]));
        $this->set(compact('swimEvents'));
    }

    public function view($id = null)
    {
        $swimEvent = $this->SwimEvents->get($id, contain: ['SwimEventDefinitions', 'SwimGenders', 'MeetSessionEvents']);
        $this->set(compact('swimEvent'));
    }

    public function add()
    {
        $swimEvent = $this->SwimEvents->newEmptyEntity();
        if ($this->request->is('post')) {
            $swimEvent = $this->SwimEvents->patchEntity($swimEvent, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $swimEvent->created_by = $userId;
            $swimEvent->modified_by = $userId;
            if ($this->SwimEvents->save($swimEvent)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $swimEventDefinitionsData = $this->_buildDefinitionData();
        $swimGenders = $this->SwimEvents->SwimGenders->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();
        $this->set(compact('swimEvent', 'swimEventDefinitionsData', 'swimGenders'));
    }

    public function edit($id = null)
    {
        $swimEvent = $this->SwimEvents->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $swimEvent = $this->SwimEvents->patchEntity($swimEvent, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $swimEvent->modified_by = $userId;
            if ($this->SwimEvents->save($swimEvent)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $swimEventDefinitionsData = $this->_buildDefinitionData();
        $swimGenders = $this->SwimEvents->SwimGenders->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();
        $this->set(compact('swimEvent', 'swimEventDefinitionsData', 'swimGenders'));
    }

    private function _buildDefinitionData(): array
    {
        $defs = $this->SwimEvents->SwimEventDefinitions->find()
            ->contain([
                'SwimStrokes'    => fn($q) => $q->find('translations'),
                'SwimEventTypes' => fn($q) => $q->find('translations'),
            ])
            ->orderBy(['SwimEventDefinitions.distance' => 'ASC', 'SwimEventDefinitions.swim_stroke_id' => 'ASC'])
            ->all();

        $data = [];
        foreach ($defs as $def) {
            $data[] = [
                'id'          => $def->id,
                'type_id'     => $def->swim_event_type_id,
                'type_name'   => $def->swim_event_type->name ?? '',
                'is_relay'    => (bool)$def->is_relay,
                'stroke_id'   => $def->swim_stroke_id,
                'stroke_name' => $def->swim_stroke->name ?? '',
                'distance'    => (int)$def->distance,
            ];
        }
        return $data;
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $swimEvent = $this->SwimEvents->get($id);
        if ($this->SwimEvents->delete($swimEvent)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
