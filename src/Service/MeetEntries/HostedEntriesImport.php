<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Model\Entity\Meet;
use App\Model\Entity\SwimGender;
use App\Service\MeetRuleEngineService;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\TableRegistry;

/**
 * Entries other clubs sent for a meet the club hosts, made into the meet's swimmers, registrations,
 * entries and relay teams -- so the heat sheets, the psych sheet and the timing screens see them
 * exactly as they see a swimmer who registered on the website.
 *
 * They arrive as an entry file (App\Lib\Sdif\SdifReader): one club's, or all of them together as
 * the governing body's entry system hands them to the host. Run twice -- once to show the host what would happen, once to do it
 * -- the same code decides both, so the preview cannot promise what the import then does not do.
 *
 * **A club's file is its whole entry.** Importing a club again, from a corrected file or a fresh entry-system
 * download, makes the meet hold what that file holds for that club: entries added, seed times
 * corrected, and entries the new file no longer has taken out. Only what an earlier import put
 * there is ever taken out -- a registration made on the website is the swimmer's own, and stays.
 *
 * **A swimmer is somebody already here when** the meet has them under the same registration number, or under
 * the same name and birth date: a member who registered on the website and is also in the entry system's file
 * is one swimmer, not two. Their website entry for an event wins over the file's, once that
 * registration is confirmed; until then it is in no heat, and the file's entry stands. When it is
 * confirmed later, the file's entry for the same event is taken back (entryTakenBack()).
 *
 * Imported registrations are confirmed and owe nothing here: a visiting club pays the host by
 * invoice, outside this application.
 */
final class HostedEntriesImport
{
    use LocatorAwareTrait;

    /** What `wizard_data` says on a registration this made, so a later import can find its own. */
    public const SOURCE = 'entry_file';

    /** What SDIF puts before a club's own code: a province or territory, or an American LSC. */
    private const REGIONS = [
        'AB', 'BC', 'MB', 'NB', 'NF', 'NL', 'NS', 'NT', 'NU', 'ON', 'PE', 'PQ', 'QC', 'SK', 'YT',
        'AD', 'AK', 'AM', 'AR', 'AZ', 'CA', 'CC', 'CO', 'CT', 'FG', 'FL', 'GA', 'GU', 'HI', 'IA', 'IE', 'IL',
        'IN', 'KY', 'LA', 'LE', 'MA', 'MD', 'ME', 'MI', 'MN', 'MR', 'MS', 'MT', 'MV', 'MW', 'NC', 'ND', 'NE',
        'NI', 'NJ', 'NM', 'NV', 'OH', 'OK', 'OR', 'OZ', 'PC', 'PN', 'PV', 'SC', 'SD', 'SE', 'SI', 'SN', 'SR',
        'ST', 'UT', 'VA', 'VT', 'WI', 'WT', 'WV', 'WY',
    ];

    /**
     * @var array<string, \Cake\Datasource\EntityInterface> The meet’s events by number and letter (`12`, `1A`).
     */
    private array $events = [];

    /**
     * @var array<string, int> SDIF stroke codes by meet event number and letter, to catch a file for another meet.
     */
    private array $strokes = [];

    /**
     * @var array<int, string> The pool of each session, S or L, to catch times swum in the other.
     */
    private array $courses = [];

    public function __construct(private readonly Meet $meet)
    {
    }

    /**
     * What importing would do, team by team. Writes nothing.
     *
     * @param array{teams: array<string, array<string, mixed>>} $file SdifReader::read()
     * @return array<string, array<string, mixed>>
     */
    public function preview(array $file): array
    {
        return $this->run($file, false);
    }

    /**
     * @param array{teams: array<string, array<string, mixed>>} $file SdifReader::read()
     * @return array<string, array<string, mixed>>
     */
    public function apply(array $file): array
    {
        $connection = $this->fetchTable('MeetSwimmers')->getConnection();

        return $connection->transactional(fn(): array => $this->run($file, true));
    }

    /**
     * @param array{teams: array<string, array<string, mixed>>} $file
     * @return array<string, array<string, mixed>>
     */
    private function run(array $file, bool $write): array
    {
        $this->loadEvents();
        $summary = [];
        foreach ($file['teams'] as $code => $team) {
            $summary[$code] = $this->team($team, $write);
        }

        return $summary;
    }

