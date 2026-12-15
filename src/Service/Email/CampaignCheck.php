<?php
declare(strict_types=1);

namespace App\Service\Email;

use App\Model\Entity\AiSuggestion;
use App\Model\Entity\EmailLog;
use App\Model\Entity\SeasonPractice;
use App\Model\Table\AiSuggestionsTable;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\Task\CampaignEventExtraction;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\I18n\I18n;
use Cake\I18n\Time;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Cake\Routing\Router;
use IntlDateFormatter;
use Locale;

/**
 * The check a group email gets when Send is pressed (Docs/ai-assistance.md, section 5.3).
 *
 * Two readings, side by side. Code always finds the dates the email spells out (CampaignEvents).
 * With a model connected for reading documents, the model also lists the activities the email is
 * about, each value held to the words it came from (Task\CampaignEventExtraction). Code then
 * matches each activity to the calendar: the club events on its date, the meets covering it, the
 * practices it changes, the practices already on the day of an extra one. Nothing is decided here;
 * the panel asks the person.
 *
 * Each activity is recorded as a proposed finding (ai_suggestions) before the email has a log to
 * point at; record() attaches the log and the decisions when the email goes. An email the model
 * found nothing in gets one `nothing_found` row, so the scan of sent campaigns does not read it
 * again.
 */
final class CampaignCheck
{
    use LocatorAwareTrait;

    public const SUBJECT = 'email_logs';

    /** At most this many practices are offered for one change: a longer list is a closure to handle by hand. */
    private const MAX_PRACTICES = 40;

    /**
     * The kinds a person creates from a finding, and so that wait on the follow-up list until
     * someone does or says why not.
     */
    public const TO_CREATE = ['club_event', 'extra_practice'];

    /**
     * What the last call that failed answered, for the scan to report.
     */
    private ?string $lastError = null;

    public function __construct(private readonly ?AiClient $client = null)
    {
    }

    /**
     * @param array<string, array{subject: string, body: string}> $email By locale
     * @return array{dates: list<array<string, mixed>>, ai: string, activities: list<array<string, mixed>>, checkIds: list<int>}
     *   `ai` is `off`, `ok` or `unavailable`
     */
    public function check(array $email, Date $sent, ?string $userId = null): array
    {
        $texts = [];
        foreach ($email as $parts) {
            $texts[] = $parts['subject'];
            $texts[] = $parts['body'];
        }
        $out = [
            'dates' => (new CampaignEvents())->check($texts, $sent),
            'ai' => 'off',
            'activities' => [],
            'checkIds' => [],
        ];

        $client = $this->client ?? AiClient::fromSettings();
        if (!$client->isEnabled('extraction') || CampaignEventExtraction::texts($email) === []) {
            return $out;
        }
        $rows = $this->findings($client, $email, $sent, $userId, null);
        if ($rows === null) {
            $out['ai'] = 'unavailable';

            return $out;
        }
        $out['ai'] = 'ok';
        foreach ($rows as $row) {
            $out['checkIds'][] = (int)$row->id;
            if ($row->status === AiSuggestionsTable::PROPOSED) {
                $out['activities'][] = ['id' => (int)$row->id] + $this->match($row->payload);
            }
        }

        return $out;
    }

    /**
     * Have the model read an email, and record what it found: one proposed finding per activity,
     * or one `nothing_found` row when it found none.
     *
     * @param array<string, array{subject: string, body: string}> $email By locale
     * @param int|null $logId The email's log, when it has gone already (the scan)
     * @return list<\App\Model\Entity\AiSuggestion>|null Null when the model did not answer
     */
    private function findings(AiClient $client, array $email, Date $sent, ?string $userId, ?int $logId): ?array
    {
        try {
            $read = (new CampaignEventExtraction($client))->read($email, $sent, $this->club($sent), $userId);
        } catch (AiUnavailableException | AiRefusedException $e) {
            $this->lastError = mb_substr((string)($e->getPrevious()?->getMessage() ?: $e->getMessage()), 0, 300);

            return null;
        }
        $suggestions = $this->fetchTable('AiSuggestions');
        $base = [
            'task' => CampaignEventExtraction::TASK,
            'subject_source' => self::SUBJECT,
            'subject_id' => $logId,
            'ai_run_id' => $read['runId'],
        ];
        if ($read['activities'] === []) {
            return [$suggestions->saveOrFail($suggestions->newEntity(
                $base + ['payload' => [], 'status' => AiSuggestionsTable::NOTHING_FOUND],
            ))];
        }
        $rows = [];
        foreach ($read['activities'] as $activity) {
            $rows[] = $suggestions->saveOrFail($suggestions->newEntity($base + [
                'kind' => $activity['kind'],
                'payload' => $activity,
                'status' => AiSuggestionsTable::PROPOSED,
            ]));
        }

        return $rows;
    }

