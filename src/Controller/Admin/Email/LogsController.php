<?php
declare(strict_types=1);

namespace App\Controller\Admin\Email;

use App\Controller\AppController;

class LogsController extends AppController
{
    public function index(): void
    {
        $query = $this->fetchTable('EmailLogs')->find()
            ->contain(['EmailTemplates', 'SentBy'])
            ->orderBy(['EmailLogs.sent_at' => 'DESC']);

        // Filter by group
        $groupFilter = $this->request->getQuery('group');
        if (!empty($groupFilter)) {
            $query->where(['EmailLogs.recipient_group' => $groupFilter]);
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

        $groups = [
            'season_members'   => __('Season Members'),
            'meet_swimmers'    => __('Meet Swimmers'),
            'meet_volunteers'  => __('Meet Volunteers'),
            'club_executives'  => __('Club Executives'),
            'committee_members'=> __('Committee Members'),
            'individual'       => __('Individual'),
        ];

        $this->set(compact('logs', 'groups', 'groupFilter', 'dateFrom', 'dateTo'));
    }

    public function view(int $id): void
    {
        $log = $this->fetchTable('EmailLogs')
            ->find()
            ->contain(['EmailTemplates', 'SentBy'])
            ->where(['EmailLogs.id' => $id])
            ->firstOrFail();

        $this->set(compact('log'));
    }
}
