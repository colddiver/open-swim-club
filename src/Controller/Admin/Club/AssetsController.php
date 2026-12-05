<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubAssetsTable;

/**
 * ClubAssets Controller
 *
 * @property \App\Model\Table\ClubAssetsTable $ClubAssets
 */
class AssetsController extends AppController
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
    protected ClubAssetsTable $ClubAssets;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubAssets = $this->fetchTable('ClubAssets');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $clubAssets = $this->paginate($this->ClubAssets->find()->contain(['Users']));

        $this->set(compact('clubAssets'));
    }

    /**
     * View method
     *
     * @param string|null $id Club Asset id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $clubAsset = $this->ClubAssets->find('translations')->where(['ClubAssets.id' => $id])->contain(['Users'])->firstOrFail();

        $this->set('clubAsset', $clubAsset);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $clubAsset = $this->ClubAssets->newEmptyEntity();
        if ($this->request->is('post')) {
            $clubAsset = $this->ClubAssets->patchEntity($clubAsset, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $clubAsset->created_by = $user_id;
            $clubAsset->modified_by = $user_id;
            
            if ($this->ClubAssets->save($clubAsset)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $users = $this->ClubAssets->Users->find('list', keyField: 'id', valueField: 'full_name')->orderBy(['Users.last_name' => 'ASC'])->toArray();
        
        $this->set(compact('clubAsset', 'users'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Club Asset id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $clubAsset = $this->ClubAssets->find('translations')->where(['ClubAssets.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $clubAsset = $this->ClubAssets->patchEntity($clubAsset, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $clubAsset->modified_by = $user_id;
            
            if ($this->ClubAssets->save($clubAsset)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $users = $this->ClubAssets->Users->find('list', keyField: 'id', valueField: 'full_name')->orderBy(['Users.last_name' => 'ASC'])->toArray();
        
        $this->set(compact('clubAsset', 'users'));
        
        
    }

    /**
     * Delete method
     *
     * @param string|null $id Club Asset id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $clubAsset = $this->ClubAssets->get($id);
        if ($this->ClubAssets->delete($clubAsset)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

}