    /**
     * @param array<string, mixed> $team
     * @return array<string, mixed>
     */
    private function team(array $team, bool $write): array
    {
        $clubCode = self::clubCode((string)$team['code']);
        $out = [
            'code' => $clubCode,
            'name' => (string)$team['name'],
            'swimmers' => 0,
            'newSwimmers' => 0,
            'entries' => 0,
            'relays' => count($team['relays']),
            'removed' => 0,
            'unknownEvents' => [],
            'mismatched' => [],
            'otherCourse' => [],
            'noId' => [],
            'websiteWins' => 0,
            'ruleProblems' => [],
        ];

        // Entries by swimmer, so each swimmer's whole selection can be checked against the rules.
        $bySwimmer = [];
        foreach ($team['entries'] as $entry) {
            $event = $this->events[(string)$entry['number']] ?? null;
            if ($event === null) {
                $out['unknownEvents'][(string)$entry['number']] = true;
                continue;
            }
            if (($this->strokes[(string)$entry['number']] ?? $entry['stroke']) !== (int)$entry['stroke']) {
                $out['mismatched'][(string)$entry['number']] = true;
            }
            $pool = $this->courses[(int)$event->get('meet_session_id')] ?? null;
            $swumIn = ['1' => 'S', '3' => 'L'][$entry['course']] ?? $entry['course'];
            if ($entry['seed'] !== null && $pool !== null && in_array($swumIn, ['S', 'L'], true) && $swumIn !== $pool) {
                $out['otherCourse'][(string)$entry['number']] = true;
            }
            $bySwimmer[$entry['swimmer']][(int)$event->get('id')] = $entry['seed'];
        }
        $relaySwimmers = [];
        foreach ($team['relays'] as $relay) {
            if (!isset($this->events[(string)$relay['number']])) {
                $out['unknownEvents'][(string)$relay['number']] = true;
            }
            foreach ($relay['legs'] as $key) {
                $relaySwimmers[$key] = true;
            }
        }

        $swimmerIds = [];
        $keptRegistrations = [];
        foreach ($team['swimmers'] as $key => $swimmer) {
            if (!isset($bySwimmer[$key]) && !isset($relaySwimmers[$key])) {
                continue;
            }
            $out['swimmers']++;
            $label = trim($swimmer['first'] . ' ' . $swimmer['last']);
            if ($swimmer['id'] === '') {
                $out['noId'][] = $label;
            }
            $existing = $this->findSwimmer($swimmer);
            if ($existing === null) {
                $out['newSwimmers']++;
            }
            $problems = (new MeetRuleEngineService())
                ->validate((int)$this->meet->id, 0, array_keys($bySwimmer[$key] ?? []), []);
            if ($problems) {
                $out['ruleProblems'][$label] = $problems;
            }
            if (!$write) {
                $out['entries'] += count($bySwimmer[$key] ?? []);
                continue;
            }

            $meetSwimmer = $this->saveSwimmer($existing, $swimmer, $clubCode, (string)$team['name']);
            $swimmerIds[$key] = (string)$meetSwimmer->get('id');
            $registration = $this->registration($meetSwimmer, (string)$team['code']);
            $keptRegistrations[] = (string)$registration->get('id');
            [$saved, $removed, $websiteWins] = $this->saveEntries($meetSwimmer, $registration, $bySwimmer[$key] ?? []);
            $out['entries'] += $saved;
            $out['removed'] += $removed;
            $out['websiteWins'] += $websiteWins;
        }

        if ($write) {
            $out['removed'] += $this->withdrawOthers((string)$team['code'], $keptRegistrations);
            $this->saveRelays($team, $clubCode, $swimmerIds);
        }
        $out['unknownEvents'] = array_map('strval', array_keys($out['unknownEvents']));
        $out['mismatched'] = array_map('strval', array_keys($out['mismatched']));
        $out['otherCourse'] = array_map('strval', array_keys($out['otherCourse']));
        sort($out['unknownEvents'], SORT_NATURAL);

        return $out;
    }

