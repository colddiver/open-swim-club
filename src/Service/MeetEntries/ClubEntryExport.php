<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Lib\Sdif\Sd3EntryFile;
use App\Model\Entity\Meet;
use App\Model\Entity\MeetRelayTeam;
use App\Model\Entity\MeetSwimmer;
use App\Model\Entity\SwimGender;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\TableRegistry;
use DateTimeInterface;

/**
 * The club's entries for a meet somebody else hosts, as the file their meet manager asks for.
 *
 * Members register for an away meet through the same wizard as for any other; this turns the
 * registrations they completed into the SD3 file the club sends to whoever collects the meet's
 * entries -- a governing body's entry system, the meet manager, the host club -- so the club needs
 * no other software to enter a meet.
 *
 * An online entry system typically refuses a whole file when one swimmer in it fails its checks --
 * no registration number, a name or birth date that does not match, a lapsed membership -- and the
 * club fixes it and sends it again. So
 * this does the checks it can before the file exists, and leaves out the swimmers who would fail
 * them, with the reason, for somebody to fix or to enter by hand in the entry system:
 *
 * - **no registration number** -- neither on the meet swimmer nor on the member's governing-body registration;
 * - **no date of birth**, or **no gender** an entry file can carry (M or F);
 * - and a relay goes when any of its swimmers does.
 *
 * Registrations nobody finished are not entries at all and are listed separately. An event the
 * meet has no number for cannot be named in the file, so its entries are left out with a warning:
 * the number is the host's, and comes from their meet events file. So are those of an event whose
 * stroke the format has no code for: any other code would be an entry in some other event.
 *
 * **Who goes in is chosen.** Once the file is submitted the club owes the host for every swimmer
 * in it, paid or not, and a host rarely refunds an entry after its deadline. So each swimmer who
 * could go in is a choice with the state of their payment: those who have paid, or have nothing
 * to pay, are in unless left out; those who still owe the club, or were refunded, are out unless
 * put in. plan() without a selection makes that default; plan($include) makes the file the
 * administrator ticked. Before the choice existed, every confirmed registration went in, owing or
 * not.
 */
final class ClubEntryExport
{
    use LocatorAwareTrait;

    /** Where the six-character team code last used is remembered. */
    public const TEAM_CODE_SETTING = 'meet_entries_team_code';

    public const NO_ID = 'no_id';

    /** A swimmer's payment, for the choice of who goes in (see the class comment). */
    public const PAID = 'paid';
    public const FREE = 'free';
    public const OWING = 'owing';
    public const REFUNDED = 'refunded';

    /** The states a swimmer is in the file by default. */
    public const IN_BY_DEFAULT = [self::PAID, self::FREE];
    public const NO_BIRTH_DATE = 'no_birth_date';
    public const NO_GENDER = 'no_gender';

    /** The seeded genders: what SDIF calls them. */

    /** Stroke codes (SwimStrokesTable::codesById()) as SDIF's STROKE Code 012. */
    private const STROKE = ['FR' => 1, 'BK' => 2, 'BR' => 3, 'FL' => 4, 'IM' => 5];
    private const RELAY_STROKE = ['FR' => 6, 'MR' => 7, 'IM' => 7];

