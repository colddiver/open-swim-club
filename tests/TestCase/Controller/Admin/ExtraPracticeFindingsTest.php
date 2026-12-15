<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Model\Table\AiSuggestionsTable;
use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\CampaignEventExtraction;
use App\Service\Email\CampaignCheck;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;

/**
 * An extra practice a group email announced (Docs/ai-assistance.md, 5.3 and 5.4): read as a
 * practice, never a club event; matched to the practices already on its day; added through the
 * practice form filled from the email, or said to be one already there, or dismissed.
 */
class ExtraPracticeFindingsTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 96271;
    private const POOL = 96272;
    private const GROUP = 96273;
    private const PRACTICE = 96274;
    private const LOG = 96275;

    private const ADMIN = '9b962700-0000-4000-8000-000000000001';

    private Date $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        $this->day = Date::today()->addDays(6);

        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'full_base_url', 'setting_value' => 'http://localhost']);
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        foreach (['ai_connection_1_type' => 'fixture', 'ai_connection_1_model' => 'fixture-model', 'ai_category_extraction' => '{"connection":1}'] as $k => $v) {
            $c->insert('site_settings', ['setting_key' => $k, 'setting_value' => $v]);
        }
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'xp-admin', 'email' => 'xp-admin@example.invalid',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0,
            'active' => 1, 'first_name' => 'Xp', 'last_name' => 'Admin',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => Date::today()->subDays(30)->format('Y-m-d'),
            'end_date' => Date::today()->addDays(200)->format('Y-m-d'),
        ]);
        $c->insert('content_translations', ['locale' => 'en', 'model' => 'Seasons', 'foreign_key' => self::SEASON, 'field' => 'name', 'content' => 'XP season']);
        $c->insert('places', ['id' => self::POOL, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0]);
        $c->insert('content_translations', ['locale' => 'en', 'model' => 'Places', 'foreign_key' => self::POOL, 'field' => 'name', 'content' => 'Xptown Aquatic Pool']);
        $c->insert('club_practice_groups', ['id' => self::GROUP, 'sort_order' => 1]);
        $c->insert('content_translations', ['locale' => 'en', 'model' => 'ClubPracticeGroups', 'foreign_key' => self::GROUP, 'field' => 'name', 'content' => 'Xp Masters']);
        // The regular evening practice of that day: not the extra one.
        $c->insert('season_practices', [
            'id' => self::PRACTICE, 'season_id' => self::SEASON, 'place_id' => self::POOL,
            'date' => $this->day->format('Y-m-d'), 'start_time' => '18:00:00', 'end_time' => '19:30:00',
            'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);
        $body = '<div lang="en"><p>Extra practice for Xp Masters at Xptown Aquatic Pool, '
            . $this->day->format('l, F j') . ', 6:30 to 8:00 am.</p></div>'
            . '<hr style="border:none;border-top:1px solid #dee2e6;margin:20px 0;">'
            . '<div lang="fr"><p>Entraînement supplémentaire, le ' . $this->day->format('j') . ', 6 h 30 à 8 h 00.</p></div>';
        $c->insert('email_logs', [
            'id' => self::LOG, 'recipient_group' => 'group', 'subject' => 'Extra | Extra', 'body_html_sent' => $body,
            'sent_to_count' => 3, 'sent_at' => gmdate('Y-m-d H:i:s', time() - 86400), 'status' => 'sent',
        ]);
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        parent::tearDown();
    }

    public function testTheReadingKnowsAnExtraPracticeFromAClubEvent(): void
    {
        $this->assertContains('extra_practice', CampaignEventExtraction::KINDS);

        $id = $this->scan();

        $row = TableRegistry::getTableLocator()->get('AiSuggestions')->get($id);
        $this->assertSame('extra_practice', $row->kind);
        $this->assertSame('Xp Masters', $row->payload['practice_group']);
        $this->assertSame(1, (new CampaignCheck())->countOutstanding(), 'it waits like a club event');
    }

    public function testTheListOffersToAddThePracticeNotToCreateAnEvent(): void
    {
        $id = $this->scan();

        $this->signIn();
        $this->get('/admin/email/announced-events');

        $this->assertResponseOk();
        $this->assertResponseContains('Extra practice');
        $this->assertResponseContains('/admin/season/practices/add?suggestion=' . $id);
        $this->assertResponseNotContains('/admin/club/events/add?suggestion=' . $id);
        $this->assertResponseContains('/admin/season/practices/view/' . self::PRACTICE, 'the practice already on that day');
        $this->assertResponseContains('Not an extra practice');
        $this->assertResponseNotContains('Not a club event');

        $this->get('/admin/season/season-manager/events/' . self::SEASON);
        $this->assertResponseOk();
        $this->assertResponseNotContains('Extra practice for', 'the season\'s events tab lists club events only');
    }

    public function testThePracticeFormIsFilledFromTheEmail(): void
    {
        $id = $this->scan();

        $this->signIn();
        $this->get('/admin/season/practices/add?suggestion=' . $id);

        $this->assertResponseOk();
        $this->assertResponseContains('Filled from the email');
        $this->assertResponseContains('value="' . $this->day->format('Y-m-d') . '"');
        preg_match('/<input[^>]*name="start_time"[^>]*>/', (string)$this->_response->getBody(), $m);
        $this->assertStringContainsString('value="06:30', $m[0] ?? '', $m[0] ?? 'no start_time input');
        $this->assertMatchesRegularExpression('/name="end_time"[^>]*value="08:00/', (string)$this->_response->getBody());
        $this->assertResponseContains('<option value="' . self::POOL . '" selected="selected">');
        $this->assertResponseContains('<option value="' . self::SEASON . '" selected="selected">');
        $this->assertMatchesRegularExpression(
            '/name="club_practice_groups\[_ids\]\[\]" value="' . self::GROUP . '"[^>]*checked/',
            (string)$this->_response->getBody(),
            'the group the email names',
        );
        $this->assertMatchesRegularExpression('/name="is_not_regular_datetime" value="1"[^>]*checked/', (string)$this->_response->getBody());
    }

    public function testAddingThePracticeDecidesTheFinding(): void
    {
        $id = $this->scan();

        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/season/practices/add?suggestion=' . $id . '&redirect=' . urlencode('/admin/email/announced-events'), [
            'date' => $this->day->format('Y-m-d'), 'start_time' => '06:30', 'end_time' => '08:00',
            'season_id' => self::SEASON, 'place_id' => self::POOL, 'lanes' => '[]',
            'club_practice_groups' => ['_ids' => [self::GROUP]], 'is_not_regular_datetime' => 1,
        ]);

        $this->assertRedirect('/admin/email/announced-events');
        $row = TableRegistry::getTableLocator()->get('AiSuggestions')->get($id);
        $this->assertSame(AiSuggestionsTable::CREATED, $row->status);
        $practice = TableRegistry::getTableLocator()->get('SeasonPractices')
            ->get((int)$row->season_practice_id, contain: ['ClubPracticeGroups']);
        $this->assertSame('06:30', $practice->start_time->format('H:i'));
        $this->assertSame([self::GROUP], array_map(fn($g) => $g->id, $practice->club_practice_groups));
        $this->assertSame(0, (new CampaignCheck())->countOutstanding());
    }

    public function testInTheComposerSModalTheSavedPracticeTellsThePanel(): void
    {
        $id = $this->scan();

        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/season/practices/add?suggestion=' . $id . '&embed=1', [
            'date' => $this->day->format('Y-m-d'), 'start_time' => '06:30', 'end_time' => '08:00',
            'season_id' => self::SEASON, 'place_id' => self::POOL, 'lanes' => '[]',
        ]);

        $this->assertResponseOk((string)$this->_response->getBody());
        $this->assertResponseContains('"type":"practice-created"');
        $this->assertResponseContains('"suggestion":' . $id);
    }

    public function testSayingItIsAPracticeAlreadyThereRecordsIt(): void
    {
        $id = $this->scan();

        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/email/announced-events/link/' . $id, ['season_practice_id' => self::PRACTICE]);

        $this->assertRedirect('/admin/email/announced-events');
        $this->assertFlashMessage('Recorded: the email announced that practice.');
        $row = TableRegistry::getTableLocator()->get('AiSuggestions')->get($id);
        $this->assertSame([AiSuggestionsTable::LINKED, self::PRACTICE, null], [$row->status, $row->season_practice_id, $row->club_event_id]);
        $this->assertSame(0, (new CampaignCheck())->countOutstanding());
    }

    public function testAClubEventIdDoesNotDecideAnExtraPractice(): void
    {
        $id = $this->scan();

        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/email/announced-events/link/' . $id, ['club_event_id' => 1]);

        $this->assertSame(1, (new CampaignCheck())->countOutstanding());
    }

    public function testThePanelSeesAPracticeAlreadyAtThoseTimes(): void
    {
        // The panel links each practice: the routes come with a first request.
        $this->signIn();
        $this->get('/admin/email/announced-events');
        $id = $this->scan();
        $row = TableRegistry::getTableLocator()->get('AiSuggestions')->get($id);

        $shown = (new CampaignCheck())->match($row->payload);
        $this->assertNull($shown['inSchedule'], 'the evening practice is another one');
        $this->assertSame([self::PRACTICE], array_column($shown['practices'], 'id'));

        ConnectionManager::get('test')->update('season_practices', ['start_time' => '06:30:00', 'end_time' => '08:00:00'], ['id' => self::PRACTICE]);
        $this->assertSame(self::PRACTICE, (new CampaignCheck())->match($row->payload)['inSchedule']);
    }

    /** Scan the one unread email, which announces an extra practice; the id of the finding. */
    private function scan(): int
    {
        $version = fn(string $name, string $dateQuote, string $startQuote, string $endQuote, ?string $place): array => [
            'name' => $name, 'description' => '', 'date' => $this->day->format('Y-m-d'), 'date_quote' => $dateQuote,
            'end_date' => null, 'end_date_quote' => null,
            'start' => '06:30', 'start_quote' => $startQuote, 'end' => '08:00', 'end_quote' => $endQuote,
            'place' => $place, 'place_quote' => $place,
        ];
        FixtureProvider::queue(CampaignEventExtraction::TASK, (string)json_encode(['activities' => [[
            'kind' => 'extra_practice', 'event_type' => null, 'cost' => null, 'cost_quote' => null,
            'practice_group' => 'Xp Masters', 'change' => null,
            'versions' => [
                'en' => $version('Extra practice', $this->day->format('l, F j'), '6:30', '8:00 am', 'Xptown Aquatic Pool'),
                'fr' => $version('Entraînement supplémentaire', 'le ' . $this->day->format('j'), '6 h 30', '8 h 00', null),
            ],
        ]]]));
        $result = (new CampaignCheck())->scan(Date::today()->subDays(30), 10);
        $this->assertSame(1, $result['found']);

        return (int)TableRegistry::getTableLocator()->get('AiSuggestions')->find()
            ->where(['task' => CampaignEventExtraction::TASK, 'subject_id' => self::LOG])
            ->firstOrFail()->id;
    }

    private function signIn(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute("DELETE FROM ai_suggestions WHERE task = '" . CampaignEventExtraction::TASK . "'");
        $c->execute("DELETE FROM ai_runs WHERE task = '" . CampaignEventExtraction::TASK . "'");
        $c->execute('DELETE FROM email_logs WHERE id = ' . self::LOG);
        $c->execute('DELETE FROM club_practice_groups_season_practices WHERE club_practice_group_id = ' . self::GROUP);
        $c->execute('DELETE FROM season_practices WHERE season_id = ' . self::SEASON);
        $c->execute("DELETE FROM content_translations WHERE model = 'ClubPracticeGroups' AND foreign_key = " . self::GROUP);
        $c->execute('DELETE FROM club_practice_groups WHERE id = ' . self::GROUP);
        $c->execute("DELETE FROM content_translations WHERE model = 'Places' AND foreign_key = " . self::POOL);
        $c->execute('DELETE FROM places WHERE id = ' . self::POOL);
        $c->execute("DELETE FROM content_translations WHERE model = 'Seasons' AND foreign_key = " . self::SEASON);
        $c->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $c->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $c->execute("DELETE FROM site_settings WHERE setting_key IN ('full_base_url','locales','ai_connection_1_type','ai_connection_1_model','ai_category_extraction')");
    }
}
