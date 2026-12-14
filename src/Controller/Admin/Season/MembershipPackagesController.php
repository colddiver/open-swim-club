<?php
declare(strict_types=1);

namespace App\Controller\Admin\Season;

use App\Controller\AppController;
use App\Model\Table\SeasonMembershipPackagesTable;

/**
 * MembershipPackages Controller
 *
 * @property \App\Model\Table\SeasonMembershipPackagesTable $SeasonMembershipPackages
 */
class MembershipPackagesController extends AppController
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
    protected SeasonMembershipPackagesTable $SeasonMembershipPackages;

    public function initialize(): void
    {
        parent::initialize();
        $this->SeasonMembershipPackages = $this->fetchTable('SeasonMembershipPackages');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $membershipPackages = $this->paginate($this->SeasonMembershipPackages->find()->contain(['Seasons']));

        $this->set(compact('membershipPackages'));
    }

    /**
     * View method
     *
     * @param string|null $id Membership Package id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $membershipPackage = $this->SeasonMembershipPackages->find('translations')
            ->where(['SeasonMembershipPackages.id' => $id])
            ->contain(['Seasons', 'SeasonMemberships' => ['Users', 'Seasons']])
            ->firstOrFail();

        $this->set('membershipPackage', $membershipPackage);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $membershipPackage = $this->SeasonMembershipPackages->newEmptyEntity();
        if ($this->request->is('post')) {
            $membershipPackage = $this->SeasonMembershipPackages->patchEntity($membershipPackage, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $membershipPackage->created_by = $user_id;
            $membershipPackage->modified_by = $user_id;
            
            if ($this->SeasonMembershipPackages->save($membershipPackage)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
            $this->Flash->error($this->_formatEntityErrors($membershipPackage->getErrors()));
        }
        // The Packages tab knows which season it is adding to; without this the
        // form opens on "-- Select Season --" and the obvious mistake is to leave
        // it there.
        $seasonId = (int)$this->request->getQuery('season_id');
        if ($seasonId && $membershipPackage->isNew()) {
            $membershipPackage->season_id = $seasonId;
        }

        $seasons = $this->SeasonMembershipPackages->Seasons->find('list', limit: 200);

        $this->set(compact('membershipPackage', 'seasons'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Membership Package id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $membershipPackage = $this->SeasonMembershipPackages->find('translations')->where(['SeasonMembershipPackages.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $membershipPackage = $this->SeasonMembershipPackages->patchEntity($membershipPackage, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $membershipPackage->modified_by = $user_id;
            
            if ($this->SeasonMembershipPackages->save($membershipPackage)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
            $this->Flash->error($this->_formatEntityErrors($membershipPackage->getErrors()));
        }
        $seasons = $this->SeasonMembershipPackages->Seasons->find('list', limit: 200);

        $this->set(compact('membershipPackage', 'seasons'));
        
        
    }

    /**
     * Delete method
     *
     * @param string|null $id Membership Package id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $membershipPackage = $this->SeasonMembershipPackages->get($id);
        if ($this->SeasonMembershipPackages->delete($membershipPackage)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

}
