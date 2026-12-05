<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubCommitteeObjectivesTable;

/**
 * CommitteeObjectives Controller
 *
 * @property \App\Model\Table\ClubCommitteeObjectivesTable $ClubCommitteeObjectives
 */
class CommitteeObjectivesController extends AppController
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
    protected ClubCommitteeObjectivesTable $ClubCommitteeObjectives;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubCommitteeObjectives = $this->fetchTable('ClubCommitteeObjectives');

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
        $committeeObjectives = $this->paginate($this->ClubCommitteeObjectives->find()->contain(['ClubCommittees', 'Seasons']));

        $this->set(compact('committeeObjectives'));
    }

    /**
     * View method
     *
     * @param string|null $id Committee Objective id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $committeeObjective = $this->ClubCommitteeObjectives->find('translations')->where(['ClubCommitteeObjectives.id' => $id])->contain(['ClubCommittees', 'Seasons', 'ClubEvents'])->firstOrFail();

        $this->set('committeeObjective', $committeeObjective);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $committeeObjective = $this->ClubCommitteeObjectives->newEmptyEntity();
        // Opened from the season manager, the season and the rest arrive already chosen.
        $committeeObjective->patch(array_intersect_key(
            $this->request->getQueryParams(),
            array_flip(['season_id', 'club_committee_id']),
        ));
        if ($this->request->is('post')) {
            $committeeObjective = $this->ClubCommitteeObjectives->patchEntity($committeeObjective, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $committeeObjective->created_by = $user_id;
            $committeeObjective->modified_by = $user_id;
            
            if ($this->ClubCommitteeObjectives->save($committeeObjective)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->_redirectBack(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $committees = $this->ClubCommitteeObjectives->ClubCommittees->find('list', limit: 200, keyField: 'id', valueField: 'name');
        
        $seasons = $this->ClubCommitteeObjectives->Seasons->find('list', limit: 200);
        
        $this->set(compact('committeeObjective', 'committees', 'seasons'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Committee Objective id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $committeeObjective = $this->ClubCommitteeObjectives->find('translations')->where(['ClubCommitteeObjectives.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $committeeObjective = $this->ClubCommitteeObjectives->patchEntity($committeeObjective, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $committeeObjective->modified_by = $user_id;
            
            if ($this->ClubCommitteeObjectives->save($committeeObjective)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->_redirectBack(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $committees = $this->ClubCommitteeObjectives->ClubCommittees->find('list', limit: 200, keyField: 'id', valueField: 'name');
        
        $seasons = $this->ClubCommitteeObjectives->Seasons->find('list', limit: 200);
        
        $this->set(compact('committeeObjective', 'committees', 'seasons'));
        
        
    }

    /**
     * Delete method
     *
     * @param string|null $id Committee Objective id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $committeeObjective = $this->ClubCommitteeObjectives->get($id);
        if ($this->ClubCommitteeObjectives->delete($committeeObjective)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->_redirectBack(['action' => 'index']);
    }

}
