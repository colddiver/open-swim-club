<?php
declare(strict_types=1);

namespace App\Controller\Admin\Swim;

use App\Controller\AppController;
use App\Model\Table\SwimStrokesTable;

/**
 * Strokes Controller
 *
 * @property \App\Model\Table\SwimStrokesTable $SwimStrokes
 */
class StrokesController extends AppController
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
    protected SwimStrokesTable $SwimStrokes;

    public function initialize(): void
    {
        parent::initialize();
        $this->SwimStrokes = $this->fetchTable('SwimStrokes');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $strokes = $this->paginate($this->SwimStrokes->find('translations'));

        $this->set(compact('strokes'));
    }

    /**
     * View method
     *
     * @param string|null $id Stroke id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $stroke = $this->SwimStrokes->find('translations')->where(['SwimStrokes.id' => $id])->firstOrFail();

        $this->set(compact('stroke'));
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $stroke = $this->SwimStrokes->newEmptyEntity();
        if ($this->request->is('post')) {
            $stroke = $this->SwimStrokes->patchEntity($stroke, $this->request->getData());

            $user_id = 0;
            if ($this->request->getAttribute('identity')?->id ?? 0) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $stroke->created_by = $user_id;
            $stroke->modified_by = $user_id;

            if ($this->SwimStrokes->save($stroke)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('stroke'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Stroke id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $stroke = $this->SwimStrokes->find('translations')->where(['SwimStrokes.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $stroke = $this->SwimStrokes->patchEntity($stroke, $this->request->getData());

            $user_id = 0;
            if ($this->request->getAttribute('identity')?->id ?? 0) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $stroke->modified_by = $user_id;

            if ($this->SwimStrokes->save($stroke)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('stroke'));
    }

    /**
     * Delete method
     *
     * @param string|null $id Stroke id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $stroke = $this->SwimStrokes->get($id);
        if ($this->SwimStrokes->delete($stroke)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }
}
