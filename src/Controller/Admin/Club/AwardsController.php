<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubAwardsTable;

/**
 * Awards Controller
 *
 * @property \App\Model\Table\ClubAwardsTable $ClubAwards
 */
class AwardsController extends AppController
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
    protected ClubAwardsTable $ClubAwards;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubAwards = $this->fetchTable('ClubAwards');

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
        $awards = $this->paginate($this->ClubAwards);

        $this->set(compact('awards'));
    }

    /**
     * View method
     *
     * @param string|null $id Award id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $award = $this->ClubAwards->find('translations')
            ->where(['ClubAwards.id' => $id])
            ->firstOrFail();

        // Everyone who has received it, newest season first: the season manager's Awards tab shows
        // one season, and this is the page that answers "has she ever won this?".
        $recipients = $this->fetchTable('ClubAwardRecipients')->find()
            ->where(['ClubAwardRecipients.club_award_id' => $award->get('id')])
            ->contain(['Users', 'Seasons'])
            ->orderBy(['Seasons.start_date' => 'DESC', 'Users.last_name' => 'ASC'])
            ->all();

        $this->set(compact('award', 'recipients'));
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $award = $this->ClubAwards->newEmptyEntity();
        if ($this->request->is('post')) {
            $award = $this->ClubAwards->patchEntity($award, $this->request->getData());
            
            $user_id = 0;
            if ($this->request->getAttribute('identity')?->id ?? 0) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $award->created_by = $user_id;
            $award->modified_by = $user_id;
            
            if ($this->ClubAwards->save($award)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->_redirectBack(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('award'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Award id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $award = $this->ClubAwards->find('translations')->where(['ClubAwards.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $award = $this->ClubAwards->patchEntity($award, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $award->modified_by = $user_id;
            
            if ($this->ClubAwards->save($award)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->_redirectBack(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('award'));
        
        
    }

    /**
     * Delete method
     *
     * @param string|null $id Award id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $award = $this->ClubAwards->get($id);
        if ($this->ClubAwards->delete($award)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->_redirectBack(['action' => 'index']);
    }

}
