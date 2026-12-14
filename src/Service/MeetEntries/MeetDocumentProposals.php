<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use Cake\I18n\Date;
use Cake\I18n\I18n;
use Cake\ORM\Locator\LocatorAwareTrait;
use IntlDateFormatter;

/**
 * What a meet document proposes for each wizard step (Docs/ai-assistance.md, section 6.2).
 *
 * The reading (MeetDocumentExtraction::check()) is kept with the wizard as `MeetWizard.ai`; each
 * step asks this class what it proposes *given the steps before it*, since the document's
 * sessions are numbered and the wizard's are indexed, its events become step 3's swim events,
 * and its limits name events that must be in the meet. Records are matched here, in code: the
 * venue by the club's places, events by stroke, distance and gender, limits to event numbers.
 *
 * The events file wins: step 1 compares on the page, and a limit the file already set is not
 * proposed again (a different count is a disagreement, shown).
 */
final class MeetDocumentProposals
{
    use LocatorAwareTrait;

    /** The steps a document can propose for, after step 1 (which is filled on the page). */
    public const STEPS = [2, 3, 4, 7];

    private const STROKE_CODE = [
        'free' => 'FR', 'back' => 'BK', 'breast' => 'BR', 'fly' => 'FL', 'im' => 'IM',
        'free_relay' => 'FR', 'medley_relay' => 'MR',
    ];
    private const GENDER = ['male' => 1, 'female' => 2, 'mixed' => 3];
    private const FEE_TYPE = [
        'event' => 'per_event', 'relay' => 'per_relay', 'session' => 'per_session', 'late' => 'late',
    ];

    /**
     * @param array<string, mixed> $doc MeetDocumentExtraction::check()
     */
    public function __construct(private readonly array $doc)
    {
    }

    /**
     * Step 1's field values, by the form's field names, with the words each came from.
     *
     * @param list<string> $locales
     * @return array{fields: array<string, string>, quotes: array<string, string>, notes: list<string>}
     */
    public function step1(array $locales): array
    {
        $m = (array)$this->doc['meet'];
        $q = (array)($m['quotes'] ?? []);
        $fields = [];
        $quotes = [];
        $set = function (string $field, ?string $value, ?string $quote) use (&$fields, &$quotes): void {
            if ($value !== null && $value !== '') {
                $fields[$field] = $value;
                if ($quote !== null) {
                    $quotes[$field] = $quote;
                }
            }
        };
        foreach ($locales as $locale) {
            $set("_translations[{$locale}][name]", $m['name'] ?? null, $q['name_quote'] ?? null);
        }
        $firstStart = null;
        foreach ($this->doc['sessions'] as $session) {
            if ($session['date'] === ($m['start_date'] ?? null) && $session['start'] !== null) {
                $firstStart ??= $session['warm_up'] ?? $session['start'];
            }
        }
        if (isset($m['start_date'])) {
            $set('start_datetime', $m['start_date'] . 'T' . ($firstStart ?? '08:00'), $q['dates_quote'] ?? null);
            $set('end_datetime', $m['end_date'] . 'T18:00', $q['dates_quote'] ?? null);
        }
        $deadlines = ['entry_deadline' => 'registration_deadline', 'change_deadline' => 'registration_change_deadline'];
        foreach ($deadlines as $from => $to) {
            if (isset($m[$from])) {
                $set($to, $m[$from] . 'T23:59', $q[$from . '_quote'] ?? null);
            }
        }
        if (isset($m['course'])) {
            $set('swim_course_id', $this->courseId($m['course']), $q['course_quote'] ?? null);
        }
        if (isset($m['age_up_date'])) {
            $ageUp = $m['age_up_date'];
            $rule = match (true) {
                $ageUp === ($m['start_date'] ?? null) => 'age_on_start_date',
                str_ends_with($ageUp, '-12-31') => 'age_on_dec31',
                default => 'age_on_specific_date',
            };
            $set('age_rule', $rule, $q['age_up_quote'] ?? null);
            if ($rule === 'age_on_specific_date') {
                $set('age_rule_date', $ageUp, $q['age_up_quote'] ?? null);
            }
        }
        $set('manager_name', $m['manager_name'] ?? null, $q['manager_quote'] ?? null);
        $set('manager_email', $m['manager_email'] ?? null, $q['manager_quote'] ?? null);

        $notes = [];
        $venue = (array)$this->doc['venue'];
        if (($venue['name'] ?? '') !== '') {
            $placeId = (new MeetDetailsFromFile())->placeId($venue['name']);
            if ($placeId !== null) {
                $set('place_id', (string)$placeId, $venue['quote']);
            } else {
                $notes[] = __(
                    'The document’s pool, {0} ({1}), is not one of the club’s places yet. Choose it, or add it with +.',
                    $venue['name'],
                    $venue['address'] !== '' ? $venue['address'] : '—',
                );
            }
        }
        foreach ($this->doc['fees'] as $fee) {
            if ($fee['per'] === 'swimmer') {
                $set('base_swimmer_fee', number_format($fee['amount'], 2, '.', ''), $fee['quote']);
                break;
            }
        }

        return ['fields' => $fields, 'quotes' => $quotes, 'notes' => $notes];
    }