    /**
     * Plans made, by selection.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $plans = [];

    public function __construct(private readonly Meet $meet)
    {
    }

    public static function forMeet(int $meetId): self
    {
        $meet = TableRegistry::getTableLocator()->get('Meets')->get($meetId, contain: ['SwimCourses']);
        assert($meet instanceof Meet);

        return new self($meet);
    }

    public function meet(): Meet
    {
        return $this->meet;
    }

    /**
     * What the file will hold and what it will leave out.
     *
     * `swimmers`, `entries` and `relays` are in the shapes Sd3EntryFile::build() describes, and
     * hold only the swimmers chosen. `choices` is every swimmer who could be in the file, chosen or
     * not, with their payment; `included` the meet swimmer ids chosen.
     *
     * @param list<string>|null $include Meet swimmer ids to put in the file; null for the default:
     *   everyone who has paid or has nothing to pay. An id that is not a choice is ignored.
     * @return array{
     *     swimmers: array<string, array<string, mixed>>,
     *     entries: list<array<string, mixed>>,
     *     relays: list<array<string, mixed>>,
     *     dropped: list<array{swimmer: \App\Model\Entity\MeetSwimmer, reasons: list<string>, isMember: bool}>,
     *     incomplete: list<\App\Model\Entity\MeetSwimmer>,
     *     droppedRelays: list<string>,
     *     unnumbered: list<string>,
     *     unwritable: list<string>,
     *     poolUnknown: bool,
     *     noTime: int,
     *     choices: list<array{swimmer: \App\Model\Entity\MeetSwimmer, state: string, owed: float, events: int, byClub: bool}>,
     *     included: list<string>,
     * }
     */
    public function plan(?array $include = null): array
    {
        $key = $include === null ? '' : implode(',', $include);
        if (isset($this->plans[$key])) {
            return $this->plans[$key];
        }

        $strokes = $this->fetchTable('SwimStrokes')->codesById();
        $swimmerRows = $this->fetchTable('MeetSwimmers')->find()
            ->where(['MeetSwimmers.meet_id' => $this->meet->id])
            ->contain([
                'MeetSwimmerRegistrations' => fn($q) => $q->contain([
                    'MeetRegistrationEvents' => fn($q2) => $q2->contain([
                        'MeetSessionEvents' => [
                            'MeetSessions',
                            'SwimEvents' => ['SwimEventDefinitions'],
                        ],
                    ]),
                ]),
            ])
            ->orderBy(['MeetSwimmers.last_name' => 'ASC', 'MeetSwimmers.first_name' => 'ASC'])
            ->all()
            ->toList();

        $userIds = [];
        foreach ($swimmerRows as $row) {
            if ($row->get('user_id') !== null) {
                $userIds[] = (string)$row->get('user_id');
            }
        }
        $memberIds = $this->memberIds($userIds);

        $swimmers = [];
        $entries = [];
        $dropped = [];
        $incomplete = [];
        $unnumbered = [];
        $unwritable = [];
        $noTime = 0;
        $choices = [];
        $included = [];

        foreach ($swimmerRows as $swimmer) {
            assert($swimmer instanceof MeetSwimmer);
            $confirmed = array_filter(
                $swimmer->meet_swimmer_registrations ?? [],
                fn($r): bool => $r->registration_status === 'confirmed',
            );
            if (!$confirmed) {
                if ($swimmer->meet_swimmer_registrations) {
                    $incomplete[] = $swimmer;
                }
                continue;
            }

            $id = trim((string)$swimmer->registration_number)
                ?: ($swimmer->user_id !== null ? ($memberIds[$swimmer->user_id] ?? '') : '');
            $sex = self::sex((int)$swimmer->swim_gender_id);
            $reasons = [];
            if ($id === '') {
                $reasons[] = self::NO_ID;
            }
            if ($swimmer->date_of_birth === null) {
                $reasons[] = self::NO_BIRTH_DATE;
            }
            if ($sex === null || $sex === 'X') {
                $reasons[] = self::NO_GENDER;
            }
            if ($reasons) {
                $dropped[] = ['swimmer' => $swimmer, 'reasons' => $reasons, 'isMember' => $swimmer->user_id !== null];
                continue;
            }

            $events = [];
            foreach ($confirmed as $registration) {
                foreach ($registration->meet_registration_events ?? [] as $regEvent) {
                    $events[(int)$regEvent->meet_session_event_id] = true;
                }
            }
            [$state, $owed] = self::payment($confirmed);
            $choices[] = [
                'swimmer' => $swimmer,
                'state' => $state,
                'owed' => $owed,
                'events' => count($events),
                'byClub' => array_filter($confirmed, fn($r): bool => AdminEntries::isClubs($r)) !== [],
            ];
            $chosen = $include === null
                ? in_array($state, self::IN_BY_DEFAULT, true)
                : in_array((string)$swimmer->id, $include, true);
            if (!$chosen) {
                continue;
            }
            $included[] = (string)$swimmer->id;

            $swimmers[$swimmer->id] = [
                'last' => (string)$swimmer->last_name,
                'first' => (string)$swimmer->first_name,
                'id' => $id,
                'birth' => $swimmer->date_of_birth,
                'sex' => $sex,
                'age' => $this->meet->ageOn($swimmer->date_of_birth),
            ];

            // An event entered twice -- by the member and by the club -- is one entry.
            $entered = [];
            foreach ($confirmed as $registration) {
                foreach ($registration->meet_registration_events ?? [] as $regEvent) {
                    if (isset($entered[(int)$regEvent->meet_session_event_id])) {
                        continue;
                    }
                    $entered[(int)$regEvent->meet_session_event_id] = true;
                    $sessionEvent = $regEvent->meet_session_event;
                    $definition = $sessionEvent?->swim_event?->swim_event_definition;
                    if ($sessionEvent === null || $definition === null || $definition->is_relay) {
                        continue;
                    }
                    if ($sessionEvent->event_number === null) {
                        $unnumbered[$sessionEvent->id] = $this->eventLabel($sessionEvent, $strokes);
                        continue;
                    }
                    $stroke = self::STROKE[$strokes[$definition->swim_stroke_id] ?? ''] ?? null;
                    if ($stroke === null) {
                        $unwritable[$sessionEvent->id] = $this->eventLabel($sessionEvent, $strokes);
                        continue;
                    }
                    if ($regEvent->seed_time === null) {
                        $noTime++;
                    }
                    $entries[] = [
                        'swimmer' => $swimmer->id,
                        'number' => $sessionEvent->event_number,
                        'eventLetter' => $sessionEvent->event_letter,
                        'sex' => self::sex((int)$sessionEvent->swim_event->swim_gender_id) ?? 'X',
                        'distance' => (int)$this->metres($sessionEvent),
                        'stroke' => $stroke,
                        'ageMin' => $sessionEvent->age_min,
                        'ageMax' => $sessionEvent->age_max,
                        'date' => $sessionEvent->meet_session?->date,
                        'seed' => $regEvent->seed_time,
                    ];
                }
            }
        }

        usort(
            $entries,
            fn(array $a, array $b): int => [$a['number'], (string)$a['eventLetter'], $a['swimmer']]
                <=> [$b['number'], (string)$b['eventLetter'], $b['swimmer']],
        );
        [$relays, $droppedRelays] = $this->relays($swimmers, $strokes, $unnumbered, $unwritable);

        return $this->plans[$key] = [
            'swimmers' => $swimmers,
            'entries' => $entries,
            'relays' => $relays,
            'dropped' => $dropped,
            'incomplete' => $incomplete,
            'droppedRelays' => $droppedRelays,
            'unnumbered' => array_values($unnumbered),
            'unwritable' => array_values(array_unique($unwritable)),
            'poolUnknown' => $this->poolLength() === null,
            'noTime' => $noTime,
            'choices' => $choices,
            'included' => $included,
        ];
    }

