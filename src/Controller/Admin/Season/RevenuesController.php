<?php
declare(strict_types=1);

namespace App\Controller\Admin\Season;

use App\Controller\AppController;
use App\Model\Table\ClubRevenuesTable;

/**
 * ClubRevenues Controller
 *
 * @property \App\Model\Table\ClubRevenuesTable $ClubRevenues
 */
class RevenuesController extends AppController
{
    use LedgerOwnerTrait;

    /**
     * Tables this controller reaches for, held as properties so its actions can read
     * `$this->Thing` rather than fetching one each time.
     *
     * Declared rather than conjured: PHP 8.2 deprecates creating a property that was never
     * declared, and in debug mode CakePHP renders each deprecation into the page before any header
     * is sent -- which then makes every redirect from the controller fail with "headers already
     * sent". The assignments themselves are unchanged.
     */
    protected ClubRevenuesTable $ClubRevenues;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubRevenues = $this->fetchTable('ClubRevenues');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $clubRevenues = $this->paginate($this->ClubRevenues->find()->contain(['Seasons', 'ClubRevenueTypes']));

        $this->set(compact('clubRevenues'));
    }

    /**
     * View method
     *
     * @param string|null $id Season Revenue id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $clubRevenue = $this->ClubRevenues->find('translations')->where(['ClubRevenues.id' => $id])->contain(['Seasons', 'ClubRevenueTypes'])->firstOrFail();

        $this->set('clubRevenue', $clubRevenue);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $clubRevenue = $this->ClubRevenues->newEmptyEntity();
        // A caller that owns the row says so in the query string -- the meet
        // manager does this -- and the form then carries it through rather than
        // asking for a season it already knows is wrong.
        $owner = $this->_ownerFromQuery();
        if ($this->request->is('post')) {
            $data = $this->_withOwner($this->request->getData());
            $blocked = $this->_blockedByClosedBooks(null, $data);
            if ($blocked) {
                return $blocked;
            }
            $clubRevenue = $this->ClubRevenues->patchEntity($clubRevenue, $data);

            if ($this->ClubRevenues->save($clubRevenue)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
                $this->Flash->error(__('The form could not be saved because errors were found.'));
        }
        $seasons = $this->fetchTable('Seasons')->find('list', limit: 200);
        
        $revenueTypes = $this->ClubRevenues->ClubRevenueTypes->find('list', limit: 200, keyField: 'id', valueField: 'name');
        
        $this->set(compact('clubRevenue', 'seasons', 'revenueTypes', 'owner'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Season Revenue id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $clubRevenue = $this->ClubRevenues->find('translations')->where(['ClubRevenues.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $data = $this->_withOwner($this->request->getData());
            $blocked = $this->_blockedByClosedBooks($clubRevenue, $data);
            if ($blocked) {
                return $blocked;
            }
            $clubRevenue = $this->ClubRevenues->patchEntity($clubRevenue, $data);

            if ($this->ClubRevenues->save($clubRevenue)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
            $this->Flash->error(__('The form could not be saved because errors were found.'));
        }
        $seasons = $this->fetchTable('Seasons')->find('list', limit: 200);
        
        $revenueTypes = $this->ClubRevenues->ClubRevenueTypes->find('list', limit: 200, keyField: 'id', valueField: 'name');
        
        $owner = ['model' => (string)$clubRevenue->model, 'foreign_key' => (string)$clubRevenue->foreign_key];
        $this->set(compact('clubRevenue', 'seasons', 'revenueTypes', 'owner'));

    }

    /**
     * Delete method
     *
     * @param string|null $id Season Revenue id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $row = $this->ClubRevenues->get($id);
        $blocked = $this->_blockedByClosedBooks($row);
        if ($blocked) {
            return $blocked;
        }

        $clubRevenue = $this->ClubRevenues->get($id);
        if ($this->ClubRevenues->delete($clubRevenue)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect($this->_safeRedirect(['action' => 'index']));
    }
}
