<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubWorkoutsTable;

/**
 * Workouts Controller
 *
 * @property \App\Model\Table\ClubWorkoutsTable $ClubWorkouts
 */
class WorkoutsController extends AppController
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
    protected ClubWorkoutsTable $ClubWorkouts;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubWorkouts = $this->fetchTable('ClubWorkouts');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $workouts = $this->paginate($this->ClubWorkouts->find()->contain(['ClubWorkoutTypes']));

        $this->set(compact('workouts'));
    }

    /**
     * View method
     *
     * @param string|null $id Workout id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $workout = $this->ClubWorkouts->find('translations')->where(['ClubWorkouts.id' => $id])->contain(['ClubWorkoutTypes', 'SeasonPractices'])->firstOrFail();

        $this->set('workout', $workout);
        
    }

    /**
     * Preview method — renders a single workout (description + rendered JSON) as
     * an HTML fragment for the season-practice workout picker (AJAX).
     *
     * @param string|null $id Workout id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function preview($id = null)
    {
        $this->request->allowMethod(['get']);
        $workout = $this->ClubWorkouts->find('translations')
            ->where(['ClubWorkouts.id' => $id])
            ->contain(['ClubWorkoutTypes' => fn($q) => $q->find('translations')])
            ->firstOrFail();

        $this->viewBuilder()->setLayout('ajax');
        $this->set(compact('workout'));
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $workout = $this->ClubWorkouts->newEmptyEntity();
        if ($this->request->is('post')) {
            $workout = $this->ClubWorkouts->patchEntity($workout, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $workout->created_by = $user_id;
            $workout->modified_by = $user_id;
            
            if ($this->ClubWorkouts->save($workout)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $workoutTypes = $this->ClubWorkouts->ClubWorkoutTypes->find('list', limit: 200, keyField: 'id', valueField: 'name');

        $this->set(compact('workout', 'workoutTypes'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Workout id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $workout = $this->ClubWorkouts->find('translations')->where(['ClubWorkouts.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $workout = $this->ClubWorkouts->patchEntity($workout, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $workout->modified_by = $user_id;
            
            if ($this->ClubWorkouts->save($workout)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $workoutTypes = $this->ClubWorkouts->ClubWorkoutTypes->find('list', limit: 200, keyField: 'id', valueField: 'name');

        $this->set(compact('workout', 'workoutTypes'));
        
        
    }

    /**
     * Delete method
     *
     * @param string|null $id Workout id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $workout = $this->ClubWorkouts->get($id);
        if ($this->ClubWorkouts->delete($workout)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

}
