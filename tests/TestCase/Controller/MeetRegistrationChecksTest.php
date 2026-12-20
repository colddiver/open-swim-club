<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Registering for a meet: what is entered is the meet's own and open to the swimmer, and the form that
 * asks who you are does not tell you who else has an account.
 */
class MeetRegistrationChecksTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    private const MEET = 99201;
    private const OTHER = 99202;
    private const DRAFT = 99203;
    private const WOMENS = 99202;
    private const MIXED = 99203;
    private const COMBO = 99201;
    private const WOMENS_COMBO = 99202;
    private const REGISTRATION = '9cb95200-0000-4000-8000-00000000000a';
    private const SWIMMER = '9cb95200-0000-4000-8000-00000000000b';
    private const MEMBER = '9cb95200-0000-4000-8000-000000000001';
    private const TWIN = '9cb95200-0000-4000-8000-000000000002';
    private const GONE = '9cb95200-0000-4000-8000-000000000003';
    private const EXECUTIVE = '9cb95200-0000-4000-8000-000000000004';

    /**
     * @var array<string, list<int>>
     */
    private array $added = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        Cache::clear('rate_limit');
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ([1 => 1, 2 => 1, 3 => 0] as $id => $individuals) {
            $this->ensure('swim_genders', ['id' => $id, 'applies_to_individuals' => $individuals, 'applies_to_events' => 1]);
        }
        foreach ([self::MEET => 1, self::OTHER => 1, self::DRAFT => 0] as $id => $published) {
            $c->insert('meets', [
                'id' => $id, 'is_externally_hosted' => 0, 'has_club_registration' => 0, 'is_published' => $published,
                'age_rule' => 'age_on_dec31', 'start_datetime' => '2027-02-13 08:00:00',
                'end_datetime' => '2027-02-13 18:00:00',
            ]);
            $c->insert('meet_sessions', ['id' => $id, 'meet_id' => $id, 'date' => '2027-02-13', 'start_time' => '09:00:00']);
        }
        $c->insert('swim_strokes', ['id' => self::MEET, 'code' => 'FR']);
        $c->insert('swim_event_definitions', [
            'id' => self::MEET, 'swim_event_type_id' => 1, 'swim_stroke_id' => self::MEET, 'distance' => 50,
            'is_custom_distance' => 0, 'is_relay' => 0,
        ]);
        // The meet's men's, women's and mixed 50; and the other meet's men's, as event 99204.
        foreach ([self::MEET => 1, self::WOMENS => 2, self::MIXED => 3] as $id => $gender) {
            $c->insert('swim_events', ['id' => $id, 'swim_event_definition_id' => self::MEET, 'swim_gender_id' => $gender]);
            $c->insert('meet_session_events', [
                'id' => $id, 'meet_session_id' => self::MEET, 'swim_event_id' => $id, 'event_number' => $id - 99200,
                'is_open' => 1, 'display_order' => 1,
            ]);
        }
        $c->insert('meet_session_events', [
            'id' => 99204, 'meet_session_id' => self::OTHER, 'swim_event_id' => self::MEET, 'event_number' => 1,
            'is_open' => 1, 'display_order' => 1,
        ]);
        foreach ([self::COMBO => self::MEET, self::WOMENS_COMBO => self::MEET, 99203 => self::OTHER] as $id => $session) {
            $c->insert('meet_event_combos', ['id' => $id, 'meet_session_id' => $session]);
        }
        $items = [[self::COMBO, self::MEET], [self::COMBO, self::WOMENS], [self::WOMENS_COMBO, self::WOMENS], [99203, 99204]];
        foreach ($items as [$combo, $event]) {
            $c->insert('meet_event_combo_items', ['combo_id' => $combo, 'meet_session_event_id' => $event]);
        }
        $people = [
            self::MEMBER => ['mrc-member', 'shared@mrc.example.test', null],
            self::TWIN => ['mrc-twin', 'twin@mrc.example.test', null],
            self::GONE => ['mrc-gone', 'gone@mrc.example.test', '2026-01-01 00:00:00'],
            self::EXECUTIVE => ['mrc-exec', 'exec@mrc.example.test', null],
        ];
        foreach ($people as $id => [$name, $email, $off]) {
            $c->insert('users', [
                'id' => $id, 'username' => $name, 'email' => $email, 'password' => 'x', 'role' => 'user',
                'is_superuser' => (int)($id === self::EXECUTIVE), 'active' => $off === null ? 1 : 0,
                'deactivated_at' => $off, 'first_name' => 'Max', 'last_name' => 'Entry', 'swim_gender_id' => 1,
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('meet_swimmers', [
            'id' => self::SWIMMER, 'meet_id' => self::MEET, 'user_id' => self::MEMBER, 'first_name' => 'Max',
            'last_name' => 'Entry', 'email' => 'shared@mrc.example.test', 'swim_gender_id' => 1,
        ]);
        $c->insert('meet_swimmer_registrations', [
            'id' => self::REGISTRATION, 'meet_swimmer_id' => self::SWIMMER, 'registration_status' => 'draft',
            'payment_status' => 'not_required',
        ]);
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        $this->enableCsrfToken();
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
        Cache::clear('rate_limit');
        parent::tearDown();
    }

    // ── BUG-22: the events entered ────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testTheSwimmersOwnEventsAreEntered(): void
    {
        $this->enter([self::MEET => '32.10', self::MIXED => 'NT'], [self::COMBO]);

        $this->assertRedirectNotContains('/3');
        $this->assertSame([self::MEET, self::MIXED], $this->entered());
        $this->assertSame([self::COMBO], $this->combos());
    }

    #[WithoutErrorHandler]
    public function testAnotherMeetsEventIsRefused(): void
    {
        $this->enter([self::MEET => 'NT'], []);
        $this->enter([99204 => 'NT'], []);

        $this->assertRedirectContains('/3');
        $this->assertSame([self::MEET], $this->entered(), 'what was entered before stands');
    }

    #[WithoutErrorHandler]
    public function testAnEventForAnotherGenderIsRefused(): void
    {
        $this->enter([self::MEET => 'NT'], []);
        $this->enter([self::WOMENS => 'NT'], []);

        $this->assertRedirectContains('/3');
        $this->assertSame([self::MEET], $this->entered());
    }

    #[WithoutErrorHandler]
    #[TestWith([99203], 'another meet’s')]
    #[TestWith([self::WOMENS_COMBO], 'with nothing in it for them')]
    public function testACombo(int $combo): void
    {
        $this->enter([self::MEET => 'NT'], [$combo]);

        $this->assertRedirectContains('/3');
        $this->assertSame([], $this->combos());
    }

    #[WithoutErrorHandler]
    public function testOnlyWhatTheSwimmerCanEnterIsOffered(): void
    {
        $this->signIn();
        $this->get('/meets/register/' . self::MEET . '/3');

        $this->assertResponseOk();
        $this->assertResponseContains('id="se-' . self::MEET . '"');
        $this->assertResponseContains('id="se-' . self::MIXED . '"');
        $this->assertResponseNotContains('id="se-' . self::WOMENS . '"');
        $this->assertResponseContains('id="combo-' . self::COMBO . '"');
        $this->assertResponseNotContains('id="combo-' . self::WOMENS_COMBO . '"');
    }

    /** A member was asked for their club, its code and their number, which the club has. */
    #[WithoutErrorHandler]
    public function testAMemberIsNotAskedWhatTheClubKnows(): void
    {
        $this->makeMember();
        $this->signIn();
        $this->get('/meets/register/' . self::MEET . '/1');

        $this->assertResponseOk();
        foreach (['club_name', 'club_code', 'registration_number', 'is_registered_with_governing_body'] as $field) {
            $this->assertResponseNotContains('name="' . $field . '"');
        }
        $this->assertResponseContains('Riverbend Masters');
        $this->assertResponseContains('1234567');

        $this->post('/meets/register/' . self::MEET . '/1', [
            '_wizard_action' => 'next', 'first_name' => 'Max', 'last_name' => 'Entry',
            'date_of_birth' => '1990-01-01', 'swim_gender_id' => '1', 'club_code' => 'ELSE', 'registration_number' => '999',
        ]);

        $swimmer = $this->table('MeetSwimmers')->get(self::SWIMMER);
        $this->assertSame(
            ['Riverbend Masters', 'RACTEST', '1234567', true],
            [$swimmer->club_name, $swimmer->club_code, $swimmer->registration_number, $swimmer->is_registered_with_governing_body],
        );
    }

    #[WithoutErrorHandler]
    public function testASwimmerFromElsewhereIsAsked(): void
    {
        $this->signIn();
        $this->get('/meets/register/' . self::MEET . '/1');
        foreach (['club_name', 'club_code', 'registration_number'] as $field) {
            $this->assertResponseContains('name="' . $field . '"');
        }

        $this->post('/meets/register/' . self::MEET . '/1', [
            '_wizard_action' => 'next', 'first_name' => 'Max', 'last_name' => 'Entry',
            'date_of_birth' => '1990-01-01', 'swim_gender_id' => '1', 'club_code' => 'ELSE', 'registration_number' => '999',
        ]);
        $swimmer = $this->table('MeetSwimmers')->get(self::SWIMMER);
        $this->assertSame(['ELSE', '999'], [$swimmer->club_code, $swimmer->registration_number]);
    }

    /** A swimmer cannot know who else is entered: they were offered relays, and charged for them. */
    #[WithoutErrorHandler]
    public function testARelayIsTheClubsToEnter(): void
    {
        $this->enter([self::MEET => 'NT', self::MIXED => 'NT'], []);
        $c = ConnectionManager::get('test');
        $c->insert('swim_event_definitions', [
            'id' => self::OTHER, 'swim_event_type_id' => 1, 'swim_stroke_id' => self::MEET, 'distance' => 200,
            'is_custom_distance' => 0, 'is_relay' => 1,
        ]);
        $c->update('swim_events', ['swim_event_definition_id' => self::OTHER], ['id' => self::MIXED]);
        $c->insert('meet_rule_groups', [
            'meet_id' => self::MEET, 'rule_type' => 'max_events', 'event_category' => 'relay', 'scope' => 'meet',
            'logic' => 'OR', 'max_allowed' => 1,
        ]);

        $this->signIn();
        $this->get('/meets/register/' . self::MEET . '/3');
        $this->assertResponseContains('id="se-' . self::MEET . '"');
        $this->assertResponseNotContains('id="se-' . self::MIXED . '"');
        $this->assertResponseContains('This meet has relays');
        $this->assertResponseNotContains('relay events across all sessions');

        $this->enter([self::MIXED => 'NT'], []);
        $this->assertRedirectContains('/3');

        // Chosen when members could, and picked up again later: taken out before it is paid for.
        $this->session(['Auth' => $this->table('Users')->get(self::MEMBER), 'MeetReg_' . self::MEET => null]);
        $this->get('/meets/register/' . self::MEET);
        $this->assertSame([self::MEET], $this->entered());
    }

    /** The events were chosen for one gender, and kept, and charged for, when step 1 was changed. */
    #[WithoutErrorHandler]
    public function testChangingGenderTakesOutTheEventsNoLongerOpen(): void
    {
        $this->enter([self::MEET => 'NT', self::MIXED => 'NT'], [self::COMBO]);

        $this->signIn();
        $this->post('/meets/register/' . self::MEET . '/1', [
            '_wizard_action' => 'next', 'first_name' => 'Max', 'last_name' => 'Entry',
            'date_of_birth' => '1990-01-01', 'swim_gender_id' => '2', 'club_name' => '', 'club_code' => '',
        ]);

        $this->assertSame([self::MIXED], $this->entered());
        $this->assertSame([self::COMBO], $this->combos(), 'it has an event for them too');
        $this->assertFlashElement('flash/warning');
        $this->assertSame([self::MIXED], $_SESSION['MeetReg_' . self::MEET]['step3']['session_event_ids'] ?? null);
    }

    // ── SEC-46: who has an account ────────────────────────────────────────────

    #[WithoutErrorHandler]
    #[TestWith(['request-access'])]
    #[TestWith(['volunteer-request-access'])]
    public function testTheAnswerIsTheSameWhoeverAsks(string $action): void
    {
        $pages = [];
        foreach (['shared', 'gone', 'nobody'] as $who) {
            $email = $who . '@mrc.example.test';
            $this->askFor($action, $email);
            $this->assertResponseOk($who);
            $body = str_replace($email, '', (string)$this->_response->getBody());
            $pages[$who] = preg_replace('/(name="_csrfToken"[^>]*|csrfToken"[^>]*|nonce="[^"]*")/', '', $body);
        }

        $this->assertStringContainsString('Check your inbox', $pages['shared']);
        $this->assertSame($pages['nobody'], $pages['shared']);
        $this->assertSame($pages['nobody'], $pages['gone']);
    }

    /** An installation from before an address had to be one account's can still have two on one. */
    #[WithoutErrorHandler]
    public function testEachAccountOnAnAddressGetsItsLink(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('ALTER TABLE users DROP INDEX idx_email, ADD INDEX idx_email (email)');
        try {
            $c->update('users', ['email' => 'shared@mrc.example.test'], ['id' => self::TWIN]);
            $this->askFor('request-access', 'shared@mrc.example.test');
        } finally {
            $c->update('users', ['email' => 'twin@mrc.example.test'], ['id' => self::TWIN]);
            $c->execute('ALTER TABLE users DROP INDEX idx_email, ADD UNIQUE INDEX idx_email (email)');
        }

        $this->assertMailCount(2);
        foreach ([self::MEMBER, self::TWIN] as $id) {
            $user = $this->table('Users')->get($id);
            $this->assertNotEmpty($user->login_token);
            $this->assertSame('/meets/register/' . self::MEET . '/1', $user->additional_data['post_login_redirect']);
        }
    }

    #[WithoutErrorHandler]
    public function testAnAccountSwitchedOffGetsNoLink(): void
    {
        $this->askFor('request-access', 'gone@mrc.example.test');

        $this->assertNoMailSent();
        $this->assertEmpty($this->table('Users')->get(self::GONE)->login_token);
        $this->assertSame(1, $this->table('Users')->find()->where(['Users.email' => 'gone@mrc.example.test'])->count());
    }

    // ── SEC-47: a meet that is not published ──────────────────────────────────

    #[WithoutErrorHandler]
    public function testTheResultsOfAMeetNotPublishedAreNotShown(): void
    {
        $this->get('/meets/results/' . self::DRAFT);
        $this->assertResponseCode(404);

        $this->get('/meets/results/' . self::MEET);
        $this->assertResponseOk();

        $this->session(['Auth' => $this->table('Users')->get(self::EXECUTIVE)]);
        $this->get('/meets/results/' . self::DRAFT);
        $this->assertResponseOk('the admin list of meets links to it');
    }

    #[WithoutErrorHandler]
    public function testNorCanAnybodyVolunteerForOne(): void
    {
        $this->get('/meets/volunteer/' . self::DRAFT . '/1');

        $this->assertRedirectContains('/meets');
    }

    // ── helpers ───────────────────────────────────────────────────────────────

    /**
     * @param array<int, string> $events Seed time by session event.
     * @param list<int> $combos
     */
    private function enter(array $events, array $combos): void
    {
        $this->signIn();
        $this->post('/meets/register/' . self::MEET . '/3', [
            '_wizard_action' => 'next',
            'events' => [self::MEET => $events],
            'combos' => [self::MEET => array_fill_keys($combos, '1')],
        ]);
    }

    /** A paid member for the season of the meet, filed with its governing body under a number. */
    private function makeMember(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('swim_service_clubs', [
            'id' => self::MEET, 'service_identifier' => 'mrc', 'club_code' => 'RACTEST', 'club_name' => 'Riverbend Masters',
            'is_own_club' => 1,
        ]);
        $c->insert('club_governing_bodies', ['id' => self::MEET]);
        $c->insert('club_governing_body_years', [
            'id' => self::MEET, 'club_governing_body_id' => self::MEET, 'year_label' => '2026-27',
            'start_date' => '2026-09-01', 'end_date' => '2027-08-31',
        ]);
        $c->insert('club_governing_body_registrations', [
            'id' => self::MEET, 'user_id' => self::MEMBER, 'club_governing_body_year_id' => self::MEET,
            'registered_on' => '2026-09-10', 'registration_number' => '1234567',
        ]);
        $c->insert('seasons', [
            'id' => self::MEET, 'start_date' => '2027-01-04', 'end_date' => '2027-03-31',
            'club_governing_body_year_id' => self::MEET,
        ]);
        $c->insert('season_memberships', [
            'id' => '9cb95200-0000-4000-8000-00000000000c', 'user_id' => self::MEMBER, 'season_id' => self::MEET,
            'is_paid' => 1, 'is_cancelled' => 0,
        ]);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    private function signIn(): void
    {
        $this->session([
            'Auth' => $this->table('Users')->get(self::MEMBER),
            'MeetReg_' . self::MEET => [
                'email' => 'shared@mrc.example.test', 'swimmer_id' => self::SWIMMER,
                'registration_id' => self::REGISTRATION,
                'step1' => ['first_name' => 'Max', 'last_name' => 'Entry', 'swim_gender_id' => '1'],
                'step2' => ['eligible_confirmed' => '1'],
            ],
        ]);
        $this->enableCsrfToken();
    }

    private function askFor(string $action, string $email): void
    {
        $this->post('/meets/' . $action . '/' . self::MEET, [
            'email' => $email, 'first_name' => 'Mrc', 'last_name' => 'Asker',
        ]);
    }

    /**
     * @return list<int>
     */
    private function entered(): array
    {
        return $this->table('MeetRegistrationEvents')->find()
            ->where(['meet_swimmer_registration_id' => self::REGISTRATION])
            ->orderBy(['meet_session_event_id' => 'ASC'])->all()->extract('meet_session_event_id')->toList();
    }

    /**
     * @return list<int>
     */
    private function combos(): array
    {
        return $this->table('MeetRegistrationEventCombos')->find()
            ->where(['meet_swimmer_registration_id' => self::REGISTRATION])
            ->all()->extract('meet_event_combo_id')->toList();
    }

    private function table(string $name): Table
    {
        return TableRegistry::getTableLocator()->get($name);
    }

    private function ensure(string $table, array $row): void
    {
        $c = ConnectionManager::get('test');
        if (!$c->selectQuery('id', $table)->where(['id' => $row['id']])->execute()->fetch()) {
            $c->insert($table, $row);
            $this->added[$table][] = (int)$row['id'];
        }
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $ids = [99201, 99202, 99203, 99204];
        foreach (['meet_registration_events', 'meet_registration_event_combos'] as $table) {
            $c->delete($table, ['meet_swimmer_registration_id' => self::REGISTRATION]);
        }
        $c->delete('meet_swimmer_registrations', ['id' => self::REGISTRATION]);
        $c->delete('meet_swimmers', ['id' => self::SWIMMER]);
        $c->delete('meet_rule_groups', ['meet_id' => self::MEET]);
        $c->delete('season_memberships', ['user_id' => self::MEMBER]);
        $mine = [
            'seasons', 'club_governing_body_registrations', 'club_governing_body_years', 'club_governing_bodies',
            'swim_service_clubs',
        ];
        foreach ($mine as $table) {
            $c->delete($table, ['id' => self::MEET]);
        }
        $c->deleteQuery('meet_event_combo_items')->where(['combo_id IN' => $ids])->execute();
        $tables = [
            'meet_event_combos', 'meet_session_events', 'meet_sessions', 'meets', 'swim_events',
            'swim_event_definitions', 'swim_strokes',
        ];
        foreach ($tables as $table) {
            $c->deleteQuery($table)->where(['id IN' => $ids])->execute();
        }
        $c->deleteQuery('users')->where(['email LIKE' => '%@mrc.example.test'])->execute();
        $c->delete('site_settings', ['setting_key' => 'locales']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
