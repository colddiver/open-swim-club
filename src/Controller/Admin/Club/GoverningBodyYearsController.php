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

        // All of them or none: half a fee list is a wrong amount owed, and says nothing.
        $saved = $schedulesTable->getConnection()->transactional(
            function () use ($schedulesTable, $year, $validFrom, $validUntil): bool {
                foreach ((array)$this->request->getData('fee') as $feeTypeId => $data) {
                    $of = ['club_governing_body_year_id' => $year->id, 'club_fee_type_id' => (int)$feeTypeId];
                    $amount = trim((string)($data['amount'] ?? ''));
                    $existing = $schedulesTable->find()->where($of)->first();
                    if ($amount === '') {
                        if ($existing && !$schedulesTable->delete($existing)) {
                            $this->Flash->error(__('A fee could not be removed, so nothing was changed.'));

                            return false;
                        }
                        continue;
                    }

                    // As it was typed, for the validator to read: cast here, "12,50" was saved as 12.00.
                    $entity = $schedulesTable->patchEntity($existing ?? $schedulesTable->newEmptyEntity(), $of + [
                        'season_id' => null,
                        'amount' => $amount,
                        'valid_from' => $validFrom,
                        'valid_until' => $validUntil,
                    ]);
                    if ($entity->isNew()) {
                    }
                    if (!$schedulesTable->save($entity)) {
                        $this->Flash->error($this->_formatEntityErrors($entity->getErrors()));

                        return false;
                    }
                }

                return true;
            },
        );
        if ($saved) {
            $this->Flash->success(__('Governing-body fee structure saved.'));
        }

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
        $year = $this->ClubGoverningBodyYears->newEntity($this->request->getData(), [
            'accessibleFields' => ['*' => true],
            // Every field of its own, and nobody's account (createdBy) with it.
            'associated' => [],
        ]);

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
            $governingBodyYear = $this->ClubGoverningBodyYears
                ->patchEntity($governingBodyYear, $this->request->getData());
            if ($this->ClubGoverningBodyYears->save($governingBodyYear)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['controller' => 'GoverningBodies', 'action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because errors were found.'));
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
