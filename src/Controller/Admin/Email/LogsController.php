<?php
declare(strict_types=1);

namespace App\Controller\Admin\Email;

use App\Controller\AppController;
use App\Service\Email\CampaignEvents;
use App\Service\Email\RecipientGroups;

class LogsController extends AppController
{
    public function index(): void
    {
        $query = $this->fetchTable('EmailLogs')->find()
            ->contain(['EmailTemplates', 'SentBy'])
            ->orderBy(['EmailLogs.sent_at' => 'DESC']);

        // Filter by group. A send can name several, stored comma-joined, so match it as one of a set.
        $groupFilter = $this->request->getQuery('group');
        if (!empty($groupFilter)) {
            $query->where(fn($exp, $q) => $exp->gt(
                $q->func()->FIND_IN_SET([(string)$groupFilter, 'EmailLogs.recipient_group' => 'identifier']),
                0,
                'integer',
            ));
        }

        // Filter by date range
        $dateFrom = $this->request->getQuery('date_from');
        $dateTo   = $this->request->getQuery('date_to');
        if (!empty($dateFrom)) {
            $query->where(['EmailLogs.sent_at >=' => $dateFrom . ' 00:00:00']);
        }
        if (!empty($dateTo)) {
            $query->where(['EmailLogs.sent_at <=' => $dateTo . ' 23:59:59']);
        }

        $logs = $this->paginate($query, ['limit' => 25]);

        $groups = RecipientGroups::labels() + ['individual' => __('Individual')];

        $this->set(compact('logs', 'groups', 'groupFilter', 'dateFrom', 'dateTo'));
    }

    public function view(int $id): void
    {
        $log = $this->fetchTable('EmailLogs')
            ->find()
            ->contain(['EmailTemplates', 'SentBy'])
            ->where(['EmailLogs.id' => $id])
            ->firstOrFail();

        $announced = (new CampaignEvents())->announced($id);

        $this->set(compact('log', 'announced'));
    }
}
