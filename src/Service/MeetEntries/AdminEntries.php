<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Lib\SwimTime;
use App\Model\Entity\Meet;
use App\Model\Entity\SwimGender;
use App\Service\MeetRuleEngineService;
use Cake\Datasource\EntityInterface;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;

/**
 * Entries a club administrator makes for members, above all for a meet somebody else hosts.
 *
 * A meet entered in a hurry has no time for members to register themselves, and some never will:
 * the club enters them. Each member the club enters gets a registration of their own, confirmed
 * and marked as the club's (what they owe the club for it is ClubEntryPayments' business), so
 * the entry file and every screen that counts entries treat it like any other, and the swimmer's
 * own registration, if they made one, is left as it is: an event they entered themselves is theirs.
 *
 * Only individual events are entered here. Relays are teams, and have their own screen.
 */
final class AdminEntries
{
    use LocatorAwareTrait;

    /** What `wizard_data.source` says on a registration the club made. */
    public const SOURCE = 'admin';

    public function __construct(private readonly Meet $meet)
    {
    }

    /**
     * Whom the club may enter: everyone whose registration for the season the meet is in is complete, coaches
     * aside. The year of birth tells two of the same name apart.
     *
     * @return array<string, string> Names by user id, in order of last name.
     */
    public function members(): array
    {
        $memberships = $this->complete()
            ->contain(['Users'])
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->all();
        $out = [];
        foreach ($memberships as $membership) {
            $user = $membership->get('user');
            if ($user === null) {
                continue;
            }
            $born = $user->get('date_of_birth');
            $out[(string)$user->get('id')] = trim($user->get('first_name') . ' ' . $user->get('last_name'))
                . ($born !== null ? ' (' . $born->format('Y') . ')' : '');
        }

        return $out;
    }

    /** Whether the club may open somebody's entries: a member it may enter, or somebody already in the meet. */
    public function mayEnter(string $userId): bool
    {
        return !$this->complete()->where(['SeasonMemberships.user_id' => $userId])->all()->isEmpty()
            || $this->fetchTable('MeetSwimmers')->exists(['meet_id' => $this->meet->id, 'user_id' => $userId]);
    }

    /** The complete swimmers' memberships of the meet's season. */
    private function complete(): SelectQuery
    {
        return $this->fetchTable('SeasonMemberships')->find()
            ->where([
                'SeasonMemberships.season_id IN' => $this->seasonIds(),
                'SeasonMemberships.is_complete' => true,
                'SeasonMemberships.is_cancelled' => false,
            ])
            // Unset is not true: most memberships leave the flag null, and `!= 1` would drop them.
            ->where(['OR' => [
                'SeasonMemberships.is_coach_membership' => false,
                'SeasonMemberships.is_coach_membership IS' => null,
            ]]);
    }

    /**
     * The events ticked on an entry form, as seed times by event id, and the times that cannot be read.
     *
     * @return array{0: array<int, int|null>, 1: list<string>}
     */
    public static function read(mixed $events): array
    {
        $wanted = [];
        $unreadable = [];
        foreach ((array)$events as $eventId => $row) {
            if (!is_array($row) || empty($row['entered'])) {
                continue;
            }
            $seed = $row['seed'] ?? '';
            $text = is_scalar($seed) ? trim((string)$seed) : '';
            $time = SwimTime::parse($text);
            if ($text !== '' && $time === null && !in_array(strtoupper($text), ['NT', 'NS'], true)) {
                $unreadable[] = $text;
                continue;
            }
            $wanted[(int)$eventId] = $time;
        }

        return [$wanted, $unreadable];
    }

    /**
     * The swimmers entered so far: how many events each, the registration the club made and those they made
     * themselves, and the events of each.
     *
     * @return list<array{swimmer: \Cake\Datasource\EntityInterface, events: int, clubs: \Cake\Datasource\EntityInterface|null, theirs: list<\Cake\Datasource\EntityInterface>, lists: list<array{byClub: bool, sessions: list<array{session: string, when: string, entries: list<array{code: string, label: string, time: string}>}>}>}>
     */
    public function entered(): array
    {
        $swimmers = $this->fetchTable('MeetSwimmers')->find()
            ->where(['MeetSwimmers.meet_id' => $this->meet->id])
            ->contain(['MeetSwimmerRegistrations' => fn($q) => $q
                ->where(['MeetSwimmerRegistrations.registration_status' => 'confirmed'])])
            ->orderBy(['MeetSwimmers.last_name' => 'ASC', 'MeetSwimmers.first_name' => 'ASC'])
            ->all();
        $lists = (new EnteredEvents())->ofMeet((int)$this->meet->id);
        $out = [];
        foreach ($swimmers as $swimmer) {
            $registrations = (array)$swimmer->get('meet_swimmer_registrations');
            if ($registrations === []) {
                continue;
            }
            $clubs = null;
            $theirs = [];
            foreach ($registrations as $registration) {
                if (self::isClubs($registration)) {
                    $clubs = $registration;
                } else {
                    $theirs[] = $registration;
                }
            }
            $list = $lists[(string)$swimmer->get('id')] ?? [];
            $out[] = [
                'swimmer' => $swimmer,
                'events' => array_sum(array_map(fn(array $l): int => EnteredEvents::count($l['sessions']), $list)),
                'clubs' => $clubs,
                'theirs' => $theirs,
                'lists' => $list,
            ];
        }

        return $out;
    }

