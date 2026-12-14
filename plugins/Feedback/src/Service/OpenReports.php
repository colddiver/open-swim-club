<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\ORM\Locator\LocatorAwareTrait;
use Feedback\Model\Table\FeedbackReportsTable;

/**
 * The reports still open that the host filed itself, read by the host.
 *
 * A host reaches the plugin through its services, never its tables; this is how it reads back what
 * it filed through {@see SystemReport}, for instance to tell somebody how many payment problems
 * are waiting. The caller decides who may know: {@see Access::canTriage()} is the plugin's own
 * answer, and the one to use unless the host has a narrower one.
 */
final class OpenReports
{
    use LocatorAwareTrait;

    /** At most this many reports are listed; the count is still the whole. */
    public const LIMIT = 20;

    /**
     * The open reports of one system class, most recently seen first.
     *
     * @param string $class One of `Classifier::SYSTEM`, as it was filed
     * @return array{count: int, reports: list<array<string, mixed>>} Each report: id, title,
     *   status, occurrences, last_seen (ISO 8601) and url (its triage page)
     */
    public function ofClass(string $class, int $limit = self::LIMIT): array
    {
        $query = $this->fetchTable('Feedback.FeedbackReports')->find()
            ->where([
                'FeedbackReports.source' => 'auto',
                'FeedbackReports.auto_class' => $class,
                'FeedbackReports.status NOT IN' => FeedbackReportsTable::CLOSED_STATUSES,
            ]);
        $count = (clone $query)->count();
        $reports = [];
        $rows = $query
            ->select(['id', 'title', 'status', 'occurrence_count', 'last_seen_at'])
            ->orderBy(['FeedbackReports.last_seen_at' => 'DESC', 'FeedbackReports.id' => 'DESC'])
            ->limit(max(1, min($limit, self::LIMIT)))
            ->all();
        foreach ($rows as $row) {
            $reports[] = [
                'id' => (int)$row->get('id'),
                'title' => (string)$row->get('title'),
                'status' => (string)$row->get('status'),
                'occurrences' => (int)$row->get('occurrence_count'),
                // With its offset: whichever zone the host reads instants in, this says which.
                'last_seen' => $row->get('last_seen_at')?->format(DATE_ATOM),
                'url' => '/feedback/triage/view/' . (int)$row->get('id'),
            ];
        }

        return ['count' => $count, 'reports' => $reports];
    }
}