    /**
     * What the document proposes for a later step, given the wizard so far: the rows it would add,
     * each with its quote, and what it cannot propose, in sentences.
     *
     * @param array<string, mixed> $wizardData
     * @return array{items: list<array{text: string, quote: string}>, warnings: list<string>}
     */
    public function panel(int $step, array $wizardData): array
    {
        $items = [];
        $warnings = [];
        if ($step === 2) {
            foreach ($this->sessionsToAdd($wizardData) as $i => $row) {
                $items[] = [
                    'text' => $this->sessionLabel($row, $i),
                    'quote' => $row['_quote'],
                ];
            }
        } elseif ($step === 3) {
            $events = $this->events($wizardData);
            foreach ($events['assignments'] as $a) {
                $items[] = ['text' => $a['_label'], 'quote' => $a['_quote']];
            }
            $warnings = $events['warnings'];
        } elseif ($step === 4) {
            $rules = $this->rules($wizardData);
            $sessions = (array)($wizardData['step2']['sessions'] ?? []);
            foreach ($rules['rules'] as $rule) {
                $text = $rule['description'];
                if ($rule['scope'] === 'session') {
                    // A per-day limit becomes one rule per session; say which each is.
                    $names = (array)($sessions[$rule['session_idx']]['_translations'] ?? []);
                    $name = trim((string)($names[I18n::getLocale()]['name'] ?? reset($names)['name'] ?? ''));
                    $text .= ' — ' . ($name !== '' ? $name : __('Session {0}', (int)$rule['session_idx'] + 1));
                }
                $items[] = ['text' => $text, 'quote' => $rule['_quote']];
            }
            $warnings = $rules['warnings'];
        } elseif ($step === 7) {
            $fees = $this->fees($wizardData);
            foreach ($fees['fees'] as $fee) {
                $text = $fee['label'] . ' — ' . number_format((float)$fee['amount'], 2);
                $items[] = ['text' => $text, 'quote' => $fee['_quote']];
            }
            $warnings = $fees['warnings'];
        }

        return ['items' => $items, 'warnings' => $warnings];
    }

    /**
     * The wizard with a step's proposals merged into it: rows added beside what is there, never
     * replacing it. The person reviews them on the step and saves with Next, as always.
     *
     * @param array<string, mixed> $wizardData
     * @return array<string, mixed>
     */
    public function apply(int $step, array $wizardData): array
    {
        $strip = fn(array $row): array => array_filter(
            $row,
            fn(string $key): bool => !str_starts_with($key, '_') || $key === '_translations',
            ARRAY_FILTER_USE_KEY,
        );
        if ($step === 2) {
            // The page starts with one blank session; posted untouched, it is not one of the meet's.
            $sessions = array_values(array_filter(
                (array)($wizardData['step2']['sessions'] ?? []),
                fn(array $row): bool => !self::blankSession($row),
            ));
            foreach ($this->sessionsToAdd($wizardData) as $row) {
                $sessions[] = $strip($row);
            }
            $wizardData['step2']['sessions'] = $sessions;
        } elseif ($step === 3) {
            $assignments = (array)($wizardData['step3']['assignments'] ?? []);
            foreach ($this->events($wizardData)['assignments'] as $key => $a) {
                $assignments[$key] = $strip($a);
            }
            $wizardData['step3']['assignments'] = $assignments;
        } elseif ($step === 4) {
            $rules = array_values((array)($wizardData['step4']['rules'] ?? []));
            foreach ($this->rules($wizardData)['rules'] as $rule) {
                $rules[] = $strip($rule);
            }
            $wizardData['step4']['rules'] = $rules;
        } elseif ($step === 7) {
            $fees = array_values((array)($wizardData['step7']['fees'] ?? []));
            foreach ($this->fees($wizardData)['fees'] as $fee) {
                $fees[] = $strip($fee);
            }
            $wizardData['step7']['fees'] = $fees;
        }

        return $wizardData;
    }

