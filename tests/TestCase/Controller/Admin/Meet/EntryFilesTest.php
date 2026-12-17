<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Meet;

use App\Service\MeetEntries\ClubEntryExport;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The club's entry file for an away meet: who goes in, who is left out and why, and the fix.
 *
 * One meet with every case in it -- a member whose REMS ID is on their governing-body registration,
 * a guest who typed theirs in, a guest with none, a registration nobody finished, an event with no
 * number, and two relays, one of them with the ID-less guest on it.
 */
class EntryFilesTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const MEET = 97701;
    private const SESSION = 97701;
    private const EVENT_200 = 97701;
    private const EVENT_RELAY = 97702;
    private const EVENT_UNNUMBERED = 97703;

    private const ADMIN = '9c770000-0000-4000-8000-000000000001';
    private const MEMBER = '9c770000-0000-4000-8000-000000000002';
    private const S_MEMBER = '9c770000-0000-4000-8000-000000000011';
    private const S_GUEST = '9c770000-0000-4000-8000-000000000012';
    private const S_NO_ID = '9c770000-0000-4000-8000-000000000013';
    private const S_DRAFT = '9c770000-0000-4000-8000-000000000014';
    private const S_STARTED = '9c770000-0000-4000-8000-000000000015';
    private const R_CLUB = '9c770000-0000-4000-8000-000000000021';
    private const STARTED = '9c770000-0000-4000-8000-000000000003';

    /**
     * Lookup rows this test had to add, so it removes only those.
     *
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
        $this->ensure('swim_strokes', [['id' => 1, 'code' => 'FR'], ['id' => 6, 'code' => 'MR']]);
        $this->ensure('swim_courses', [['id' => 1, 'distance' => 25]]);

        $c->insert('swim_event_definitions', ['id' => 97701, 'swim_event_type_id' => 1, 'swim_stroke_id' => 1, 'distance' => 200, 'is_custom_distance' => 0, 'is_relay' => 0]);
        $c->insert('swim_event_definitions', ['id' => 97702, 'swim_event_type_id' => 1, 'swim_stroke_id' => 1, 'distance' => 200, 'is_custom_distance' => 0, 'is_relay' => 1, 'swim_relay_size_id' => 1]);
        $c->insert('swim_events', ['id' => 97701, 'swim_event_definition_id' => 97701, 'swim_gender_id' => 3]);
        $c->insert('swim_events', ['id' => 97702, 'swim_event_definition_id' => 97702, 'swim_gender_id' => 3]);
        $c->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 1, 'has_club_registration' => 1, 'swim_course_id' => 1,
            'start_datetime' => '2026-11-07 14:00:00', 'end_datetime' => '2026-11-07 19:00:00',
            'is_published' => 0, 'age_rule' => 'age_on_dec31',
        ]);
        $c->insert('meet_sessions', ['id' => self::SESSION, 'meet_id' => self::MEET, 'date' => '2026-11-07', 'swim_course_id' => 1]);
        $c->insert('meet_session_events', ['id' => self::EVENT_200, 'meet_session_id' => self::SESSION, 'swim_event_id' => 97701, 'event_number' => 1, 'age_min' => 0, 'age_max' => 109, 'is_open' => 1, 'display_order' => 1]);
        $c->insert('meet_session_events', ['id' => self::EVENT_RELAY, 'meet_session_id' => self::SESSION, 'swim_event_id' => 97702, 'event_number' => 19, 'is_open' => 1, 'display_order' => 2]);
        $c->insert('meet_session_events', ['id' => self::EVENT_UNNUMBERED, 'meet_session_id' => self::SESSION, 'swim_event_id' => 97701, 'is_open' => 1, 'display_order' => 3]);

        foreach ([self::ADMIN => ['entries-admin', 1], self::MEMBER => ['entries-member', 0]] as $id => [$username, $super]) {
            $c->insert('users', [
                'id' => $id, 'username' => $username, 'email' => $username . '@example.test', 'password' => 'x',
                'role' => $super ? 'superuser' : 'user', 'is_superuser' => $super, 'active' => 1,
                'first_name' => 'Entry', 'last_name' => 'Tester', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('club_governing_bodies', ['id' => 97701]);
        $c->insert('club_governing_body_years', ['id' => 97701, 'club_governing_body_id' => 97701, 'year_label' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-08-31']);
        $c->insert('club_governing_body_registrations', ['user_id' => self::MEMBER, 'club_governing_body_year_id' => 97701, 'registered_on' => '2026-09-15', 'registration_number' => '1234567']);

        $swimmers = [
            self::S_MEMBER => ['Vasquez', 'Hélène', '1980-03-15', 2, self::MEMBER, null, 'confirmed'],
            self::S_GUEST => ['Arsenault', 'Paul', '1980-06-01', 1, null, '7654321', 'confirmed'],
            self::S_NO_ID => ['Gallant', 'Marie', '1975-01-20', 2, null, null, 'confirmed'],
            self::S_DRAFT => ['Ashdown', 'Luc', '1970-12-05', 1, null, '1112223', 'draft'],
        ];
        foreach ($swimmers as $id => [$last, $first, $dob, $gender, $user, $rems, $status]) {
            $c->insert('meet_swimmers', [
                'id' => $id, 'meet_id' => self::MEET, 'first_name' => $first, 'last_name' => $last,
                'date_of_birth' => $dob, 'swim_gender_id' => $gender, 'user_id' => $user, 'registration_number' => $rems,
            ]);
            $c->insert('meet_swimmer_registrations', ['id' => $id, 'meet_swimmer_id' => $id, 'registration_status' => $status, 'payment_status' => 'not_required']);
        }
        $c->insert('meet_registration_events', ['meet_swimmer_registration_id' => self::S_MEMBER, 'meet_session_event_id' => self::EVENT_200, 'seed_time' => 16530]);
        $c->insert('meet_registration_events', ['meet_swimmer_registration_id' => self::S_GUEST, 'meet_session_event_id' => self::EVENT_200, 'seed_time' => null]);
        $c->insert('meet_registration_events', ['meet_swimmer_registration_id' => self::S_NO_ID, 'meet_session_event_id' => self::EVENT_200, 'seed_time' => 20000]);
        $c->insert('meet_registration_events', ['meet_swimmer_registration_id' => self::S_MEMBER, 'meet_session_event_id' => self::EVENT_UNNUMBERED, 'seed_time' => 17000]);

        $c->insert('meet_relay_teams', ['id' => 97701, 'meet_session_event_id' => self::EVENT_RELAY, 'team_name' => 'Team A', 'seed_time' => 5810]);
        $c->insert('meet_relay_teams', ['id' => 97702, 'meet_session_event_id' => self::EVENT_RELAY, 'team_name' => 'Team B']);
        $c->insert('meet_relay_team_members', ['meet_relay_team_id' => 97701, 'meet_swimmer_id' => self::S_MEMBER, 'position' => 1]);
        $c->insert('meet_relay_team_members', ['meet_relay_team_id' => 97701, 'meet_swimmer_id' => self::S_GUEST, 'position' => 2]);
        $c->insert('meet_relay_team_members', ['meet_relay_team_id' => 97702, 'meet_swimmer_id' => self::S_GUEST, 'position' => 1]);
        $c->insert('meet_relay_team_members', ['meet_relay_team_id' => 97702, 'meet_swimmer_id' => self::S_NO_ID, 'position' => 2]);

        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');

        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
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

    public function testThePlanSaysWhoGoesInAndWhyTheOthersDoNot(): void
    {
        $plan = ClubEntryExport::forMeet(self::MEET)->plan();

        $this->assertSame([self::S_GUEST, self::S_MEMBER], array_keys($plan['swimmers']));
        $this->assertSame('1234567', $plan['swimmers'][self::S_MEMBER]['id'], 'a member’s ID comes from their governing-body registration');
        $this->assertSame('7654321', $plan['swimmers'][self::S_GUEST]['id'], 'a guest’s from the meet swimmer');
        $this->assertSame(46, $plan['swimmers'][self::S_MEMBER]['age'], 'their age on December 31');

        $this->assertCount(1, $plan['dropped']);
        $this->assertSame(self::S_NO_ID, $plan['dropped'][0]['swimmer']->id);
        $this->assertSame([ClubEntryExport::NO_ID], $plan['dropped'][0]['reasons']);

        $this->assertCount(2, $plan['entries'], 'the two event 1 swims that can go; the unnumbered one cannot');
        $this->assertSame(['200m FR'], $plan['unnumbered']);
        $this->assertSame(1, $plan['noTime']);
        $this->assertSame(['Luc'], array_map(fn($s) => $s->first_name, $plan['incomplete']));

        $this->assertCount(1, $plan['relays']);
        $this->assertSame('A', $plan['relays'][0]['letter']);
        $this->assertSame(6, $plan['relays'][0]['stroke'], 'a freestyle relay is SDIF stroke 6');
        $this->assertSame([self::S_MEMBER, self::S_GUEST], $plan['relays'][0]['legs']);
        $this->assertCount(1, $plan['droppedRelays']);
    }

    #[WithoutErrorHandler]
    public function testThePageListsWhoIsLeftOut(): void
    {
        $this->signIn();
        $this->get('/admin/meet/entry-files/index/' . self::MEET);

        $this->assertResponseOk();
        $this->assertResponseContains('Gallant, Marie');
        $this->assertResponseContains('Missing: Governing-body registration number', 'no body is configured in this test, so the generic words');
        $this->assertResponseContains('name="ids[' . self::S_NO_ID . ']"');
        $this->assertResponseContains('never finished or paid, so not in the file');
        $this->assertResponseContains('Luc Ashdown');
        $this->assertResponseRegExp('/value="' . self::S_MEMBER . '" id="include-' . self::S_MEMBER . '" checked/');
        $this->assertResponseContains('name="include[]"');
    }

    public function testSwimmersWhoOweAreNotTickedByDefault(): void
    {
        $this->owes(self::S_GUEST, 30.0);
        $export = ClubEntryExport::forMeet(self::MEET);

        $plan = $export->plan();
        $this->assertSame([self::S_MEMBER], array_keys($plan['swimmers']), 'the guest owes, so is left out');
        $this->assertSame([self::S_MEMBER], $plan['included']);
        $this->assertSame([], $plan['relays'], 'and the relay they swim in goes with them');
        $states = array_column(array_map(fn($c) => ['id' => $c['swimmer']->id] + $c, $plan['choices']), 'state', 'id');
        $this->assertSame([self::S_GUEST => ClubEntryExport::OWING, self::S_MEMBER => ClubEntryExport::FREE], $states);
        $this->assertSame(30.0, array_column(array_map(fn($c) => ['id' => $c['swimmer']->id] + $c, $plan['choices']), 'owed', 'id')[self::S_GUEST]);

        $chosen = $export->plan([self::S_GUEST, self::S_MEMBER, self::S_NO_ID]);
        $this->assertSame([self::S_GUEST, self::S_MEMBER], array_keys($chosen['swimmers']), 'ticked, they go in; one left out for a missing ID cannot be ticked in');
        $this->assertCount(1, $chosen['relays']);
    }

    public function testAnEventEnteredByTheMemberAndTheClubGoesInOnce(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('meet_swimmer_registrations', [
            'id' => self::R_CLUB, 'meet_swimmer_id' => self::S_MEMBER, 'registration_status' => 'confirmed',
            'payment_status' => 'paid', 'total_amount' => 20, 'wizard_data' => '{"source":"admin"}',
        ]);
        $c->insert('meet_registration_events', ['meet_swimmer_registration_id' => self::R_CLUB, 'meet_session_event_id' => self::EVENT_200, 'seed_time' => 16000]);

        $plan = ClubEntryExport::forMeet(self::MEET)->plan();

        $this->assertCount(2, $plan['entries']);
        $member = array_values(array_filter($plan['choices'], fn($c) => $c['swimmer']->id === self::S_MEMBER))[0];
        $this->assertSame(ClubEntryExport::PAID, $member['state']);
        $this->assertTrue($member['byClub']);
        $this->assertSame(2, $member['events'], 'event 1 and the unnumbered one, each once');
    }

    public function testOwingOnOneRegistrationIsOwing(): void
    {
        $paid = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->newEntity(
            ['payment_status' => 'paid', 'total_amount' => 25],
            ['accessibleFields' => ['*' => true]],
        );
        $owing = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->newEntity(
            ['payment_status' => 'pending', 'total_amount' => 12.5],
            ['accessibleFields' => ['*' => true]],
        );

        $this->assertSame([ClubEntryExport::OWING, 12.5], ClubEntryExport::payment([$paid, $owing]));
        $this->assertSame([ClubEntryExport::PAID, 0.0], ClubEntryExport::payment([$paid]));
    }

    #[WithoutErrorHandler]
    public function testAnIdTypedInBringsTheSwimmerAndTheirRelayBack(): void
    {
        $this->signIn();
        $this->post('/admin/meet/entry-files/save-ids/' . self::MEET, ['ids' => [self::S_NO_ID => ' 5550001 ']]);

        $this->assertRedirect();
        $this->assertSame('5550001', TableRegistry::getTableLocator()->get('MeetSwimmers')->get(self::S_NO_ID)->get('registration_number'));
        $plan = ClubEntryExport::forMeet(self::MEET)->plan();
        $this->assertSame([], $plan['dropped']);
        $this->assertCount(2, $plan['relays']);
        $this->assertSame(['A', 'B'], array_column($plan['relays'], 'letter'));
    }

    /** Registered with two bodies, and the number typed for a meet says nothing of whose it is. */
    #[WithoutErrorHandler]
    public function testANumberIsNotPutOnAnotherBodysRegistration(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('club_governing_bodies', ['id' => 97702]);
        $c->insert('club_governing_body_years', ['id' => 97702, 'club_governing_body_id' => 97702, 'year_label' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-08-31']);
        $c->insert('club_governing_body_registrations', ['user_id' => self::MEMBER, 'club_governing_body_year_id' => 97702, 'registered_on' => '2026-09-15']);

        $this->signIn();
        $this->post('/admin/meet/entry-files/save-ids/' . self::MEET, ['ids' => [self::S_MEMBER => '5550001']]);

        $registrations = TableRegistry::getTableLocator()->get('ClubGoverningBodyRegistrations');
        $this->assertNull($registrations->find()->where(['club_governing_body_year_id' => 97702])->firstOrFail()->get('registration_number'));

        // With one body there is no doubt, and the next meet does not ask again.
        $c->deleteQuery('club_governing_body_registrations')->where(['club_governing_body_year_id' => 97701])->execute();
        $this->signIn();
        $this->post('/admin/meet/entry-files/save-ids/' . self::MEET, ['ids' => [self::S_MEMBER => '5550002']]);
        $this->assertSame('5550002', $registrations->find()->where(['club_governing_body_year_id' => 97702])->firstOrFail()->get('registration_number'));
    }

    /** Two bodies, two numbers: the newer of them went into every file, whoever the meet was held under. */
    public function testTheNumberSentIsTheOneOfTheMeetsOwnBody(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('club_governing_bodies', ['id' => 97702]);
        $c->insert('club_governing_body_years', ['id' => 97702, 'club_governing_body_id' => 97702, 'year_label' => '2026-2027', 'start_date' => '2026-10-01', 'end_date' => '2027-08-31']);
        $c->insert('club_governing_body_registrations', ['user_id' => self::MEMBER, 'club_governing_body_year_id' => 97702, 'registered_on' => '2026-10-15', 'registration_number' => '9999999']);
        $c->insert('seasons', ['id' => 97701, 'start_date' => '2026-09-01', 'end_date' => '2027-06-30', 'club_governing_body_year_id' => 97701]);

        $this->assertSame('1234567', ClubEntryExport::forMeet(self::MEET)->plan()['swimmers'][self::S_MEMBER]['id']);
    }

    /** SDIF has five strokes. Another was written as freestyle, under the host's number for it. */
    #[WithoutErrorHandler]
    public function testAnEventAFileCannotSayIsLeftOutAndSaid(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('swim_strokes', ['id' => 97, 'code' => 'ZZ']);
        $c->updateQuery('swim_event_definitions')->set(['swim_stroke_id' => 97])->where(['id IN' => [97701, 97702]])->execute();

        $plan = ClubEntryExport::forMeet(self::MEET)->plan();
        $this->signIn();
        $this->get('/admin/meet/entry-files/index/' . self::MEET);
        $this->assertResponseOk();
        $c->delete('swim_strokes', ['id' => 97]);

        $this->assertSame([[], []], [$plan['entries'], $plan['relays']]);
        $this->assertSame(['200m ZZ'], $plan['unwritable']);
        $this->assertResponseContains('no code for the stroke of these events');
    }

    /** With no pool on the meet itself, its sessions say; a file called a 50 m meet short course. */
    public function testThePoolIsTheSessionsWhenTheMeetHasNone(): void
    {
        $this->ensure('swim_courses', [['id' => 2, 'distance' => 50]]);
        $c = ConnectionManager::get('test');
        $c->updateQuery('meets')->set(['swim_course_id' => null])->where(['id' => self::MEET])->execute();
        $c->updateQuery('meet_sessions')->set(['swim_course_id' => 2])->where(['id' => self::SESSION])->execute();

        $file = ClubEntryExport::forMeet(self::MEET)->file(
            ['code' => 'RAC', 'name' => 'Riverbend', 'short' => 'Riverbend'],
            ['name' => 'Entry Tester', 'phone' => '555-0100'],
        );
        $meetLine = array_values(array_filter(explode("\r\n", $file), fn($l) => str_starts_with($l, 'B1')))[0];
        $this->assertSame('L', $meetLine[149]);
    }

    /** Nothing says what pool it is: the file has to say something, and somebody has to be told. */
    #[WithoutErrorHandler]
    public function testAMeetWithNoPoolIsSaid(): void
    {
        $c = ConnectionManager::get('test');
        $c->updateQuery('meets')->set(['swim_course_id' => null])->where(['id' => self::MEET])->execute();
        $c->updateQuery('meet_sessions')->set(['swim_course_id' => 97])->where(['id' => self::SESSION])->execute();

        $this->assertTrue(ClubEntryExport::forMeet(self::MEET)->plan()['poolUnknown']);
        $this->signIn();
        $this->get('/admin/meet/entry-files/index/' . self::MEET);
        $this->assertResponseOk();
        $this->assertResponseContains('short course metres');
    }

    #[WithoutErrorHandler]
    public function testSomethingThatIsNotAnIdIsRefused(): void
    {
        $this->signIn();
        $this->post('/admin/meet/entry-files/save-ids/' . self::MEET, ['ids' => [self::S_NO_ID => '12 34-56']]);

        $this->assertFlashMessageContains('letters and digits only');
        $this->assertNull(TableRegistry::getTableLocator()->get('MeetSwimmers')->get(self::S_NO_ID)->get('registration_number'));
    }

    #[WithoutErrorHandler]
    public function testTheDownloadIsAnSd3File(): void
    {
        $this->signIn();
        $this->post('/admin/meet/entry-files/download/' . self::MEET, [
            'team_code' => 'pecbac', 'team_name' => 'Example Masters Club',
            'contact_name' => 'Entry Tester', 'contact_phone' => '555-0100',
        ]);

        $this->assertResponseOk();
        $this->assertHeaderContains('Content-Disposition', 'attachment');
        $this->assertHeaderContains('Content-Disposition', '.sd3');
        $body = (string)$this->_response->getBody();
        $this->assertStringStartsWith('A0', $body);
        $this->assertStringContainsString('PECBAC', $body, 'the code is upper-cased');
        $this->assertSame(2, substr_count($body, "\r\nD0"));
        $this->assertSame(1, substr_count($body, "\r\nE0"));
        $this->assertStringNotContainsString('Gallant', $body);
        $this->assertSame(
            'PECBAC',
            TableRegistry::getTableLocator()->get('SiteSettings')->findAsKeyValue()[ClubEntryExport::TEAM_CODE_SETTING] ?? null,
            'remembered for the next meet',
        );
    }

    #[WithoutErrorHandler]
    public function testTheDownloadHoldsOnlyTheSwimmersTicked(): void
    {
        $this->signIn();
        $this->post('/admin/meet/entry-files/download/' . self::MEET, [
            'team_code' => 'RAC', 'choose' => 1, 'include' => [self::S_MEMBER],
        ]);

        $this->assertResponseOk();
        $body = (string)$this->_response->getBody();
        $this->assertSame(1, substr_count($body, "\r\nD0"));
        $this->assertStringContainsString('Vasquez', $body);
        $this->assertStringNotContainsString('Arsenault', $body);
        $this->assertSame(0, substr_count($body, "\r\nE0"), 'the relay needs the swimmer left out');
    }

    #[WithoutErrorHandler]
    public function testTickingNobodyMakesNoFile(): void
    {
        $this->signIn();
        $this->post('/admin/meet/entry-files/download/' . self::MEET, ['team_code' => 'RAC', 'choose' => 1]);

        $this->assertRedirect();
        $this->assertFlashMessageContains('Tick at least one swimmer');
    }

    #[WithoutErrorHandler]
    public function testAMemberWhoNeverFinishedIsOfferedWithTheEventsTheyChose(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('users', [
            'id' => self::STARTED, 'username' => 'entries-started', 'email' => 'entries-started@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1, 'first_name' => 'Nora',
            'last_name' => 'Started', 'date_of_birth' => '1985-04-02', 'swim_gender_id' => 2,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('meet_swimmers', [
            'id' => self::S_STARTED, 'meet_id' => self::MEET, 'first_name' => 'Nora', 'last_name' => 'Started',
            'date_of_birth' => '1985-04-02', 'swim_gender_id' => 2, 'user_id' => self::STARTED,
        ]);
        $c->insert('meet_swimmer_registrations', ['id' => self::S_STARTED, 'meet_swimmer_id' => self::S_STARTED, 'registration_status' => 'pending_payment', 'payment_status' => 'not_required']);
        $c->insert('meet_registration_events', ['meet_swimmer_registration_id' => self::S_STARTED, 'meet_session_event_id' => self::EVENT_200, 'seed_time' => 18050]);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');

        $this->signIn();
        $this->get('/admin/meet/entry-files/index/' . self::MEET);
        $this->assertResponseContains('/admin/meet/entry-files/swimmer/' . self::MEET . '/' . self::STARTED);

        $this->get('/admin/meet/entry-files/swimmer/' . self::MEET . '/' . self::STARTED);
        $this->assertResponseOk();
        $this->assertResponseContains('never finished or paid');
        $this->assertResponseContains('3:00.50');
    }

    /** Make a swimmer's registration one that still owes the club. */
    private function owes(string $registrationId, float $amount): void
    {
        ConnectionManager::get('test')->updateQuery('meet_swimmer_registrations')
            ->set(['payment_status' => 'pending', 'total_amount' => $amount])
            ->where(['id' => $registrationId])
            ->execute();
    }

    private function signIn(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    /**
     * Insert lookup rows the test database does not have, remembering which were ours.
     *
     * @param list<array<string, mixed>> $rows
     */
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
        $ids = [self::S_MEMBER, self::S_GUEST, self::S_NO_ID, self::S_DRAFT, self::S_STARTED, self::R_CLUB];
        $c->deleteQuery('meet_relay_team_members')->where(['meet_relay_team_id IN' => [97701, 97702]])->execute();
        $c->deleteQuery('meet_relay_teams')->where(['id IN' => [97701, 97702]])->execute();
        $c->deleteQuery('meet_registration_events')->where(['meet_swimmer_registration_id IN' => $ids])->execute();
        $c->deleteQuery('meet_swimmer_registrations')->where(['id IN' => $ids])->execute();
        $c->deleteQuery('meet_swimmers')->where(['id IN' => $ids])->execute();
        $c->deleteQuery('meet_session_events')->where(['meet_session_id' => self::SESSION])->execute();
        $c->deleteQuery('meet_sessions')->where(['id' => self::SESSION])->execute();
        $c->deleteQuery('meets')->where(['id' => self::MEET])->execute();
        $c->deleteQuery('seasons')->where(['id' => 97701])->execute();
        $c->deleteQuery('swim_events')->where(['id IN' => [97701, 97702]])->execute();
        $c->deleteQuery('swim_event_definitions')->where(['id IN' => [97701, 97702]])->execute();
        $c->deleteQuery('club_governing_body_registrations')->where(['club_governing_body_year_id IN' => [97701, 97702]])->execute();
        $c->deleteQuery('club_governing_body_years')->where(['id IN' => [97701, 97702]])->execute();
        $c->deleteQuery('club_governing_bodies')->where(['id IN' => [97701, 97702]])->execute();
        $c->deleteQuery('users')->where(['id IN' => [self::ADMIN, self::MEMBER, self::STARTED]])->execute();
        $c->deleteQuery('site_settings')->where(['setting_key IN' => ['locales', ClubEntryExport::TEAM_CODE_SETTING]])->execute();
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
