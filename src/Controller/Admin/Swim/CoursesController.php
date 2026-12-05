<?php
declare(strict_types=1);

namespace App\Controller\Admin\Swim;

use App\Controller\AppController;
use App\Model\Table\SwimCoursesTable;

/**
 * Courses Controller
 *
 * @property \App\Model\Table\SwimCoursesTable $SwimCourses
 */
class CoursesController extends AppController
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
    protected SwimCoursesTable $SwimCourses;

    public function initialize(): void
    {
        parent::initialize();
        $this->SwimCourses = $this->fetchTable('SwimCourses');
    }

    public function index()
    {
        $courses = $this->paginate($this->SwimCourses->find('translations'));
        $this->set(compact('courses'));
    }

    public function view($id = null)
    {
        $course = $this->SwimCourses->find('translations')->where(['SwimCourses.id' => $id])->contain(['Meets'])->firstOrFail();
        $this->set(compact('course'));
    }

    public function add()
    {
        $course = $this->SwimCourses->newEmptyEntity();
        if ($this->request->is('post')) {
            $course = $this->SwimCourses->patchEntity($course, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $course->created_by = $userId;
            $course->modified_by = $userId;
            if ($this->SwimCourses->save($course)) {
                $this->Flash->success(__('The course has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The course could not be saved because error(s) were found.'));
        }
        $this->set(compact('course'));
    }

    public function edit($id = null)
    {
        $course = $this->SwimCourses->find('translations')->where(['SwimCourses.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $course = $this->SwimCourses->patchEntity($course, $this->request->getData());
            $course->modified_by = $this->request->getAttribute('identity')?->id ?? 0;
            if ($this->SwimCourses->save($course)) {
                $this->Flash->success(__('The course has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The course could not be saved because error(s) were found.'));
        }
        $this->set(compact('course'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $course = $this->SwimCourses->get($id);
        if ($this->SwimCourses->delete($course)) {
            $this->Flash->success(__('The course has been deleted.'));
        } else {
            $this->Flash->error(__('The course could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
