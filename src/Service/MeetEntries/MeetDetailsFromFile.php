<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Lib\PlainText;
use App\Model\Entity\Meet;
use Cake\Datasource\EntityInterface;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use IntlDateFormatter;

/**
 * What the host's meet events file says about the meet itself, beside its events.
 *
 * The file's first line names the meet, its dates and pool, the course, the age-up date, the
 * entry deadline, the fee per swimmer and the most events a swimmer may enter; its event lines
 * carry a fee each. A meet being set up takes all of it (the wizard fills its blanks from
 * proposal()); a meet that exists is compared with it, one field at a time (differences()), and
 * changes only in the fields somebody chose (apply()). Nothing here overwrites a meet unasked:
 * the file can be out of date -- a host that extends its deadline does not always export again
 * -- and the club's own deadline and fees are often not the host's.
 *
 * The limits become meet-wide "most events" rules, which is what a rule made in the wizard for
 * the whole meet is. The fees become the meet's base and per-event fees; a per-event fee is only
 * proposed when every individual event in the file costs the same. So is the fee per relay, which is
 * kept for whoever makes up the teams and never charged to a swimmer.
 */
final class MeetDetailsFromFile
{
    use LocatorAwareTrait;

    /** The fields differences() can report and apply() can change, in the order they are shown. */
    public const FIELDS = [
        'name', 'start', 'end', 'deadline', 'course', 'age_rule', 'place',
        'swimmer_fee', 'event_fee', 'relay_fee', 'max_all', 'max_individual', 'max_relay',
    ];

    /** The place type of a pool; every host's events file is a pool meet's. */
    private const POOL = 1;

    /** The kind of meet fee each of the *_fee fields is. */
    private const FEE_TYPE = ['swimmer_fee' => 'base', 'event_fee' => 'per_event', 'relay_fee' => 'per_relay'];

    /** The limit each of the max_* fields is, as a rule's event category. */
    private const LIMIT_CATEGORY = ['max_all' => 'all', 'max_individual' => 'individual', 'max_relay' => 'relay'];

    /**
     * @param array{meet: array<string, mixed>, events: list<array<string, mixed>>} $file MeetEventsFile::read()
     * @return array{
     *     name: string, start: \Cake\I18n\Date|null, end: \Cake\I18n\Date|null, startTime: string|null,
     *     deadline: \Cake\I18n\Date|null, courseId: int|null, ageRule: string|null, ageRuleDate: \Cake\I18n\Date|null,
     *     placeId: int|null, facility: string, address: string, swimmerFee: float|null, eventFee: float|null, relayFee: float|null,
     *     maxEvents: array{all: int|null, individual: int|null, relay: int|null},
     *     meetNumber: string|null, events: int, sessions: int,
     * }
     */
    public function proposal(array $file): array
    {
        $meet = $file['meet'];
        $start = $meet['start'] ?? null;
        $ageUp = $meet['ageUp'] ?? null;
        [$ageRule, $ageRuleDate] = self::ageRule($start, $ageUp);

        $firstTime = null;
        $sessions = [];
        $fees = [];
        $relayFees = [];
        foreach ($file['events'] as $event) {
            $sessions[(int)$event['session']] = true;
            $time = $event['time'] ?? null;
            if ((int)$event['day'] === 1 && $time !== null && ($firstTime === null || $time < $firstTime)) {
                $firstTime = $time;
            }
            if ($event['relay']) {
                $relayFees[] = $event['fee'] ?? null;
            } else {
                $fees[] = $event['fee'] ?? null;
            }
        }
        $same = function (array $fees): ?float {
            $fees = array_unique(array_map('strval', $fees));

            return count($fees) === 1 && $fees[0] !== '' ? (float)$fees[0] : null;
        };

        $address = implode(', ', array_filter([
            (string)($meet['street'] ?? ''),
            trim(($meet['city'] ?? '') . ' ' . ($meet['province'] ?? '')),
            (string)($meet['postal'] ?? ''),
        ]));

        return [
            'name' => trim((string)preg_replace('/\s+/', ' ', (string)$meet['name'])),
            'start' => $start instanceof Date ? $start : null,
            'end' => ($meet['end'] ?? null) instanceof Date ? $meet['end'] : null,
            'startTime' => $firstTime,
            'deadline' => ($meet['deadline'] ?? null) instanceof Date ? $meet['deadline'] : null,
            'courseId' => self::courseId((string)($meet['course'] ?? '')),
            'ageRule' => $ageRule,
            'ageRuleDate' => $ageRuleDate,
            'placeId' => $this->placeId((string)($meet['facility'] ?? '')),
            'facility' => (string)($meet['facility'] ?? ''),
            'address' => $address,
            'swimmerFee' => $meet['swimmerFee'] ?? null,
            'eventFee' => $same($fees),
            'relayFee' => $same($relayFees),
            'maxEvents' => $meet['maxEvents'] ?? ['all' => null, 'individual' => null, 'relay' => null],
            'meetNumber' => $meet['meetNumber'] ?? null,
            'events' => count($file['events']),
            'sessions' => count($sessions),
        ];
    }