    /** The meet's numbered events, and the SDIF stroke each one is. */
    private function loadEvents(): void
    {
        if ($this->events) {
            return;
        }
        $sessionIds = $this->fetchTable('MeetSessions')->find()
            ->select(['MeetSessions.id'])
            ->where(['MeetSessions.meet_id' => $this->meet->id])
            ->all()->extract('id')->toList();
        if (!$sessionIds) {
            return;
        }
        $lengths = $this->fetchTable('SwimCourses')->unhydratedFind()
            ->select(['id', 'distance'])->all()->combine('id', 'distance')->toArray();
        $pools = $this->fetchTable('MeetSessions')->find()
            ->select(['MeetSessions.id', 'MeetSessions.swim_course_id'])
            ->where(['MeetSessions.meet_id' => $this->meet->id])
            ->all();
        foreach ($pools as $pool) {
            $letter = [25 => 'S', 50 => 'L'][(int)($lengths[$pool->get('swim_course_id')] ?? 0)] ?? null;
            if ($letter !== null) {
                $this->courses[(int)$pool->get('id')] = $letter;
            }
        }
        $codes = $this->fetchTable('SwimStrokes')->codesById();
        $events = $this->fetchTable('MeetSessionEvents')->find()
            ->contain(['SwimEvents' => ['SwimEventDefinitions']])
            ->where([
                'MeetSessionEvents.meet_session_id IN' => $sessionIds,
                'MeetSessionEvents.event_number IS NOT' => null,
            ])
            ->all();
        foreach ($events as $event) {
            $number = MeetEventsImport::code((int)$event->get('event_number'), $event->get('event_letter'));
            $this->events[$number] = $event;
            $definition = $event->get('swim_event')?->get('swim_event_definition');
            $code = $codes[(int)$definition?->get('swim_stroke_id')] ?? '';
            $this->strokes[$number] = $definition?->get('is_relay')
                ? ($code === 'MR' ? 7 : 6)
                : (['FR' => 1, 'BK' => 2, 'BR' => 3, 'FL' => 4, 'IM' => 5][$code] ?? 0);
        }
    }

    /** @param array<string, mixed> $swimmer */
    private function findSwimmer(array $swimmer): ?EntityInterface
    {
        $table = $this->fetchTable('MeetSwimmers');
        if ($swimmer['id'] !== '') {
            $found = $table->find()
                ->where(['meet_id' => $this->meet->id, 'registration_number' => $swimmer['id']])
                ->first();
            if ($found !== null) {
                return $found;
            }
        }
        if ($swimmer['birth'] === null) {
            return null;
        }

        // The columns' collation is case- and accent-insensitive, so `TREMBLAY, HELENE` from a file
        // finds the Hélène Vasquez who registered on the website.
        return $table->find()->where([
            'meet_id' => $this->meet->id,
            'last_name' => (string)$swimmer['last'],
            'first_name' => (string)$swimmer['first'],
            'date_of_birth' => $swimmer['birth'],
        ])->first();
    }

    /** @param array<string, mixed> $swimmer */
    private function saveSwimmer(
        ?EntityInterface $existing,
        array $swimmer,
        string $clubCode,
        string $clubName,
    ): EntityInterface {
        $table = $this->fetchTable('MeetSwimmers');
        if ($existing !== null) {
            // Somebody already here: fill in what they lack, never overwrite what they said.
            $fill = [
                'registration_number' => $swimmer['id'],
                'date_of_birth' => $swimmer['birth'],
                'club_code' => $clubCode,
                'club_name' => $clubName,
            ];
            foreach ($fill as $field => $value) {
                $empty = $existing->get($field) === null || $existing->get($field) === '';
                if ($empty && $value !== null && $value !== '') {
                    $existing->set($field, $value);
                }
            }
            if ($existing->isDirty()) {
                $table->saveOrFail($existing);
            }

            return $existing;
        }

        return $table->saveOrFail($table->newEntity([
            'meet_id' => $this->meet->id,
            'first_name' => (string)$swimmer['first'],
            'last_name' => (string)$swimmer['last'],
            'date_of_birth' => $swimmer['birth'],
            'swim_gender_id' => SwimGender::IDS[$swimmer['sex']] ?? null,
            'club_code' => $clubCode,
            'club_name' => mb_substr($clubName, 0, 100),
            'registration_number' => $swimmer['id'] !== '' ? $swimmer['id'] : null,
            'is_registered_with_governing_body' => $swimmer['id'] !== '',
        ]));
    }

