<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Model\Table\AiSuggestionsTable;
use App\Service\AdminSetupChecks;
use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\CampaignEventExtraction;
use App\Service\Email\CampaignCheck;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;

/**
 * The follow-up of sent group emails (Docs/ai-assistance.md, 5.4): the scan that reads them, the
 * list of announced club events the calendar lacks, its decisions, and where the list shows.
 *
 * The model's answers are recorded; what is tested is which emails are read, what is kept, and
 * that each decision takes the entry off every list.
 */
class AnnouncedEventsTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;
    use IntegrationTestTrait;

    private const SEASON = 96251;
    private const TYPE = 96252;
    private const EVENT = 96253;
    private const LOG_UNREAD = 96254;
    private const LOG_LINKED = 96255;
    private const LOG_TRIGGER = 96256;
    private const LOG_OLD = 96257;

    private const ADMIN = '9b962500-0000-4000-8000-000000000001';

    private Date $eventDay;
    private Date $partyDay;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        $this->eventDay = Date::today()->addDays(10);
        $this->partyDay = Date::today()->addDays(17);

        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'full_base_url', 'setting_value' => 'http://localhost']);
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        foreach (['ai_connection_1_type' => 'fixture', 'ai_connection_1_model' => 'fixture-model', 'ai_category_extraction' => '{"connection":1}'] as $k => $v) {
            $c->insert('site_settings', ['setting_key' => $k, 'setting_value' => $v]);
        }
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'ae-admin', 'email' => 'ae-admin@example.invalid',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0,
            'active' => 1, 'first_name' => 'Ae', 'last_name' => 'Admin',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => Date::today()->subDays(30)->format('Y-m-d'),
            'end_date' => Date::today()->addDays(200)->format('Y-m-d'),
        ]);
        $c->insert('content_translations', ['locale' => 'en', 'model' => 'Seasons', 'foreign_key' => self::SEASON, 'field' => 'name', 'content' => 'AE season']);
        $c->insert('club_event_types', ['id' => self::TYPE, 'icon' => 'bi-balloon']);
        $c->insert('content_translations', ['locale' => 'en', 'model' => 'ClubEventTypes', 'foreign_key' => self::TYPE, 'field' => 'name', 'content' => 'Social']);
        $c->insert('club_events', [
            'id' => self::EVENT, 'season_id' => self::SEASON, 'club_event_type_id' => self::TYPE,
            'date' => $this->partyDay->format('Y-m-d'), 'start_time' => '14:00:00', 'end_time' => '17:00:00',
        ]);
        $c->insert('content_translations', ['locale' => 'en', 'model' => 'ClubEvents', 'foreign_key' => self::EVENT, 'field' => 'name', 'content' => 'Year-end social']);

        $sent = gmdate('Y-m-d H:i:s', time() - 86400);
        $body = '<div lang="en"><p>Skating party ' . $this->partyDay->format('F j') . '!</p></div>'
            . '<hr style="border:none;border-top:1px solid #dee2e6;margin:20px 0;">'
            . '<div lang="fr"><p>Patinage le ' . $this->partyDay->format('j') . ' !</p></div>';
        $logs = [
            self::LOG_UNREAD => ['group', 'Club news | Nouvelles', $body, $sent],
            self::LOG_LINKED => ['group', 'Linked', '<p>Already linked</p>', $sent],
            self::LOG_TRIGGER => ['trigger:x', 'Receipt', '', $sent],
            self::LOG_OLD => ['group', 'Old', '<p>Long ago</p>', gmdate('Y-m-d H:i:s', time() - 400 * 86400)],
        ];
        foreach ($logs as $id => [$group, $subject, $html, $at]) {
            $c->insert('email_logs', [
                'id' => $id, 'recipient_group' => $group, 'subject' => $subject, 'body_html_sent' => $html,
                'sent_to_count' => 3, 'sent_at' => $at, 'status' => 'sent',
            ]);
        }
        $c->insert('email_log_club_events', ['email_log_id' => self::LOG_LINKED, 'club_event_id' => self::EVENT]);
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        parent::tearDown();
    }

    public function testASentEmailIsCutBackIntoItsLanguages(): void
    {
        $log = TableRegistry::getTableLocator()->get('EmailLogs')->get(self::LOG_UNREAD);

        $email = CampaignCheck::emailOf($log);

        $this->assertSame(['en', 'fr'], array_keys($email));
        $this->assertSame('Club news', $email['en']['subject']);
        $this->assertSame('Nouvelles', $email['fr']['subject']);
        $this->assertStringContainsString('Skating party', $email['en']['body']);
        $this->assertStringNotContainsString('Patinage', $email['en']['body']);
        $this->assertStringContainsString('Patinage', $email['fr']['body']);
    }

    public function testOnlyCampaignsNobodyHasReadAreRead(): void
    {
        $unread = (new CampaignCheck())->unread(Date::today()->subDays(30));

        $this->assertSame(
            [self::LOG_UNREAD],
            array_map(fn($log) => $log->id, $unread),
            'not one linked to an event, not a triggered email, not one older than asked',
        );
    }

    public function testTheScanRecordsWhatAnEmailAnnouncedAgainstItsLog(): void
    {
        $this->queueParty();

        $this->exec('campaign_event_scan --days 30');

        $this->assertExitSuccess();
        $this->assertOutputContains('Read 1 sent email(s); 1 club event(s) or extra practice(s) found');
        $rows = TableRegistry::getTableLocator()->get('AiSuggestions')->find()
            ->where(['task' => CampaignEventExtraction::TASK])->all()->toList();
        $this->assertCount(1, $rows);
        $this->assertSame(self::LOG_UNREAD, $rows[0]->subject_id);
        $this->assertSame('club_event', $rows[0]->kind);
        $this->assertSame(AiSuggestionsTable::PROPOSED, $rows[0]->status);
        $sentOn = Date::today()->subDays(1)->format('Y-m-d');
        $this->assertStringContainsString($sentOn, json_encode(FixtureProvider::$received) ?: '', 'tomorrow is read against the send day');

        $this->exec('campaign_event_scan --days 30');
        $this->assertOutputContains('Read 0 sent email(s)', 'an email is read once');
        $this->assertCount(1, FixtureProvider::$received);
    }

    public function testAnEmailThatAnnouncedNothingIsNotReadAgain(): void
    {
        FixtureProvider::queue(CampaignEventExtraction::TASK, (string)json_encode(['activities' => []]));

        (new CampaignCheck())->scan(Date::today()->subDays(30), 10);

        $this->assertSame([], (new CampaignCheck())->unread(Date::today()->subDays(30)));
        $this->assertSame(0, (new CampaignCheck())->countOutstanding());
    }

    public function testWithoutAModelTheCommandDoesNothing(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE setting_key = 'ai_category_extraction'");

        $this->exec('campaign_event_scan');

        $this->assertExitSuccess();
        $this->assertOutputContains('nothing to do');
        $this->assertSame([], FixtureProvider::$received);
    }

    public function testAnAnnouncedEventWaitsOnEveryList(): void
    {
        $this->scanParty();

        $this->assertSame(1, (new CampaignCheck())->countOutstanding());
        $issues = array_column(AdminSetupChecks::all(), 'id');
        $this->assertContains('announced_events_missing', $issues);

        $this->signIn();
        $this->get('/admin/email/announced-events');
        $this->assertResponseOk();
        $this->assertResponseContains('Skating party');
        $this->assertResponseContains('Year-end social', 'the event already on that day, offered');
        $this->assertResponseContains('/admin/club/events/add?suggestion=');

        $this->get('/admin/season/season-manager/events/' . self::SEASON);
        $this->assertResponseOk();
        $this->assertResponseContains('id="announced-events"');
        $this->assertResponseContains('Skating party');
    }

    public function testSayingWhichEventItIsLinksTheEmail(): void
    {
        $id = $this->scanParty();

        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/email/announced-events/link/' . $id . '?redirect=' . urlencode('/admin/season/season-manager/events/' . self::SEASON), [
            'club_event_id' => self::EVENT,
        ]);

        $this->assertRedirect('/admin/season/season-manager/events/' . self::SEASON);
        $row = TableRegistry::getTableLocator()->get('AiSuggestions')->get($id);
        $this->assertSame(AiSuggestionsTable::LINKED, $row->status);
        $this->assertSame(self::ADMIN, $row->decided_by);
        $this->assertTrue(TableRegistry::getTableLocator()->get('EmailLogClubEvents')->exists([
            'email_log_id' => self::LOG_UNREAD, 'club_event_id' => self::EVENT,
        ]), 'the event shows the email that announced it');
        $this->assertSame(0, (new CampaignCheck())->countOutstanding());
        $this->assertNotContains('announced_events_missing', array_column(AdminSetupChecks::all(), 'id'));
    }

    public function testLaterKeepsItWaitingAndAnotherReasonDoesNot(): void
    {
        $id = $this->scanParty();
        $this->signIn();
        $this->enableCsrfToken();

        $this->post('/admin/email/announced-events/dismiss/' . $id, ['reason' => 'later']);
        $this->assertRedirect();
        $this->assertSame(1, (new CampaignCheck())->countOutstanding(), 'set aside, still waiting');
        $this->get('/admin/email/announced-events');
        $this->assertResponseContains('Set aside for later');

        $this->post('/admin/email/announced-events/dismiss/' . $id, ['reason' => 'nonsense']);
        $this->assertSame(1, (new CampaignCheck())->countOutstanding(), 'no reason, no decision');

        $this->post('/admin/email/announced-events/dismiss/' . $id, ['reason' => 'not_club_event']);
        $this->assertSame(0, (new CampaignCheck())->countOutstanding());
        $row = TableRegistry::getTableLocator()->get('AiSuggestions')->get($id);
        $this->assertSame('not_club_event', $row->reason);
    }

    public function testCreatingItAfterTheEmailWentLinksTheEmail(): void
    {
        $id = $this->scanParty();

        $this->signIn();
        $this->get('/admin/club/events/add?suggestion=' . $id . '&redirect=' . urlencode('/admin/email/announced-events'));
        $this->assertResponseOk();
        $this->assertResponseContains('Skating party');

        $this->enableCsrfToken();
        $this->post('/admin/club/events/add?suggestion=' . $id . '&redirect=' . urlencode('/admin/email/announced-events'), [
            'season_id' => self::SEASON, 'club_event_type_id' => self::TYPE,
            'date' => $this->partyDay->format('Y-m-d'), 'start_time' => '13:00', 'end_time' => '15:00',
            '_translations' => ['en' => ['name' => 'Skating party'], 'fr' => ['name' => 'Patinage']],
        ]);

        $this->assertRedirect('/admin/email/announced-events');
        $row = TableRegistry::getTableLocator()->get('AiSuggestions')->get($id);
        $this->assertSame(AiSuggestionsTable::CREATED, $row->status);
        $this->assertTrue(TableRegistry::getTableLocator()->get('EmailLogClubEvents')->exists([
            'email_log_id' => self::LOG_UNREAD, 'club_event_id' => $row->club_event_id,
        ]));
        $this->assertSame(0, (new CampaignCheck())->countOutstanding());
    }

    public function testAnotherTasksSuggestionIsNotMarkedCreated(): void
    {
        // The event form passes the suggestion's id; one that is not an email's finding is left
        // alone, and its subject is not taken for an email log.
        $table = TableRegistry::getTableLocator()->get('AiSuggestions');
        $other = $table->saveOrFail($table->newEntity([
            'task' => 'another_task', 'subject_source' => 'seasons', 'subject_id' => self::SEASON,
            'kind' => 'notice', 'payload' => ['from' => '2027-01-05'], 'status' => AiSuggestionsTable::PROPOSED,
        ]));

        (new CampaignCheck())->created($other->id, self::EVENT, self::ADMIN);

        $row = $table->get($other->id);
        $this->assertSame([AiSuggestionsTable::PROPOSED, null], [$row->status, $row->club_event_id]);
        $this->assertFalse(TableRegistry::getTableLocator()->get('EmailLogClubEvents')->exists(['email_log_id' => self::SEASON]));
    }

    public function testAFindingFromAnEmailNeverSentWaitsNowhere(): void
    {
        $suggestions = TableRegistry::getTableLocator()->get('AiSuggestions');
        $suggestions->saveOrFail($suggestions->newEntity([
            'task' => CampaignEventExtraction::TASK, 'subject_source' => 'email_logs', 'kind' => 'club_event',
            'payload' => ['kind' => 'club_event'], 'status' => AiSuggestionsTable::PROPOSED,
        ]));

        $this->assertSame(0, (new CampaignCheck())->countOutstanding(), 'a check whose email never went announced nothing');
    }

    public function testTheButtonReadsAFewAtATime(): void
    {
        $this->queueParty();
        $this->signIn();
        $this->enableCsrfToken();

        $this->post('/admin/email/announced-events/scan');

        $this->assertRedirect('/admin/email/announced-events');
        $this->assertFlashMessage('1 sent email(s) read; 1 club event(s) or extra practice(s) found that may need creating. 0 left to read.');
    }

    private function queueParty(): void
    {
        $version = fn(string $name, string $quote): array => [
            'name' => $name, 'description' => '', 'date' => $this->partyDay->format('Y-m-d'), 'date_quote' => $quote,
            'end_date' => null, 'end_date_quote' => null, 'start' => null, 'start_quote' => null,
            'end' => null, 'end_quote' => null, 'place' => null, 'place_quote' => null,
        ];
        FixtureProvider::queue(CampaignEventExtraction::TASK, (string)json_encode(['activities' => [[
            'kind' => 'club_event', 'event_type' => 'Social', 'cost' => null, 'cost_quote' => null,
            'practice_group' => null, 'change' => null,
            'versions' => [
                'en' => $version('Skating party', $this->partyDay->format('F j')),
                'fr' => $version('Patinage', 'le ' . $this->partyDay->format('j')),
            ],
        ]]]));
    }

    /** Scan the one unread email; the id of what it found. */
    private function scanParty(): int
    {
        $this->queueParty();
        (new CampaignCheck())->scan(Date::today()->subDays(30), 10);

        return (int)TableRegistry::getTableLocator()->get('AiSuggestions')->find()
            ->where(['task' => CampaignEventExtraction::TASK, 'subject_id' => self::LOG_UNREAD])
            ->firstOrFail()->id;
    }

    private function signIn(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $logs = implode(',', [self::LOG_UNREAD, self::LOG_LINKED, self::LOG_TRIGGER, self::LOG_OLD]);
        $c->execute("DELETE FROM ai_suggestions WHERE task IN ('" . CampaignEventExtraction::TASK . "', 'another_task')");
        $c->execute("DELETE FROM ai_runs WHERE task = '" . CampaignEventExtraction::TASK . "'");
        $c->execute("DELETE FROM email_log_club_events WHERE email_log_id IN ($logs)");
        $c->execute("DELETE FROM email_logs WHERE id IN ($logs)");
        $c->execute("DELETE FROM content_translations WHERE model = 'ClubEvents' AND foreign_key IN (SELECT id FROM club_events WHERE season_id = " . self::SEASON . ')');
        $c->execute('DELETE FROM club_events WHERE season_id = ' . self::SEASON);
        $c->execute("DELETE FROM content_translations WHERE model IN ('ClubEventTypes') AND foreign_key = " . self::TYPE);
        $c->execute('DELETE FROM club_event_types WHERE id = ' . self::TYPE);
        $c->execute("DELETE FROM content_translations WHERE model = 'Seasons' AND foreign_key = " . self::SEASON);
        $c->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $c->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $c->execute("DELETE FROM site_settings WHERE setting_key IN ('full_base_url','locales','ai_connection_1_type','ai_connection_1_model','ai_category_extraction')");
    }
}
