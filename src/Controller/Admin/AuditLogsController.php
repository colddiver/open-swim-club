<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Service\AuditSourceLabels;
use Cake\Http\Exception\BadRequestException;
use Cake\I18n\DateTime;

/**
 * Admin › Site › Change History: who changed what, and when.
 *
 * Read-only. Everything here was written by {@see \App\Service\AuditTrail} as people used the
 * site; this screen only asks questions of it. Open to everyone with admin access, which is the
 * committee and the administrators -- the people whose changes it mostly records.
 */
class AuditLogsController extends AppController
{
    private const PAGE_SIZE = 50;

    /** The windows offered, in days. */
    private const WINDOWS = [1, 7, 30, 90, 365];

    /**
     * Recent changes, with the filters an administrator actually reaches for: how far back,
     * which table, which person, which kind of change, and one record by its key.
     */
    public function index(): void
    {
        $days = (int)$this->request->getQuery('days', 7);
        if (!in_array($days, self::WINDOWS, true)) {
            $days = 7;
        }
        $source = trim((string)$this->request->getQuery('source'));
        $userId = trim((string)$this->request->getQuery('user'));
        $type = trim((string)$this->request->getQuery('type'));
        $key = trim((string)$this->request->getQuery('key'));
        $page = max(1, (int)$this->request->getQuery('page', 1));

        $AuditLogs = $this->fetchTable('AuditLogs');
        $since = ['AuditLogs.created >=' => DateTime::now()->subDays($days)];

        $conditions = $since;
        if ($source !== '') {
            $conditions['AuditLogs.source'] = $source;
        }
        if ($userId !== '') {
            $conditions['AuditLogs.user_id'] = $userId;
        }
        if (in_array($type, ['create', 'update', 'delete'], true)) {
            $conditions['AuditLogs.type'] = $type;
        } else {
            $type = '';
        }
        if ($key !== '') {
            $conditions['AuditLogs.primary_key'] = $key;
        }

        $total = $AuditLogs->find()->where($conditions)->count();
        $entries = $AuditLogs->find()
            ->where($conditions)
            ->orderBy(['AuditLogs.created' => 'DESC', 'AuditLogs.id' => 'DESC'])
            ->limit(self::PAGE_SIZE)
            ->offset(($page - 1) * self::PAGE_SIZE)
            ->all();

        // The summary cards describe the window, not the page and not the filters: they are
        // the answer to "how busy has the site been", which the filters then narrow.
        $byType = ['create' => 0, 'update' => 0, 'delete' => 0];
        $typeRows = $AuditLogs->unhydratedFind()
            ->select(['type', 'n' => $AuditLogs->find()->func()->count('*')])
            ->where($since)
            ->groupBy('type');
        foreach ($typeRows as $row) {
            $byType[$row['type']] = (int)$row['n'];
        }

        // The choices offered are the ones the window holds, so a filter never leads to an
        // empty page: a table nobody touched this month is not in the list this month.
        $people = $AuditLogs->unhydratedFind()
            ->select(['user_id', 'user_name'])
            ->where($since + ['AuditLogs.user_id IS NOT' => null])
            ->distinct()
            ->orderBy(['user_name' => 'ASC'])
            ->all()
            ->combine('user_id', 'user_name')
            ->toArray();
        $sources = $AuditLogs->unhydratedFind()
            ->select(['source'])
            ->where($since)
            ->distinct()
            ->all()
            ->extract('source')
            ->toList();
        $sourceOptions = [];
        foreach ($sources as $name) {
            $sourceOptions[$name] = AuditSourceLabels::of($name);
        }
        asort($sourceOptions);

        $this->set(compact('entries', 'total', 'page', 'days', 'source', 'userId', 'type', 'key'));
        $this->set([
            'pageSize' => self::PAGE_SIZE,
            'windows' => self::WINDOWS,
            'byType' => $byType,
            'people' => $people,
            'sourceOptions' => $sourceOptions,
        ]);
    }

    /**
     * Everything that ever happened to one record.
     */
    public function record(string $source, string $id): void
    {
        if (!preg_match('/^[a-z0-9_]{1,255}$/', $source) || !preg_match('/^[A-Za-z0-9-]{1,36}$/', $id)) {
            throw new BadRequestException();
        }

        $entries = $this->fetchTable('AuditLogs')
            ->find('forRecord', source: $source, id: $id)
            ->limit(500)
            ->all();

        $this->set(compact('entries', 'source', 'id'));
        $this->set('label', AuditSourceLabels::of($source));
    }
}
