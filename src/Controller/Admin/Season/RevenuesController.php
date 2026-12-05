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
            if ($blocked = $this->_blockedByClosedBooks(
                (string)($data['model'] ?? 'Seasons'),
                $data['foreign_key'] ?? null,
                $data['date'] ?? null
            )) {
                return $blocked;
            }
            $clubRevenue = $this->ClubRevenues->patchEntity($clubRevenue, $data);
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $clubRevenue->created_by = $user_id;
            $clubRevenue->modified_by = $user_id;
            
            if ($this->ClubRevenues->save($clubRevenue)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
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
            if ($blocked = $this->_blockedByClosedBooks(
                (string)($data['model'] ?? 'Seasons'),
                $data['foreign_key'] ?? null,
                $data['date'] ?? null
            )) {
                return $blocked;
            }
            $clubRevenue = $this->ClubRevenues->patchEntity($clubRevenue, $data);
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $clubRevenue->modified_by = $user_id;
            
            if ($this->ClubRevenues->save($clubRevenue)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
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
        if ($blocked = $this->_blockedByClosedBooks(
            (string)$row->model, $row->foreign_key, $row->date?->format('Y-m-d')
        )) {
            return $blocked;
        }

        $clubRevenue = $this->ClubRevenues->get($id);
        if ($this->ClubRevenues->delete($clubRevenue)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Turn what the form posted into the owner the ledger stores.
     *
     * These screens ask for a season, because that is what a club treasurer is
     * usually recording against; the table names its owner instead, so a meet or
     * the store can hold rows of its own. A caller that already knows better --
     * the meet manager, say -- can post model and foreign_key directly and this
     * leaves them alone.
     */
    private function _withOwner(array $data): array
    {
        if (!empty($data['model'])) {
            unset($data['season_id']);

            return $data;
        }

        if (isset($data['season_id']) && $data['season_id'] !== '') {
            $data['model']       = 'Seasons';
            $data['foreign_key'] = (string)(int)$data['season_id'];
        }
        unset($data['season_id']);

        return $data;
    }

    /**
     * The owner a caller named in the query string, if any.
     *
     * The meet manager links here with ?model=Meets&foreign_key=93 because it
     * already knows what the row belongs to. The season screens name nothing and
     * fall back to asking for a season.
     *
     * @return array{model: string, foreign_key: string}|null
     */
    private function _ownerFromQuery(): ?array
    {
        $model = (string)$this->request->getQuery('model');
        $key   = (string)$this->request->getQuery('foreign_key');

        // Whitelisted: this arrives in a URL and decides which record a financial
        // row attaches itself to.
        if (!in_array($model, ['Seasons', 'Meets', 'Store'], true)) {
            return null;
        }

        return ['model' => $model, 'foreign_key' => $key];
    }

    /**
     * Refuse to change money that belongs to closed books.
     *
     * Asked of the owner rather than of a season directly: a meet's expenses
     * roll into the season its dates fall inside, so editing one here can
     * rewrite a season settled months ago. FinancialLockService knows how each
     * kind of owner reaches its season.
     */
    private function _blockedByClosedBooks(string $model, int|string|null $foreignKey, ?string $date = null): ?\Cake\Http\Response
    {
        $state = (new \App\Service\FinancialLockService())->forOwner($model, $foreignKey, $date);
        if (!$state['locked']) {
            return null;
        }

        $this->Flash->error(__('Those accounts are closed, so this can no longer be changed. {0}', $state['reason']));

        return $this->redirect($this->_safeRedirect(['action' => 'index']));
    }
}
