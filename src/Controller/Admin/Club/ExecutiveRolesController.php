<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubExecutiveRolesTable;

/**
 * ClubRoles Controller
 *
 * @property \App\Model\Table\ClubExecutiveRolesTable $ClubExecutiveRoles
 */
class ExecutiveRolesController extends AppController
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
    protected ClubExecutiveRolesTable $ClubExecutiveRoles;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubExecutiveRoles = $this->fetchTable('ClubExecutiveRoles');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $clubRoles = $this->paginate($this->ClubExecutiveRoles);

        $this->set(compact('clubRoles'));
    }

    /**
     * View method
     *
     * @param string|null $id Club Role id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $clubRole = $this->ClubExecutiveRoles->find('translations')->where(['ClubExecutiveRoles.id' => $id])->contain(['ClubExecutives'])->firstOrFail();

        $this->set('clubRole', $clubRole);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $clubRole = $this->ClubExecutiveRoles->newEmptyEntity();
        if ($this->request->is('post')) {
            $clubRole = $this->ClubExecutiveRoles->patchEntity($clubRole, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $clubRole->created_by = $user_id;
            $clubRole->modified_by = $user_id;
            
            if ($this->ClubExecutiveRoles->save($clubRole)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('clubRole'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Club Role id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $clubRole = $this->ClubExecutiveRoles->find('translations')->where(['ClubExecutiveRoles.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $clubRole = $this->ClubExecutiveRoles->patchEntity($clubRole, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $clubRole->modified_by = $user_id;
            
            if ($this->ClubExecutiveRoles->save($clubRole)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('clubRole'));
        
        
    }

    /**
     * Quick-add a club role via AJAX (used by the season wizard).
     *
     * @return \Cake\Http\Response
     */
    public function quickAdd(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $clubRole = $this->ClubExecutiveRoles->newEntity($this->request->getData());
        $userId = $this->request->getAttribute('identity')?->id ?? null;
        $clubRole->set('created_by', $userId, ['guard' => false]);
        $clubRole->set('modified_by', $userId, ['guard' => false]);
        $this->response = $this->response->withType('application/json');
        if ($this->ClubExecutiveRoles->save($clubRole)) {
            // `name` is a translated (EAV) field — null right after save under the
            // defaultLocale='' strategy — so return the submitted current-locale name.
            $locale = \Cake\I18n\I18n::getLocale();
            $tr     = (array)($this->request->getData('_translations') ?? []);
            $name   = $tr[$locale]['name'] ?? $tr['en']['name'] ?? (string)$clubRole->name;

            return $this->response->withStringBody(json_encode([
                'success' => true, 'id' => $clubRole->id,
                'name' => $name,
            ]));
        }
        return $this->response->withStatus(422)->withStringBody(json_encode([
            'success' => false, 'errors' => $clubRole->getErrors(),
        ]));
    }

    /**
     * Delete method
     *
     * @param string|null $id Club Role id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $clubRole = $this->ClubExecutiveRoles->get($id);
        if ($this->ClubExecutiveRoles->delete($clubRole)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

}
