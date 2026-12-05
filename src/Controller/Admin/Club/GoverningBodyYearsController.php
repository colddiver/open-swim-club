<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubGoverningBodyYearsTable;

/**
 * GoverningBodyYears Controller
 *
 * @property \App\Model\Table\ClubGoverningBodyYearsTable $ClubGoverningBodyYears
 */
class GoverningBodyYearsController extends AppController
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
    protected ClubGoverningBodyYearsTable $ClubGoverningBodyYears;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubGoverningBodyYears = $this->fetchTable('ClubGoverningBodyYears');
    }

    /**
     * Upsert the year's governing-body fee schedules from the dashboard fee form.
     * Amounts are stored as year-owned club_fee_schedules (season_id NULL,
     * club_governing_body_year_id set, validity = the year's dates).
     */
    public function saveFees($id = null)
    {
        $this->request->allowMethod(['post']);
        $year = $this->ClubGoverningBodyYears->get($id);

        $schedulesTable = $this->fetchTable('ClubFeeSchedules');
        $userId     = $this->request->getAttribute('identity')?->id ?? null;
        $validFrom  = $year->start_date?->format('Y-m-d');
        $validUntil = $year->end_date?->format('Y-m-d');

        foreach ((array)$this->request->getData('fee') as $feeTypeId => $data) {
            $feeTypeId = (int)$feeTypeId;
            $amountRaw = trim((string)($data['amount'] ?? ''));

            $existing = $schedulesTable->find()
                ->where(['club_governing_body_year_id' => $id, 'club_fee_type_id' => $feeTypeId])
                ->first();

            if ($amountRaw === '') {
                if ($existing) {
                    $schedulesTable->delete($existing);
                }
                continue;
            }

            $entity = $existing ?? $schedulesTable->newEntity([
                'club_fee_type_id'            => $feeTypeId,
                'club_governing_body_year_id' => (int)$id,
                'season_id'                   => null,
            ]);
            $entity->set('amount', (float)$amountRaw);
            $entity->set('valid_from', $validFrom);
            $entity->set('valid_until', $validUntil);
            $entity->set('created_by', $userId, ['guard' => false]);
            $entity->set('modified_by', $userId, ['guard' => false]);
            $schedulesTable->save($entity);
        }

        $this->Flash->success(__('Governing-body fee structure saved.'));

        // Only a local path is followed. Everywhere else validates `redirect`; this one did not.
        return $this->redirect(
            $this->_localPath($this->request->getData('redirect'))
                ?? ['controller' => 'GoverningBodies', 'action' => 'index'],
        );
    }

    /**
     * Quick-add a registration year inline from the governing-body dashboard.
     */
    public function quickAdd(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $year = $this->ClubGoverningBodyYears->newEntity($this->request->getData(), ['accessibleFields' => ['*' => true]]);
        $userId = $this->request->getAttribute('identity')?->id ?? null;
        $year->set('created_by', $userId, ['guard' => false]);
        $year->set('modified_by', $userId, ['guard' => false]);

        if ($this->ClubGoverningBodyYears->save($year)) {
            $this->Flash->success(__('Registration year added.'));
        } else {
            $this->Flash->error(__('The year could not be added — check the label and dates.'));
        }

        return $this->redirect(['controller' => 'GoverningBodies', 'action' => 'index']);
    }

    public function edit($id = null)
    {
        $governingBodyYear = $this->ClubGoverningBodyYears->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $governingBodyYear = $this->ClubGoverningBodyYears->patchEntity($governingBodyYear, $this->request->getData());
            $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            $governingBodyYear->modified_by = $user_id;
            if ($this->ClubGoverningBodyYears->save($governingBodyYear)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['controller' => 'GoverningBodies', 'action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $governingBodies = $this->fetchTable('ClubGoverningBodies')->find('translations')->find('list')->toArray();
        $this->set(compact('governingBodyYear', 'governingBodies'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $governingBodyYear = $this->ClubGoverningBodyYears->get($id);
        if ($this->ClubGoverningBodyYears->delete($governingBodyYear)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['controller' => 'GoverningBodies', 'action' => 'index']);
    }
}
