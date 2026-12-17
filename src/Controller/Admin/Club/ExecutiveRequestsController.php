<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Service\ExecutiveChanges;
use Cake\Http\Response;
use Cake\ORM\Exception\PersistenceFailedException;

/**
 * Who executives asked to have on the committee, or off it, for a superuser to decide.
 *
 * Deciding is a superuser's by config/permissions.php; taking a request back is any executive's.
 */
class ExecutiveRequestsController extends AppController
{
    public function index(): void
    {
        $requests = $this->fetchTable('ClubExecutiveRequests');
        $this->set('waiting', $requests->find('waiting')->all());
        $this->set('decided', $requests->find()
            ->where(['ClubExecutiveRequests.waiting IS' => null])
            ->contain(['Users', 'ClubExecutiveRoles', 'CreatedBy', 'Seasons' => ['finder' => 'translations']])
            ->orderBy(['ClubExecutiveRequests.decided_at' => 'DESC', 'ClubExecutiveRequests.id' => 'DESC'])
            ->limit(25)
            ->all());
    }

    /**
     * Do what one of them asks, or all that are ticked.
     */
    public function approve(): Response
    {
        return $this->_decide(
            fn(ExecutiveChanges $changes, int $id): bool => $changes->approve($id),
            fn(int $n): string => __n('{0} request approved.', '{0} requests approved.', $n, $n),
        );
    }

    public function refuse(): Response
    {
        return $this->_decide(
            fn(ExecutiveChanges $changes, int $id): bool => $changes->refuse($id),
            fn(int $n): string => __n('{0} request refused.', '{0} requests refused.', $n, $n),
        );
    }

    public function withdraw(): Response
    {
        return $this->_decide(
            fn(ExecutiveChanges $changes, int $id): bool => $changes->withdraw($id),
            fn(int $n): string => __n('{0} request withdrawn.', '{0} requests withdrawn.', $n, $n),
        );
    }

    /**
     * @param callable(\App\Service\ExecutiveChanges, int): bool $decide
     * @param callable(int): string $done
     */
    private function _decide(callable $decide, callable $done): Response
    {
        $this->request->allowMethod(['post']);
        $changes = new ExecutiveChanges($this->request->getAttribute('identity'));
        $count = 0;
        foreach (array_unique(array_map(intval(...), (array)$this->request->getData('ids'))) as $id) {
            try {
                $count += $decide($changes, $id) ? 1 : 0;
            } catch (PersistenceFailedException $e) {
                $this->Flash->error($this->_formatEntityErrors($e->getEntity()->getErrors()));
            }
        }
        $count > 0
            ? $this->Flash->success($done($count))
            : $this->Flash->warning(__('Nothing was changed: that was decided already, or nothing was chosen.'));

        $season = (int)$this->request->getData('season_id');

        return $this->redirect($season > 0
            ? "/admin/season/season-manager/roles/$season#executives"
            : ['action' => 'index']);
    }
}
