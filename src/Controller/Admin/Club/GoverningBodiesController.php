<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubGoverningBodiesTable;

/**
 * GoverningBodies Controller
 *
 * @property \App\Model\Table\ClubGoverningBodiesTable $ClubGoverningBodies
 */
class GoverningBodiesController extends AppController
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
    protected ClubGoverningBodiesTable $ClubGoverningBodies;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubGoverningBodies = $this->fetchTable('ClubGoverningBodies');
    }

    /**
     * Consolidated governing-body dashboard: bodies → their registration years →
     * each year's fee structure, all manageable inline (with quick-adds).
     */
    public function index()
    {
        $bodies = $this->ClubGoverningBodies->find('translations')
            ->contain(['ClubGoverningBodyYears' => fn($q) => $q->orderBy(['ClubGoverningBodyYears.start_date' => 'DESC'])])
            ->orderBy(['ClubGoverningBodies.id' => 'ASC'])
            ->all();

        // Governing-body fee types (shown per year + quick-add target).
        $feeTypes = $this->fetchTable('ClubFeeTypes')->find('translations')
            ->where(['ClubFeeTypes.is_governing_body_fee' => true])
            ->orderBy(['ClubFeeTypes.applies_to' => 'ASC', 'ClubFeeTypes.code' => 'ASC'])
            ->all();

        // Fee schedules per year: yearId => [feeTypeId => schedule].
        $yearIds = [];
        foreach ($bodies as $b) {
            foreach ($b->club_governing_body_years ?? [] as $y) {
                $yearIds[] = $y->id;
            }
        }
        $feesByYear = [];
        if ($yearIds) {
            foreach (
                $this->fetchTable('ClubFeeSchedules')->find()
                    ->where(['ClubFeeSchedules.club_governing_body_year_id IN' => $yearIds])->all() as $fs
            ) {
                $feesByYear[$fs->club_governing_body_year_id][$fs->club_fee_type_id] = $fs;
            }
        }

        $configuredLocales = \Cake\Core\Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('bodies', 'feeTypes', 'feesByYear', 'configuredLocales'));
    }

    /**
     * Quick-add a governing body inline from the dashboard.
     */
    public function quickAdd(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $body = $this->ClubGoverningBodies->newEntity($this->request->getData(), ['accessibleFields' => ['*' => true]]);
        $userId = $this->request->getAttribute('identity')?->id ?? null;
        $body->set('created_by', $userId, ['guard' => false]);
        $body->set('modified_by', $userId, ['guard' => false]);

        if ($this->ClubGoverningBodies->save($body)) {
            $this->Flash->success(__('Governing body added.'));
        } else {
            $this->Flash->error(__('The governing body could not be added.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    public function edit($id = null)
    {
        $governingBody = $this->ClubGoverningBodies->find('translations')->where(['ClubGoverningBodies.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $governingBody = $this->ClubGoverningBodies->patchEntity($governingBody, $this->request->getData());
            $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            $governingBody->modified_by = $user_id;
            if ($this->ClubGoverningBodies->save($governingBody)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('governingBody'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $governingBody = $this->ClubGoverningBodies->get($id);
        if ($this->ClubGoverningBodies->delete($governingBody)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
