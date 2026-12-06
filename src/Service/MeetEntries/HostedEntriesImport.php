<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Model\Entity\Meet;
use App\Service\MeetRuleEngineService;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;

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
 * is one swimmer, not two. Their website entry for an event wins over the file's.
 *
 * Imported registrations are confirmed and owe nothing here: a visiting club pays the host by
 * invoice, outside this application.
 */
final class HostedEntriesImport
{
    use LocatorAwareTrait;

    /** What `wizard_data` says on a registration this made, so a later import can find its own. */
    public const SOURCE = 'entry_file';

    private const GENDER = ['M' => 1, 'F' => 2];

    /**
     * @var array<string, \Cake\Datasource\EntityInterface> The meet’s events by number and letter (`12`, `1A`).
     */
    private array $events = [];

    /**
     * @var array<string, int> SDIF stroke codes by meet event number and letter, to catch a file for another meet.
     */
    private array $strokes = [];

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
            'swim_gender_id' => self::GENDER[$swimmer['sex']] ?? null,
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
                'registration_status !=' => 'cancelled',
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
            $removed += $events->deleteAll(['meet_swimmer_registration_id' => $registration->get('id')]);
            $registration->set('registration_status', 'cancelled');
            $registrations->save($registration);
        }

        return $removed;
    }

    /**
     * This team's relays, replaced by the file's.
     *
     * @param array<string, mixed> $team
     * @param array<string, string> $swimmerIds Meet swimmer ids by the file's swimmer keys.
     */
    private function saveRelays(array $team, string $clubCode, array $swimmerIds): void
    {
        $teams = $this->fetchTable('MeetRelayTeams');
        $members = $this->fetchTable('MeetRelayTeamMembers');
        $eventIds = array_map(fn($e) => (int)$e->get('id'), $this->events);
        if ($eventIds) {
            $replaced = $teams->find()
                ->where(['meet_session_event_id IN' => $eventIds, 'club_code' => $clubCode])
                ->all();
            foreach ($replaced as $old) {
                $members->deleteAll(['meet_relay_team_id' => $old->get('id')]);
                $teams->delete($old);
            }
        }
        $short = mb_substr((string)$team['name'], 0, 40) ?: $clubCode;
        foreach ($team['relays'] as $relay) {
            $event = $this->events[(string)$relay['number']] ?? null;
            if ($event === null) {
                continue;
            }
            $saved = $teams->saveOrFail($teams->newEntity([
                'meet_session_event_id' => $event->get('id'),
                'team_name' => trim($short . ' ' . $relay['letter']),
                'club_code' => $clubCode,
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

    private static function madeBy(EntityInterface $registration, string $teamCode): bool
    {
        $data = json_decode((string)$registration->get('wizard_data'), true);

        return is_array($data) && ($data['source'] ?? null) === self::SOURCE && ($data['team'] ?? null) === $teamCode;
    }

    /**
     * The code a heat sheet shows: SDIF's team code is the province's two letters and the club's,
     * and only the club's is how swimmers know it (`PECBAC` is CBAC).
     */
    public static function clubCode(string $teamCode): string
    {
        $code = strtoupper(trim($teamCode));

        return strlen($code) > 4 && preg_match('/^[A-Z]{2}/', $code) === 1 ? substr($code, 2) : $code;
    }
}