    /**
     * The wizard's step 1 fields the file can fill, as the form's own values.
     *
     * @param array<string, mixed> $proposal proposal()
     * @param list<string> $locales
     * @return array<string, string>
     */
    public static function wizardFields(array $proposal, array $locales): array
    {
        // A meet with a host's file is one somebody else hosts, entered through the club.
        $fields = ['is_externally_hosted' => '1', 'has_club_registration' => '1'];
        foreach ($locales as $locale) {
            $fields["_translations[{$locale}][name]"] = $proposal['name'];
        }
        if ($proposal['start'] instanceof Date) {
            $fields['start_datetime'] = $proposal['start']->format('Y-m-d') . 'T' . ($proposal['startTime'] ?? '08:00');
        }
        if ($proposal['end'] instanceof Date) {
            $fields['end_datetime'] = $proposal['end']->format('Y-m-d') . 'T18:00';
        }
        if ($proposal['deadline'] instanceof Date) {
            $fields['registration_deadline'] = $proposal['deadline']->format('Y-m-d') . 'T23:59';
        }
        if ($proposal['courseId'] !== null) {
            $fields['swim_course_id'] = (string)$proposal['courseId'];
        }
        if ($proposal['ageRule'] !== null) {
            $fields['age_rule'] = $proposal['ageRule'];
            $fields['age_rule_date'] = $proposal['ageRuleDate']?->format('Y-m-d') ?? '';
        }
        if ($proposal['placeId'] !== null) {
            $fields['place_id'] = (string)$proposal['placeId'];
        }
        if ($proposal['swimmerFee'] !== null) {
            $fields['base_swimmer_fee'] = number_format($proposal['swimmerFee'], 2, '.', '');
        }

        return $fields;
    }

    /**
     * The file's limits as the wizard's step 4 rules: one meet-wide "most events" rule each.
     *
     * @param array<string, mixed> $proposal proposal()
     * @return list<array<string, mixed>>
     */
    public static function wizardRules(array $proposal): array
    {
        $rules = [];
        foreach (self::LIMIT_CATEGORY as $category) {
            $max = $proposal['maxEvents'][$category] ?? null;
            if ($max === null) {
                continue;
            }
            $rules[] = [
                'rule_type' => 'max_events', 'scope' => 'meet', 'session_idx' => null, 'logic' => 'OR',
                'event_category' => $category, 'max_allowed' => $max, 'min_required' => null,
                'description' => self::limitDescription($category, $max), 'items' => [],
            ];
        }

        return $rules;
    }