    /**
     * Where a swimmer's confirmed registrations leave their payment, and what they still owe.
     *
     * Owing wins over the rest: a member who paid for their own events but not for those the club
     * added still owes the club.
     *
     * @param array<\Cake\Datasource\EntityInterface> $registrations Confirmed registrations.
     * @return array{0: string, 1: float}
     */
    public static function payment(array $registrations): array
    {
        $owed = 0.0;
        $states = [];
        foreach ($registrations as $registration) {
            $status = (string)$registration->get('payment_status');
            $amount = (float)$registration->get('total_amount');
            if (in_array($status, ['pending', 'failed'], true) && $amount > 0) {
                $owed += $amount;
            }
            $states[$status] = true;
        }
        if ($owed > 0) {
            return [self::OWING, round($owed, 2)];
        }
        if (isset($states['refunded'])) {
            return [self::REFUNDED, 0.0];
        }

        return [isset($states['paid']) ? self::PAID : self::FREE, 0.0];
    }

    /**
     * The file itself.
     *
     * @param array{code: string, name: string, short: string} $team
     * @param array{name: string, phone: string} $contact
     * @param \DateTimeInterface|null $now When the file is made.
     * @param list<string>|null $include The swimmers chosen (see plan()).
     */
    public function file(array $team, array $contact, ?DateTimeInterface $now = null, ?array $include = null): string
    {
        $plan = $this->plan($include);
        $start = $this->meet->start_datetime ?? new DateTime();

        return Sd3EntryFile::build(
            [
                'name' => (string)$this->meet->name,
                // Left blank, as Team Manager left them in the file REMS accepted: the team code is
                // no longer province-and-club, and the meet's own city is not something we hold.
                'city' => '',
                'province' => '',
                'start' => $start,
                'end' => $this->meet->end_datetime ?? $start,
                'course' => $this->course(),
            ],
            $team,
            $plan['swimmers'],
            $plan['entries'],
            $plan['relays'],
            $contact + ['software' => 'Open Swim Club', 'version' => (string)(env('APP_VERSION') ?: '')],
            $now ?? new DateTime(),
        );
    }

