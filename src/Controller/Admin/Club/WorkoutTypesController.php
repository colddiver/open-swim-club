<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubWorkoutTypesTable;

/**
 * WorkoutTypes Controller
 *
 * @property \App\Model\Table\ClubWorkoutTypesTable $ClubWorkoutTypes
 */
class WorkoutTypesController extends AppController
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
    protected ClubWorkoutTypesTable $ClubWorkoutTypes;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubWorkoutTypes = $this->fetchTable('ClubWorkoutTypes');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $workoutTypes = $this->paginate($this->ClubWorkoutTypes);

        $this->set(compact('workoutTypes'));
    }

    /**
     * View method
     *
     * @param string|null $id Workout Type id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $workoutType = $this->ClubWorkoutTypes->find('translations')->where(['ClubWorkoutTypes.id' => $id])->contain(['ClubWorkouts'])->firstOrFail();

        $this->set('workoutType', $workoutType);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $workoutType = $this->ClubWorkoutTypes->newEmptyEntity();
        if ($this->request->is('post')) {
            $workoutType = $this->ClubWorkoutTypes->patchEntity($workoutType, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $workoutType->created_by = $user_id;
            $workoutType->modified_by = $user_id;
            
            if ($this->ClubWorkoutTypes->save($workoutType)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('workoutType'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Workout Type id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $workoutType = $this->ClubWorkoutTypes->find('translations')->where(['ClubWorkoutTypes.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $workoutType = $this->ClubWorkoutTypes->patchEntity($workoutType, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $workoutType->modified_by = $user_id;
            
            if ($this->ClubWorkoutTypes->save($workoutType)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('workoutType'));
        
        
    }

    /**
     * Delete method
     *
     * @param string|null $id Workout Type id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $workoutType = $this->ClubWorkoutTypes->get($id);
        if ($this->ClubWorkoutTypes->delete($workoutType)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

}