    /**
     * Where the meet and the file disagree, field by field. A field the file says nothing about is
     * not a difference; a field the meet leaves blank is.
     *
     * @param array<string, mixed> $proposal proposal()
     * @return list<array{field: string, label: string, current: string, proposed: string}>
     */
    public function differences(Meet $meet, array $proposal): array
    {
        $current = $this->current($meet);
        $out = [];
        foreach (self::FIELDS as $field) {
            $wanted = $this->wantedFor($meet, $field, $proposal);
            if ($wanted === null || $wanted === $current[$field]) {
                continue;
            }
            $out[] = [
                'field' => $field,
                'label' => self::label($field),
                'current' => $this->display($field, $current[$field]),
                'proposed' => $this->display($field, $wanted),
            ];
        }

        return $out;
    }

    /**
     * Make the meet what the file says in the fields chosen, and only those.
     *
     * @param array<string, mixed> $proposal proposal()
     * @param list<string> $fields Some of FIELDS.
     * @param list<string> $locales The site's languages, for the name.
     * @return list<string> The fields changed.
     */
    public function apply(Meet $meet, array $proposal, array $fields, array $locales): array
    {
        $changed = [];
        $rename = null;
        $meets = $this->fetchTable('Meets');
        foreach (array_intersect(self::FIELDS, $fields) as $field) {
            $wanted = $this->wantedFor($meet, $field, $proposal);
            if ($wanted === null) {
                continue;
            }
            switch ($field) {
                case 'name':
                    $rename = $wanted;
                    break;
                case 'start':
                    $time = $meet->start_datetime?->format('H:i:s') ?? ($proposal['startTime'] ?? '08:00') . ':00';
                    $meet->set('start_datetime', $wanted . ' ' . $time);
                    break;
                case 'end':
                    $meet->set('end_datetime', $wanted . ' ' . ($meet->end_datetime?->format('H:i:s') ?? '18:00:00'));
                    break;
                case 'deadline':
                    $time = $meet->registration_deadline?->format('H:i:s') ?? '23:59:00';
                    $meet->set('registration_deadline', $wanted . ' ' . $time);
                    break;
                case 'course':
                    $meet->set('swim_course_id', (int)$wanted);
                    break;
                case 'age_rule':
                    $meet->set('age_rule', $proposal['ageRule']);
                    $meet->set('age_rule_date', $proposal['ageRuleDate']);
                    break;
                case 'place':
                    $meet->set('place_id', (int)$wanted);
                    break;
                case 'swimmer_fee':
                case 'event_fee':
                case 'relay_fee':
                    $this->setFee((int)$meet->id, self::FEE_TYPE[$field], (float)$wanted);
                    break;
                default:
                    $this->setLimit((int)$meet->id, self::LIMIT_CATEGORY[$field], (int)$wanted);
            }
            $changed[] = $field;
        }
        if ($meet->isDirty()) {
            $meets->saveOrFail($meet);
        }
        if ($rename !== null) {
            $this->rename((int)$meet->id, $rename, $locales);
        }

        return $changed;
    }