    /**
     * Read the sent campaigns nobody has looked at: sent since a day, not linked to an event, and
     * with no finding yet. Each is read once; what it announced, or that it announced nothing, is
     * recorded against its log. The send day is the day "tomorrow" is read against.
     *
     * @return array{read: int, found: int, failed: int, left: int, error: string|null} `left` is how
     *   many more wait; `error` what the last failed call answered
     */
    public function scan(Date $since, int $limit, ?string $userId = null): array
    {
        $out = ['read' => 0, 'found' => 0, 'failed' => 0, 'left' => 0, 'error' => null];
        $this->lastError = null;
        $client = $this->client ?? AiClient::fromSettings();
        if (!$client->isEnabled('extraction')) {
            return $out;
        }
        $logs = $this->unread($since);
        $out['left'] = max(0, count($logs) - $limit);
        foreach (array_slice($logs, 0, $limit) as $log) {
            $sent = new Date($log->sent_at->setTimezone(date_default_timezone_get())->format('Y-m-d'));
            $rows = $this->findings($client, self::emailOf($log), $sent, $userId, $log->id);
            if ($rows === null) {
                $out['failed']++;
                $out['error'] = $this->lastError;
                continue;
            }
            $out['read']++;
            foreach ($rows as $row) {
                if (in_array($row->kind, self::TO_CREATE, true)) {
                    $out['found']++;
                }
            }
        }

        return $out;
    }

    /**
     * Sent campaigns with no linked event and no finding, oldest first.
     *
     * @return list<\App\Model\Entity\EmailLog>
     */
    public function unread(Date $since): array
    {
        $logs = $this->fetchTable('EmailLogs');
        $query = $logs->find()
            ->where([
                'EmailLogs.sent_at >=' => new DateTime($since->format('Y-m-d') . ' 00:00:00'),
                'EmailLogs.status IN' => ['sent', 'partial'],
                'EmailLogs.body_html_sent IS NOT' => null,
                'EmailLogs.body_html_sent !=' => '',
            ])
            ->orderBy(['EmailLogs.sent_at' => 'ASC']);
        $query->where(fn($exp) => $exp
            ->notExists($this->fetchTable('EmailLogClubEvents')->find()
                ->select(['id'])
                ->where(fn($e) => $e->equalFields('EmailLogClubEvents.email_log_id', 'EmailLogs.id')))
            ->notExists($this->fetchTable('AiSuggestions')->find()
                ->select(['id'])
                ->where(['AiSuggestions.task' => CampaignEventExtraction::TASK])
                ->where(fn($e) => $e->equalFields('AiSuggestions.subject_id', 'EmailLogs.id'))));
        $out = [];
        foreach ($query->all() as $log) {
            if ($log instanceof EmailLog && $log->sent_at !== null) {
                $out[] = $log;
            }
        }

        return $out;
    }

    /**
     * A sent email as the check reads it, by language: the body the composer stored, cut back
     * into its languages (CampaignsController::_mergeBodyContent() writes each as a
     * `<div lang="…">`), and the subject, which joins the languages with " | ".
     *
     * @return array<string, array{subject: string, body: string}>
     */
    public static function emailOf(EmailLog $log): array
    {
        $body = (string)$log->body_html_sent;
        $subject = (string)$log->subject;
        $locales = (array)Configure::read('App.configuredLocales', ['en']);
        preg_match_all('~<div lang="([a-z]{2}(?:_[A-Z]{2})?)">(.*?)</div>(?=<hr\b|$)~s', $body, $m, PREG_SET_ORDER);
        $parts = [];
        foreach ($m as $match) {
            $parts[$match[1]] = $match[2];
        }
        if ($parts === []) {
            $parts[(string)reset($locales)] = $body;
        }
        $subjects = explode(' | ', $subject);
        $out = [];
        $i = 0;
        foreach ($parts as $locale => $html) {
            $out[$locale] = [
                'subject' => count($subjects) === count($parts) ? $subjects[$i] : $subject,
                'body' => $html,
            ];
            $i++;
        }

        return $out;
    }

