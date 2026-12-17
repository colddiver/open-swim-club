<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Service\RoleDirectory;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * What somebody who is not a member may see and do.
 *
 * An account is free: anybody can register, or be given one by asking for a meet's sign-in link. So is
 * starting a membership, and saying it will be paid by cheque. None of these is being a member, and
 * what is for members (who swims when, who is going where) asks for more than a sign-in.
 */
class VisitorsAndGuestsTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    private const ID = 98931;
    private const OTHER_MEET = 98932;
    private const DRAFT_MEET = 98933;
    private const GUEST = '9c9e0000-0000-4000-8000-000000000001';
    private const MEMBER = '9c9e0000-0000-4000-8000-000000000002';
    private const EXECUTIVE = '9c9e0000-0000-4000-8000-000000000003';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $today = Date::now();
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('seasons', [
            'id' => self::ID, 'start_date' => $today->subDays(30)->format('Y-m-d'),
            'end_date' => $today->addDays(300)->format('Y-m-d'),
        ]);
        foreach ([self::GUEST => 'Gus', self::MEMBER => 'Zebulon', self::EXECUTIVE => 'Edie'] as $id => $name) {
            $c->insert('users', [
                'id' => $id, 'username' => 'vg-' . $name, 'email' => strtolower("vg-$name@example.test"),
                'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
                'first_name' => $name, 'last_name' => 'Quillfeather',
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('club_executives', [
            'user_id' => self::EXECUTIVE, 'season_id' => self::ID, 'club_executive_role_id' => 1,
        ]);
        $c->insert('club_practice_groups', ['id' => self::ID]);
        $this->membership(self::MEMBER, ['is_complete' => 1, 'is_paid' => 1]);

        $c->insert('places', [
            'id' => self::ID, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0,
        ]);
        $c->insert('season_practices', [
            'id' => self::ID, 'season_id' => self::ID, 'place_id' => self::ID, 'date' => $today->format('Y-m-d'),
            'start_time' => '00:00:00', 'end_time' => '23:59:00', 'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);
        $c->insert('season_practices_season_memberships', [
            'season_practice_id' => self::ID, 'season_membership_id' => self::MEMBER,
        ]);

        foreach ([self::ID => 1, self::OTHER_MEET => 1, self::DRAFT_MEET => 0] as $id => $published) {
            $c->insert('meets', [
                'id' => $id, 'is_externally_hosted' => 0, 'has_club_registration' => 0,
                'is_published' => $published, 'age_rule' => 'age_on_dec31',
            ]);
            $c->insert('meet_sessions', [
                'id' => $id, 'meet_id' => $id, 'date' => $today->addDays(20)->format('Y-m-d'), 'start_time' => '09:00:00',
                'lanes' => '[1,2]',
            ]);
        }
        $c->insert('meet_roles', ['id' => self::ID, 'number_required' => 3]);
        $c->insert('club_event_types', ['id' => self::ID, 'icon' => 'bi-star']);
        $c->insert('club_events', [
            'id' => self::ID, 'season_id' => self::ID, 'club_event_type_id' => self::ID,
            'date' => $today->addDays(3)->format('Y-m-d'), 'start_time' => '18:00:00', 'end_time' => '19:00:00',
        ]);
        $ride = ['user_id' => self::MEMBER, 'is_needing_transportation' => 1];
        $c->insert('club_event_participants', ['club_event_id' => self::ID] + $ride);
        $c->insert('meet_participants', ['meet_id' => self::ID, 'is_attending' => 1] + $ride);
        $this->enableCsrfToken();
        $this->enableSecurityToken();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    // ── SEC-08: practices ─────────────────────────────────────────────────────

    /**
     * @return array<string, array{0: array<string, mixed>|null}>
     */
    public static function notMembers(): array
    {
        return [
            'no membership' => [null],
            'a registration not finished' => [['is_complete' => 0, 'is_paid' => 0]],
            'one to be paid by cheque' => [[
                'is_complete' => 0, 'is_paid' => 0, 'offline_payment_requested_at' => '2026-01-01 00:00:00',
            ]],
            'a cancelled one' => [['is_complete' => 1, 'is_paid' => 1, 'is_cancelled' => 1]],
        ];
    }

    /**
     * @param array<string, mixed>|null $membership
     */
    #[WithoutErrorHandler]
    #[DataProvider('notMembers')]
    public function testAnAccountIsNotEnoughToSeeWhoSwims(?array $membership): void
    {
        if ($membership !== null) {
            $this->membership(self::GUEST, $membership);
        }
        $this->signInAs(self::GUEST);

        foreach (['attendance-data/%d', 'practice-times-data/%d', 'member-search/%d?q=zeb'] as $url) {
            $this->get('/season-practices/' . sprintf($url, self::ID));
            $this->assertResponseCode(403, $url);
            $this->assertResponseNotContains('Zebulon');
        }

        $this->get('/season-practices/view/' . self::ID);
        $this->assertResponseOk();
        $this->assertResponseNotContains('id="att-panel-body"');
        $this->assertResponseNotContains('data-bs-target="#stopwatchModal"');
        $this->assertResponseNotContains("\nloadAttPanel();");
        $this->assertResponseContains('once their payment is recorded');
    }

    #[WithoutErrorHandler]
    public function testMembersAndExecutivesStillSeeWhoSwims(): void
    {
        foreach ([self::MEMBER, self::EXECUTIVE] as $id) {
            $this->signInAs($id);
            $this->get('/season-practices/attendance-data/' . self::ID);
            $this->assertResponseOk();
            $this->assertResponseContains('Zebulon');
            $this->get('/season-practices/practice-times-data/' . self::ID);
            $this->assertResponseOk();
            $this->get('/season-practices/view/' . self::ID);
            $this->assertResponseContains('id="att-panel-body"');
            $this->assertResponseContains("\nloadAttPanel();");
            $this->assertResponseContains('data-bs-target="#stopwatchModal"');
        }
    }

    #[WithoutErrorHandler]
    public function testTheSeasonPageNamesPartnersOnlyToMembers(): void
    {
        $this->membership(self::GUEST, ['is_complete' => 0, 'is_paid' => 0]);
        $this->signInAs(self::GUEST);
        $this->get('/seasons/view/' . self::ID);
        $this->assertResponseOk();
        $this->assertResponseNotContains('Zebulon');

        $c = ConnectionManager::get('test');
        $c->update('season_memberships', ['is_complete' => 1], ['id' => self::GUEST]);
        $this->get('/seasons/view/' . self::ID);
        $this->assertResponseContains('Zebulon');
    }

    // ── SEC-20: who's coming ──────────────────────────────────────────────────

    /**
     * @return array<string, array{0: string}>
     */
    public static function pages(): array
    {
        return ['an event' => ['/club-events/view/' . self::ID], 'a meet' => ['/meets/view/' . self::ID]];
    }

    #[WithoutErrorHandler]
    #[DataProvider('pages')]
    public function testOnlyMembersSeeWhoIsComing(string $url): void
    {
        foreach ([null, self::GUEST] as $id) {
            $this->signInAs($id);
            $this->get($url);
            $this->assertResponseOk();
            $this->assertResponseNotContains('Zebulon');
            $this->assertResponseNotContains('Looking for a ride');
            $this->assertResponseContains('1 person is going');
        }
        foreach ([self::MEMBER, self::EXECUTIVE] as $id) {
            $this->signInAs($id);
            $this->get($url);
            $this->assertResponseContains('Zebulon Quillfeather');
            $this->assertResponseContains('Looking for a ride');
        }
    }

    /** Rides to a summer event matter, though no season is running then. */
    public function testBetweenSeasonsLastSeasonsMembersAreStillMembers(): void
    {
        $c = ConnectionManager::get('test');
        $c->update('seasons', ['end_date' => Date::now()->subDays(5)->format('Y-m-d')], ['id' => self::ID]);
        $memberships = TableRegistry::getTableLocator()->get('SeasonMemberships');

        $this->assertTrue($memberships->isMemberNow(self::MEMBER));
        $this->assertFalse($memberships->isMemberNow(self::GUEST));

        $c->insert('seasons', [
            'id' => self::ID + 1, 'start_date' => Date::now()->subDays(2)->format('Y-m-d'),
            'end_date' => Date::now()->addDays(200)->format('Y-m-d'),
        ]);
        $this->assertFalse($memberships->isMemberNow(self::MEMBER), 'the new season has begun without them');
    }

    /**
     * @param array<string, mixed>|null $membership
     */
    #[DataProvider('notMembers')]
    public function testOnlyMembersMayOrderWhatIsForMembers(?array $membership): void
    {
        if ($membership !== null) {
            $this->membership(self::GUEST, $membership);
        }
        $users = TableRegistry::getTableLocator()->get('Users');
        /** @var \App\Model\Table\StoreProductsTable $products */
        $products = TableRegistry::getTableLocator()->get('StoreProducts');

        $this->assertNotContains('member', $products->audiencesFor($users->get(self::GUEST)));
        $this->assertContains('member', $products->audiencesFor($users->get(self::MEMBER)));

        $listed = array_column((new RoleDirectory())->holders('member'), 'id');
        $this->assertNotContains(self::GUEST, $listed, 'the roles screen says the same');
        $this->assertContains(self::MEMBER, $listed);
    }

    // ── SEC-21: volunteers ────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testAVisitorCannotSignAnybodyUpToVolunteer(): void
    {
        foreach ([1, 3] as $step) {
            $this->post('/meets/volunteer/' . self::ID . '/' . $step, [
                '_wizard_action' => 'submit', 'first_name' => 'Any', 'last_name' => 'Body',
                'email' => 'anybody@example.test',
            ]);
            $this->assertRedirectContains('/meets/volunteer/' . self::ID . '/1');
        }
        $this->assertSame(0, $this->rows('MeetVolunteers', ['meet_id' => self::ID]));
        $this->assertNoMailSent();
    }

    #[WithoutErrorHandler]
    public function testAVolunteerIsWhoeverIsSignedInAtSessionsOfThisMeet(): void
    {
        $this->signInAs(self::GUEST, ['MeetVolunteer_' . self::ID => ['step2' => [
            'assignments' => [self::ID => self::ID, self::OTHER_MEET => self::ID],
        ]]]);
        $this->post('/meets/volunteer/' . self::ID . '/1', [
            '_wizard_action' => 'submit', 'first_name' => 'Any', 'last_name' => 'Body',
            'email' => 'anybody@example.test',
        ]);

        $this->assertResponseOk();
        $volunteer = TableRegistry::getTableLocator()->get('MeetVolunteers')->find()
            ->where(['meet_id' => self::ID])->firstOrFail();
        $this->assertSame(
            [self::GUEST, 'Gus', 'Quillfeather', 'vg-gus@example.test'],
            [$volunteer->user_id, $volunteer->first_name, $volunteer->last_name, $volunteer->email],
        );
        $this->assertSame([self::ID], TableRegistry::getTableLocator()->get('MeetVolunteerAssignments')->find()
            ->where(['meet_volunteer_id' => $volunteer->id])->all()->extract('meet_session_id')->toList());
    }

    /** Sending it again, or changing it, is not signing up: one email, and nothing lost. */
    #[WithoutErrorHandler]
    public function testSendingTheVolunteerFormAgainEmailsNobodyAndKeepsTheRoles(): void
    {
        $this->volunteerEmail();
        $chosen = ['MeetVolunteer_' . self::ID => ['step2' => ['assignments' => [self::ID => self::ID]]]];
        $url = '/meets/volunteer/' . self::ID . '/3';

        $this->signInAs(self::GUEST, $chosen);
        $this->post($url, ['_wizard_action' => 'submit']);
        $this->assertResponseOk();
        $this->assertMailCount(1);

        // Refreshed, or sent twice: the wizard's own data went with the first one.
        $this->signInAs(self::GUEST);
        $this->post($url, ['_wizard_action' => 'submit']);
        $this->assertResponseOk();
        $this->assertSame(1, $this->rows('MeetVolunteerAssignments', ['meet_session_id' => self::ID]));

        // Gone through again from the start, later than the ten minutes in which a repeat is dropped anyway.
        TableRegistry::getTableLocator()->get('EmailLogs')
            ->updateAll(['sent_at' => '2026-01-01 00:00:00'], ['email_template_id' => self::ID]);
        $this->signInAs(self::GUEST, $chosen);
        $this->post($url, ['_wizard_action' => 'submit']);
        $this->assertResponseOk();
        $this->assertSame(1, $this->rows('MeetVolunteerAssignments', ['meet_session_id' => self::ID]));
        $this->assertMailCount(1);
    }

    #[WithoutErrorHandler]
    public function testARoleTakenMeanwhileOffersAnother(): void
    {
        ConnectionManager::get('test')->update('meet_roles', ['number_required' => 1], ['id' => self::ID]);
        $this->volunteerFillsARole();
        $this->signInAs(self::GUEST, ['MeetVolunteer_' . self::ID => [
            'step2' => ['assignments' => [self::ID => self::ID]],
        ]]);
        $this->post('/meets/volunteer/' . self::ID . '/3', ['_wizard_action' => 'submit']);

        $this->assertResponseContains('You can choose another one.');
        $this->assertResponseContains('href="/meets/volunteer/' . self::ID . '/2"');
    }

    /**
     * A role wanted once per lane takes as many people as the page says, whether the session names
     * its lanes or uses all of the pool's.
     */
    #[WithoutErrorHandler]
    #[TestWith(['[1,2]'])]
    #[TestWith(['[]'])]
    #[TestWith([null])]
    public function testARolePerLaneTakesOnePersonPerLane(?string $lanes): void
    {
        $c = ConnectionManager::get('test');
        $c->update('meet_roles', ['number_required' => 1, 'per_pool_lane' => 1], ['id' => self::ID]);
        $c->update('places', ['lanes' => 2], ['id' => self::ID]);
        $c->update('meet_sessions', ['lanes' => $lanes, 'place_id' => self::ID], ['id' => self::ID]);
        $this->volunteerFillsARole();

        $this->signInAs(self::GUEST);
        $this->get('/meets/volunteer/' . self::ID . '/2');
        $this->assertResponseRegExp('~id="slot-count-' . self::ID . '-' . self::ID . '">\s*<span[^>]*>\s*1 / 2~');

        $this->signInAs(self::GUEST, ['MeetVolunteer_' . self::ID => [
            'step2' => ['assignments' => [self::ID => self::ID]],
        ]]);
        $this->post('/meets/volunteer/' . self::ID . '/3', ['_wizard_action' => 'submit']);
        $this->assertResponseNotContains('You can choose another one.');
        $this->assertSame(2, $this->rows('MeetVolunteerAssignments', ['meet_session_id' => self::ID]));

        // Coming back, their own place is not counted against them.
        $this->signInAs(self::GUEST);
        $this->get('/meets/volunteer/' . self::ID . '/2');
        $this->assertResponseRegExp('~id="slot-count-' . self::ID . '-' . self::ID . '">\s*<span[^>]*>\s*1 / 2~');
    }

    #[WithoutErrorHandler]
    public function testAVolunteerWhoChoseNothingYetIsSentToChoose(): void
    {
        $this->signInAs(self::GUEST);
        $this->post('/meets/volunteer/' . self::ID . '/3', ['_wizard_action' => 'submit']);

        $this->assertRedirectContains('/meets/volunteer/' . self::ID . '/2');
        $this->assertSame(0, $this->rows('MeetVolunteers', ['meet_id' => self::ID]));
    }

    /** The volunteer being changed is found again, not taken from the session as it was. */
    #[WithoutErrorHandler]
    public function testAVolunteersSignUpIsChangedOnlyByThem(): void
    {
        ConnectionManager::get('test')->insert('meet_volunteers', [
            'id' => self::ID, 'meet_id' => self::ID, 'user_id' => self::MEMBER, 'first_name' => 'Zebulon',
            'last_name' => 'Quillfeather', 'email' => 'vg-zebulon@example.test',
        ]);
        $this->signInAs(self::GUEST, ['MeetVolunteer_' . self::ID => ['volunteer_id' => self::ID, 'step2' => []]]);
        $this->post('/meets/volunteer/' . self::ID . '/3', ['_wizard_action' => 'submit']);

        $volunteers = TableRegistry::getTableLocator()->get('MeetVolunteers');
        $this->assertSame('vg-zebulon@example.test', $volunteers->get(self::ID)->email);
        $this->assertSame(2, $this->rows('MeetVolunteers', ['meet_id' => self::ID]));
    }

    #[WithoutErrorHandler]
    public function testAMeetThatIsNotPublishedTakesNoVolunteers(): void
    {
        $this->signInAs(self::GUEST);
        $this->post('/meets/volunteer/' . self::DRAFT_MEET . '/3', ['_wizard_action' => 'submit']);

        $this->assertRedirectContains('/meets');
        $this->assertSame(0, $this->rows('MeetVolunteers', ['meet_id' => self::DRAFT_MEET]));
    }

    // ── SEC-22: meet registration ─────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testAVisitorCannotRegisterASwimmer(): void
    {
        $this->post('/meets/register/' . self::ID . '/1', [
            'first_name' => 'Any', 'last_name' => 'Body', 'date_of_birth' => '1990-01-01', 'swim_gender_id' => '',
            'club_name' => '', 'club_code' => '',
        ]);

        $this->assertRedirectContains('/meets/register/' . self::ID . '/1');
        $this->assertSame(0, $this->rows('MeetSwimmers', ['meet_id' => self::ID]));
        $this->get('/meets/register/' . self::ID . '/1');
        $this->assertResponseOk('the page itself is still there for them');
    }

    #[WithoutErrorHandler]
    public function testSomebodySignedInStillCan(): void
    {
        $this->signInAs(self::GUEST);
        $this->post('/meets/register/' . self::ID . '/1', [
            'first_name' => 'Gus', 'last_name' => 'Quillfeather', 'date_of_birth' => '1990-01-01',
            'swim_gender_id' => '', 'club_name' => '', 'club_code' => '',
        ]);

        $this->assertRedirectContains('/meets/register/' . self::ID . '/2');
        $this->assertSame(1, $this->rows('MeetSwimmers', [
            'meet_id' => self::ID, 'email' => 'vg-gus@example.test', 'user_id' => self::GUEST,
        ]));
    }

    /**
     * @param array<string, mixed> $conditions
     */
    private function rows(string $table, array $conditions): int
    {
        return TableRegistry::getTableLocator()->get($table)->find()->where($conditions)->count();
    }

    /**
     * @param array<string, mixed> $more
     */
    private function signInAs(?string $id, array $more = []): void
    {
        $this->_session = [];
        if ($id !== null) {
            $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($id)] + $more);
        }
    }

    /**
     * @param array<string, mixed> $state
     */
    private function membership(string $user, array $state): void
    {
        ConnectionManager::get('test')->insert('season_memberships', $state + [
            'id' => $user, 'user_id' => $user, 'season_id' => self::ID, 'club_practice_group_id' => self::ID,
            'total_cost' => 100, 'is_cancelled' => 0, 'created' => '2026-01-01 00:00:00',
        ]);
    }

    /** Somebody else already signed up for the meet's one role. */
    private function volunteerFillsARole(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('meet_volunteers', [
            'id' => self::ID, 'meet_id' => self::ID, 'first_name' => 'Other', 'last_name' => 'Person',
            'email' => 'vg-other@example.test',
        ]);
        $c->insert('meet_volunteer_assignments', [
            'meet_volunteer_id' => self::ID, 'meet_session_id' => self::ID, 'meet_role_id' => self::ID,
        ]);
    }

    private function volunteerEmail(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('email_templates', [
            'id' => self::ID, 'slug' => 'vg-volunteer', 'name' => 'vg-volunteer', 'category' => 'system',
            'subject' => 'Thanks', 'body_html' => '{{body}}', 'default_body' => 'Thanks', 'is_active' => 1,
        ]);
        foreach (['subject', 'default_body'] as $field) {
            $c->insert('content_translations', [
                'model' => 'EmailTemplates', 'foreign_key' => self::ID, 'field' => $field,
                'locale' => 'en', 'content' => 'Thanks',
            ]);
        }
        $c->insert('email_triggers', [
            'id' => self::ID, 'event_key' => 'meet_volunteer.signed_up', 'email_template_id' => self::ID,
            'recipient_roles' => '["subject"]', 'is_active' => 1,
        ]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->delete('content_translations', ['model' => 'EmailTemplates', 'foreign_key' => self::ID]);
        $c->delete('email_triggers', ['id' => self::ID]);
        $c->delete('email_logs', ['email_template_id' => self::ID]);
        $c->delete('email_templates', ['id' => self::ID]);
        $meets = [self::ID, self::OTHER_MEET, self::DRAFT_MEET];
        foreach (['MeetVolunteers' => 'MeetVolunteerAssignments', 'MeetSwimmers' => 'MeetSwimmerRegistrations'] as $t => $child) {
            $locator = TableRegistry::getTableLocator();
            $ids = $locator->get($t)->find()->where(['meet_id IN' => $meets])->all()->extract('id')->toList();
            if ($ids) {
                $key = $t === 'MeetVolunteers' ? 'meet_volunteer_id' : 'meet_swimmer_id';
                $locator->get($child)->deleteAll([$key . ' IN' => $ids]);
                $locator->get($t)->deleteAll(['id IN' => $ids]);
            }
        }
        $c->delete('season_practices_season_memberships', ['season_practice_id' => self::ID]);
        $c->delete('season_practices', ['id' => self::ID]);
        $c->delete('club_event_participants', ['club_event_id' => self::ID]);
        $c->delete('club_events', ['id' => self::ID]);
        $c->delete('club_event_types', ['id' => self::ID]);
        $c->delete('meet_participants', ['meet_id' => self::ID]);
        $c->delete('meet_roles', ['id' => self::ID]);
        foreach ($meets as $id) {
            $c->delete('meet_sessions', ['id' => $id]);
            $c->delete('meets', ['id' => $id]);
        }
        $c->delete('season_memberships', ['season_id' => self::ID]);
        $c->delete('club_executives', ['season_id' => self::ID]);
        $c->delete('club_practice_groups', ['id' => self::ID]);
        $c->delete('places', ['id' => self::ID]);
        foreach ([self::ID, self::ID + 1] as $id) {
            $c->delete('seasons', ['id' => $id]);
        }
        foreach ([self::GUEST, self::MEMBER, self::EXECUTIVE] as $id) {
            $c->delete('users', ['id' => $id]);
        }
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