    /**
     * A file name a person can tell apart from the next one: the meet and the day it was made. A
     * test meet's starts with TEST-, so it is never the one uploaded to the governing body.
     */
    public function fileName(?DateTimeInterface $now = null): string
    {
        $name = (string)$this->meet->name;
        if ($this->meet->is_test) {
            $name = (string)preg_replace('/^' . preg_quote(trim(TestMeets::NAME_PREFIX), '/') . '\s*/u', '', $name);
        }
        $slug = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-');

        return sprintf(
            '%s%s-entries-%s.sd3',
            $this->meet->is_test ? TestMeets::FILE_PREFIX : '',
            $slug ?: 'meet',
            ($now ?? new DateTime())->format('Y-m-d'),
        );
    }

    /** The letter a file writes for a gender. */
    private static function sex(int $genderId): ?string
    {
        return array_search($genderId, SwimGender::IDS, true) ?: null;
    }

    /**
     * Each member's registration number: the number on their most recent governing-body registration that has one.
     * The ID does not change from season to season, so last season's will do when this season's
     * row was saved without it. Each body has numbers of its own, so only those of the body the season
     * of the meet is under; of any body when that season names none.
     *
     * @param list<string> $userIds
     * @return array<string, string>
     */
    private function memberIds(array $userIds): array
    {
        if (!$userIds) {
            return [];
        }
        $season = $this->meet->start_datetime === null ? null : $this->fetchTable('Seasons')
            ->find('covering', day: new Date($this->meet->start_datetime->format('Y-m-d')))
            ->contain(['ClubGoverningBodyYears'])
            ->first();
        $body = $season?->get('club_governing_body_year')?->get('club_governing_body_id');
        $rows = $this->fetchTable('ClubGoverningBodyRegistrations')->unhydratedFind()
            ->select([
                'user_id' => 'ClubGoverningBodyRegistrations.user_id',
                'number' => 'ClubGoverningBodyRegistrations.registration_number',
            ])
            ->innerJoinWith('ClubGoverningBodyYears')
            ->where([
                'ClubGoverningBodyRegistrations.user_id IN' => array_values(array_unique($userIds)),
                'ClubGoverningBodyRegistrations.registration_number IS NOT' => null,
                'ClubGoverningBodyRegistrations.registration_number !=' => '',
            ])
            ->where($body === null ? [] : ['ClubGoverningBodyYears.club_governing_body_id' => $body])
            ->orderBy(['ClubGoverningBodyYears.start_date' => 'DESC'])
            ->all();

        $ids = [];
        foreach ($rows as $row) {
            $ids[(string)$row['user_id']] ??= trim((string)$row['number']);
        }

        return $ids;
    }