    /**
     * A meet made from the file alone, for the club to enter in a hurry: somebody else hosts it, the
     * club enters it, and it has everything the file says -- dates, pool, course, age rule, the
     * host's deadline, fees and limits. Its sessions and events are MeetEventsImport's to make.
     *
     * @param array<string, mixed> $proposal proposal()
     * @param list<string> $locales The site's languages, for the name.
     */
    public function create(array $proposal, array $locales, bool $publish, bool $test = false): Meet
    {
        $meets = $this->fetchTable('Meets');
        $fields = self::wizardFields($proposal, $locales);
        $name = $proposal['name'] !== '' ? $proposal['name'] : __('Meet from the host’s file');
        if ($test) {
            // Published, so its pages work for the executives testing it; TestMeets keeps it from
            // everybody else. Named so it cannot be taken for the real meet in any list.
            $name = TestMeets::NAME_PREFIX . $name;
            $publish = true;
        }
        $meet = $meets->newEntity([
            'name' => $name,
            'is_externally_hosted' => true,
            'has_club_registration' => true,
            'is_published' => $publish,
            'place_type_id' => self::POOL,
            'start_datetime' => $fields['start_datetime'] ?? null,
            'end_datetime' => $fields['end_datetime'] ?? null,
            'registration_deadline' => $fields['registration_deadline'] ?? null,
            'swim_course_id' => $proposal['courseId'],
            'age_rule' => $proposal['ageRule'] ?? 'age_on_dec31',
            'age_rule_date' => $proposal['ageRuleDate'],
            'place_id' => $proposal['placeId'],
        ]);
        assert($meet instanceof Meet);
        // Never mass-assigned: a form must not be able to turn a real meet into a test, or back.
        $meet->set('is_test', $test, ['guard' => false]);
        $meets->saveOrFail($meet);
        $id = (int)$meet->id;
        $this->rename($id, $name, $locales);

        if ($proposal['swimmerFee'] !== null) {
            $this->setFee($id, 'base', (float)$proposal['swimmerFee']);
        }
        if ($proposal['eventFee'] !== null) {
            $this->setFee($id, 'per_event', (float)$proposal['eventFee']);
        }
        if ($proposal['relayFee'] !== null) {
            $this->setFee($id, 'per_relay', (float)$proposal['relayFee']);
        }
        foreach (self::LIMIT_CATEGORY as $category) {
            $max = $proposal['maxEvents'][$category] ?? null;
            if ($max !== null) {
                $this->setLimit($id, $category, (int)$max);
            }
        }

        $meet = $meets->get($id);
        assert($meet instanceof Meet);

        return $meet;
    }

    /**
     * The meet's name in every language: a proper noun is the same in each.
     *
     * Two saves, because one does not do it. Given the field and the other languages' translations
     * together, the Translate behaviour saves neither; given the current language among the
     * translations, it skips that one. So the current language goes through the field, and the
     * rest through their translations.
     *
     * @param list<string> $locales
     */
    private function rename(int $meetId, string $name, array $locales): void
    {
        $meets = $this->fetchTable('Meets');
        $meet = $meets->get($meetId);
        $current = (string)$meet->get('_locale');
        $meet->set('name', $name);
        $meets->saveOrFail($meet);

        $others = array_values(array_diff($locales, [$current]));
        if ($others === []) {
            return;
        }
        $meet = $meets->find('translations')->where(['Meets.id' => $meetId])->firstOrFail();
        $meet = $meets->patchEntity($meet, ['_translations' => array_fill_keys($others, ['name' => $name])]);
        $meets->saveOrFail($meet);
    }

    /** S is a 25 m pool, L a 50 m one, as this database's course row; yards have none. */
    public static function courseId(string $course): ?int
    {
        /** @var \App\Model\Table\SwimCoursesTable $courses */
        $courses = (new self())->fetchTable('SwimCourses');

        return $courses->idForLength(['L' => 50, 'S' => 25][$course] ?? null);
    }

    /**
     * The age rule an age-up date makes: December 31 of the meet's year, the first day, or a date.
     *
     * @return array{0: string|null, 1: \Cake\I18n\Date|null}
     */
    public static function ageRule(mixed $start, mixed $ageUp): array
    {
        if (!$start instanceof Date || !$ageUp instanceof Date) {
            return [null, null];
        }
        if ($ageUp->format('m-d') === '12-31' && $ageUp->year === $start->year) {
            return ['age_on_dec31', null];
        }
        if ($ageUp->equals($start)) {
            return ['age_on_start_date', null];
        }

        return ['age_on_specific_date', $ageUp];
    }

