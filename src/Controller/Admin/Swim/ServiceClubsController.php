<?php
declare(strict_types=1);

namespace App\Controller\Admin\Swim;

use App\Controller\AppController;
use App\Model\Table\SwimServiceClubsTable;
use App\Service\Swim\SwimServiceRegistry;

/**
 * The club identities known on each swim service, and which of them are ours.
 *
 * Imported time entries carry the club code the swimmer represented at that meet.
 * Flagging a code here is what makes those times count towards club records, so
 * every change re-derives eligibility on the entries that already exist.
 *
 * @property \App\Model\Table\SwimServiceClubsTable $SwimServiceClubs
 */
class ServiceClubsController extends AppController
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
    protected SwimServiceClubsTable $SwimServiceClubs;

    public function initialize(): void
    {
        parent::initialize();
        $this->SwimServiceClubs = $this->fetchTable('SwimServiceClubs');
    }

    public function index(): void
    {
        $serviceClubs = $this->SwimServiceClubs->find()
            ->orderBy(['is_own_club' => 'DESC', 'service_identifier' => 'ASC', 'club_code' => 'ASC'])
            ->all()->toList();

        // How many entries each code accounts for — the reason to add a code here is
        // usually that a pile of imported times is sitting under it.
        $entries = $this->fetchTable('SwimTimeEntries');
        $counts = $entries->unhydratedFind()
            ->select([
                'club_code',
                'n'        => $entries->find()->func()->count('*'),
                'eligible' => $entries->find()->func()->sum('counts_for_club_records'),
            ])
            ->groupBy(['club_code'])
            ->all()
            ->reduce(function (array $carry, array $row): array {
                $code = strtoupper(trim((string)$row['club_code'])) ?: '(none)';
                $carry[$code] = ['n' => (int)$row['n'], 'eligible' => (int)$row['eligible']];

                return $carry;
            }, []);

        $this->set(compact('serviceClubs', 'counts'));
        $this->set('availableServices', SwimServiceRegistry::all());
    }

    public function add(): ?\Cake\Http\Response
    {
        $serviceClub = $this->SwimServiceClubs->newEmptyEntity();

        if ($this->request->is('post')) {
            $serviceClub = $this->SwimServiceClubs->patchEntity($serviceClub, $this->request->getData());
            if ($this->SwimServiceClubs->save($serviceClub)) {
                $this->Flash->success(__('The club has been saved.'));
                $this->_recomputeEligibility();

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The club could not be saved because error(s) were found.'));
        }

        $this->set(compact('serviceClub'));
        $this->set('availableServices', SwimServiceRegistry::all());
        // Add and edit are the same form; only the button label differs.
        return $this->render('edit');

    }

    public function edit(?string $id = null): ?\Cake\Http\Response
    {
        $serviceClub = $this->SwimServiceClubs->get($id);

        if ($this->request->is(['patch', 'post', 'put'])) {
            $serviceClub = $this->SwimServiceClubs->patchEntity($serviceClub, $this->request->getData());
            if ($this->SwimServiceClubs->save($serviceClub)) {
                $this->Flash->success(__('The club has been saved.'));
                $this->_recomputeEligibility();

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The club could not be saved because error(s) were found.'));
        }

        $this->set(compact('serviceClub'));
        $this->set('availableServices', SwimServiceRegistry::all());

        return null;
    }

    public function delete(?string $id = null): \Cake\Http\Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $serviceClub = $this->SwimServiceClubs->get($id);

        if ($this->SwimServiceClubs->delete($serviceClub)) {
            $this->Flash->success(__('The club has been removed.'));
            $this->_recomputeEligibility();
        } else {
            $this->Flash->error(__('The club could not be removed. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * POST: re-derive eligibility on demand, for when entries were edited directly.
     */
    public function recompute(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $this->_recomputeEligibility(true);

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Applies the own-club list to entries that already exist, and says what moved.
     *
     * Reported even when nothing changes on an explicit request, because "nothing
     * changed" is the useful answer there. After a save it stays quiet unless it
     * actually moved something, so the save confirmation is not drowned out.
     */
    private function _recomputeEligibility(bool $always = false): void
    {
        $result = $this->fetchTable('SwimTimeEntries')->recomputeClubRecordEligibility();
        $moved  = $result['to_eligible'] + $result['to_excluded'];

        if ($moved === 0) {
            if ($always) {
                $this->Flash->success(__('Club-record eligibility is already up to date.'));
            }

            return;
        }

        $this->Flash->success(__(
            'Club-record eligibility updated: {0} time(s) now count, {1} excluded as another club\'s.',
            $result['to_eligible'],
            $result['to_excluded']
        ));
    }
}