    /**
     * What the form for one member shows: who they are, and each individual event they can swim,
     * by session, with the entry the club made or the one they made themselves.
     *
     * @return array{
     *     user: \Cake\Datasource\EntityInterface,
     *     age: int|null,
     *     sessions: list<array{name: string, date: \Cake\I18n\Date|null, events: list<array{id: int, code: string, label: string, seed: int|null, chosen: bool, theirs: bool}>}>,
     *     hidden: int,
     *     registration: \Cake\Datasource\EntityInterface|null,
     *     started: bool,
     * }
     */
    public function form(string $userId): array
    {
        $user = $this->fetchTable('Users')->get($userId);
        $age = $this->meet->ageOn($user->get('date_of_birth'));
        [$clubs, $theirs] = $this->entries($userId);
        // A member who chose events here but never finished or paid: offer what they chose, so the
        // club can enter them as they meant to be.
        $started = $clubs === [] && $theirs === [];
        if ($started) {
            $clubs = $this->startedEntries($userId);
            $started = $clubs !== [];
        }
        $strokes = $this->strokeNames();

        $sessions = [];
        $hidden = 0;
        foreach ($this->sessions() as $session) {
            $rows = [];
            foreach ($this->sessionEvents((int)$session->get('id')) as $event) {
                $id = (int)$event->get('id');
                $entered = array_key_exists($id, $clubs) || array_key_exists($id, $theirs);
                if (!$entered && !$this->canSwim($event, $user, $age)) {
                    $hidden++;
                    continue;
                }
                $rows[] = [
                    'id' => $id,
                    'code' => (string)$event->get('event_code'),
                    'label' => $this->label($event, $strokes),
                    'seed' => $theirs[$id] ?? $clubs[$id] ?? null,
                    'chosen' => $entered,
                    'theirs' => array_key_exists($id, $theirs),
                ];
            }
            if ($rows !== []) {
                $sessions[] = [
                    'name' => (string)$session->get('name'),
                    'date' => $session->get('date'),
                    'events' => $rows,
                ];
            }
        }

        $swimmer = $this->fetchTable('MeetSwimmers')->find()
            ->where(['meet_id' => $this->meet->id, 'user_id' => $userId])
            ->first();
        $registration = $swimmer !== null ? $this->clubRegistration((string)$swimmer->get('id')) : null;

        return [
            'user' => $user,
            'age' => $age,
            'sessions' => $sessions,
            'hidden' => $hidden,
            'registration' => $registration,
            'started' => $started,
        ];
    }

    /**
     * The events a member chose in a registration they never finished, as seed times by event id.
     *
     * @return array<int, int|null>
     */
    private function startedEntries(string $userId): array
    {
        $registration = $this->fetchTable('MeetSwimmerRegistrations')->find()
            ->innerJoinWith('MeetSwimmers', fn($q) => $q->where([
                'MeetSwimmers.meet_id' => $this->meet->id,
                'MeetSwimmers.user_id' => $userId,
            ]))
            ->where(['MeetSwimmerRegistrations.registration_status IN' => ['draft', 'pending_payment']])
            ->contain(['MeetRegistrationEvents'])
            ->orderBy(['MeetSwimmerRegistrations.modified' => 'DESC'])
            ->first();
        $out = [];
        foreach ((array)$registration?->get('meet_registration_events') as $row) {
            $out[(int)$row->get('meet_session_event_id')] = $row->get('seed_time') !== null
                ? (int)$row->get('seed_time')
                : null;
        }

        return $out;
    }

