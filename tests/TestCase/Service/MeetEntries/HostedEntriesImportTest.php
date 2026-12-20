<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\MeetEntries;

use App\Lib\Sdif\SdifReader;
use App\Model\Entity\Meet;
use App\Service\MeetEntries\HostedEntriesImport;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Lib\Sdif\SdifReaderTest;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Another club's entries become this meet's swimmers, entries and relays -- and a corrected file
 * replaces what the first one put there, without touching what swimmers entered themselves.
 */
class HostedEntriesImportTest extends AppTestCase
{
    private const MEET = 97901;
    private const SESSION = 97901;
    private const WEBSITE_SWIMMER = '9c790000-0000-4000-8000-000000000001';

    /**
     * @var array<string, list<int>>
     */
    private array $added = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $this->ensure('swim_genders', [
            ['id' => 1, 'applies_to_individuals' => 1, 'applies_to_events' => 1],
            ['id' => 2, 'applies_to_individuals' => 1, 'applies_to_events' => 1],
            ['id' => 3, 'applies_to_individuals' => 0, 'applies_to_events' => 1],
        ]);
        $this->ensure('swim_strokes', [['id' => 1, 'code' => 'FR'], ['id' => 2, 'code' => 'BK']]);
        $this->ensure('swim_courses', [['id' => 1, 'distance' => 25], ['id' => 2, 'distance' => 50]]);
        foreach ([[97901, 1, 200, 0], [97902, 2, 100, 0], [97903, 1, 200, 1]] as [$id, $stroke, $metres, $relay]) {
            $c->insert('swim_event_definitions', ['id' => $id, 'swim_event_type_id' => 1, 'swim_stroke_id' => $stroke, 'distance' => $metres, 'is_custom_distance' => 0, 'is_relay' => $relay]);
            $c->insert('swim_events', ['id' => $id, 'swim_event_definition_id' => $id, 'swim_gender_id' => 3]);
        }
        $c->insert('meets', ['id' => self::MEET, 'is_externally_hosted' => 0, 'start_datetime' => '2026-11-07 09:00:00', 'is_published' => 1, 'age_rule' => 'age_on_dec31']);
        $c->insert('meet_sessions', ['id' => self::SESSION, 'meet_id' => self::MEET, 'date' => '2026-11-07', 'swim_course_id' => 1]);
        foreach ([[97901, 97901, 1], [97902, 97902, 3], [97903, 97903, 19]] as [$id, $event, $number]) {
            $c->insert('meet_session_events', ['id' => $id, 'meet_session_id' => self::SESSION, 'swim_event_id' => $event, 'event_number' => $number, 'is_open' => 1, 'display_order' => $number]);
        }
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    protected function tearDown(): void
    {
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->added as $table => $ids) {
            $c->deleteQuery($table)->where(['id IN' => $ids])->execute();
        }
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        parent::tearDown();
    }

    public function testThePreviewWritesNothing(): void
    {
        $summary = $this->importer()->preview($this->file());

        $this->assertSame(['PECBAC'], array_keys($summary));
        $this->assertSame([2, 2, 2, 1], [$summary['PECBAC']['swimmers'], $summary['PECBAC']['newSwimmers'], $summary['PECBAC']['entries'], $summary['PECBAC']['relays']]);
        $this->assertSame('CBAC', $summary['PECBAC']['code']);
        $this->assertSame(0, $this->rowCount('meet_swimmers'));
    }

    public function testAnAgeGroupIsFoundByItsLetter(): void
    {
        ConnectionManager::get('test')->updateQuery('meet_session_events')
            ->set(['event_letter' => 'B'])->where(['id' => 97902])->execute();

        $withLetter = SdifReader::read(SdifReaderTest::file('PECBAC', 'Example Masters Club', 'B'), 'entries.sd3');
        $summary = $this->importer()->preview($withLetter);
        $this->assertSame(2, $summary['PECBAC']['entries'], '3B in the file is event 3B here');
        $this->assertSame([], $summary['PECBAC']['unknownEvents']);

        $plain = $this->importer()->preview($this->file());
        $this->assertSame(['3'], $plain['PECBAC']['unknownEvents'], 'a plain 3 is not 3B: another age group, or another meet');
    }

    public function testTheEntriesBecomeTheMeetsOwn(): void
    {
        $this->importer()->apply($this->file());

        $swimmers = $this->rows('meet_swimmers');
        $this->assertSame(['Arsenault', 'Vasquez'], array_column($swimmers, 'last_name'));
        $this->assertSame(['CBAC', 'CBAC'], array_column($swimmers, 'club_code'));
        $this->assertSame(['7654321', '1234567'], array_column($swimmers, 'registration_number'));

        $registration = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->find()
            ->where(['meet_swimmer_id' => $swimmers[1]['id']])->firstOrFail();
        $this->assertSame('confirmed', $registration->get('registration_status'));
        $this->assertSame(16530, $this->seed($swimmers[1]['id'], 97901));

        $relay = TableRegistry::getTableLocator()->get('MeetRelayTeams')->find()
            ->contain(['MeetRelayTeamMembers' => fn($q) => $q->orderBy(['position' => 'ASC'])])
            ->where(['meet_session_event_id' => 97903])->firstOrFail();
        $this->assertSame('Example Masters Club A', $relay->get('team_name'));
        $this->assertSame(5810, $relay->get('seed_time'));
        $this->assertSame([$swimmers[1]['id'], $swimmers[0]['id']], array_map(fn($m) => $m->get('meet_swimmer_id'), $relay->get('meet_relay_team_members')));
    }

    /** Times from a 50 m pool went into a 25 m meet looking like any other. */
    public function testTimesFromAPoolOfAnotherLengthAreSaid(): void
    {
        $file = $this->file();
        $this->assertSame([], $this->importer()->preview($file)['PECBAC']['otherCourse']);

        $file['teams']['PECBAC']['entries'][0]['course'] = 'L';
        $file['teams']['PECBAC']['entries'][1]['course'] = 'L'; // and no time, so nothing to say

        $this->assertSame(['1'], $this->importer()->preview($file)['PECBAC']['otherCourse']);
    }

    public function testACorrectedFileReplacesTheClubsEntry(): void
    {
        $this->importer()->apply($this->file());
        $paul = $this->rows('meet_swimmers')[0]['id'];

        // The club sends it again: Paul is no longer swimming, Hélène's seed is faster, no relay.
        $file = $this->file();
        $team = &$file['teams']['PECBAC'];
        $team['entries'] = [['swimmer' => 'id:1234567', 'number' => 1, 'distance' => 200, 'stroke' => 1, 'sex' => 'X', 'seed' => 16000, 'course' => 'S']];
        $team['relays'] = [];
        unset($team);
        $summary = $this->importer()->apply($file);

        $this->assertSame(1, $summary['PECBAC']['removed']);
        $this->assertSame(16000, $this->seed($this->rows('meet_swimmers')[1]['id'], 97901));
        $this->assertSame('cancelled', TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->find()
            ->where(['meet_swimmer_id' => $paul])->firstOrFail()->get('registration_status'));
        $this->assertSame(0, $this->rowCount('meet_relay_teams', ['meet_session_event_id' => 97903]));
    }

    public function testSomebodyWhoRegisteredOnTheWebsiteIsOneSwimmerAndKeepsTheirEntry(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('meet_swimmers', ['id' => self::WEBSITE_SWIMMER, 'meet_id' => self::MEET, 'first_name' => 'HÉLÈNE', 'last_name' => 'Vasquez', 'date_of_birth' => '1980-03-15', 'swim_gender_id' => 2]);
        $c->insert('meet_swimmer_registrations', ['id' => self::WEBSITE_SWIMMER, 'meet_swimmer_id' => self::WEBSITE_SWIMMER, 'registration_status' => 'confirmed', 'payment_status' => 'paid']);
        $c->insert('meet_registration_events', ['meet_swimmer_registration_id' => self::WEBSITE_SWIMMER, 'meet_session_event_id' => 97901, 'seed_time' => 17000]);

        $summary = $this->importer()->apply($this->file());

        $this->assertSame(1, $summary['PECBAC']['newSwimmers'], 'only Paul is new');
        $this->assertSame(1, $summary['PECBAC']['websiteWins']);
        $this->assertSame(1, $this->rowCount('meet_registration_events', ['meet_session_event_id' => 97901, 'meet_swimmer_registration_id IN' => $this->registrationIds(self::WEBSITE_SWIMMER)]));
        $this->assertSame('1234567', TableRegistry::getTableLocator()->get('MeetSwimmers')->get(self::WEBSITE_SWIMMER)->get('registration_number'), 'the ID she did not give is filled in');
    }

    /** A registration somebody started and left is in no heat: it took the club's entry with it. */
    public function testARegistrationNobodyFinishedDoesNotWin(): void
    {
        $this->onTheWebsite('draft');

        $summary = $this->importer()->apply($this->file());

        $this->assertSame(0, $summary['PECBAC']['websiteWins']);
        $this->assertSame(16530, $this->seed(self::WEBSITE_SWIMMER, 97901), 'the file’s entry');
    }

    /** And when they do finish it, they are in one lane, not two. */
    public function testFinishingTheRegistrationTakesTheFilesEntryBack(): void
    {
        $this->onTheWebsite('pending_payment');
        $this->importer()->apply($this->file());
        $registrations = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations');

        $registrations->saveOrFail($registrations->get(self::WEBSITE_SWIMMER)->set('registration_status', 'confirmed'));

        $this->assertSame([self::WEBSITE_SWIMMER], array_column(ConnectionManager::get('test')
            ->selectQuery('meet_swimmer_registration_id', 'meet_registration_events')
            ->where(['meet_session_event_id' => 97901, 'meet_swimmer_registration_id IN' => $this->registrationIds(self::WEBSITE_SWIMMER)])
            ->execute()->fetchAll('num'), 0));
    }

    /** A club with a long code of its own lost its first two letters. */
    #[DataProvider('teamCodes')]
    public function testOnlyARegionIsTakenOffATeamCode(string $team, string $club): void
    {
        $this->assertSame($club, HostedEntriesImport::clubCode($team));
    }

    /** @return array<string, array{string, string}> */
    public static function teamCodes(): array
    {
        return [
            'a province' => ['PECBAC', 'CBAC'],
            'another' => ['onrac', 'RAC'],
            'an American LSC' => ['NEHARB', 'HARB'],
            'no region' => ['RAC', 'RAC'],
            'its own long code' => ['HARBOR', 'HARBOR'],
            'a region and nothing after' => ['ONT', 'ONT'],
        ];
    }

    /** Two clubs of two provinces with one short code: the second file took out the first's relays. */
    public function testAnotherProvincesClubKeepsItsRelays(): void
    {
        $this->importer()->apply($this->file());
        $this->importer()->apply(SdifReader::read(SdifReaderTest::file('ONCBAC', 'Other Club'), 'entries.sd3'));
        $this->assertSame(['Example Masters Club A', 'Other Club A'], $this->relayNames());

        $this->importer()->apply($this->file());
        $this->assertSame(['Example Masters Club A', 'Other Club A'], $this->relayNames(), 'its own are replaced, not added to');
    }

    /** A relay made on the site is the host's, whatever code it was given. */
    public function testARelayMadeHereIsNotTheFilesToTakeOut(): void
    {
        ConnectionManager::get('test')->insert('meet_relay_teams', [
            'meet_session_event_id' => 97903, 'team_name' => 'Mixed Nuts', 'club_code' => 'CBAC',
        ]);

        $this->importer()->apply($this->file());

        $this->assertSame(['Example Masters Club A', 'Mixed Nuts'], $this->relayNames());
    }

    /** @return list<string> */
    private function relayNames(): array
    {
        return array_column(ConnectionManager::get('test')->selectQuery('team_name', 'meet_relay_teams')
            ->where(['meet_session_event_id' => 97903])->orderBy(['team_name' => 'ASC'])->execute()->fetchAll('num'), 0);
    }

    private function onTheWebsite(string $status): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('meet_swimmers', ['id' => self::WEBSITE_SWIMMER, 'meet_id' => self::MEET, 'first_name' => 'Hélène', 'last_name' => 'Vasquez', 'date_of_birth' => '1980-03-15', 'swim_gender_id' => 2]);
        $c->insert('meet_swimmer_registrations', ['id' => self::WEBSITE_SWIMMER, 'meet_swimmer_id' => self::WEBSITE_SWIMMER, 'registration_status' => $status, 'payment_status' => 'pending']);
        $c->insert('meet_registration_events', ['meet_swimmer_registration_id' => self::WEBSITE_SWIMMER, 'meet_session_event_id' => 97901, 'seed_time' => 17000]);
    }

    /** @return array<string, mixed> */
    private function file(): array
    {
        return SdifReader::read(SdifReaderTest::file('PECBAC', 'Example Masters Club'), 'entries.sd3');
    }

    private function importer(): HostedEntriesImport
    {
        $meet = TableRegistry::getTableLocator()->get('Meets')->get(self::MEET);
        assert($meet instanceof Meet);

        return new HostedEntriesImport($meet);
    }

    private function seed(string $swimmerId, int $eventId): ?int
    {
        $row = ConnectionManager::get('test')->selectQuery(['mre.seed_time'])
            ->from(['mre' => 'meet_registration_events'])
            ->innerJoin(['r' => 'meet_swimmer_registrations'], ['r.id = mre.meet_swimmer_registration_id'])
            ->where(['r.meet_swimmer_id' => $swimmerId, 'mre.meet_session_event_id' => $eventId, 'r.registration_status' => 'confirmed'])
            ->execute()->fetch('assoc');

        return $row ? (int)$row['seed_time'] : null;
    }

    /** @return list<string> */
    private function registrationIds(string $swimmerId): array
    {
        return array_column(ConnectionManager::get('test')->selectQuery('id', 'meet_swimmer_registrations')
            ->where(['meet_swimmer_id' => $swimmerId])->execute()->fetchAll('num'), 0);
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $table): array
    {
        return ConnectionManager::get('test')->selectQuery('*', $table)
            ->where(['meet_id' => self::MEET])->orderBy(['last_name' => 'ASC'])->execute()->fetchAll('assoc');
    }

    /** @param array<string, mixed> $where */
    private function rowCount(string $table, array $where = []): int
    {
        $where = $where ?: ['meet_id' => self::MEET];

        return (int)ConnectionManager::get('test')->selectQuery('COUNT(*) n', $table)->where($where)->execute()->fetch('assoc')['n'];
    }

    /** @param list<array<string, mixed>> $rows */
    private function ensure(string $table, array $rows): void
    {
        $c = ConnectionManager::get('test');
        foreach ($rows as $row) {
            if (!$c->selectQuery('id', $table)->where(['id' => $row['id']])->execute()->fetch()) {
                $c->insert($table, $row);
                $this->added[$table][] = (int)$row['id'];
            }
        }
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $swimmerIds = array_column($c->selectQuery('id', 'meet_swimmers')->where(['meet_id' => self::MEET])->execute()->fetchAll('num'), 0);
        if ($swimmerIds) {
            $regIds = array_column($c->selectQuery('id', 'meet_swimmer_registrations')->where(['meet_swimmer_id IN' => $swimmerIds])->execute()->fetchAll('num'), 0);
            if ($regIds) {
                $c->deleteQuery('meet_registration_events')->where(['meet_swimmer_registration_id IN' => $regIds])->execute();
                $c->deleteQuery('meet_swimmer_registrations')->where(['id IN' => $regIds])->execute();
            }
            $c->deleteQuery('meet_relay_team_members')->where(['meet_swimmer_id IN' => $swimmerIds])->execute();
            $c->deleteQuery('meet_swimmers')->where(['id IN' => $swimmerIds])->execute();
        }
        $c->deleteQuery('meet_relay_teams')->where(['meet_session_event_id IN' => [97901, 97902, 97903]])->execute();
        $c->deleteQuery('meet_session_events')->where(['meet_session_id' => self::SESSION])->execute();
        $c->deleteQuery('meet_sessions')->where(['id' => self::SESSION])->execute();
        $c->deleteQuery('meets')->where(['id' => self::MEET])->execute();
        $c->deleteQuery('swim_events')->where(['id IN' => [97901, 97902, 97903]])->execute();
        $c->deleteQuery('swim_event_definitions')->where(['id IN' => [97901, 97902, 97903]])->execute();
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
