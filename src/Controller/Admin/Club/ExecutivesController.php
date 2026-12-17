<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Auth\Staff;
use App\Controller\AppController;
use App\Model\Table\ClubExecutivesTable;
use App\Service\ExecutiveChanges;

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
        $clubExecutive->set('season_id', $this->_seasonAsked());
        if ($this->request->is('post')) {
            $changes = new ExecutiveChanges($this->request->getAttribute('identity'));
            $made = $changes->add(
                (int)$this->request->getData('season_id'),
                (string)$this->request->getData('user_id'),
                (int)$this->request->getData('club_executive_role_id'),
            );
            if (!$made->hasErrors()) {
                $this->Flash->success($changes->announce([$made]) > 0
                    ? __('A superuser has been asked, and will decide. Nothing has changed yet.')
                    : __('The executive has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
            $this->Flash->error($this->_formatEntityErrors($made->getErrors()));
            $clubExecutive = $this->ClubExecutives->patchEntity($clubExecutive, $this->request->getData());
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
        // Who, and of which season, is a change to who the executives are: for a superuser, or to be asked.
        $mayMove = Staff::isSuperuser($this->request->getAttribute('identity'));
        if ($this->request->is(['patch', 'post', 'put'])) {
            $clubExecutive = $this->ClubExecutives->patchEntity($clubExecutive, $this->request->getData(), [
                'fields' => ['club_executive_role_id', ...($mayMove ? ['user_id', 'season_id'] : [])],
            ]);
            if ($this->ClubExecutives->save($clubExecutive)) {
                $this->Flash->success(__('The executive has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
            $this->Flash->error($this->_formatEntityErrors($clubExecutive->getErrors()));
        }
        $clubRoles = $this->ClubExecutives->ClubExecutiveRoles->find('list', keyField: 'id', valueField: 'name')->toArray();
        $users   = $this->ClubExecutives->Users->find('list', keyField: 'id', valueField: 'full_name')->orderBy(['Users.last_name' => 'ASC'])->toArray();
        $seasons = $this->ClubExecutives->Seasons->find('list')->toArray();
        $this->set(compact('clubExecutive', 'clubRoles', 'users', 'seasons', 'mayMove'));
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

        return $this->redirect($this->_safeRedirect(['action' => 'index']));
    }
}