    /**
     * Make the club's entries for a member what was chosen: these events, with these seed times
     * (centiseconds, or null for none). An event the member entered themselves is left to them.
     *
     * @param array<int, int|null> $wanted Seed times by meet session event id.
     * @return array{saved: int, removed: int, warnings: list<string>, registration: \Cake\Datasource\EntityInterface|null}
     */
    public function save(string $userId, array $wanted): array
    {
        $user = $this->fetchTable('Users')->get($userId);
        [, $theirs] = $this->entries($userId);
        $wanted = array_diff_key(array_intersect_key($wanted, $this->individualEventIds()), $theirs);

        $registrations = $this->fetchTable('MeetSwimmerRegistrations');
        $rows = $this->fetchTable('MeetRegistrationEvents');
        $swimmer = $this->swimmer($user);
        $registration = $this->clubRegistration((string)$swimmer->get('id'));
        if ($registration === null && $wanted === []) {
            return ['saved' => 0, 'removed' => 0, 'warnings' => [], 'registration' => null];
        }
        $registration ??= $registrations->saveOrFail($registrations->newEntity([
            'meet_swimmer_id' => $swimmer->get('id'),
            'registration_status' => 'confirmed',
            'payment_status' => 'not_required',
            'wizard_step' => 0,
            'wizard_data' => json_encode(['source' => self::SOURCE]),
        ]));
        $age = $this->meet->ageOn($user->get('date_of_birth'));

        $have = $rows->find()
            ->where(['meet_swimmer_registration_id' => $registration->get('id')])
            ->all()->indexBy('meet_session_event_id')->toArray();
        $saved = 0;
        foreach ($wanted as $eventId => $seed) {
            $row = $have[$eventId] ?? $rows->newEntity([
                'meet_swimmer_registration_id' => $registration->get('id'),
                'meet_session_event_id' => $eventId,
            ]);
            $row->set('seed_time', $seed);
            $row->set('computed_age', $age);
            if ($row->isNew() || $row->isDirty('seed_time')) {
                $rows->saveOrFail($row);
                $saved++;
            }
        }
        $removed = 0;
        foreach ($have as $eventId => $row) {
            if (!array_key_exists((int)$eventId, $wanted)) {
                $rows->delete($row);
                $removed++;
            }
        }
        $registration->set('registration_status', $wanted === [] ? 'cancelled' : 'confirmed');
        $registrations->saveOrFail($registration);

        $all = array_merge(array_keys($wanted), array_keys($theirs));
        $warnings = $all === [] ? [] : (new MeetRuleEngineService())->validate((int)$this->meet->id, 0, $all, []);

        return ['saved' => $saved, 'removed' => $removed, 'warnings' => $warnings, 'registration' => $registration];
    }

    /** Whether a registration is one the club made here. */
    public static function isClubs(EntityInterface $registration): bool
    {
        $data = json_decode((string)$registration->get('wizard_data'), true);

        return is_array($data) && ($data['source'] ?? null) === self::SOURCE;
    }

    /**
     * A member's entries in this meet: the club's, and their own, as seed times by event id.
     *
     * @return array{0: array<int, int|null>, 1: array<int, int|null>}
     */
    private function entries(string $userId): array
    {
        $clubs = [];
        $theirs = [];
        $registrations = $this->fetchTable('MeetSwimmerRegistrations')->find()
            ->innerJoinWith('MeetSwimmers', fn($q) => $q->where([
                'MeetSwimmers.meet_id' => $this->meet->id,
                'MeetSwimmers.user_id' => $userId,
            ]))
            ->where(['MeetSwimmerRegistrations.registration_status' => 'confirmed'])
            ->contain(['MeetRegistrationEvents'])
            ->all();
        foreach ($registrations as $registration) {
            foreach ((array)$registration->get('meet_registration_events') as $row) {
                $seed = $row->get('seed_time') !== null ? (int)$row->get('seed_time') : null;
                if (self::isClubs($registration)) {
                    $clubs[(int)$row->get('meet_session_event_id')] = $seed;
                } else {
                    $theirs[(int)$row->get('meet_session_event_id')] = $seed;
                }
            }
        }

        return [$clubs, $theirs];
    }

    /** The member's swimmer record for this meet, made from their profile the first time. */
    private function swimmer(EntityInterface $user): EntityInterface
    {
        $table = $this->fetchTable('MeetSwimmers');
        $swimmer = $table->find()
            ->where(['meet_id' => $this->meet->id, 'user_id' => $user->get('id')])
            ->orderBy(['created' => 'ASC'])
            ->first();
        if ($swimmer !== null) {
            return $swimmer;
        }

        $known = (new MemberDetails($this->meet))->of((string)$user->get('id')) ?? [];

        return $table->saveOrFail($table->newEntity($known + [
            'meet_id' => $this->meet->id,
            'user_id' => $user->get('id'),
            'email' => $user->get('email'),
            'first_name' => (string)$user->get('first_name'),
            'last_name' => (string)$user->get('last_name'),
            'date_of_birth' => $user->get('date_of_birth'),
            'swim_gender_id' => $user->get('swim_gender_id'),
            'is_registered_with_governing_body' => false,
        ]));
    }

