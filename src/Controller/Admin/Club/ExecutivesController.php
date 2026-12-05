<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubExecutivesTable;

/**
 * ClubExecutives Controller
 *
 * @property \App\Model\Table\ClubExecutivesTable $ClubExecutives
 */
class ExecutivesController extends AppController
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
    protected ClubExecutivesTable $ClubExecutives;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubExecutives = $this->fetchTable('ClubExecutives');
    }

    public function index(): void
    {
        $clubExecutives = $this->paginate(
            $this->ClubExecutives->find()
                ->contain(['ClubExecutiveRoles', 'Users', 'Seasons'])
                ->orderBy(['Seasons.id' => 'DESC', 'ClubExecutiveRoles.id' => 'ASC'])
        );
        $this->set(compact('clubExecutives'));
    }

    public function view(int $id): void
    {
        $clubExecutive = $this->ClubExecutives->get($id, contain: ['ClubExecutiveRoles', 'Users', 'Seasons']);
        $this->set(compact('clubExecutive'));
    }

    public function add(): ?\Cake\Http\Response
    {
        $clubExecutive = $this->ClubExecutives->newEmptyEntity();
        if ($this->request->is('post')) {
            $clubExecutive = $this->ClubExecutives->patchEntity($clubExecutive, $this->request->getData());
            if ($this->ClubExecutives->save($clubExecutive)) {
                $this->Flash->success(__('The executive has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The executive could not be saved. Please try again.'));
        }
        $clubRoles = $this->ClubExecutives->ClubExecutiveRoles->find('list', keyField: 'id', valueField: 'name')->toArray();
        $users   = $this->ClubExecutives->Users->find('list', keyField: 'id', valueField: 'full_name')->orderBy(['Users.last_name' => 'ASC'])->toArray();
        $seasons = $this->ClubExecutives->Seasons->find('list')->toArray();
        $this->set(compact('clubExecutive', 'clubRoles', 'users', 'seasons'));
        return null;
    }

    public function edit(int $id): ?\Cake\Http\Response
    {
        $clubExecutive = $this->ClubExecutives->get($id, contain: []);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $clubExecutive = $this->ClubExecutives->patchEntity($clubExecutive, $this->request->getData());
            if ($this->ClubExecutives->save($clubExecutive)) {
                $this->Flash->success(__('The executive has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The executive could not be saved. Please try again.'));
        }
        $clubRoles = $this->ClubExecutives->ClubExecutiveRoles->find('list', keyField: 'id', valueField: 'name')->toArray();
        $users   = $this->ClubExecutives->Users->find('list', keyField: 'id', valueField: 'full_name')->orderBy(['Users.last_name' => 'ASC'])->toArray();
        $seasons = $this->ClubExecutives->Seasons->find('list')->toArray();
        $this->set(compact('clubExecutive', 'clubRoles', 'users', 'seasons'));
        return null;
    }

    public function delete(int $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $clubExecutive = $this->ClubExecutives->get($id);
        if ($this->ClubExecutives->delete($clubExecutive)) {
            $this->Flash->success(__('The executive has been deleted.'));
        } else {
            $this->Flash->error(__('The executive could not be deleted. Please try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