    /**
     * The document's sessions the wizard does not have yet (same day and start), as step 2 rows.
     *
     * @param array<string, mixed> $wizardData
     * @return list<array<string, mixed>>
     */
    private function sessionsToAdd(array $wizardData): array
    {
        $have = [];
        foreach ((array)($wizardData['step2']['sessions'] ?? []) as $s) {
            $have[($s['date'] ?? '') . ' ' . ($s['start_time'] ?? '')] = true;
        }
        $s1 = (array)($wizardData['step1'] ?? []);
        $locales = array_keys((array)($s1['_translations'] ?? [])) ?: [I18n::getLocale()];
        $rows = [];
        foreach ($this->doc['sessions'] as $session) {
            if ($session['date'] === null || isset($have[$session['date'] . ' ' . ($session['start'] ?? '')])) {
                continue;
            }
            $names = [];
            foreach ($locales as $locale) {
                $name = self::inLocale($locale, fn(): string => __('Session {0}', $session['number']));
                $names[$locale] = ['name' => $name];
            }
            $rows[] = [
                '_translations' => $names,
                'date' => $session['date'],
                'start_time' => $session['start'] ?? '',
                'end_time' => '',
                'warm_up_start_time' => $session['warm_up'] ?? '',
                'warm_up_end_time' => $session['warm_up'] !== null ? ($session['start'] ?? '') : '',
                'place_id' => (string)($s1['place_id'] ?? ''),
                'swim_course_id' => (string)($s1['swim_course_id'] ?? ''),
                'lanes' => '',
                '_quote' => $session['quote'],
            ];
        }

        return $rows;
    }

    /**
     * The document's events as step 3 assignments, keyed as step 3 keys them, and what cannot be.
     *
     * @param array<string, mixed> $wizardData
     * @return array{assignments: array<string, array<string, mixed>>, warnings: list<string>}
     */
    private function events(array $wizardData): array
    {
        $out = ['assignments' => [], 'warnings' => []];
        if ($this->doc['events'] === []) {
            return $out;
        }
        $sessionOf = $this->sessionIndexes($wizardData);
        $wizardSessions = array_keys((array)($wizardData['step2']['sessions'] ?? []));
        $have = (array)($wizardData['step3']['assignments'] ?? []);
        $unmatched = [];
        $noSession = [];
        $collapsed = [];
        foreach ($this->doc['events'] as $event) {
            $si = $sessionOf['byEvent'][$event['number']] ?? (count($wizardSessions) === 1 ? $wizardSessions[0] : null);
            if ($si === null) {
                $noSession[] = $event['number'];
                continue;
            }
            $swimEventId = $this->swimEventId($event);
            if ($swimEventId === null) {
                $unmatched[] = __('Event {0}: {1}', $event['number'], $this->eventLabel($event));
                continue;
            }
            $key = $si . '_' . $swimEventId;
            if (isset($have[$key])) {
                continue;
            }
            if (isset($out['assignments'][$key])) {
                $collapsed[] = $event['number'];
                continue;
            }
            $out['assignments'][$key] = [
                'session_index' => (string)$si,
                'swim_event_id' => (string)$swimEventId,
                'event_number' => (string)$event['number'],
                'sort_order' => (string)$event['number'],
                'is_open' => $event['ages'] === null || preg_match('/open/i', $event['ages']) === 1 ? '1' : '',
                '_label' => __('Event {0}: {1}', $event['number'], $this->eventLabel($event)),
                '_quote' => $event['quote'],
            ];
        }
        if ($unmatched !== []) {
            $out['warnings'][] = __(
                'Not among the club’s swim events, so not proposed; add them with the picker: {0}',
                implode('; ', $unmatched),
            );
        }
        if ($noSession !== []) {
            $out['warnings'][] = __(
                'The document does not say which session these events are in, so they are not proposed: {0}',
                implode(', ', $noSession),
            );
        }
        if ($collapsed !== []) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $out['warnings'][] = __('These events are the same stroke, distance and gender as another in their session, for other ages; this step keeps one of each, so they are left out: {0}', implode(', ', $collapsed));
        }

