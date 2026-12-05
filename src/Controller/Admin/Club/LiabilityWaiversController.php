<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubLiabilityWaiversTable;

/**
 * LiabilityWaivers Controller
 *
 * @property \App\Model\Table\ClubLiabilityWaiversTable $ClubLiabilityWaivers
 */
class LiabilityWaiversController extends AppController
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
    protected ClubLiabilityWaiversTable $ClubLiabilityWaivers;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubLiabilityWaivers = $this->fetchTable('ClubLiabilityWaivers');
    }

    public function index()
    {
        $liabilityWaivers = $this->paginate($this->ClubLiabilityWaivers);
        $this->set(compact('liabilityWaivers'));
    }

    public function view($id = null)
    {
        $liabilityWaiver = $this->ClubLiabilityWaivers->find('translations')->where(['ClubLiabilityWaivers.id' => $id])->contain(['Seasons'])->firstOrFail();
        $this->set('liabilityWaiver', $liabilityWaiver);
    }

    public function add()
    {
        $liabilityWaiver = $this->ClubLiabilityWaivers->newEmptyEntity();
        if ($this->request->is('post')) {
            $liabilityWaiver = $this->ClubLiabilityWaivers->patchEntity($liabilityWaiver, $this->request->getData());
            $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            $liabilityWaiver->created_by = $user_id;
            $liabilityWaiver->modified_by = $user_id;
            if ($this->ClubLiabilityWaivers->save($liabilityWaiver)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('liabilityWaiver'));
    }

    public function edit($id = null)
    {
        $liabilityWaiver = $this->ClubLiabilityWaivers->find('translations')->where(['ClubLiabilityWaivers.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $liabilityWaiver = $this->ClubLiabilityWaivers->patchEntity($liabilityWaiver, $this->request->getData());
            $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            $liabilityWaiver->modified_by = $user_id;
            if ($this->ClubLiabilityWaivers->save($liabilityWaiver)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('liabilityWaiver'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $liabilityWaiver = $this->ClubLiabilityWaivers->get($id);
        if ($this->ClubLiabilityWaivers->delete($liabilityWaiver)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
