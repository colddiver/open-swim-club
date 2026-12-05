<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubAwardRecipientsTable;

/**
 * AwardRecipients Controller
 *
 * @property \App\Model\Table\ClubAwardRecipientsTable $ClubAwardRecipients
 */
class AwardRecipientsController extends AppController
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
    protected ClubAwardRecipientsTable $ClubAwardRecipients;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubAwardRecipients = $this->fetchTable('ClubAwardRecipients');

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
        $awardRecipients = $this->paginate($this->ClubAwardRecipients->find()->contain(['Seasons', 'Users', 'ClubAwards']));

        $this->set(compact('awardRecipients'));
    }

    /**
     * View method
     *
     * @param string|null $id Award Recipient id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $awardRecipient = $this->ClubAwardRecipients->find('translations')->where(['ClubAwardRecipients.id' => $id])->contain(['Seasons', 'Users', 'ClubAwards'])->firstOrFail();

        $this->set('awardRecipient', $awardRecipient);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $awardRecipient = $this->ClubAwardRecipients->newEmptyEntity();
        // Opened from the season manager, the season and the rest arrive already chosen.
        $awardRecipient->patch(array_intersect_key(
            $this->request->getQueryParams(),
            array_flip(['season_id', 'club_award_id']),
        ));
        if ($this->request->is('post')) {
            $awardRecipient = $this->ClubAwardRecipients->patchEntity($awardRecipient, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $awardRecipient->created_by = $user_id;
            $awardRecipient->modified_by = $user_id;
            
            if ($this->ClubAwardRecipients->save($awardRecipient)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->_redirectBack(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $seasons = $this->ClubAwardRecipients->Seasons->find('list', limit: 200);
        
        $users = $this->ClubAwardRecipients->Users->find('list', keyField: 'id', valueField: 'full_name')->orderBy(['Users.last_name' => 'ASC'])->toArray();
        
        $awards = $this->ClubAwardRecipients->ClubAwards->find('list', limit: 200, keyField: 'id', valueField: 'name');
        
        $this->set(compact('awardRecipient', 'seasons', 'users', 'awards'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Award Recipient id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $awardRecipient = $this->ClubAwardRecipients->find('translations')->where(['ClubAwardRecipients.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $awardRecipient = $this->ClubAwardRecipients->patchEntity($awardRecipient, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $awardRecipient->modified_by = $user_id;
            
            if ($this->ClubAwardRecipients->save($awardRecipient)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->_redirectBack(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $seasons = $this->ClubAwardRecipients->Seasons->find('list', limit: 200);
        
        $users = $this->ClubAwardRecipients->Users->find('list', keyField: 'id', valueField: 'full_name')->orderBy(['Users.last_name' => 'ASC'])->toArray();
        
        $awards = $this->ClubAwardRecipients->ClubAwards->find('list', limit: 200, keyField: 'id', valueField: 'name');
        
        $this->set(compact('awardRecipient', 'seasons', 'users', 'awards'));
        
        
    }

    /**
     * Delete method
     *
     * @param string|null $id Award Recipient id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $awardRecipient = $this->ClubAwardRecipients->get($id);
        if ($this->ClubAwardRecipients->delete($awardRecipient)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->_redirectBack(['action' => 'index']);
    }

}
