<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Group emails and the club events they announce.
 *
 * Executives announced events by email without creating them, so the event was missing from the
 * calendar, its page, the RSVP and the next newsletter. An email can now be written from its event
 * and stays linked to it; and when Send is pressed, each date the email names is shown with what
 * the calendar has that day, so a date with nothing on it can get its event before the email goes.
 */
class CampaignClubEventsTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    private const SEASON = 96141;
    private const TYPE = 96142;
    private const EVENT = 96143;
    private const OTHER_EVENT = 96144;
    private const MEET = 96145;
    private const TEMPLATE = 96146;

    private const ADMIN = '9b961400-0000-4000-8000-000000000001';
    private const SWIMMER = '9b961400-0000-4000-8000-000000000002';

    private Date $eventDay;
    private Date $emptyDay;
    private Date $meetDay;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->eventDay = Date::today()->addDays(10);
        $this->emptyDay = Date::today()->addDays(17);
        $this->meetDay = Date::today()->addDays(24);

        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'full_base_url', 'setting_value' => 'http://localhost']);
        foreach ([self::ADMIN => 'admin', self::SWIMMER => 'swimmer'] as $id => $name) {
            $conn->insert('users', [
                'id' => $id, 'username' => 'ce-' . $name, 'email' => 'ce-' . $name . '@example.invalid',
                'password' => 'x', 'role' => 'user', 'is_superuser' => 0,
                'active' => 1, 'first_name' => 'Ce', 'last_name' => ucfirst($name),
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $conn->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => Date::today()->subDays(30)->format('Y-m-d'),
            'end_date' => Date::today()->addDays(200)->format('Y-m-d'),
        ]);
        $conn->insert('season_memberships', [
            'id' => '9b961400-0000-4000-8000-000000000101', 'user_id' => self::SWIMMER, 'season_id' => self::SEASON,
            'is_complete' => 1,
        ]);
        $conn->insert('club_event_types', ['id' => self::TYPE, 'icon' => 'bi-balloon']);
        foreach (
            [
                self::EVENT => [$this->eventDay, 'Holiday gathering', 'Party des fêtes'],
                self::OTHER_EVENT => [Date::today()->addDays(60), 'Spring social', 'Social du printemps'],
            ] as $id => [$day, $en, $fr]
        ) {
            $conn->insert('club_events', [
                'id' => $id, 'season_id' => self::SEASON, 'club_event_type_id' => self::TYPE,
                'date' => $day->format('Y-m-d'), 'start_time' => '14:00:00', 'end_time' => '17:00:00',
                'legacy_location' => 'Riverside Park Lodge',
            ]);
            foreach (['en' => $en, 'fr' => $fr] as $locale => $name) {
                $conn->insert('content_translations', [
                    'locale' => $locale, 'model' => 'ClubEvents', 'foreign_key' => $id, 'field' => 'name', 'content' => $name,
                ]);
            }
        }
        $conn->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 1, 'has_club_registration' => 1, 'is_published' => 1,
            'age_rule' => 'age_on_dec31',
            'start_datetime' => $this->meetDay->subDays(1)->format('Y-m-d') . ' 08:00:00',
            'end_datetime' => $this->meetDay->format('Y-m-d') . ' 17:00:00',
        ]);
        $conn->insert('content_translations', [
            'locale' => 'en', 'model' => 'Meets', 'foreign_key' => self::MEET, 'field' => 'name', 'content' => 'Riverbend Winter Invitational',
        ]);
        $conn->insert('email_templates', [
            'id' => self::TEMPLATE, 'slug' => 'ce-test', 'name' => 'CE test',
            'category' => 'group', 'body_html' => '<div>{{body}}</div>', 'is_active' => 1,
        ]);
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testAnEmailWrittenFromAnEventCarriesItsDetailsItsPageAndItsSeason(): void
    {
        $this->signIn();
        $this->get('/admin/email/campaigns/add?club_event_id=' . self::EVENT);

        $this->assertResponseOk();
        $this->assertResponseContains('id="prefill-club-event"');
        $this->assertResponseContains('value="' . self::EVENT . '"');
        $this->assertResponseContains('Holiday gathering — ');
        $this->assertResponseContains('Party des fêtes — ');
        $this->assertResponseContains('Riverside Park Lodge');
        $this->assertResponseContains('/events/view/' . self::EVENT);
        $this->assertResponseRegExp('/<option value="' . self::SEASON . '" selected/');
    }

    public function testAnUnknownEventStartsAnEmptyEmail(): void
    {
        $this->signIn();
        $this->get('/admin/email/campaigns/add?club_event_id=999999999');

        $this->assertResponseOk();
        $this->assertResponseNotContains('id="prefill-club-event"');
    }

    public function testEachDateTheEmailNamesComesWithWhatTheCalendarHasThatDay(): void
    {
        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/email/campaigns/check-calendar', [
            'subject_override' => ['en' => 'Holiday gathering ' . $this->eventDay->format('F j'), 'fr' => ''],
            'body_content_en' => '<p>See you ' . $this->eventDay->format('l, F j') . '!</p>'
                . '<p>Gift exchange on ' . $this->emptyDay->format('F j, Y') . '.</p>'
                . '<p>Then the meet on ' . $this->meetDay->format('Y-m-d') . '.</p>',
        ]);

        $this->assertResponseOk();
        $dates = json_decode((string)$this->_response->getBody(), true)['dates'];
        $this->assertSame(
            [$this->eventDay->format('Y-m-d'), $this->emptyDay->format('Y-m-d'), $this->meetDay->format('Y-m-d')],
            array_column($dates, 'date'),
        );
        $this->assertSame([self::EVENT], array_column($dates[0]['events'], 'id'));
        $this->assertSame('Holiday gathering', $dates[0]['events'][0]['name']);
        $this->assertSame([], $dates[0]['meets']);
        $this->assertSame([], $dates[1]['events'], 'Nothing in the calendar that day');
        $this->assertSame([], $dates[1]['meets']);
        $this->assertSame([self::MEET], array_column($dates[2]['meets'], 'id'));
    }

    public function testAnEmailNamingNoDateHasNothingToCheck(): void
    {
        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/email/campaigns/check-calendar', ['body_content_en' => '<p>Keep swimming over the holidays!</p>']);

        $this->assertResponseOk();
        $this->assertSame(
            [
                'dates' => [], 'ai' => 'off', 'activities' => [], 'checkIds' => [],
                'recipientTokens' => [], 'recipientTokensMessage' => null,
            ],
            json_decode((string)$this->_response->getBody(), true),
            'with no model connected, nothing is read but the dates',
        );
    }

    #[WithoutErrorHandler]
    public function testASentEmailIsLinkedToTheEventsItAnnouncedAndNothingElse(): void
    {
        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/email/campaigns/add', [
            'email_template_id' => self::TEMPLATE,
            'recipient_groups' => ['season_members'],
            'recipient_filter' => ['season_id' => self::SEASON],
            'subject_override' => ['en' => 'Holiday gathering'],
            'body_content_en' => '<p>Tomorrow!</p>',
            'club_event_ids' => [self::EVENT, self::EVENT, 999999999, 'x'],
        ]);
        $this->assertRedirect('/admin/email/logs');

        $log = TableRegistry::getTableLocator()->get('EmailLogs')->find()
            ->where(['email_template_id' => self::TEMPLATE])->firstOrFail();
        $links = TableRegistry::getTableLocator()->get('EmailLogClubEvents')->find()
            ->where(['email_log_id' => $log->id])->all()->extract('club_event_id')->toList();
        $this->assertSame([self::EVENT], $links);

        $this->get('/admin/club/events/view/' . self::EVENT);
        $this->assertResponseOk();
        $this->assertResponseContains('Announced by email');
        $this->assertResponseContains('/admin/email/logs/view/' . $log->id);

        $this->get('/admin/club/events/view/' . self::OTHER_EVENT);
        $this->assertResponseContains('No group email has announced this event yet.');

        $this->get('/admin/email/logs/view/' . $log->id);
        $this->assertResponseOk();
        $this->assertResponseContains('/admin/club/events/view/' . self::EVENT);
    }

    public function testTheEventViewOffersToWriteTheEmail(): void
    {
        $this->signIn();
        $this->get('/admin/club/events/view/' . self::EVENT);

        $this->assertResponseOk();
        $this->assertResponseContains('/admin/email/campaigns/add?club_event_id=' . self::EVENT);
    }

    public function testAnEventCreatedForADayStartsOnThatDayInItsSeason(): void
    {
        $this->signIn();
        $this->get('/admin/club/events/add?date=' . $this->emptyDay->format('Y-m-d'));

        $this->assertResponseOk();
        $this->assertResponseRegExp('/name="date"[^>]*value="' . $this->emptyDay->format('Y-m-d') . '"/');
        $this->assertResponseRegExp('/<option value="' . self::SEASON . '" selected/');

        $this->get('/admin/club/events/add?date=not-a-date');
        $this->assertResponseOk();
    }

    private function signIn(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $users = "'" . self::ADMIN . "','" . self::SWIMMER . "'";
        $events = self::EVENT . ',' . self::OTHER_EVENT;
        $conn->execute('DELETE FROM email_logs WHERE email_template_id = ' . self::TEMPLATE);
        $conn->execute('DELETE FROM email_templates WHERE id = ' . self::TEMPLATE);
        $conn->execute("DELETE FROM content_translations WHERE model = 'ClubEvents' AND foreign_key IN ($events)");
        $conn->execute("DELETE FROM content_translations WHERE model = 'Meets' AND foreign_key = " . self::MEET);
        $conn->execute("DELETE FROM club_events WHERE id IN ($events)");
        $conn->execute('DELETE FROM club_event_types WHERE id = ' . self::TYPE);
        $conn->execute('DELETE FROM meets WHERE id = ' . self::MEET);
        $conn->execute("DELETE FROM season_memberships WHERE user_id IN ($users)");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute("DELETE FROM users WHERE id IN ($users)");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'full_base_url'");
    }
}