    /** The registration an earlier import of this team made for the swimmer, or a new one. */
    private function registration(EntityInterface $swimmer, string $teamCode): EntityInterface
    {
        $table = $this->fetchTable('MeetSwimmerRegistrations');
        foreach ($table->find()->where(['meet_swimmer_id' => $swimmer->get('id')])->all() as $registration) {
            if (self::madeBy($registration, $teamCode)) {
                if ($registration->get('registration_status') !== 'confirmed') {
                    $registration->set('registration_status', 'confirmed');
                    $table->saveOrFail($registration);
                }

                return $registration;
            }
        }

        return $table->saveOrFail($table->newEntity([
            'meet_swimmer_id' => $swimmer->get('id'),
            'registration_status' => 'confirmed',
            'payment_status' => 'not_required',
            'wizard_step' => 0,
            'wizard_data' => json_encode(['source' => self::SOURCE, 'team' => $teamCode]),
        ]));
    }

    /**
     * The swimmer's entries on this registration made to match the file.
     *
     * @param array<int, int|null> $wanted Seed times by meet session event id.
     * @return array{0: int, 1: int, 2: int} Saved, removed, and left to the swimmer's own registration.
     */
    private function saveEntries(EntityInterface $swimmer, EntityInterface $registration, array $wanted): array
    {
        $table = $this->fetchTable('MeetRegistrationEvents');
        $registrationIds = $this->fetchTable('MeetSwimmerRegistrations')->find()
            ->select(['id'])
            ->where([
                'meet_swimmer_id' => $swimmer->get('id'),
                'id !=' => $registration->get('id'),
                'registration_status' => 'confirmed',
            ])
            ->all()->extract('id')->toList();
        $ownEntries = $registrationIds
            ? $table->find()
                ->select(['meet_session_event_id'])
                ->where(['meet_swimmer_registration_id IN' => $registrationIds])
                ->all()->extract('meet_session_event_id')->toList()
            : [];

        $saved = 0;
        $websiteWins = 0;
        $have = $table->find()
            ->where(['meet_swimmer_registration_id' => $registration->get('id')])
            ->all()->indexBy('meet_session_event_id')->toArray();
        foreach ($wanted as $eventId => $seed) {
            if (in_array($eventId, $ownEntries, false)) {
                $websiteWins++;
                continue;
            }
            $row = $have[$eventId] ?? $table->newEntity([
                'meet_swimmer_registration_id' => $registration->get('id'),
                'meet_session_event_id' => $eventId,
            ]);
            $row->set('seed_time', $seed);
            $table->saveOrFail($row);
            $saved++;
        }

        $removed = 0;
        foreach ($have as $eventId => $row) {
            if (!array_key_exists((int)$eventId, $wanted)) {
                $table->delete($row);
                $removed++;
            }
        }

        return [$saved, $removed, $websiteWins];
    }

    /**
     * Withdraw this team's swimmers an earlier import entered and this file no longer has.
     *
     * @param list<string> $kept Registrations this import used.
     */
    private function withdrawOthers(string $teamCode, array $kept): int
    {
        $registrations = $this->fetchTable('MeetSwimmerRegistrations');
        $events = $this->fetchTable('MeetRegistrationEvents');
        $removed = 0;
        $candidates = $registrations->find()
            ->innerJoinWith('MeetSwimmers', fn($q) => $q->where(['MeetSwimmers.meet_id' => $this->meet->id]))
            ->where(['MeetSwimmerRegistrations.registration_status' => 'confirmed'])
            ->all();
        foreach ($candidates as $registration) {
            if (in_array((string)$registration->get('id'), $kept, true) || !self::madeBy($registration, $teamCode)) {
                continue;
            }
            // Change History has the registration being cancelled.
            $removed += $events->deleteAll(['meet_swimmer_registration_id' => $registration->get('id')]);
            $registration->set('registration_status', 'cancelled');
            $registrations->save($registration);
        }

        return $removed;
    }