        return $out;
    }

    /**
     * The document's limits as step 4 rules, and those that cannot be.
     *
     * @param array<string, mixed> $wizardData
     * @return array{rules: list<array<string, mixed>>, warnings: list<string>}
     */
    private function rules(array $wizardData): array
    {
        $out = ['rules' => [], 'warnings' => []];
        $sessionOf = $this->sessionIndexes($wizardData);
        // A limit names the document's numbers. Step 3 numbers events itself, so they are found
        // through the swim event each number was matched to, and must be on step 3.
        $inMeet = [];
        foreach ((array)($wizardData['step3']['assignments'] ?? []) as $a) {
            $inMeet[(int)($a['swim_event_id'] ?? 0)] = true;
        }
        $eventIds = [];
        foreach ($this->doc['events'] as $event) {
            $id = $this->swimEventId($event);
            if ($id !== null && isset($inMeet[$id])) {
                $eventIds[$event['number']] = $id;
            }
        }
        $existing = (array)($wizardData['step4']['rules'] ?? []);
        foreach ($this->doc['limits'] as $limit) {
            $items = [];
            $missing = [];
            foreach ($limit['events'] as $number) {
                if (!empty($eventIds[$number])) {
                    $items[] = ['item_type' => 'session_event', 'item_id' => $eventIds[$number]];
                } else {
                    $missing[] = $number;
                }
            }
            if ($missing !== []) {
                $out['warnings'][] = __(
                    '“{0}” names events not in this meet ({1}), so it is not proposed.',
                    $limit['quote'],
                    implode(', ', $missing),
                );
                continue;
            }
            $scopes = $this->scopes($limit, $sessionOf, $wizardData);
            if ($scopes === null) {
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                $out['warnings'][] = __('“{0}” is for a day or session this meet does not have as one session, so it is not proposed: rules here are for the meet or for one session.', $limit['quote']);
                continue;
            }
            foreach ($scopes as [$scope, $sessionIdx]) {
                $rule = [
                    'rule_type' => $limit['kind'],
                    'scope' => $scope,
                    'session_idx' => $sessionIdx,
                    'logic' => $limit['kind'] === 'exclusive' ? 'XOR' : 'OR',
                    'event_category' => $limit['kind'] === 'exclusive' ? null : $limit['applies_to'],
                    'max_allowed' => $limit['kind'] === 'max_events' ? $limit['count'] : null,
                    'min_required' => $limit['kind'] === 'min_events' ? $limit['count'] : null,
                    'description' => mb_substr($limit['quote'], 0, 250),
                    'items' => $items,
                    '_quote' => $limit['quote'],
                ];
                $same = $this->sameRule($rule, $existing);
                if ($same === null) {
                    $out['rules'][] = $rule;
                } elseif ($same !== '') {
                    $out['warnings'][] = $same;
                }
            }
        }

        return $out;
    }

    /**
     * Where a limit applies, as [scope, session index] pairs; null when the wizard cannot say it.
     * A per-day limit is a per-session one on a day with one session, and a meet one at a one-day
     * meet.
     *
     * @param array{byNumber: array<int, int>, byEvent: array<int, int>} $sessionOf
     * @param array<string, mixed> $wizardData
     * @return list<array{0: string, 1: int|null}>|null
     */
    private function scopes(array $limit, array $sessionOf, array $wizardData): ?array
    {
        if ($limit['scope'] === 'meet') {
            return [['meet', null]];
        }
        if ($limit['scope'] === 'session') {
            $si = $limit['session_number'] !== null ? ($sessionOf['byNumber'][$limit['session_number']] ?? null) : null;

            return $si === null ? null : [['session', $si]];
        }
        $byDate = [];
        foreach ((array)($wizardData['step2']['sessions'] ?? []) as $si => $s) {
            $byDate[(string)($s['date'] ?? '')][] = (int)$si;
        }
        $s1 = (array)($wizardData['step1'] ?? []);
        $firstDay = substr((string)($s1['start_datetime'] ?? ''), 0, 10);
        $oneDay = $firstDay === substr((string)($s1['end_datetime'] ?? ''), 0, 10);
        if ($limit['date'] === null) {
            if ($oneDay) {
                return [['meet', null]];
            }
            if ($byDate === [] || max(array_map('count', $byDate)) > 1) {
                return null;
            }

            return array_map(fn(array $ids): array => ['session', $ids[0]], array_values($byDate));
        }
        $ids = $byDate[$limit['date']] ?? [];

        return count($ids) === 1 ? [['session', $ids[0]]] : null;
    }

    /**
     * Whether the wizard has this rule already: null when not; '' when it has the same; a sentence
     * when it has the same kind of rule with another count (the events file's, which wins).
     *
     * @param array<string, mixed> $rule
     * @param array<mixed> $existing
     */
    private function sameRule(array $rule, array $existing): ?string
    {
        foreach ($existing as $other) {
            $alike = ($other['rule_type'] ?? null) === $rule['rule_type']
                && ($other['scope'] ?? 'meet') === $rule['scope']
                && (string)($other['session_idx'] ?? '') === (string)($rule['session_idx'] ?? '')
                && ($other['event_category'] ?? null) === $rule['event_category']
                && empty($other['items']) && $rule['items'] === [];
            if (!$alike) {
                continue;
            }
            $count = $rule['max_allowed'] ?? $rule['min_required'];
            $theirs = $other['max_allowed'] ?? $other['min_required'] ?? null;
            if ((string)$theirs === (string)$count) {
                return '';
            }

            return __(
                'The rules already say {0}; the document says “{1}”. The rule already there is kept.',
                (string)($other['description'] ?? $theirs),
                $rule['_quote'],
            );
        }

        return null;
    }

    /**
     * The document's fees as step 7 rows; the per-swimmer fee is step 1's.
     *
     * @param array<string, mixed> $wizardData
     * @return array{fees: list<array<string, mixed>>, warnings: list<string>}
     */
    private function fees(array $wizardData): array
    {
        $out = ['fees' => [], 'warnings' => []];
        $have = [];
        foreach ((array)($wizardData['step7']['fees'] ?? []) as $fee) {
            $have[($fee['fee_type'] ?? '') . ' ' . number_format((float)($fee['amount'] ?? 0), 2)] = true;
        }
        $other = [];
        foreach ($this->doc['fees'] as $fee) {
            $type = self::FEE_TYPE[$fee['per']] ?? null;
            if ($fee['per'] === 'swimmer') {
                continue;
            }
            if ($type === null) {
                $other[] = $fee['quote'];
                continue;
            }
            if (isset($have[$type . ' ' . number_format($fee['amount'], 2)])) {
                continue;
            }
            $out['fees'][] = [
                'fee_type' => $type,
                'amount' => number_format($fee['amount'], 2, '.', ''),
                'label' => $fee['label'],
                '_quote' => $fee['quote'],
            ];
        }
        if ($other !== []) {
            $out['warnings'][] = __(
                'Fees this step has no type for, to enter yourself if they apply: {0}',
                '“' . implode('”; “', $other) . '”',
            );
        }

        return $out;
    }

    /**
     * The wizard's session index for each of the document's session numbers, and for each event
     * number the document places in a session: matched by day and start time, else by order.
     *
     * @param array<string, mixed> $wizardData
     * @return array{byNumber: array<int, int>, byEvent: array<int, int>}
     */
    private function sessionIndexes(array $wizardData): array
    {
        $wizard = (array)($wizardData['step2']['sessions'] ?? []);
        $indexes = array_keys($wizard);
        $byNumber = [];
        foreach ($this->doc['sessions'] as $ordinal => $session) {
            foreach ($wizard as $si => $s) {
                $sameStart = ($s['start_time'] ?? '') === ($session['start'] ?? '');
                if (($s['date'] ?? null) === $session['date'] && $sameStart) {
                    $byNumber[$session['number']] = (int)$si;
                    continue 2;
                }
            }
            if (isset($indexes[$ordinal]) && count($wizard) === count($this->doc['sessions'])) {
                $byNumber[$session['number']] = (int)$indexes[$ordinal];
            }
        }
        $byEvent = [];
        foreach ($this->doc['sessions'] as $session) {
            if (isset($byNumber[$session['number']])) {
                foreach ($session['events'] as $number) {
                    $byEvent[$number] = $byNumber[$session['number']];
                }
            }
        }

        return ['byNumber' => $byNumber, 'byEvent' => $byEvent];
    }

    /** The club's swim event for a document event; null when the club has none like it. */
    private function swimEventId(array $event): ?int
    {
        /** @var \App\Model\Table\SwimStrokesTable $strokes */
        $strokes = $this->fetchTable('SwimStrokes');
        $strokeId = array_flip($strokes->codesById())[self::STROKE_CODE[$event['stroke']]] ?? null;
        if ($strokeId === null) {
            return null;
        }
        $definition = $this->fetchTable('SwimEventDefinitions')->find()
            ->select(['id'])
            ->where([
                'swim_event_type_id' => 1,
                'swim_stroke_id' => $strokeId,
                'distance' => $event['distance'],
                'is_relay' => str_ends_with($event['stroke'], '_relay'),
            ])
            ->first();
        if ($definition === null) {
            return null;
        }
        $swimEvent = $this->fetchTable('SwimEvents')->find()
            ->select(['id'])
            ->where([
                'swim_event_definition_id' => $definition->get('id'),
                'swim_gender_id' => self::GENDER[$event['gender']],
            ])
            ->first();

        return $swimEvent !== null ? (int)$swimEvent->get('id') : null;
    }

    private function courseId(string $course): ?string
    {
        $length = ['25m' => 25, '50m' => 50][$course] ?? null;
        if ($length === null) {
            return null; // yards: no course of the club's says yards
        }
        $row = $this->fetchTable('SwimCourses')->find()->select(['id'])->where(['distance' => $length])->first();

        return $row !== null ? (string)$row->get('id') : null;
    }

    private function eventLabel(array $event): string
    {
        $gender = ['female' => __('Female'), 'male' => __('Male'), 'mixed' => __('Mixed')][$event['gender']];
        $stroke = [
            'free' => __('Freestyle'), 'back' => __('Backstroke'), 'breast' => __('Breaststroke'),
            'fly' => __('Butterfly'), 'im' => __('Individual Medley'),
            'free_relay' => __('Freestyle relay'), 'medley_relay' => __('Medley Relay'),
        ][$event['stroke']];

        return trim(implode(' ', array_filter([$gender, $event['ages'], $event['distance'] . ' ' . $stroke])));
    }

    private function sessionLabel(array $row, int $i): string
    {
        $name = (string)(reset($row['_translations'])['name'] ?? __('Session {0}', $i + 1));
        $date = (new Date($row['date']))->i18nFormat(IntlDateFormatter::FULL);
        $times = array_filter([
            $row['warm_up_start_time'] !== '' ? __('warm-up {0}', $row['warm_up_start_time']) : null,
            $row['start_time'] !== '' ? __('start {0}', $row['start_time']) : null,
        ]);

        return $name . ' — ' . $date . ($times ? ' (' . implode(', ', $times) . ')' : '');
    }

    /**
     * Whether a step 2 row is the page's untouched starter: no name in any language, no start.
     *
     * @param array<string, mixed> $row A step 2 session as posted.
     */
    private static function blankSession(array $row): bool
    {
        foreach ((array)($row['_translations'] ?? []) as $fields) {
            if (trim((string)($fields['name'] ?? '')) !== '') {
                return false;
            }
        }

        return trim((string)($row['start_time'] ?? '')) === '';
    }

    /** A string in another language than the page's (session names for each of the meet's). */
    private static function inLocale(string $locale, callable $make): string
    {
        $was = I18n::getLocale();
        I18n::setLocale($locale);
        try {
            return $make();
        } finally {
            I18n::setLocale($was);
        }
    }
}