    private function clubRegistration(string $swimmerId): ?EntityInterface
    {
        $registrations = $this->fetchTable('MeetSwimmerRegistrations')->find()
            ->where(['meet_swimmer_id' => $swimmerId])
            ->all();
        foreach ($registrations as $registration) {
            if (self::isClubs($registration)) {
                return $registration;
            }
        }

        return null;
    }

    private function canSwim(EntityInterface $event, EntityInterface $user, ?int $age): bool
    {
        $gender = (int)$event->get('swim_event')?->get('swim_gender_id');
        if ($gender !== SwimGender::MIXED && $gender !== (int)$user->get('swim_gender_id')) {
            return false;
        }
        if ($age === null) {
            return true;
        }
        $min = $event->get('age_min');
        $max = $event->get('age_max');

        return ($min === null || $age >= (int)$min) && ($max === null || $age <= (int)$max);
    }

    /**
     * `Girls 9–10 100 m Freestyle`, without the event's number, which goes beside it
     *
     * @param array<int, string> $strokes
     */
    private function label(EntityInterface $event, array $strokes): string
    {
        $definition = $event->get('swim_event')?->get('swim_event_definition');
        $min = $event->get('age_min');
        $max = $event->get('age_max');
        $adult = $min !== null && (int)$min >= 18;
        $gender = match ((int)$event->get('swim_event')?->get('swim_gender_id')) {
            1 => $adult ? __('Men') : __('Boys'),
            2 => $adult ? __('Women') : __('Girls'),
            default => __('Mixed'),
        };
        $ages = match (true) {
            $min === null && $max === null => __('open'),
            $min === null => __('{0} & under', $max),
            $max === null => __('{0} & over', $min),
            $min === $max => (string)$min,
            default => $min . '–' . $max,
        };

        return trim(sprintf(
            '%s %s %s m %s',
            $gender,
            $ages,
            rtrim(rtrim((string)$definition?->get('distance'), '0'), '.'),
            $strokes[(int)$definition?->get('swim_stroke_id')] ?? '',
        ));
    }

    /**
     * Stroke names in the page's language, or another the stroke has, or its code.
     *
     * @return array<int, string>
     */
    private function strokeNames(): array
    {
        $out = [];
        foreach ($this->fetchTable('SwimStrokes')->find('translations')->all() as $stroke) {
            $name = $stroke->get('name');
            foreach ((array)$stroke->get('_translations') as $translation) {
                $name = $name ?: $translation->get('name');
            }
            $out[(int)$stroke->get('id')] = (string)($name ?: $stroke->get('code'));
        }

        return $out;
    }

    /** @return list<\Cake\Datasource\EntityInterface> */
    private function sessions(): array
    {
        return $this->fetchTable('MeetSessions')->find()
            ->where(['MeetSessions.meet_id' => $this->meet->id])
            ->orderBy(['MeetSessions.date' => 'ASC', 'MeetSessions.start_time' => 'ASC', 'MeetSessions.id' => 'ASC'])
            ->all()->toList();
    }

    /** @return list<\Cake\Datasource\EntityInterface> The session's individual events, in order. */
    private function sessionEvents(int $sessionId): array
    {
        return $this->fetchTable('MeetSessionEvents')->find()
            ->where(['MeetSessionEvents.meet_session_id' => $sessionId])
            ->contain(['SwimEvents' => ['SwimEventDefinitions']])
            ->orderBy(['MeetSessionEvents.display_order' => 'ASC', 'MeetSessionEvents.event_letter' => 'ASC'])
            ->all()
            ->filter(fn($e) => !$e->get('swim_event')?->get('swim_event_definition')?->get('is_relay'))
            ->toList();
    }

    /** @return array<int, true> The meet's individual events, by id. */
    private function individualEventIds(): array
    {
        $ids = [];
        foreach ($this->sessions() as $session) {
            foreach ($this->sessionEvents((int)$session->get('id')) as $event) {
                $ids[(int)$event->get('id')] = true;
            }
        }

        return $ids;
    }

    /** @return list<int> The season or seasons the meet falls in (by its first day). */
    private function seasonIds(): array
    {
        $day = new Date(($this->meet->start_datetime ?? new Date())->format('Y-m-d'));
        $ids = $this->fetchTable('Seasons')->find()
            ->select(['id'])
            ->where(['start_date <=' => $day, 'end_date >=' => $day])
            ->all()->extract('id')->toList();

        return $ids !== [] ? array_map('intval', $ids) : [0];
    }
}