    /**
     * Relay teams, lettered A, B, C… per event in the order they were made.
     *
     * @param array<string, array<string, mixed>> $swimmers Swimmers going in the file.
     * @param array<int, string> $strokes
     * @param array<int|string, string> $unnumbered Filled with events that have no number.
     * @param array<int|string, string> $unwritable Filled with events the format has no stroke for.
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    private function relays(array $swimmers, array $strokes, array &$unnumbered, array &$unwritable): array
    {
        // The meet's events first, rather than a join through MeetSessions: it is translated, and
        // the Translate behaviour turns such a join into an eager load (see CONTRIBUTING.md, Gotchas).
        $sessionIds = $this->fetchTable('MeetSessions')->find()
            ->select(['MeetSessions.id'])
            ->where(['MeetSessions.meet_id' => $this->meet->id])
            ->all()
            ->extract('id')
            ->toList();
        if (!$sessionIds) {
            return [[], []];
        }
        $teams = $this->fetchTable('MeetRelayTeams')->find()
            ->contain([
                'MeetRelayTeamMembers' => fn($q) => $q->orderBy(['MeetRelayTeamMembers.position' => 'ASC']),
                'MeetSessionEvents' => ['MeetSessions', 'SwimEvents' => ['SwimEventDefinitions']],
            ])
            ->innerJoinWith('MeetSessionEvents')
            ->where(['MeetSessionEvents.meet_session_id IN' => $sessionIds])
            ->orderBy(['MeetRelayTeams.meet_session_event_id' => 'ASC', 'MeetRelayTeams.id' => 'ASC'])
            ->all();

        $relays = [];
        $dropped = [];
        $letters = [];
        foreach ($teams as $team) {
            assert($team instanceof MeetRelayTeam);
            $sessionEvent = $team->meet_session_event;
            $definition = $sessionEvent?->swim_event?->swim_event_definition;
            if ($sessionEvent === null || $definition === null) {
                continue;
            }
            $label = $this->eventLabel($sessionEvent, $strokes);
            if ($sessionEvent->event_number === null) {
                $unnumbered[$sessionEvent->id] = $label;
                continue;
            }
            $stroke = self::RELAY_STROKE[$strokes[$definition->swim_stroke_id] ?? ''] ?? null;
            if ($stroke === null) {
                $unwritable[$sessionEvent->id] = $label;
                continue;
            }
            $legs = array_map(fn($m): string => (string)$m->meet_swimmer_id, $team->meet_relay_team_members ?? []);
            $missing = array_filter($legs, fn(string $key): bool => !isset($swimmers[$key]));
            if (!$legs || $missing) {
                $dropped[] = sprintf('%s — %s', $label, $team->team_name ?: __('team {0}', $team->id));
                continue;
            }
            $letters[$sessionEvent->id] = ($letters[$sessionEvent->id] ?? 0) + 1;
            $relays[] = [
                'letter' => chr(ord('A') + min($letters[$sessionEvent->id] - 1, 25)),
                'number' => $sessionEvent->event_number,
                'eventLetter' => $sessionEvent->event_letter,
                'sex' => self::sex((int)$sessionEvent->swim_event->swim_gender_id) ?? 'X',
                'distance' => (int)$this->metres($sessionEvent),
                'stroke' => $stroke,
                'ageMin' => $sessionEvent->age_min,
                'ageMax' => $sessionEvent->age_max,
                'date' => $sessionEvent->meet_session?->date,
                'seed' => $team->seed_time,
                'legs' => $legs,
            ];
        }

        return [$relays, $dropped];
    }

    /** S or L. With no pool known the file still has to say one, and the plan says so (`poolUnknown`). */
    private function course(): string
    {
        return $this->poolLength() === 50 ? 'L' : 'S';
    }

    /** 25 or 50: the meet's pool, or the one its sessions agree on. Null when neither says. */
    private function poolLength(): ?int
    {
        $length = (int)($this->meet->swim_course->distance ?? 0);
        if ($length === 0) {
            $lengths = $this->fetchTable('MeetSessions')->find()
                ->contain(['SwimCourses'])
                ->where(['MeetSessions.meet_id' => $this->meet->id])
                ->all()
                ->map(fn($session): int => (int)($session->get('swim_course')?->get('distance') ?? 0))
                ->filter()
                ->toList();
            $lengths = array_values(array_unique($lengths));
            $length = count($lengths) === 1 ? $lengths[0] : 0;
        }

        return in_array($length, [25, 50], true) ? $length : null;
    }

    private function metres(object $sessionEvent): float
    {
        $event = $sessionEvent->swim_event;

        return (float)($event->custom_distance_in_metres ?? $event->swim_event_definition->distance ?? 0);
    }

    /** @param array<int, string> $strokes */
    private function eventLabel(object $sessionEvent, array $strokes): string
    {
        $definition = $sessionEvent->swim_event?->swim_event_definition;

        return sprintf(
            '%dm %s',
            (int)$this->metres($sessionEvent),
            $strokes[$definition?->swim_stroke_id] ?? '?',
        );
    }
}
