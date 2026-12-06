<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Lib\Sdif\Sd3EntryFile;
use App\Model\Entity\Meet;
use App\Model\Entity\MeetRelayTeam;
use App\Model\Entity\MeetSwimmer;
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
 * the number is the host's, and comes from their meet events file.
 */
final class ClubEntryExport
{
    use LocatorAwareTrait;

    /** Where the six-character team code last used is remembered. */
    public const TEAM_CODE_SETTING = 'meet_entries_team_code';

    public const NO_ID = 'no_id';
    public const NO_BIRTH_DATE = 'no_birth_date';
    public const NO_GENDER = 'no_gender';

    /** The seeded genders: what SDIF calls them. */
    private const SEX = [1 => 'M', 2 => 'F', 3 => 'X'];

    /** Stroke codes (SwimStrokesTable::codesById()) as SDIF's STROKE Code 012. */
    private const STROKE = ['FR' => 1, 'BK' => 2, 'BR' => 3, 'FL' => 4, 'IM' => 5];
    private const RELAY_STROKE = ['FR' => 6, 'MR' => 7, 'IM' => 7];

    private ?array $plan = null;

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
     * `swimmers`, `entries` and `relays` are in the shapes Sd3EntryFile::build() describes.
     *
     * @return array{
     *     swimmers: array<string, array<string, mixed>>,
     *     entries: list<array<string, mixed>>,
     *     relays: list<array<string, mixed>>,
     *     dropped: list<array{swimmer: \App\Model\Entity\MeetSwimmer, reasons: list<string>, isMember: bool}>,
     *     incomplete: list<\App\Model\Entity\MeetSwimmer>,
     *     droppedRelays: list<string>,
     *     unnumbered: list<string>,
     *     noTime: int,
     * }
     */
    public function plan(): array
    {
        if ($this->plan !== null) {
            return $this->plan;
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
        $noTime = 0;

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
            $sex = self::SEX[(int)$swimmer->swim_gender_id] ?? null;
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

            $swimmers[$swimmer->id] = [
                'last' => (string)$swimmer->last_name,
                'first' => (string)$swimmer->first_name,
                'id' => $id,
                'birth' => $swimmer->date_of_birth,
                'sex' => $sex,
                'age' => $this->ageOf($swimmer->date_of_birth),
            ];

            foreach ($confirmed as $registration) {
                foreach ($registration->meet_registration_events ?? [] as $regEvent) {
                    $sessionEvent = $regEvent->meet_session_event;
                    $definition = $sessionEvent?->swim_event?->swim_event_definition;
                    if ($sessionEvent === null || $definition === null || $definition->is_relay) {
                        continue;
                    }
                    if ($sessionEvent->event_number === null) {
                        $unnumbered[$sessionEvent->id] = $this->eventLabel($sessionEvent, $strokes);
                        continue;
                    }
                    if ($regEvent->seed_time === null) {
                        $noTime++;
                    }
                    $entries[] = [
                        'swimmer' => $swimmer->id,
                        'number' => $sessionEvent->event_number,
                        'eventLetter' => $sessionEvent->event_letter,
                        'sex' => self::SEX[(int)$sessionEvent->swim_event->swim_gender_id] ?? 'X',
                        'distance' => (int)$this->metres($sessionEvent),
                        'stroke' => self::STROKE[$strokes[$definition->swim_stroke_id] ?? ''] ?? 1,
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
        [$relays, $droppedRelays] = $this->relays($swimmers, $strokes, $unnumbered);

        return $this->plan = [
            'swimmers' => $swimmers,
            'entries' => $entries,
            'relays' => $relays,
            'dropped' => $dropped,
            'incomplete' => $incomplete,
            'droppedRelays' => $droppedRelays,
            'unnumbered' => array_values($unnumbered),
            'noTime' => $noTime,
        ];
    }

    /**
     * The file itself.
     *
     * @param array{code: string, name: string, short: string} $team
     * @param array{name: string, phone: string} $contact
     */
    public function file(array $team, array $contact, ?DateTimeInterface $now = null): string
    {
        $plan = $this->plan();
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

    /** A file name a person can tell apart from the next one: the meet and the day it was made. */
    public function fileName(?DateTimeInterface $now = null): string
    {
        $slug = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', (string)$this->meet->name), '-');

        return sprintf('%s-entries-%s.sd3', $slug ?: 'meet', ($now ?? new DateTime())->format('Y-m-d'));
    }

    /**
     * Each member's registration number: the number on their most recent governing-body registration that has one.
     * The ID does not change from season to season, so last season's will do when this season's
     * row was saved without it.
     *
     * @param list<string> $userIds
     * @return array<string, string>
     */
    private function memberIds(array $userIds): array
    {
        if (!$userIds) {
            return [];
        }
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
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    private function relays(array $swimmers, array $strokes, array &$unnumbered): array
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
                'sex' => self::SEX[(int)$sessionEvent->swim_event->swim_gender_id] ?? 'X',
                'distance' => (int)$this->metres($sessionEvent),
                'stroke' => self::RELAY_STROKE[$strokes[$definition->swim_stroke_id] ?? ''] ?? 6,
                'ageMin' => $sessionEvent->age_min,
                'ageMax' => $sessionEvent->age_max,
                'date' => $sessionEvent->meet_session?->date,
                'seed' => $team->seed_time,
                'legs' => $legs,
            ];
        }

        return [$relays, $dropped];
    }

    /**
     * A swimmer's age by the meet's rule: on December 31 of the meet's year (Swimming Canada's,
     * and the default), on its first day, or on a date the meet names.
     */
    private function ageOf(?Date $birth): ?int
    {
        return self::ageAtMeet($this->meet, $birth);
    }

    /** A swimmer's age for a meet, on the day its age rule names. */
    public static function ageAtMeet(Meet $meet, ?Date $birth): ?int
    {
        if ($birth === null) {
            return null;
        }
        $start = $meet->start_datetime ?? new DateTime();
        $on = match ($meet->age_rule) {
            'age_on_start_date' => new Date($start->format('Y-m-d')),
            'age_on_specific_date' => $meet->age_rule_date ?? new Date($start->format('Y') . '-12-31'),
            default => new Date($start->format('Y') . '-12-31'),
        };

        return $birth->diffInYears($on);
    }

    /** S or L: the meet's pool. A 50 m pool is long course; anything else is short. */
    private function course(): string
    {
        return (int)($this->meet->swim_course->distance ?? 25) === 50 ? 'L' : 'S';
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