    /**
     * The meet's values, in the comparable form wanted() gives the file's.
     *
     * @return array<string, string|null>
     */
    private function current(Meet $meet): array
    {
        $fees = $this->fetchTable('MeetFees')->find()
            ->where(['meet_id' => $meet->id, 'fee_type IN' => array_values(self::FEE_TYPE)])
            ->all()
            ->combine('fee_type', fn($f) => number_format((float)$f->get('amount'), 2, '.', ''))
            ->toArray();
        $limits = [];
        foreach ($this->limitRules((int)$meet->id) as $rule) {
            $limits[(string)$rule->get('event_category')] ??= (string)$rule->get('max_allowed');
        }
        $rule = (string)$meet->age_rule;

        return [
            'name' => $meet->name !== null ? trim($meet->name) : null,
            'start' => $meet->start_datetime?->format('Y-m-d'),
            'end' => $meet->end_datetime?->format('Y-m-d'),
            'deadline' => $meet->registration_deadline?->format('Y-m-d'),
            'course' => $meet->swim_course_id !== null ? (string)$meet->swim_course_id : null,
            'age_rule' => $rule === 'age_on_specific_date'
                ? $rule . ':' . $meet->age_rule_date?->format('Y-m-d')
                : $rule,
            'place' => $meet->place_id !== null ? (string)$meet->place_id : null,
            'swimmer_fee' => $fees['base'] ?? null,
            'event_fee' => $fees['per_event'] ?? null,
            'relay_fee' => $fees['per_relay'] ?? null,
            'max_all' => $limits['all'] ?? null,
            'max_individual' => $limits['individual'] ?? null,
            'max_relay' => $limits['relay'] ?? null,
        ];
    }

    /**
     * What the file wants for this meet's field: a test meet keeps its TEST name, so reading the
     * package again never makes it look like the real meet.
     *
     * @param array<string, mixed> $p proposal()
     */
    private function wantedFor(Meet $meet, string $field, array $p): ?string
    {
        $wanted = $this->wanted($field, $p);
        $testName = $field === 'name' && $wanted !== null && $meet->is_test;
        if ($testName && !str_starts_with($wanted, TestMeets::NAME_PREFIX)) {
            return TestMeets::NAME_PREFIX . $wanted;
        }

        return $wanted;
    }

    /**
     * The file's value for a field, comparable with current(); null when the file has none.
     *
     * @param array<string, mixed> $p proposal()
     */
    private function wanted(string $field, array $p): ?string
    {
        $money = fn(?float $v): ?string => $v !== null ? number_format($v, 2, '.', '') : null;
        $limit = fn(?int $v): ?string => $v !== null ? (string)$v : null;

        return match ($field) {
            'name' => $p['name'] !== '' ? $p['name'] : null,
            'start' => $p['start']?->format('Y-m-d'),
            'end' => $p['end']?->format('Y-m-d'),
            'deadline' => $p['deadline']?->format('Y-m-d'),
            'course' => $p['courseId'] !== null ? (string)$p['courseId'] : null,
            'age_rule' => $p['ageRule'] === 'age_on_specific_date'
                ? $p['ageRule'] . ':' . $p['ageRuleDate']?->format('Y-m-d')
                : $p['ageRule'],
            'place' => $p['placeId'] !== null ? (string)$p['placeId'] : null,
            'swimmer_fee' => $money($p['swimmerFee']),
            'event_fee' => $money($p['eventFee']),
            'relay_fee' => $money($p['relayFee']),
            'max_all' => $limit($p['maxEvents']['all'] ?? null),
            'max_individual' => $limit($p['maxEvents']['individual'] ?? null),
            'max_relay' => $limit($p['maxEvents']['relay'] ?? null),
            default => null,
        };
    }

    /** A comparable value as a person reads it. */
    private function display(string $field, ?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($field) {
            'start', 'end', 'deadline' => (new Date($value))->i18nFormat(IntlDateFormatter::LONG),
            'course' => (string)($this->fetchTable('SwimCourses')->find('translations')
                ->where(['SwimCourses.id' => (int)$value])->first()?->get('name') ?? $value),
            'place' => (string)($this->fetchTable('Places')->find('translations')
                ->where(['Places.id' => (int)$value])->first()?->get('name') ?? $value),
            'age_rule' => self::ageRuleLabel($value),
            'swimmer_fee', 'event_fee', 'relay_fee' => '$' . $value,
            default => $value,
        };
    }

    private static function ageRuleLabel(string $value): string
    {
        [$rule, $date] = explode(':', $value, 2) + [1 => ''];

        return match ($rule) {
            'age_on_dec31' => __('Age on December 31st of the meet year (default)'),
            'age_on_start_date' => __('Age on the meet start date'),
            default => __('Age on {0}', $date !== ''
                ? (new Date($date))->i18nFormat(IntlDateFormatter::LONG)
                : '—'),
        };
    }

