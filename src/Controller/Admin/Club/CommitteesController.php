<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubCommitteesTable;

/**
 * Committees Controller
 *
 * @property \App\Model\Table\ClubCommitteesTable $ClubCommittees
 */
class CommitteesController extends AppController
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
    protected ClubCommitteesTable $ClubCommittees;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubCommittees = $this->fetchTable('ClubCommittees');

        // Where Back and Cancel go when the form was opened from the season manager.
        $this->set('backUrl', $this->_localPath((string)$this->request->getQuery('back')));
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $committees = $this->paginate($this->ClubCommittees);

        $this->set(compact('committees'));
    }

    /**
     * View method
     *
     * @param string|null $id Committee id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $committee = $this->ClubCommittees->find('translations')
            ->where(['ClubCommittees.id' => $id])
            ->firstOrFail();

        /*
         * The committee's whole history, a season at a time and newest first.
         *
         * The season manager's Roles tab shows one season; this is the page that answers "who
         * chaired it in 2024" and "what did it set out to do the year before". Keyed by season id,
         * with the season itself alongside so the heading can name it and link back to its tab.
         */
        $members = $this->fetchTable('ClubCommitteeMembers')->find()
            ->where(['ClubCommitteeMembers.club_committee_id' => $committee->get('id')])
            ->contain(['Users', 'Seasons'])
            ->orderBy([
                'Seasons.start_date' => 'DESC',
                'ClubCommitteeMembers.is_chair' => 'DESC',
                'Users.last_name' => 'ASC',
            ])
            ->all();
        $objectives = $this->fetchTable('ClubCommitteeObjectives')->find()
            ->where(['ClubCommitteeObjectives.club_committee_id' => $committee->get('id')])
            ->contain(['Seasons'])
            ->orderBy(['Seasons.start_date' => 'DESC', 'ClubCommitteeObjectives.id' => 'ASC'])
            ->all();

        $history = [];
        foreach (['members' => $members, 'objectives' => $objectives] as $kind => $rows) {
            foreach ($rows as $row) {
                $seasonId = (int)$row->get('season_id');
                $history[$seasonId]['season'] ??= $row->get('season');
                $history[$seasonId][$kind][] = $row;
            }
        }
        // A season with objectives and no members is added after the rest, so sort once more.
        $start = fn(array $h): string => (string)$h['season']?->get('start_date')?->format('Y-m-d');
        uasort($history, fn(array $a, array $b): int => $start($b) <=> $start($a));

        $this->set(compact('committee', 'history'));
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $committee = $this->ClubCommittees->newEmptyEntity();
        if ($this->request->is('post')) {
            $committee = $this->ClubCommittees->patchEntity($committee, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $committee->created_by = $user_id;
            $committee->modified_by = $user_id;
            
            if ($this->ClubCommittees->save($committee)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->_redirectBack(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('committee'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Committee id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $committee = $this->ClubCommittees->find('translations')->where(['ClubCommittees.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $committee = $this->ClubCommittees->patchEntity($committee, $this->request->getData());

            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $committee->modified_by = $user_id;
            
            if ($this->ClubCommittees->save($committee)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->_redirectBack(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('committee'));
        
        
    }

    /**
     * Delete method
     *
     * @param string|null $id Committee id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $committee = $this->ClubCommittees->get($id);
        if ($this->ClubCommittees->delete($committee)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->_redirectBack(['action' => 'index']);
    }

}
