<?php
declare(strict_types=1);

namespace App\Controller\Admin\Email;

use App\Controller\AppController;
use App\Service\Email\CampaignEvents;
use App\Service\Email\RecipientGroups;
use Cake\I18n\DateTime;
use Cake\Validation\Validation;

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
        $dateFrom = self::day($this->request->getQuery('date_from'));
        $dateTo   = self::day($this->request->getQuery('date_to'));
        // Days are the club's and the column is UTC: a DateTime is converted as it is bound, text is not.
        if ($dateFrom !== null) {
            $query->where(['EmailLogs.sent_at >=' => new DateTime($dateFrom . ' 00:00:00')]);
        }
        if ($dateTo !== null) {
            $query->where(['EmailLogs.sent_at <' => (new DateTime($dateTo . ' 00:00:00'))->addDays(1)]);
        }

        $logs = $this->paginate($query, ['limit' => 25]);

        $groups = RecipientGroups::labels() + ['individual' => __('Individual')];

        $this->set(compact('logs', 'groups', 'groupFilter', 'dateFrom', 'dateTo'));
    }

    /** A day typed in the filter, or null when it is not one. */
    private static function day(mixed $typed): ?string
    {
        return is_string($typed) && Validation::date($typed) ? $typed : null;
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