    private static function label(string $field): string
    {
        return match ($field) {
            'name' => __('Meet Name'),
            'start' => __('Start'),
            'end' => __('End'),
            'deadline' => __('Registration Deadline'),
            'course' => __('Course'),
            'age_rule' => __('Age Rule'),
            'place' => __('Place'),
            'swimmer_fee' => __('Base Fee (per swimmer)'),
            'event_fee' => __('Fee per individual event'),
            'relay_fee' => __('Fee per relay (not charged to swimmers)'),
            'max_all' => __('Most events per swimmer'),
            'max_individual' => __('Most individual events per swimmer'),
            'max_relay' => __('Most relays per swimmer'),
            default => $field,
        };
    }

    private static function limitDescription(string $category, int $max): string
    {
        return match ($category) {
            'individual' => __('At most {0} individual events (the host’s limit).', $max),
            'relay' => __('At most {0} relays (the host’s limit).', $max),
            default => __('At most {0} events in all (the host’s limit).', $max),
        };
    }

    /**
     * The meet's own place for the file's facility: the same name, or one the file's cut short
     * (Hy-Tek keeps 25 characters). Accents, case and punctuation aside. The meet document's venue
     * goes through it too (MeetDocumentProposals).
     */
    public function placeId(string $facility): ?int
    {
        $want = PlainText::fold($facility);
        if (mb_strlen($want) < 4) {
            return null;
        }
        foreach ($this->fetchTable('Places')->find('translations')->all() as $place) {
            $names = [$place->get('name')];
            foreach ((array)$place->get('_translations') as $translation) {
                $names[] = $translation->get('name');
            }
            foreach ($names as $name) {
                $have = PlainText::fold((string)$name);
                if ($have !== '' && ($have === $want || (mb_strlen($want) >= 15 && str_starts_with($have, $want)))) {
                    return (int)$place->get('id');
                }
            }
        }

        return null;
    }

    /** @return list<\Cake\Datasource\EntityInterface> The meet-wide "most events" rules that apply to no particular event. */
    private function limitRules(int $meetId): array
    {
        $groups = $this->fetchTable('MeetRuleGroups');

        return $groups->find()
            ->where([
                'MeetRuleGroups.meet_id' => $meetId,
                'MeetRuleGroups.rule_type' => 'max_events',
                'MeetRuleGroups.scope' => 'meet',
                'MeetRuleGroups.event_category IN' => ['all', 'individual', 'relay'],
            ])
            ->notMatching('MeetRuleItems')
            ->orderBy(['MeetRuleGroups.id' => 'ASC'])
            ->all()
            ->toList();
    }

    private function setFee(int $meetId, string $type, float $amount): void
    {
        $fees = $this->fetchTable('MeetFees');
        $fee = $fees->find()->where(['meet_id' => $meetId, 'fee_type' => $type])->first()
            ?? $fees->newEntity(['meet_id' => $meetId, 'fee_type' => $type, 'label' => null]);
        assert($fee instanceof EntityInterface);
        $fee->set('amount', $amount);
        $fees->saveOrFail($fee);
    }

    private function setLimit(int $meetId, string $category, int $max): void
    {
        $groups = $this->fetchTable('MeetRuleGroups');
        $rule = null;
        foreach ($this->limitRules($meetId) as $r) {
            if ($r->get('event_category') === $category) {
                $rule = $r;
                break;
            }
        }
        $rule ??= $groups->newEntity([
            'meet_id' => $meetId, 'session_id' => null, 'rule_type' => 'max_events', 'scope' => 'meet',
            'logic' => 'OR', 'event_category' => $category, 'min_required' => null,
        ]);
        $rule->patch([
            'max_allowed' => $max,
            'description' => self::limitDescription($category, $max),
        ]);
        $groups->saveOrFail($rule);
    }
}