    /**
     * This team's relays, replaced by the file's. A relay made on the site has no team code, and stays;
     * so does one imported before the code was kept, unless it has this club's code and is named as
     * the import names them.
     *
     * @param array<string, mixed> $team
     * @param array<string, string> $swimmerIds Meet swimmer ids by the file's swimmer keys.
     */
    private function saveRelays(array $team, string $clubCode, array $swimmerIds): void
    {
        $teams = $this->fetchTable('MeetRelayTeams');
        $members = $this->fetchTable('MeetRelayTeamMembers');
        $eventIds = array_map(fn($e) => (int)$e->get('id'), $this->events);
        $short = mb_substr((string)$team['name'], 0, 40) ?: $clubCode;
        $teamCode = (string)$team['code'];
        if ($eventIds) {
            $candidates = $teams->find()
                ->where([
                    'meet_session_event_id IN' => $eventIds,
                    'OR' => [
                        'team_code' => $teamCode,
                        // An older import took two letters off every long code.
                        ['team_code IS' => null, 'club_code IN' => [$clubCode, substr($teamCode, 2)]],
                    ],
                ])
                ->all();
            foreach ($candidates as $old) {
                $named = preg_match('/^' . preg_quote($short, '/') . ' [A-Z]$/u', (string)$old->get('team_name'));
                if ($old->get('team_code') === null && $named !== 1) {
                    continue;
                }
                // Change History has the team being deleted.
                $members->deleteAll(['meet_relay_team_id' => $old->get('id')]);
                $teams->delete($old);
            }
        }
        foreach ($team['relays'] as $relay) {
            $event = $this->events[(string)$relay['number']] ?? null;
            if ($event === null) {
                continue;
            }
            $saved = $teams->saveOrFail($teams->newEntity([
                'meet_session_event_id' => $event->get('id'),
                'team_name' => trim($short . ' ' . $relay['letter']),
                'club_code' => $clubCode,
                'team_code' => $teamCode,
                'seed_time' => $relay['seed'],
            ]));
            foreach (array_values($relay['legs']) as $i => $key) {
                if (isset($swimmerIds[$key])) {
                    $members->saveOrFail($members->newEntity([
                        'meet_relay_team_id' => $saved->get('id'),
                        'meet_swimmer_id' => $swimmerIds[$key],
                        'position' => $i + 1,
                    ]));
                }
            }
        }
    }

    /**
     * A swimmer's own registration has just been confirmed: what a club's file entered them in, and
     * they entered themselves, is one entry. Theirs stays. The file may have made its own row for
     * them, so it is the same swimmer under the same name and birth date as well.
     */
    public static function entryTakenBack(EntityInterface $registration): void
    {
        if (self::isFromFile($registration)) {
            return;
        }
        $locator = TableRegistry::getTableLocator();
        $events = $locator->get('MeetRegistrationEvents');
        $theirs = $events->find()
            ->where(['meet_swimmer_registration_id' => $registration->get('id')])
            ->all()->extract('meet_session_event_id')->toList();
        $swimmers = $locator->get('MeetSwimmers');
        $swimmer = $swimmers->find()->where(['id' => $registration->get('meet_swimmer_id')])->first();
        if ($theirs === [] || $swimmer === null) {
            return;
        }
        $same = [(string)$swimmer->get('id')];
        if ($swimmer->get('date_of_birth') !== null) {
            $same = array_merge($same, $swimmers->find()->select(['id'])->where([
                'meet_id' => $swimmer->get('meet_id'),
                'last_name' => (string)$swimmer->get('last_name'),
                'first_name' => (string)$swimmer->get('first_name'),
                'date_of_birth' => $swimmer->get('date_of_birth'),
            ])->all()->extract('id')->toList());
        }
        $others = $locator->get('MeetSwimmerRegistrations')->find()
            ->where(['meet_swimmer_id IN' => $same, 'id !=' => $registration->get('id')])
            ->all();
        foreach ($others as $other) {
            if (self::isFromFile($other)) {
                // Change History has the swimmer's own entries, which take the place of these.
                $events->deleteAll([
                    'meet_swimmer_registration_id' => $other->get('id'),
                    'meet_session_event_id IN' => $theirs,
                ]);
            }
        }
    }

    private static function isFromFile(EntityInterface $registration): bool
    {
        $data = json_decode((string)$registration->get('wizard_data'), true);

        return is_array($data) && ($data['source'] ?? null) === self::SOURCE;
    }

    private static function madeBy(EntityInterface $registration, string $teamCode): bool
    {
        $data = json_decode((string)$registration->get('wizard_data'), true);

        return is_array($data) && ($data['source'] ?? null) === self::SOURCE && ($data['team'] ?? null) === $teamCode;
    }

    /**
     * The code a heat sheet shows: SDIF's team code is the region's two letters and the club's,
     * and only the club's is how swimmers know it (`PECBAC` is CBAC). A long code that starts with
     * no region is the club's own, whole.
     */
    public static function clubCode(string $teamCode): string
    {
        $code = strtoupper(trim($teamCode));

        return strlen($code) > 4 && in_array(substr($code, 0, 2), self::REGIONS, true) ? substr($code, 2) : $code;
    }
}
