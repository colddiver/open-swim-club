<?php
declare(strict_types=1);

namespace App\Controller\Admin\Season;

use App\Controller\AppController;
use App\Model\Table\SeasonRebateTypesTable;

/**
 * RebateTypes Controller
 *
 * @property \App\Model\Table\SeasonRebateTypesTable $SeasonRebateTypes
 */
class RebateTypesController extends AppController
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
    protected SeasonRebateTypesTable $SeasonRebateTypes;

    public function initialize(): void
    {
        parent::initialize();
        $this->SeasonRebateTypes = $this->fetchTable('SeasonRebateTypes');
    }

    public function index()
    {
        $rebateTypes = $this->paginate($this->SeasonRebateTypes->find('translations'));
        $this->set(compact('rebateTypes'));
    }

    public function view($id = null)
    {
        $rebateType = $this->SeasonRebateTypes->find('translations')
            ->where(['SeasonRebateTypes.id' => $id])
            ->contain(['SeasonRebateRules'])
            ->firstOrFail();
        $this->set('rebateType', $rebateType);
    }

    public function add()
    {
        $rebateType = $this->SeasonRebateTypes->newEmptyEntity();
        if ($this->request->is('post')) {
            $rebateType = $this->SeasonRebateTypes->patchEntity($rebateType, $this->request->getData());
            $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            $rebateType->created_by = $user_id;
            $rebateType->modified_by = $user_id;
            if ($this->SeasonRebateTypes->save($rebateType)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('rebateType'));
    }

    public function edit($id = null)
    {
        $rebateType = $this->SeasonRebateTypes->find('translations')->where(['SeasonRebateTypes.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $rebateType = $this->SeasonRebateTypes->patchEntity($rebateType, $this->request->getData());
            $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            $rebateType->modified_by = $user_id;
            if ($this->SeasonRebateTypes->save($rebateType)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('rebateType'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $rebateType = $this->SeasonRebateTypes->get($id);
        if ($this->SeasonRebateTypes->delete($rebateType)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
