<?php
declare(strict_types=1);

namespace App\Controller;

/**
 * Public read-only club workouts controller.
 */
class ClubWorkoutsController extends AppController
{
    public function beforeFilter(\Cake\Event\EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->Authorization->skipAuthorization();
    }

    public function index(): void
    {
        $workouts = $this->fetchTable('ClubWorkouts')
            ->find('translations')
            ->contain(['ClubWorkoutTypes'])
            ->orderByDesc('ClubWorkouts.created')
            ->limit(50)
            ->all();

        $this->set(compact('workouts'));
    }

    public function view(int $id): ?\Cake\Http\Response
    {
        try {
            $workout = $this->fetchTable('ClubWorkouts')
                ->find('translations')
                ->contain(['ClubWorkoutTypes'])
                ->where(['ClubWorkouts.id' => $id])
                ->firstOrFail();
        } catch (\Cake\Datasource\Exception\RecordNotFoundException) {
            $this->Flash->error(__('Workout not found.'));
            return $this->redirect(['action' => 'index']);
        }

        $this->set(compact('workout'));
        return null;
    }
}
