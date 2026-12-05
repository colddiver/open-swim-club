<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubPrivacyPoliciesTable;

/**
 * PrivacyPolicies Controller
 *
 * Manages versioned privacy policy documents.
 * Each saved record is a published version; users who accepted an older
 * version will be asked to re-accept when a newer one is created.
 *
 * @property \App\Model\Table\ClubPrivacyPoliciesTable $ClubPrivacyPolicies
 */
class PrivacyPoliciesController extends AppController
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
    protected ClubPrivacyPoliciesTable $ClubPrivacyPolicies;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubPrivacyPolicies = $this->fetchTable('ClubPrivacyPolicies');
    }

    public function index(): void
    {
        $query = $this->ClubPrivacyPolicies
            ->find()
            ->contain(['Users'])
            ->orderByDesc('ClubPrivacyPolicies.id');

        $privacyPolicies = $this->paginate($query);

        $this->set(compact('privacyPolicies'));
    }

    public function view(int $id): void
    {
        $privacyPolicy = $this->ClubPrivacyPolicies->find('translations')->where(['ClubPrivacyPolicies.id' => $id])->contain(['Users'])->firstOrFail();
        $this->set(compact('privacyPolicy'));
    }

    public function add(): ?\Cake\Http\Response
    {
        $privacyPolicy = $this->ClubPrivacyPolicies->newEmptyEntity();

        if ($this->request->is('post')) {
            $privacyPolicy = $this->ClubPrivacyPolicies->patchEntity($privacyPolicy, $this->request->getData());
            $uid = $this->request->getAttribute('identity')?->get('id') ?? 0;
            $privacyPolicy->created_by  = $uid;
            $privacyPolicy->modified_by = $uid;

            if ($this->ClubPrivacyPolicies->save($privacyPolicy)) {
                $this->Flash->success(__('New privacy policy version published.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The policy version could not be saved. Please check for errors.'));
        }

        $this->set(compact('privacyPolicy'));
        return null;
    }

    public function edit(int $id): ?\Cake\Http\Response
    {
        $privacyPolicy = $this->ClubPrivacyPolicies->find('translations')->where(['ClubPrivacyPolicies.id' => $id])->firstOrFail();

        if ($this->request->is(['patch', 'post', 'put'])) {
            $privacyPolicy = $this->ClubPrivacyPolicies->patchEntity($privacyPolicy, $this->request->getData());
            $privacyPolicy->modified_by = $this->request->getAttribute('identity')?->get('id') ?? 0;

            if ($this->ClubPrivacyPolicies->save($privacyPolicy)) {
                $this->Flash->success(__('Policy version updated.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('Could not save. Please check for errors.'));
        }

        $this->set(compact('privacyPolicy'));
        return null;
    }

    public function delete(int $id): ?\Cake\Http\Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $privacyPolicy = $this->ClubPrivacyPolicies->get($id);

        if ($this->ClubPrivacyPolicies->delete($privacyPolicy)) {
            $this->Flash->success(__('Privacy policy version deleted.'));
        } else {
            $this->Flash->error(__('Could not delete. Please try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }
}
