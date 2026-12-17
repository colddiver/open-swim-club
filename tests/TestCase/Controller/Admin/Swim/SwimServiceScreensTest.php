<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Swim;

use App\Service\Swim\Dto\ParsedClubRosterEntry;
use App\Service\Swim\Dto\ParsedSwimmer;
use App\Service\Swim\MsoService;
use App\Service\Swim\SwimServiceRegistry;
use App\Service\Swim\TimeEntryImporter;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Service\Swim\FakeSwimService;
use App\Test\TestCase\Service\Swim\SwimImportFixtureTrait;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use ReflectionProperty;

/**
 * The swim-service screens, with services that answer from here: who is who on a service, what is
 * imported, and what goes when an identity does.
 */
class SwimServiceScreensTest extends AppTestCase
{
    use IntegrationTestTrait;
    use SwimImportFixtureTrait;

    private const ADMIN = '9cb95300-0000-4000-8000-000000000003';

    private FakeSwimService $fake;
    private FakeSwimService $other;

    /**
     * @var array<string, \App\Service\Swim\SwimServiceInterface>
     */
    private array $registered;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSwimImport();
        $this->clearAdmin();
        ConnectionManager::get('test')->insert('users', [
            'id' => self::ADMIN, 'username' => 'import-admin', 'password' => 'x', 'role' => 'user',
            'email' => 'import-admin@example.test', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Avery', 'last_name' => 'Admin', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->registered = SwimServiceRegistry::all();
        $this->fake = new FakeSwimService('fake');
        $this->other = new FakeSwimService('fake-two');
        $this->services(['fake' => $this->fake, 'fake-two' => $this->other]);
    }

    protected function tearDown(): void
    {
        $this->services($this->registered);
        $this->clearAdmin();
        $this->wipeSwimImport();
        parent::tearDown();
    }

    // ── Who is who ────────────────────────────────────────────────────────────

    /** Two members under one identity would each be given the other's times. */
    #[WithoutErrorHandler]
    public function testAnIdentityBelongsToOneMember(): void
    {
        $this->linked(self::WREN, 'fake', '111');

        $this->send('/admin/swim/swimmers/link', [
            'user_id' => self::ROBIN, 'service_identifier' => 'fake', 'external_id' => '111', 'display_name' => 'Wren',
        ]);
        $this->send('/admin/swim/import-review/link-swimmer', [
            'user_id' => self::ROBIN, 'service_identifier' => 'fake', 'external_id' => '111',
        ]);
        $this->assertResponseCode(409);
        $this->send('/users/update-service-link', ['service_identifier' => 'fake', 'external_id' => '111'], self::ROBIN);
        $this->assertResponseCode(409);

        $this->assertSame([[self::WREN, '111']], $this->links());
    }

    #[WithoutErrorHandler]
    public function testOnlyAnAccountCanBeLinked(): void
    {
        $nobody = '9cb95300-0000-4000-8000-0000000000ff';
        $this->send('/admin/swim/swimmers/link', [
            'user_id' => $nobody, 'service_identifier' => 'fake', 'external_id' => '111', 'display_name' => 'Nobody',
        ]);
        $this->assertResponseCode(302);
        $this->send('/admin/swim/import-review/link-swimmer', [
            'user_id' => $nobody, 'service_identifier' => 'fake', 'external_id' => '111',
        ]);
        $this->assertResponseCode(409);
        $this->send('/admin/swim/import-review/link-swimmer', [
            'user_id' => self::WREN, 'service_identifier' => 'no-such-service', 'external_id' => '111',
        ]);
        $this->assertResponseCode(409);

        $this->assertSame([], $this->links());
    }

    /** One suggestion already somebody's is passed over, and the rest are linked. */
    #[WithoutErrorHandler]
    public function testLinkingEverySuggestionPassesOverOneThatIsTaken(): void
    {
        ConnectionManager::get('test')->insert('swim_service_clubs', [
            'service_identifier' => 'fake', 'club_code' => 'RAC', 'external_club_id' => '9', 'is_own_club' => 1,
        ]);
        $this->linked(self::ADMIN, 'fake', '111');
        $this->fake->roster = [new ParsedClubRosterEntry('Wren Importer', (int)date('Y'), null, 'W', 1, 1)];
        $this->fake->swimmers = [new ParsedSwimmer('111', 'Wren Importer', 'RAC')];

        $this->send('/admin/swim/swimmers/bulk-link', []);

        $this->assertResponseCode(302);
        $this->assertSame([[self::ADMIN, '111']], $this->links());
    }

    // ── Taking an identity off ────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testRemovingAnIdentityLeavesTheTimesItDidNotBring(): void
    {
        $this->meetRow(self::MEET, '2025-03-08 09:00:00', 'Lakeside Open', 'Omnium Lakeside');
        ConnectionManager::get('test')->insert('meet_external_ids', [
            'meet_id' => self::MEET, 'service_identifier' => 'fake', 'external_id' => '7',
        ]);
        $this->linked(self::WREN, 'fake', '111');
        $this->timeByHand(self::WREN, 29000);
        (new TimeEntryImporter())->importDirect(self::WREN, 'fake', [
            $this->parsedMeet('7', 'Lakeside Open', '2025-03-08', $this->swim(30000)),
        ], '111');

        // An identity this member does not have: nothing goes.
        $this->send('/admin/swim/import-review/unlink-swimmer', [
            'user_id' => self::WREN, 'service_identifier' => 'fake', 'external_id' => '222',
        ]);
        $this->assertSame([29000, 30000], array_column($this->timesOf(self::WREN), 'time'));

        $this->send('/admin/swim/import-review/unlink-swimmer', [
            'user_id' => self::WREN, 'service_identifier' => 'fake', 'external_id' => '111',
        ]);
        $this->assertResponseOk();
        $this->assertSame([29000], array_column($this->timesOf(self::WREN), 'time'));
        $this->assertSame([], $this->links());
    }

    #[WithoutErrorHandler]
    public function testAMemberRemovingTheirIdentityKeepsWhatItDidNotBring(): void
    {
        $this->meetRow(self::MEET, '2025-03-08 09:00:00', 'Lakeside Open', 'Omnium Lakeside');
        ConnectionManager::get('test')->insert('meet_external_ids', [
            'meet_id' => self::MEET, 'service_identifier' => 'fake', 'external_id' => '7',
        ]);
        $this->linked(self::WREN, 'fake', '111');
        $this->timeByHand(self::WREN, 29000);

        $this->send('/users/remove-service-link', ['service_identifier' => 'fake', 'external_id' => '111'], self::WREN);

        $this->assertResponseOk();
        $this->assertSame([29000], array_column($this->timesOf(self::WREN), 'time'));
        $this->assertSame([], $this->links());
    }

    // ── Fetching ──────────────────────────────────────────────────────────────

    /** The first identity's service was asked about every identity. */
    #[WithoutErrorHandler]
    public function testEachIdentityIsAskedOfItsOwnService(): void
    {
        $this->linked(self::WREN, 'fake', '111');
        $this->linked(self::WREN, 'fake-two', '222');

        $this->send('/admin/swim/import-review/fetch-swimmer-times', ['user_id' => self::WREN]);

        $this->assertResponseOk();
        $this->assertSame([['meets 111'], ['meets 222']], [$this->fake->asked, $this->other->asked]);
    }

    // ── Reviewing ─────────────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testASessionAlreadyApprovedIsNotRejected(): void
    {
        $session = $this->staged();
        $this->send('/admin/swim/import-review/approve/' . $session, $this->keepAll($session));
        $this->assertCount(1, $this->timesOf(self::WREN));

        $this->send('/admin/swim/import-review/reject/' . $session, []);
        $this->send('/admin/swim/import-review/approve/' . $session, $this->keepAll($session));

        $this->assertSame('imported', $this->statusOf($session));
        $this->assertCount(1, $this->timesOf(self::WREN));
    }

    /** A decision about another session's meet, posted with this one's. */
    #[WithoutErrorHandler]
    public function testApprovingDecidesOnlyItsOwnMeets(): void
    {
        $this->meetRow(self::MEET, '2025-03-08 09:00:00', 'Somewhere Else', 'Ailleurs');
        $mine = $this->staged();
        $theirs = $this->staged(self::ROBIN);
        $staged = $this->stagedMeetId($theirs);

        $this->send('/admin/swim/import-review/approve/' . $mine, $this->keepAll($mine) + [
            'meet' => [$staged => ['action' => 'match', 'meet_id' => self::MEET]],
        ]);

        $this->assertSame('unmatched', TableRegistry::getTableLocator()->get('StagedMeets')->get($staged)->get('status'));
    }

    #[WithoutErrorHandler]
    public function testAMeetThatIsGoneIsSaidAndNothingIsImported(): void
    {
        $session = $this->staged();

        $this->send('/admin/swim/import-review/approve/' . $session, $this->keepAll($session) + [
            'meet' => [$this->stagedMeetId($session) => ['action' => 'match', 'meet_id' => 4_000_000]],
        ]);

        $this->assertRedirectContains('/admin/swim/import-review/review/' . $session);
        $this->assertSame('pending_review', $this->statusOf($session));
        $this->assertSame([], $this->timesOf(self::WREN));
    }

    // ── A meet with more than one id ──────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testAMeetWithTwoIdsIsReadFromBothAndUnlinkedOneAtATime(): void
    {
        $this->twoIds();

        $this->signIn(self::ADMIN);
        $this->get('/admin/swim/meet-import/' . self::MEET);
        $this->assertResponseOk();
        $this->assertSame(['club 7', 'club 8'], $this->fake->asked);
        $this->assertResponseContains('Importer, Wren');
        $this->assertResponseContains('Importer, Robin');

        $this->send('/admin/swim/meet-import/import/' . self::MEET, ['member' => [
            'wren importer' => self::WREN, 'robin importer' => self::ROBIN,
        ]]);
        $this->assertSame([1, 1], [count($this->timesOf(self::WREN)), count($this->timesOf(self::ROBIN))]);

        $this->send('/admin/swim/meet-import/unlink/' . self::MEET, ['external_meet_id' => '7']);
        $this->assertSame(['8'], $this->meetIds());
        $this->assertSame(1, (int)ConnectionManager::get('test')->execute(
            "SELECT COUNT(*) FROM audit_logs WHERE source = 'meet_external_ids' AND type = 'delete' AND user_id = '" . self::ADMIN . "'",
        )->fetch()[0]);
    }

    /** One of the two pages cannot be read: the other's results still can. */
    #[WithoutErrorHandler]
    public function testOnePageThatFailsDoesNotHideTheOther(): void
    {
        $this->twoIds();
        unset($this->fake->clubResults['7']);

        $this->signIn(self::ADMIN);
        $this->get('/admin/swim/meet-import/' . self::MEET);

        $this->assertResponseContains('Importer, Robin');
    }

    #[WithoutErrorHandler]
    public function testOnlyAMeetThatIsHereIsLinked(): void
    {
        $this->send('/admin/swim/meet-import/link/4000000', ['external_meet_id' => '7']);

        $this->assertResponseCode(404);
        $this->assertSame([], $this->meetIds());
    }

    // ── Records ───────────────────────────────────────────────────────────────

    /** The service's page changed, or was an error page: the records went and "0 fetched" was success. */
    #[WithoutErrorHandler]
    public function testARecordPageWithNothingOnItDoesNotEmptyTheRecords(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('swim_record_sets', [
            'id' => 99301, 'service_identifier' => 'mso', 'region_id' => 'K', 'gender' => 'F',
            'region_name' => 'Prince Edward Island', 'country' => 'Canada', 'record_category' => 'Masters',
        ]);
        $c->insert('swim_records', [
            'record_set_id' => 99301, 'is_current' => 1, 'min_age' => 41, 'distance' => 100, 'stroke' => 'Free',
            'course' => 'SCM', 'holder_name' => 'Wren Importer', 'time' => 6000,
        ]);
        $this->services(['mso' => $this->recordsPage('<table class="shadow"></table>')]);

        $this->send('/admin/swim/records/fetch', ['region_id' => 'K', 'gender' => 'F']);

        $this->assertSame(1, $this->rowCount('swim_records', ['record_set_id' => 99301]));
        $this->assertFlashElement('flash/error');
    }

    /** The list is replaced whole: a row that cannot be saved keeps the one that was there. */
    #[WithoutErrorHandler]
    public function testARecordThatCannotBeSavedKeepsTheOldOnes(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('swim_record_sets', [
            'id' => 99301, 'service_identifier' => 'mso', 'region_id' => 'K', 'gender' => 'F',
            'region_name' => 'Prince Edward Island', 'country' => 'Canada', 'record_category' => 'Masters',
        ]);
        $c->insert('swim_records', [
            'record_set_id' => 99301, 'is_current' => 1, 'min_age' => 41, 'distance' => 100, 'stroke' => 'Free',
            'course' => 'SCM', 'holder_name' => 'Wren Importer', 'time' => 6000,
        ]);
        $row = fn(string $name): string => '<tr><td>41-43</td><td>100 Free (SC)</td><td>' . $name
            . '</td><td>RAC</td><td>Open</td><td>1:00.00</td><td>2003</td></tr>';
        $this->services(['mso' => $this->recordsPage(
            '<table class="shadow"><tr></tr>' . $row('Robin') . $row(str_repeat('x', 400)) . '</table>',
        )]);

        $this->send('/admin/swim/records/fetch', ['region_id' => 'K', 'gender' => 'F']);

        $this->assertSame(1, $this->rowCount('swim_records', ['holder_name' => 'Wren Importer']));
    }

    // ── Age groups ────────────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testSettingUpAgeGroupsTwiceMakesThemOnce(): void
    {
        $this->emptyAgeGroups();

        $masters = ['style' => 'masters', 'start_age' => 18, 'first_end_age' => 24, 'group_size' => 5, 'stop_at_age' => 98];
        $this->send('/admin/swim/age-groups/quick-setup', $masters);
        $groups = TableRegistry::getTableLocator()->get('SwimAgeGroups')->unhydratedFind()
            ->orderBy(['min_age' => 'ASC'])->all()->toList();
        $this->assertSame([95, null], [end($groups)['min_age'], end($groups)['max_age']], 'nobody is too old');

        $this->send('/admin/swim/age-groups/quick-setup', $masters);

        $this->assertCount(count($groups), TableRegistry::getTableLocator()->get('SwimAgeGroups')->find()->all());
        $this->assertFlashElement('flash/error');
    }

    #[WithoutErrorHandler]
    public function testAGroupThatCannotBeSavedLeavesNone(): void
    {
        $this->emptyAgeGroups();

        $this->send('/admin/swim/age-groups/quick-setup', ['style' => 'youth', 'groups' => [
            ['min_age' => '8', 'max_age' => '10', 'labels' => ['en' => '8-10', 'fr' => '8-10']],
            ['min_age' => '-5', 'max_age' => '12', 'labels' => ['en' => '11-12', 'fr' => '11-12']],
        ]]);

        $this->assertSame(0, $this->rowCount('swim_age_groups', ['id >' => 0]));
        $this->assertFlashElement('flash/error');
    }

    /** A season that could not be read was left out, and the list looked complete. */
    #[WithoutErrorHandler]
    public function testAllYearsSaysWhichCouldNotBeRead(): void
    {
        $this->ownClub();
        $this->fake->roster = [new ParsedClubRosterEntry('Wren Importer', 2020, null, 'W', 1, 1)];
        $this->fake->rosterFails = [2015];

        $this->signIn(self::ADMIN);
        $this->get('/admin/swim/swimmers?year=all&filter=all');

        $this->assertResponseOk();
        $this->assertContains('roster 2001', $this->fake->asked, 'one bad page does not end it');
        $this->assertResponseContains('These seasons could not be read from FAKE, so the list is not complete: 2015. Open this page again');
    }

    /** With the service down, every season was tried, three times each, twenty seconds a try. */
    #[WithoutErrorHandler]
    public function testAllYearsStopsWhenTheServiceIsDown(): void
    {
        $this->ownClub();
        $this->fake->roster = [new ParsedClubRosterEntry('Wren Importer', 2020, null, 'W', 1, 1)];
        $this->fake->rosterFails = range(2001, (int)date('Y'));

        $this->signIn(self::ADMIN);
        $this->get('/admin/swim/swimmers?year=all&filter=all');

        $this->assertResponseOk();
        $this->assertCount(2, $this->fake->asked);
        $this->assertResponseContains('so the list is not complete: 2001 to ' . date('Y') . '.');
    }

    /** It asked for each swimmer's three latest meets, whichever meet's page the button was on. */
    #[WithoutErrorHandler]
    public function testFetchingAMeetsSplitsReadsThatMeet(): void
    {
        $this->twoIds();
        $c = ConnectionManager::get('test');
        $c->delete('meet_external_ids', ['meet_id' => self::MEET, 'external_id' => '8']);
        $this->linked(self::WREN, 'fake', '111');
        $this->send('/admin/swim/meet-import/import/' . self::MEET, ['member' => ['wren importer' => self::WREN]]);
        $this->assertCount(1, $this->timesOf(self::WREN));
        $this->meetRow(self::OTHER_MEET, '2026-03-08 09:00:00', 'Spring Open', 'Omnium de printemps');
        $c->insert('swim_time_entries', [
            'meet_id' => self::OTHER_MEET, 'swim_event_id' => self::POOL_FREE, 'date' => '2026-03-08', 'time' => 3000,
            'is_valid' => 1, 'splits_fetched' => 0, 'source_service' => 'fake', 'swim_gender_id' => 1,
        ]);
        $later = (int)$c->getDriver()->lastInsertId();
        $c->insert('swim_time_entry_swimmers', ['swim_time_entry_id' => $later, 'user_id' => self::WREN]);
        $c->insert('meet_external_ids', [
            'meet_id' => self::OTHER_MEET, 'service_identifier' => 'fake', 'external_id' => '99',
        ]);
        $this->fake->asked = [];

        $this->send('/admin/swim/meet-import/fetch-splits/' . self::MEET, []);

        $this->assertSame(['meet 7 of 111'], $this->fake->asked);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $data
     */
    private function send(string $url, array $data, string $as = self::ADMIN): void
    {
        $this->signIn($as);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        $this->post($url, $data);
    }

    private function signIn(string $as): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($as), 'stepUpAt' => time()]);
    }

    /**
     * @param array<string, \App\Service\Swim\SwimServiceInterface> $services
     */
    private function services(array $services): void
    {
        // Application::bootstrap() registers the real one again on every request, under its own name.
        (new ReflectionProperty(SwimServiceRegistry::class, 'services'))->setValue(null, $services);
        SwimServiceRegistry::forgetSettings();
    }

    private function recordsPage(string $html): MsoService
    {
        Cache::clear('swim_short');

        return new class ($html) extends MsoService {
            public function __construct(private readonly string $html)
            {
            }

            /**
             * @return array{0: int, 1: string, 2: string}
             */
            protected function request(string $url): array
            {
                return [200, $this->html, ''];
            }
        };
    }

    private function linked(string $userId, string $service, string $externalId): void
    {
        ConnectionManager::get('test')->insert('user_swim_services', [
            'user_id' => $userId, 'service_identifier' => $service, 'external_id' => $externalId,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function links(): array
    {
        return ConnectionManager::get('test')->selectQuery(['user_id', 'external_id'], 'user_swim_services')
            ->where(['service_identifier IN' => ['fake', 'fake-two', 'no-such-service']])->execute()->fetchAll('num');
    }

    private function timeByHand(string $userId, int $time): void
    {
        $entries = TableRegistry::getTableLocator()->get('SwimTimeEntries');
        $entry = $entries->saveOrFail($entries->newEntity([
            'meet_id' => self::MEET, 'swim_event_id' => self::POOL_FREE, 'swim_gender_id' => 2,
            'swim_age_group_id' => self::AGE_GROUP, 'date' => '2025-03-08', 'time' => $time, 'is_valid' => true,
        ]));
        ConnectionManager::get('test')->insert('swim_time_entry_swimmers', [
            'swim_time_entry_id' => $entry->get('id'), 'user_id' => $userId,
        ]);
    }

    private function staged(string $userId = self::WREN): int
    {
        return (new TimeEntryImporter())->stageForUser($userId, 'fake', '111', [
            $this->parsedMeet('7' . substr($userId, -1), 'Harbour Classic', '2025-03-08', $this->swim()),
        ])['session_id'];
    }

    private function stagedMeetId(int $session): int
    {
        return (int)TableRegistry::getTableLocator()->get('StagedMeets')->find()
            ->where(['import_session_id' => $session])->firstOrFail()->get('id');
    }

    private function statusOf(int $session): string
    {
        return (string)TableRegistry::getTableLocator()->get('UserImportSessions')->get($session)->get('status');
    }

    /**
     * @return array<string, mixed>
     */
    private function keepAll(int $session): array
    {
        $ids = TableRegistry::getTableLocator()->get('StagedSwimTimeEntries')->find()
            ->where(['import_session_id' => $session])->all()->extract('id')->toList();

        return ['import' => array_fill_keys($ids, '1')];
    }

    private function ownClub(): void
    {
        ConnectionManager::get('test')->insert('swim_service_clubs', [
            'service_identifier' => 'fake', 'club_code' => 'RAC', 'external_club_id' => '9', 'is_own_club' => 1,
        ]);
    }

    private function twoIds(): void
    {
        $this->meetRow(self::MEET, '2025-03-08 09:00:00', 'Lakeside Open', 'Omnium Lakeside');
        $c = ConnectionManager::get('test');
        $c->insert('swim_service_clubs', [
            'service_identifier' => 'fake', 'club_code' => 'RAC', 'external_club_id' => '9', 'is_own_club' => 1,
        ]);
        foreach (['7' => 'Importer, Wren', '8' => 'Importer, Robin'] as $id => $name) {
            $c->insert('meet_external_ids', [
                'meet_id' => self::MEET, 'service_identifier' => 'fake', 'external_id' => (string)$id,
            ]);
            $this->fake->clubResults[(string)$id] = [$this->swim(swimmer: $name)];
        }
    }

    /**
     * @return list<string>
     */
    private function meetIds(): array
    {
        return array_column(ConnectionManager::get('test')->selectQuery('external_id', 'meet_external_ids')
            ->where(['service_identifier' => 'fake'])->execute()->fetchAll('num'), 0);
    }

    /**
     * @param array<string, mixed> $where
     */
    private function rowCount(string $table, array $where): int
    {
        return (int)ConnectionManager::get('test')->selectQuery('COUNT(*)', $table)->where($where)->execute()->fetch()[0];
    }

    private function emptyAgeGroups(): void
    {
        ConnectionManager::get('test')->delete('swim_age_groups', ['id' => self::AGE_GROUP]);
        $this->assertSame(0, $this->rowCount('swim_age_groups', ['id >' => 0]), 'the suite keeps no age groups');
    }

    private function clearAdmin(): void
    {
        $c = ConnectionManager::get('test');
        $c->delete('users', ['id' => self::ADMIN]);
        $c->delete('user_swim_services', ['service_identifier' => 'no-such-service']);
        $c->delete('swim_records', ['record_set_id' => 99301]);
        $c->delete('swim_record_sets', ['id' => 99301]);
        $made = array_column($c->selectQuery('id', 'swim_age_groups')->where(['id !=' => self::AGE_GROUP, 'min_age IN' => [
            8, -5, 18, 25, 30, 35, 40, 45, 50, 55, 60, 65, 70, 75, 80, 85, 90, 95,
        ]])->execute()->fetchAll('num'), 0);
        if ($this->name() !== '' && str_contains($this->name(), 'Group') && $made) {
            $c->deleteQuery('swim_age_groups')->where(['id IN' => $made])->execute();
            $c->deleteQuery('content_translations')
                ->where(['model' => 'SwimAgeGroups', 'foreign_key IN' => $made])->execute();
        }
    }
}
