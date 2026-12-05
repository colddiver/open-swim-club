<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubCommitteeMembersTable;

/**
 * CommitteeMembers Controller
 *
 * @property \App\Model\Table\ClubCommitteeMembersTable $ClubCommitteeMembers
 */
class CommitteeMembersController extends AppController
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
    protected ClubCommitteeMembersTable $ClubCommitteeMembers;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubCommitteeMembers = $this->fetchTable('ClubCommitteeMembers');

        // Where Back and Cancel go when the form was opened from the season manager.
        $this->set('backUrl', $this->_localPath((string)$this->request->getQuery('back')));
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $committeeMembers = $this->paginate($this->ClubCommitteeMembers->find()->contain(['Seasons', 'ClubCommittees', 'Users']));

        $this->set(compact('committeeMembers'));
    }

    /**
     * View method
     *
     * @param string|null $id Committee Member id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $committeeMember = $this->ClubCommitteeMembers->get($id, contain: ['Seasons', 'ClubCommittees', 'Users']);

        $this->set('committeeMember', $committeeMember);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $committeeMember = $this->ClubCommitteeMembers->newEmptyEntity();
        // Opened from the season manager, the season and the rest arrive already chosen.
        $committeeMember->patch(array_intersect_key(
            $this->request->getQueryParams(),
            array_flip(['season_id', 'club_committee_id']),
        ));
        if ($this->request->is('post')) {
            $committeeMember = $this->ClubCommitteeMembers->patchEntity($committeeMember, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $committeeMember->created_by = $user_id;
            $committeeMember->modified_by = $user_id;
            
            if ($this->ClubCommitteeMembers->save($committeeMember)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->_redirectBack(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $seasons = $this->ClubCommitteeMembers->Seasons->find('list', limit: 200);
        
        $committees = $this->ClubCommitteeMembers->ClubCommittees->find('list', limit: 200, keyField: 'id', valueField: 'name');
        
        $users = $this->ClubCommitteeMembers->Users->find('list', keyField: 'id', valueField: 'full_name')->orderBy(['Users.last_name' => 'ASC'])->toArray();
        
        $this->set(compact('committeeMember', 'seasons', 'committees', 'users'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Committee Member id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $committeeMember = $this->ClubCommitteeMembers->get($id, contain: []);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $committeeMember = $this->ClubCommitteeMembers->patchEntity($committeeMember, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $committeeMember->modified_by = $user_id;
            
            if ($this->ClubCommitteeMembers->save($committeeMember)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->_redirectBack(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $seasons = $this->ClubCommitteeMembers->Seasons->find('list', limit: 200);
        
        $committees = $this->ClubCommitteeMembers->ClubCommittees->find('list', limit: 200, keyField: 'id', valueField: 'name');
        
        $users = $this->ClubCommitteeMembers->Users->find('list', keyField: 'id', valueField: 'full_name')->orderBy(['Users.last_name' => 'ASC'])->toArray();
        
        $this->set(compact('committeeMember', 'seasons', 'committees', 'users'));
        
        
    }

    /**
     * Delete method
     *
     * @param string|null $id Committee Member id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $committeeMember = $this->ClubCommitteeMembers->get($id);
        if ($this->ClubCommitteeMembers->delete($committeeMember)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->_redirectBack(['action' => 'index']);
    }

}