    /**
     * The club events and extra practices emails announced that are still waiting for a decision:
     * not created, not linked, not dismissed for good ("I will create it later" keeps one
     * waiting). Only those from emails that went; a check whose email was never sent announced
     * nothing to anybody.
     *
     * @param \Cake\I18n\Date|null $from Only those dated from this day…
     * @param \Cake\I18n\Date|null $to …to this one (a season)
     * @param list<string> $kinds Only these kinds (TO_CREATE by default)
     * @return list<array<string, mixed>>
     */
    public function outstanding(?Date $from = null, ?Date $to = null, array $kinds = self::TO_CREATE): array
    {
        $rows = $this->outstandingQuery()
            ->where(['AiSuggestions.kind IN' => $kinds])
            ->contain(['EmailLogs'])
            ->orderBy(['AiSuggestions.created' => 'DESC'])
            ->limit(200)
            ->all();
        $out = [];
        foreach ($rows as $row) {
            if (!$row instanceof AiSuggestion) {
                continue;
            }
            $date = $row->payload['date'] ?? null;
            if (($from !== null || $to !== null) && !is_string($date)) {
                continue;
            }
            if ($from !== null && $date < $from->format('Y-m-d') || $to !== null && $date > $to->format('Y-m-d')) {
                continue;
            }
            $log = $row->get('email_log');
            $later = $row->status === AiSuggestionsTable::DISMISSED;
            $out[] = ['id' => $row->id, 'later' => $later] + $this->match($row->payload) + [
                'email' => $log instanceof EmailLog ? [
                    'id' => $log->id,
                    'subject' => (string)$log->subject,
                    'sent' => $log->sent_at?->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE]),
                ] : null,
            ];
        }
        usort($out, fn(array $a, array $b): int => ($a['date'] ?? '9999') <=> ($b['date'] ?? '9999'));

        return $out;
    }

    /** How many announced club events and extra practices wait for a decision: the setup issue's count. */
    public function countOutstanding(): int
    {
        return $this->outstandingQuery()->count();
    }

    /**
     * @return \Cake\ORM\Query\SelectQuery<\App\Model\Entity\AiSuggestion>
     */
    private function outstandingQuery(): SelectQuery
    {
        return $this->fetchTable('AiSuggestions')->find()
            ->where([
                'AiSuggestions.task' => CampaignEventExtraction::TASK,
                'AiSuggestions.kind IN' => self::TO_CREATE,
                'AiSuggestions.subject_id IS NOT' => null,
            ])
            ->where(fn($exp) => $exp->or([
                'AiSuggestions.status' => AiSuggestionsTable::PROPOSED,
                $exp->and(['AiSuggestions.status' => AiSuggestionsTable::DISMISSED, 'AiSuggestions.reason' => 'later']),
            ]));
    }

    /**
     * Decide a finding from the follow-up list: it is this event or practice, or it is dismissed.
     * A finding decided already is left alone, unless it was set aside for later.
     *
     * @return bool Whether it was decided
     */
    public function decideLater(int $suggestionId, array $decision, ?string $userId): bool
    {
        $suggestions = $this->fetchTable('AiSuggestions');
        $row = $this->outstandingQuery()->where(['AiSuggestions.id' => $suggestionId])->first();
        if (!$row instanceof AiSuggestion) {
            return false;
        }
        $row->reason = null;
        $row->status = AiSuggestionsTable::PROPOSED;
        $this->decide($row, $decision, $userId);
        if ($row->status === AiSuggestionsTable::PROPOSED || !$suggestions->save($row)) {
            return false;
        }
        if ($row->status === AiSuggestionsTable::LINKED && $row->subject_id !== null && $row->club_event_id !== null) {
            (new CampaignEvents())->link($row->subject_id, [$row->club_event_id]);
        }

        return true;
    }

    /**
     * An activity as the panel shows it, with what the calendar has for it.
     *
     * @param array<string, mixed> $activity As CampaignEventExtraction::check() returns one
     * @return array<string, mixed>
     */
    public function match(array $activity): array
    {
        $locale = I18n::getLocale();
        $names = (array)$activity['names'];
        $date = is_string($activity['date'] ?? null) ? new Date($activity['date']) : null;
        $endDate = is_string($activity['end_date'] ?? null) ? new Date($activity['end_date']) : null;
        $out = [
            'kind' => $activity['kind'],
            'name' => (string)($names[$locale] ?? reset($names) ?: __('An activity')),
            'date' => $date?->format('Y-m-d'),
            'when' => $this->when($date, $endDate, $activity['start'] ?? null, $activity['end'] ?? null),
            'place' => (string)(((array)$activity['places'])[$locale] ?? reset($activity['places']) ?: ''),
            'quotes' => $activity['quotes'],
            'disagreements' => $this->disagreements((array)$activity['disagreements']),
        ];

        $calendar = new CampaignEvents();
        if ($activity['kind'] === 'club_event') {
            $day = $date?->format('Y-m-d');
            $out['candidates'] = $day !== null ? ($calendar->eventsOn([$day])[$day] ?? []) : [];
        } elseif ($activity['kind'] === 'extra_practice') {
            $out += $this->sameDayPractices($activity, $date);
        } elseif ($activity['kind'] === 'meet') {
            $out['meets'] = $date !== null ? array_map(
                fn(array $m): array => ['id' => $m['id'], 'name' => $m['name'], 'url' => $m['url']],
                $calendar->meetsOn($date, $endDate ?? $date),
            ) : [];
            $out['wizardUrl'] = Router::url(
                ['prefix' => 'Admin/Meet', 'plugin' => false, 'controller' => 'Meets', 'action' => 'wizard'],
            );
        } else {
            $out += $this->practices($activity, $date, $endDate);
        }

        return $out;
    }

    /**
     * Attach a sent campaign's log to the findings of its check, with the decisions taken on them.
     *
     * Only findings of this task, from a check not yet attached and made in the last day, are
     * touched: the ids come from the browser.
     *
     * @param list<int> $checkIds The ids the check returned
     * @param array<mixed> $decisions id => {decision: linked|dismissed, club_event_id?, season_practice_id?, reason?}
     * @return int How many findings were attached
     */
    public function record(int $logId, array $checkIds, array $decisions, ?string $userId): int
    {
        $ids = array_values(array_filter(array_map('intval', $checkIds), fn(int $id): bool => $id > 0));
        if ($ids === []) {
            return 0;
        }
        $suggestions = $this->fetchTable('AiSuggestions');
        $rows = $suggestions->find()
            ->where([
                'AiSuggestions.id IN' => $ids,
                'AiSuggestions.task' => CampaignEventExtraction::TASK,
                'AiSuggestions.subject_source' => self::SUBJECT,
                'AiSuggestions.subject_id IS' => null,
                'AiSuggestions.created >=' => DateTime::now()->subDays(1),
            ])
            ->all();
        $attached = 0;
        foreach ($rows as $row) {
            if (!$row instanceof AiSuggestion) {
                continue;
            }
            $row->subject_id = $logId;
            $decision = (array)($decisions[$row->id] ?? []);
            if ($row->status === AiSuggestionsTable::PROPOSED) {
                $this->decide($row, $decision, $userId);
            }
            if ($suggestions->save($row)) {
                $attached++;
            }
        }

        return $attached;
    }

    /**
     * Record that an event was created from a finding. Called by the event form when it saves.
     */
    public function created(int $suggestionId, int $eventId, ?string $userId): void
    {
        $suggestions = $this->fetchTable('AiSuggestions');
        // The id comes from the event form: only an email's finding is marked, never another
        // task's suggestion, whose subject is not an email log.
        $row = $suggestions->find()
            ->where(['AiSuggestions.id' => $suggestionId, 'AiSuggestions.task' => CampaignEventExtraction::TASK])
            ->first();
        $open = [AiSuggestionsTable::PROPOSED, AiSuggestionsTable::DISMISSED];
        if (!$row instanceof AiSuggestion || !in_array($row->status, $open, true)) {
            return;
        }
        $row->status = AiSuggestionsTable::CREATED;
        $row->club_event_id = $eventId;
        $row->reason = null;
        $row->decided_by = $userId;
        $row->decided_at = DateTime::now();
        // Created after the email went (from the follow-up list): the email announced it.
        if ($suggestions->save($row) && $row->subject_id !== null) {
            (new CampaignEvents())->link($row->subject_id, [$eventId]);
        }
    }

    /**
     * Record that a practice was added from a finding. Called by the practice form when it saves.
     */
    public function createdPractice(int $suggestionId, int $practiceId, ?string $userId): void
    {
        $suggestions = $this->fetchTable('AiSuggestions');
        $row = $suggestions->find()
            ->where([
                'AiSuggestions.id' => $suggestionId,
                'AiSuggestions.task' => CampaignEventExtraction::TASK,
                'AiSuggestions.kind' => 'extra_practice',
            ])
            ->first();
        $open = [AiSuggestionsTable::PROPOSED, AiSuggestionsTable::DISMISSED];
        if (!$row instanceof AiSuggestion || !in_array($row->status, $open, true)) {
            return;
        }
        $row->status = AiSuggestionsTable::CREATED;
        $row->season_practice_id = $practiceId;
        $row->reason = null;
        $row->decided_by = $userId;
        $row->decided_at = DateTime::now();
        $suggestions->save($row);
    }

    /**
     * What the practice form is filled with, from an extra practice an email announced: date,
     * times, season and pool, marked as off the regular schedule, and the quotes.
     *
     * @return array{values: array<string, mixed>, quotes: array<string, list<string>>, place: string, group: string|null}|null
     */
    public function prefillPractice(int $suggestionId): ?array
    {
        $row = $this->fetchTable('AiSuggestions')->find()
            ->where(['AiSuggestions.id' => $suggestionId, 'AiSuggestions.task' => CampaignEventExtraction::TASK])
            ->first();
        if (!$row instanceof AiSuggestion || ($row->payload['kind'] ?? null) !== 'extra_practice') {
            return null;
        }
        $a = $row->payload;
        $values = ['is_not_regular_datetime' => true];
        foreach (['date' => 'date', 'start' => 'start_time', 'end' => 'end_time'] as $from => $to) {
            if (($a[$from] ?? null) !== null) {
                $values[$to] = $a[$from];
            }
        }
        if (is_string($a['date'] ?? null)) {
            $values['season_id'] = $this->fetchTable('Seasons')->find()
                ->select(['id'])
                ->where(['Seasons.start_date <=' => $a['date'], 'Seasons.end_date >=' => $a['date']])
                ->orderBy(['Seasons.start_date' => 'DESC'])
                ->first()?->get('id');
        }
        $places = (array)($a['places'] ?? []);
        $place = (string)($places[I18n::getLocale()] ?? reset($places) ?: '');
        if ($place !== '') {
            // Any place: the practice form offers every one, not only those for club events.
            $values['place_id'] = $this->byName('Places', $place);
        }
        $groupName = $a['practice_group'] ?? null;
        $group = is_string($groupName) ? $this->byName('ClubPracticeGroups', $groupName) : null;
        if ($group !== null) {
            $values['club_practice_groups'] = ['_ids' => [$group]];
        }

        return [
            'values' => array_filter($values, fn($v): bool => $v !== null),
            'quotes' => (array)($a['quotes'] ?? []),
            'place' => $place,
            'group' => is_string($a['practice_group'] ?? null) ? $a['practice_group'] : null,
        ];
    }

    /**
     * What the event form is filled with, from a finding: names and descriptions in every
     * language the email had, date, times, cost, event type and season, and the quotes.
     *
     * @return array{values: array<string, mixed>, quotes: array<string, list<string>>, place: string}|null
     */
    public function prefill(int $suggestionId): ?array
    {
        $row = $this->fetchTable('AiSuggestions')->find()
            ->where(['AiSuggestions.id' => $suggestionId, 'AiSuggestions.task' => CampaignEventExtraction::TASK])
            ->first();
        if (!$row instanceof AiSuggestion || ($row->payload['kind'] ?? null) !== 'club_event') {
            return null;
        }
        $a = $row->payload;
        $values = [];
        foreach ((array)($a['names'] ?? []) as $locale => $name) {
            $values['_translations'][$locale]['name'] = $name;
        }
        foreach ((array)($a['descriptions'] ?? []) as $locale => $text) {
            $values['_translations'][$locale]['description'] = '<p>' . h($text) . '</p>';
        }
        foreach (['date' => 'date', 'start' => 'start_time', 'end' => 'end_time', 'cost' => 'cost'] as $from => $to) {
            if (($a[$from] ?? null) !== null) {
                $values[$to] = $a[$from];
            }
        }
        if (is_string($a['event_type'] ?? null)) {
            $values['club_event_type_id'] = $this->byName('ClubEventTypes', $a['event_type']);
        }
        if (is_string($a['date'] ?? null)) {
            $values['season_id'] = $this->fetchTable('Seasons')->find()
                ->select(['id'])
                ->where(['Seasons.start_date <=' => $a['date'], 'Seasons.end_date >=' => $a['date']])
                ->orderBy(['Seasons.start_date' => 'DESC'])
                ->first()?->get('id');
        }
        $places = (array)($a['places'] ?? []);
        $place = (string)($places[I18n::getLocale()] ?? reset($places) ?: '');
        if ($place !== '') {
            $values['place_id'] = $this->placeNamed($place);
        }

        return [
            'values' => array_filter($values, fn($v): bool => $v !== null),
            'quotes' => (array)($a['quotes'] ?? []),
            'place' => $place,
        ];
    }

    /**
     * @param array<string, mixed> $decision
     */
    private function decide(AiSuggestion $row, array $decision, ?string $userId): void
    {
        $what = $decision['decision'] ?? null;
        $eventId = (int)($decision['club_event_id'] ?? 0);
        $practiceId = (int)($decision['season_practice_id'] ?? 0);
        $practice = $row->kind === 'extra_practice';
        $exists = $practice
            ? $practiceId > 0 && $this->fetchTable('SeasonPractices')->exists(['SeasonPractices.id' => $practiceId])
            : $eventId > 0 && $this->fetchTable('ClubEvents')->exists(['ClubEvents.id' => $eventId]);
        if ($what === 'linked' && $exists && $practice) {
            $row->status = AiSuggestionsTable::LINKED;
            $row->season_practice_id = $practiceId;
        } elseif ($what === 'linked' && $exists) {
            $row->status = AiSuggestionsTable::LINKED;
            $row->club_event_id = $eventId;
        } elseif ($what === 'dismissed' && in_array($decision['reason'] ?? null, AiSuggestionsTable::REASONS, true)) {
            $row->status = AiSuggestionsTable::DISMISSED;
            $row->reason = (string)$decision['reason'];
        } else {
            return;
        }
        $row->decided_by = $userId;
        $row->decided_at = DateTime::now();
    }

    /**
     * The practices already on the day of an extra one, so the person can say it is one of them;
     * `inSchedule` is the one at the very times the email gives, when there is one.
     *
     * @param array<string, mixed> $activity
     * @return array{practices: list<array<string, mixed>>, inSchedule: int|null}
     */
    private function sameDayPractices(array $activity, ?Date $date): array
    {
        $out = ['practices' => [], 'inSchedule' => null];
        if ($date === null) {
            return $out;
        }
        $query = $this->fetchTable('SeasonPractices')->find()
            ->contain(['ClubPracticeGroups' => fn($q) => $q->find('translations')])
            ->where(['SeasonPractices.date' => $date->format('Y-m-d')])
            ->orderBy(['SeasonPractices.start_time' => 'ASC'])
            ->limit(self::MAX_PRACTICES);
        $at = is_string($activity['start'] ?? null) ? $activity['start'] . '-' . ($activity['end'] ?? '') : null;
        foreach ($query->all() as $practice) {
            if (!$practice instanceof SeasonPractice) {
                continue;
            }
            $start = $practice->start_time->format('H:i');
            $end = $practice->end_time->format('H:i');
            $same = $at !== null && ($at === $start . '-' . $end || $at === $start . '-');
            $groups = array_map(fn($g): string => (string)$g->name, $practice->club_practice_groups ?? []);
            $out['practices'][] = [
                'id' => $practice->id,
                'name' => $this->times($start, $end) . ($groups !== [] ? ' · ' . implode(', ', $groups) : ''),
                'time' => '',
                'cancelled' => (bool)$practice->is_cancelled,
                'url' => Router::url([
                    'prefix' => 'Admin/Season', 'plugin' => false,
                    'controller' => 'Practices', 'action' => 'view', $practice->id,
                ]),
            ];
            if ($same && $out['inSchedule'] === null && !$practice->is_cancelled) {
                $out['inSchedule'] = $practice->id;
            }
        }

        return $out;
    }

    /**
     * The practices a change names, narrowed to a practice group when the email names one.
     *
     * @param array<string, mixed> $activity
     * @return array{change: string|null, newTimes: string|null, practices: list<array<string, mixed>>, unmatched: string|null}
     */
    private function practices(array $activity, ?Date $date, ?Date $endDate): array
    {
        $change = $activity['change'] ?? null;
        $start = $activity['start'] ?? null;
        $end = $activity['end'] ?? null;
        $retime = $change === 'time' && is_string($start) && is_string($end);
        $out = [
            'change' => $change,
            'newTimes' => $retime ? $this->times($start, $end) : null,
            'practices' => [],
            'unmatched' => null,
        ];
        if ($date === null) {
            return $out;
        }
        $query = $this->fetchTable('SeasonPractices')->find()
            ->contain(['ClubPracticeGroups' => fn($q) => $q->find('translations')])
            ->where([
                'SeasonPractices.date >=' => $date->format('Y-m-d'),
                'SeasonPractices.date <=' => ($endDate ?? $date)->format('Y-m-d'),
            ])
            ->orderBy(['SeasonPractices.date' => 'ASC', 'SeasonPractices.start_time' => 'ASC'])
            ->limit(self::MAX_PRACTICES * 4);
        $groupName = is_string($activity['practice_group'] ?? null) ? $activity['practice_group'] : null;
        foreach ($query->all() as $practice) {
            if (!$practice instanceof SeasonPractice) {
                continue;
            }
            $groups = [];
            $matches = $groupName === null;
            foreach ($practice->club_practice_groups ?? [] as $group) {
                $groups[] = (string)$group->name;
                $matches = $matches || $this->namedAs($group, $groupName);
            }
            if (!$matches) {
                continue;
            }
            $at = $practice->start_time->format('H:i') . '-' . $practice->end_time->format('H:i');
            $out['practices'][] = [
                'id' => $practice->id,
                'label' => $practice->date->i18nFormat(IntlDateFormatter::FULL) . ' · '
                    . $this->times($practice->start_time->format('H:i'), $practice->end_time->format('H:i')),
                'groups' => implode(', ', $groups),
                'cancelled' => (bool)$practice->is_cancelled,
                'atNewTimes' => $retime && $at === $start . '-' . $end,
            ];
            if (count($out['practices']) >= self::MAX_PRACTICES) {
                break;
            }
        }
        if ($out['practices'] === []) {
            $day = $date->i18nFormat(IntlDateFormatter::FULL);
            $out['unmatched'] = $endDate !== null
                ? __(
                    'There is no practice from {0} to {1} to change.',
                    $day,
                    $endDate->i18nFormat(IntlDateFormatter::FULL),
                )
                : __('There is no practice on {0} to change.', $day);
        }

        return $out;
    }

    /**
     * The club's names the model may refer to: event types, meets around the send day, the season,
     * practice groups. Names only.
     *
     * @return array{event_types: list<string>, meets: list<string>, season: string|null, practice_groups: list<string>}
     */
    private function club(Date $sent): array
    {
        $names = fn(string $table): array => array_values(array_filter(array_map(
            fn($e): string => (string)$e->get('name'),
            $this->fetchTable($table)->find()->all()->toList(),
        )));
        $meets = [];
        foreach ((new CampaignEvents())->meetsOn($sent->subDays(7), $sent->addDays(366)) as $m) {
            $meets[] = $m['from'] === $m['to']
                ? "{$m['name']} ({$m['from']})"
                : "{$m['name']} ({$m['from']} to {$m['to']})";
        }
        $season = $this->fetchTable('Seasons')->find()
            ->where(['Seasons.start_date <=' => $sent, 'Seasons.end_date >=' => $sent])
            ->first();

        return [
            'event_types' => $names('ClubEventTypes'),
            'meets' => array_slice($meets, 0, 40),
            'season' => $season !== null
                ? sprintf(
                    '%s (%s to %s)',
                    $season->get('name'),
                    $season->get('start_date')?->format('Y-m-d'),
                    $season->get('end_date')?->format('Y-m-d'),
                )
                : null,
            'practice_groups' => $names('ClubPracticeGroups'),
        ];
    }

    /** The id of the row whose name, in any language, is this one; case is ignored. */
    private function byName(string $table, string $name): ?int
    {
        foreach ($this->fetchTable($table)->find('translations')->all() as $row) {
            if ($this->namedAs($row, $name)) {
                return (int)$row->get('id');
            }
        }

        return null;
    }

    /** A place for club events whose name, in any language, is the one written; else none. */
    private function placeNamed(string $written): ?int
    {
        $places = $this->fetchTable('Places')->find('translations')
            ->where(['Places.is_used_for_club_events' => true])
            ->all();
        foreach ($places as $place) {
            if ($this->namedAs($place, $written)) {
                return (int)$place->get('id');
            }
        }

        return null;
    }

    /**
     * Whether an entity's name, in any language, is the one given, or contains it, or is
     * contained in it ("the Juniors" and "Juniors").
     */
    private function namedAs(EntityInterface $entity, string $name): bool
    {
        $norm = fn(string $s): string => mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $s)));
        $wanted = $norm($name);
        if (mb_strlen($wanted) < 3) {
            return false;
        }
        $candidates = [(string)$entity->get('name')];
        foreach ((array)$entity->get('_translations') as $translation) {
            $candidates[] = (string)$translation->get('name');
        }
        foreach ($candidates as $candidate) {
            $have = $norm($candidate);
            $overlaps = str_contains($have, $wanted) || str_contains($wanted, $have);
            if (mb_strlen($have) >= 3 && $overlaps) {
                return true;
            }
        }

        return false;
    }

    private function when(?Date $date, ?Date $endDate, mixed $start, mixed $end): string
    {
        if ($date === null) {
            return '';
        }
        $day = $date->i18nFormat(IntlDateFormatter::FULL);
        if ($endDate !== null) {
            return __('{0} to {1}', $day, $endDate->i18nFormat(IntlDateFormatter::FULL));
        }
        if (is_string($start)) {
            return $day . ' · ' . (is_string($end) ? $this->times($start, $end) : $this->times($start, null));
        }

        return $day;
    }

    /** HH:MM times in the reader's format. */
    private function times(string $start, ?string $end): string
    {
        $format = fn(string $t): string => (new Time($t))->i18nFormat(IntlDateFormatter::SHORT);

        return $end === null ? $format($start) : __('{0} to {1}', $format($start), $format($end));
    }

    /**
     * Where the languages give different values, in words.
     *
     * @param array<string, array<string, string>> $disagreements field => locale => value
     * @return list<string>
     */
    private function disagreements(array $disagreements): array
    {
        $out = [];
        foreach ($disagreements as $field => $byLocale) {
            $parts = [];
            foreach ($byLocale as $locale => $value) {
                $shown = in_array($field, ['date', 'end_date'], true)
                    ? (new Date($value))->i18nFormat(IntlDateFormatter::LONG)
                    : $this->times($value, null);
                $parts[] = __('{0}: {1}', Locale::getDisplayLanguage($locale, I18n::getLocale()), $shown);
            }
            $out[] = __('The languages disagree: {0}', implode(' · ', $parts));
        }

        return $out;
    }
}
