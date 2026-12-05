<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubFeeTypesTable;

/**
 * FeeTypes Controller
 *
 * @property \App\Model\Table\ClubFeeTypesTable $ClubFeeTypes
 */
class FeeTypesController extends AppController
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
    protected ClubFeeTypesTable $ClubFeeTypes;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubFeeTypes = $this->fetchTable('ClubFeeTypes');
    }

    public function index()
    {
        $feeTypes = $this->paginate($this->ClubFeeTypes->find('translations'));
        $this->set(compact('feeTypes'));
    }

    public function view($id = null)
    {
        $feeType = $this->ClubFeeTypes->find('translations')->where(['ClubFeeTypes.id' => $id])->firstOrFail();
        $this->set('feeType', $feeType);
    }

    /**
     * Quick-add a governing-body fee type from another page (e.g. the governing-body
     * year fee structure). Auto-generates a unique code from the description and
     * redirects back to the caller.
     */
    public function quickAdd(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $data     = $this->request->getData();
        $redirect = $data['redirect'] ?? ['action' => 'index'];

        // Build a unique code from the first non-empty translated description.
        $descSeed = '';
        foreach ((array)($data['_translations'] ?? []) as $t) {
            if (!empty($t['description'])) { $descSeed = $t['description']; break; }
        }
        $base = substr(\Cake\Utility\Text::slug(strtolower($descSeed ?: 'gov_fee'), '_'), 0, 40) ?: 'gov_fee';
        $code = $base;
        $n    = 1;
        while ($this->ClubFeeTypes->exists(['code' => $code])) {
            $code = $base . '_' . (++$n);
        }

        $feeType = $this->ClubFeeTypes->newEntity([
            '_translations'         => $data['_translations'] ?? [],
            'code'                  => $code,
            'applies_to'            => in_array($data['applies_to'] ?? '', ['club', 'coach', 'swimmer'], true) ? $data['applies_to'] : 'swimmer',
            'is_governing_body_fee' => true,
        ], ['accessibleFields' => ['*' => true]]);
        $userId = $this->request->getAttribute('identity')?->id ?? null;
        $feeType->set('created_by', $userId, ['guard' => false]);
        $feeType->set('modified_by', $userId, ['guard' => false]);

        if ($this->ClubFeeTypes->save($feeType)) {
            $this->Flash->success(__('Fee type added — enter its amount and save.'));
        } else {
            $this->Flash->error(__('The fee type could not be added.'));
        }

        return $this->redirect($redirect);
    }

    public function add()
    {
        $feeType = $this->ClubFeeTypes->newEmptyEntity();
        if ($this->request->is('post')) {
            $feeType = $this->ClubFeeTypes->patchEntity($feeType, $this->request->getData());
            $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            $feeType->created_by = $user_id;
            $feeType->modified_by = $user_id;
            if ($this->ClubFeeTypes->save($feeType)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('feeType'));
    }

    public function edit($id = null)
    {
        $feeType = $this->ClubFeeTypes->find('translations')->where(['ClubFeeTypes.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $feeType = $this->ClubFeeTypes->patchEntity($feeType, $this->request->getData());
            $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            $feeType->modified_by = $user_id;
            if ($this->ClubFeeTypes->save($feeType)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('feeType'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $feeType = $this->ClubFeeTypes->get($id);
        if ($this->ClubFeeTypes->delete($feeType)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
