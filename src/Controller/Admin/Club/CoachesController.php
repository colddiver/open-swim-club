<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubCoachesTable;

/**
 * Coaches Controller
 *
 * @property \App\Model\Table\ClubCoachesTable $ClubCoaches
 */
class CoachesController extends AppController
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
    protected ClubCoachesTable $ClubCoaches;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubCoaches = $this->fetchTable('ClubCoaches');
    }

    public function index()
    {
        $coaches = $this->paginate(
            $this->ClubCoaches->find()->contain(['Users', 'Seasons', 'ClubCoachRoles'])
        );
        $this->set(compact('coaches'));
    }

    public function view($id = null)
    {
        $coach = $this->ClubCoaches->find('translations')
            ->where(['ClubCoaches.id' => $id])
            ->contain(['Users', 'Seasons', 'ClubCoachRoles', 'SeasonPractices'])
            ->firstOrFail();

        $this->set('coach', $coach);
    }

    public function add()
    {
        $coach = $this->ClubCoaches->newEmptyEntity();
        if ($this->request->is('post')) {
            $data = $this->request->getData();
            $coach = $this->ClubCoaches->patchEntity($coach, $data);
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $coach->set('created_by',  $userId, ['guard' => false]);
            $coach->set('modified_by', $userId, ['guard' => false]);

            if ($this->ClubCoaches->save($coach)) {
                $this->applyUserPhoto($data);
                $this->Flash->success(__('The coach has been saved.'));
                return $this->redirect(['action' => 'view', $coach->id]);
            }
            $this->Flash->error(__('The coach could not be saved. Please check the errors below.'));
        }

        $photoUser  = $this->ClubCoaches->Users->newEmptyEntity();
        $users      = $this->ClubCoaches->Users->find('list', keyField: 'id', valueField: 'full_name')
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])->toArray();
        $seasons    = $this->ClubCoaches->Seasons->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['Seasons.start_date' => 'DESC'])->toArray();
        $coachRoles = $this->ClubCoaches->ClubCoachRoles->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')->toArray();

        $this->set(compact('coach', 'photoUser', 'users', 'seasons', 'coachRoles'));
    }

    public function edit($id = null)
    {
        $coach = $this->ClubCoaches->find('translations')
            ->where(['ClubCoaches.id' => $id])
            ->contain(['Users'])
            ->firstOrFail();

        if ($this->request->is(['patch', 'post', 'put'])) {
            $data = $this->request->getData();
            $coach = $this->ClubCoaches->patchEntity($coach, $data);
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $coach->set('modified_by', $userId, ['guard' => false]);

            if ($this->ClubCoaches->save($coach)) {
                $this->applyUserPhoto($data);
                $this->Flash->success(__('The coach has been saved.'));
                return $this->redirect(['action' => 'view', $coach->id]);
            }
            $this->Flash->error(__('The coach could not be saved. Please check the errors below.'));
        }

        $photoUser  = $coach->user ?? $this->ClubCoaches->Users->newEmptyEntity();
        $users      = $this->ClubCoaches->Users->find('list', keyField: 'id', valueField: 'full_name')
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])->toArray();
        $seasons    = $this->ClubCoaches->Seasons->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['Seasons.start_date' => 'DESC'])->toArray();
        $coachRoles = $this->ClubCoaches->ClubCoachRoles->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')->toArray();

        $this->set(compact('coach', 'photoUser', 'users', 'seasons', 'coachRoles'));
    }

    /**
     * Persist an uploaded/removed coach photo onto the selected user's profile
     * (Proffer + PhotoCleanup on UsersTable handle files/thumbnails). Only touches
     * the user when a real upload or explicit removal was submitted, so choosing a
     * user without changing the photo never clobbers their existing profile image.
     *
     * @param array<string,mixed> $data Raw request data (photo, remove_photo, user_id)
     */
    private function applyUserPhoto(array $data): void
    {
        $targetUserId = $data['user_id'] ?? null;
        if (empty($targetUserId)) {
            return;
        }

        $upload      = $data['photo'] ?? null;
        $hasUpload   = $upload instanceof \Psr\Http\Message\UploadedFileInterface
            && $upload->getError() === UPLOAD_ERR_OK;
        $wantsRemove = !empty($data['remove_photo']);
        if (!$hasUpload && !$wantsRemove) {
            return;
        }

        try {
            $users = $this->ClubCoaches->Users;
            $user  = $users->get($targetUserId);
            if ($hasUpload) {
                $user = $users->patchEntity($user, ['photo' => $upload], ['validate' => false]);
            } elseif ($wantsRemove) {
                $user->set('remove_photo', true, ['guard' => false]);
            }
            $user->set('modified_by', $this->request->getAttribute('identity')?->id ?? 0, ['guard' => false]);
            if (!$users->save($user, ['validate' => false, 'checkRules' => false])) {
                $this->Flash->warning(__('The coach was saved, but the photo could not be updated.'));
            }
        } catch (\Throwable $e) {
            $this->log('Coach photo update failed: ' . $e->getMessage(), 'error');
            $this->Flash->warning(__('The coach was saved, but the photo could not be updated.'));
        }
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $coach = $this->ClubCoaches->get($id);
        if ($this->ClubCoaches->delete($coach)) {
            $this->Flash->success(__('The coach has been deleted.'));
        } else {
            $this->Flash->error(__('The coach could not be deleted. Please try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
