<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubRevenueTypesTable;

/**
 * RevenueTypes Controller
 *
 * @property \App\Model\Table\ClubRevenueTypesTable $ClubRevenueTypes
 */
class RevenueTypesController extends AppController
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
    protected ClubRevenueTypesTable $ClubRevenueTypes;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubRevenueTypes = $this->fetchTable('ClubRevenueTypes');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $revenueTypes = $this->paginate($this->ClubRevenueTypes);

        $this->set(compact('revenueTypes'));
    }

    /**
     * View method
     *
     * @param string|null $id Revenue Type id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $revenueType = $this->ClubRevenueTypes->find('translations')->where(['ClubRevenueTypes.id' => $id])->contain(['ClubRevenues'])->firstOrFail();

        $this->set('revenueType', $revenueType);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $revenueType = $this->ClubRevenueTypes->newEmptyEntity();
        if ($this->request->is('post')) {
            $revenueType = $this->ClubRevenueTypes->patchEntity($revenueType, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $revenueType->created_by = $user_id;
            $revenueType->modified_by = $user_id;
            
            if ($this->ClubRevenueTypes->save($revenueType)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('revenueType'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Revenue Type id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $revenueType = $this->ClubRevenueTypes->find('translations')->where(['ClubRevenueTypes.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $revenueType = $this->ClubRevenueTypes->patchEntity($revenueType, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $revenueType->modified_by = $user_id;
            
            if ($this->ClubRevenueTypes->save($revenueType)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('revenueType'));
        
        
    }

    /**
     * Delete method
     *
     * @param string|null $id Revenue Type id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $revenueType = $this->ClubRevenueTypes->get($id);
        if ($this->ClubRevenueTypes->delete($revenueType)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

}
