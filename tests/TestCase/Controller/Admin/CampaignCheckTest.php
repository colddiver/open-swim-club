<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Model\Table\AiSuggestionsTable;
use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\CampaignEventExtraction;
use App\Service\Email\EmailTokens;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The check before a group email goes, with a model reading it (Docs/ai-assistance.md, 5.3).
 *
 * The model's answer is recorded; what is tested is the rest: code matching each activity to the
 * calendar, the findings kept, the decisions recorded with the email when it goes, the event
 * created from a finding through the events screen's own form, and the practice offers.
 */
class CampaignCheckTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    private const SEASON = 96241;
    private const TYPE = 96242;
    private const EVENT = 96243;
    private const TEMPLATE = 96246;
    private const GROUP = 96247;
    private const PRACTICE = 96248;
    private const OTHER_PRACTICE = 96249;

    private const ADMIN = '9b962400-0000-4000-8000-000000000001';
    private const SWIMMER = '9b962400-0000-4000-8000-000000000002';

    private Date $eventDay;
    private Date $partyDay;
    private Date $practiceDay;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        $this->eventDay = Date::today()->addDays(10);
        $this->partyDay = Date::today()->addDays(17);
        $this->practiceDay = Date::today()->addDays(5);

        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'full_base_url', 'setting_value' => 'http://localhost']);
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        foreach (['ai_connection_1_type' => 'fixture', 'ai_connection_1_model' => 'fixture-model', 'ai_category_extraction' => '{"connection":1}'] as $k => $v) {
            $c->insert('site_settings', ['setting_key' => $k, 'setting_value' => $v]);
        }
        foreach ([self::ADMIN => 'admin', self::SWIMMER => 'swimmer'] as $id => $name) {
            $c->insert('users', [
                'id' => $id, 'username' => 'cc-' . $name, 'email' => 'cc-' . $name . '@example.invalid',
                'password' => 'x', 'role' => 'user', 'is_superuser' => 0,
                'active' => 1, 'first_name' => 'Cc', 'last_name' => ucfirst($name),
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => Date::today()->subDays(30)->format('Y-m-d'),
            'end_date' => Date::today()->addDays(200)->format('Y-m-d'),
        ]);
        $c->insert('season_memberships', [
            'id' => '9b962400-0000-4000-8000-000000000101', 'user_id' => self::SWIMMER, 'season_id' => self::SEASON,
            'is_complete' => 1,
        ]);
        $c->insert('club_event_types', ['id' => self::TYPE, 'icon' => 'bi-balloon']);
        $c->insert('content_translations', ['locale' => 'en', 'model' => 'ClubEventTypes', 'foreign_key' => self::TYPE, 'field' => 'name', 'content' => 'Social']);
        $c->insert('club_events', [
            'id' => self::EVENT, 'season_id' => self::SEASON, 'club_event_type_id' => self::TYPE,
            'date' => $this->eventDay->format('Y-m-d'), 'start_time' => '14:00:00', 'end_time' => '17:00:00',
        ]);
        $c->insert('content_translations', ['locale' => 'en', 'model' => 'ClubEvents', 'foreign_key' => self::EVENT, 'field' => 'name', 'content' => 'Holiday gathering']);
        $c->insert('club_practice_groups', ['id' => self::GROUP, 'sort_order' => 1]);
        $c->insert('content_translations', ['locale' => 'en', 'model' => 'ClubPracticeGroups', 'foreign_key' => self::GROUP, 'field' => 'name', 'content' => 'Juniors']);
        foreach ([self::PRACTICE => true, self::OTHER_PRACTICE => false] as $id => $junior) {
            $c->insert('season_practices', [
                'id' => $id, 'season_id' => self::SEASON, 'date' => $this->practiceDay->format('Y-m-d'),
                'start_time' => $junior ? '18:30:00' : '20:00:00', 'end_time' => $junior ? '19:30:00' : '21:00:00',
            ]);
            if ($junior) {
                $c->insert('club_practice_groups_season_practices', ['club_practice_group_id' => self::GROUP, 'season_practice_id' => $id]);
            }
        }
        $c->insert('email_templates', [
            'id' => self::TEMPLATE, 'slug' => 'cc-test', 'name' => 'CC test',
            'category' => 'group', 'body_html' => '<div>{{body}}</div>', 'is_active' => 1,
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

    public function testEachActivityComesWithWhatTheCalendarHasForIt(): void
    {
        $data = $this->check();

        $this->assertSame('ok', $data['ai']);
        $this->assertCount(3, $data['activities']);
        [$gathering, $party, $practice] = $data['activities'];

        $this->assertSame([self::EVENT], array_column($gathering['candidates'], 'id'), 'the event on that day, for the person to confirm');
        $this->assertStringContainsString('/events/view/' . self::EVENT, $gathering['candidates'][0]['page']);
        $this->assertSame([], $party['candidates'], 'nothing on that day: an event to create or dismiss');

        $this->assertSame([self::PRACTICE], array_column($practice['practices'], 'id'), 'narrowed to the group the email names');
        $this->assertSame('time', $practice['change']);

        $rows = TableRegistry::getTableLocator()->get('AiSuggestions')->find()->where(['id IN' => $data['checkIds']])->all();
        $this->assertCount(3, $rows);
        foreach ($rows as $row) {
            $this->assertSame(AiSuggestionsTable::PROPOSED, $row->status);
            $this->assertNull($row->subject_id, 'no email log yet');
            $this->assertNotNull($row->ai_run_id);
        }
    }

    /**
     * The group email offers AI translation like any form with languages: an edit in English can
     * be carried into French, and an empty language filled. Without translation on, nothing.
     */
    public function testTheEmailOffersTranslationBetweenItsLanguages(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'ai_category_translation', 'setting_value' => '{"connection":1}']);

        $this->signIn();
        $this->get('/admin/email/campaigns/add');
        $this->assertResponseOk();
        $this->assertResponseContains('id="ai-translate-config"');
        $this->assertResponseContains('<div id="body-fields" data-ai-row>');
        $this->assertResponseContains('data-ai-field="body" data-ai-locale="fr" data-ai-type="rich"');
        $this->assertResponseContains('data-ai-field="subject" data-ai-locale="fr" data-ai-type="text"');
        $this->assertResponseContains('data-ai-translate-one="body-content-fr"');

        $c->execute("DELETE FROM site_settings WHERE setting_key = 'ai_category_translation'");
        $this->get('/admin/email/campaigns/add');
        $this->assertResponseOk();
        $this->assertResponseNotContains('ai-translate-config');
        $this->assertResponseNotContains('data-ai-row');
    }

    /**
     * A group email goes to everyone at once in BCC, so {{user.first_name}} cannot be filled for
     * each person and would reach every member as written. The check before sending names it,
     * the send refuses it, and so does the test, which would otherwise fill it and hide it.
     */
    public function testARecipientTokenIsRefusedBeforeAnythingGoes(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE setting_key = 'ai_category_extraction'");
        $email = [
            'email_template_id' => self::TEMPLATE,
            'subject_override' => ['en' => 'News', 'fr' => ''],
            'body_content_en' => '<p>Hi {{user.first_name}},</p><p>The pool is closed.</p>',
            'body_content_fr' => '<p>Bonjour {{ user.first_name }},</p>',
        ];

        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/email/campaigns/check-calendar', $email);
        $data = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame(['{{user.first_name}}', '{{ user.first_name }}'], $data['recipientTokens']);
        $this->assertStringContainsString('{{user.first_name}}', (string)$data['recipientTokensMessage']);

        $this->post('/admin/email/campaigns/send-test', $email + ['test_email' => 'me@example.invalid']);
        $test = json_decode((string)$this->_response->getBody(), true);
        $this->assertFalse($test['success']);
        $this->assertStringContainsString('{{user.first_name}}', $test['message']);

        $this->post('/admin/email/campaigns/add', $email + [
            'recipient_groups' => ['season_members'],
            'recipient_filter' => ['season_id' => self::SEASON],
        ]);
        $this->assertRedirect('/admin/email/campaigns/add');
        $this->assertFlashMessageAt(0, EmailTokens::recipientTokensMessage(['{{user.first_name}}', '{{ user.first_name }}']));
        $this->assertNoMailSent();
    }

    /** The template's own text counts when the message is left empty; an email without one passes. */
    public function testTheTemplatesOwnTextIsCheckedWhenNoMessageIsWritten(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE setting_key = 'ai_category_extraction'");
        ConnectionManager::get('test')->insert('content_translations', [
            'locale' => 'en', 'model' => 'EmailTemplates', 'foreign_key' => self::TEMPLATE,
            'field' => 'default_body', 'content' => '<p>Hello {{user.first_name}},</p>',
        ]);
        $this->signIn();
        $this->enableCsrfToken();

        $this->post('/admin/email/campaigns/check-calendar', ['email_template_id' => self::TEMPLATE, 'body_content_en' => '']);
        $this->assertSame(['{{user.first_name}}'], json_decode((string)$this->_response->getBody(), true)['recipientTokens']);

        $this->post('/admin/email/campaigns/check-calendar', [
            'email_template_id' => self::TEMPLATE,
            'body_content_en' => '<p>Hello everyone, {{site.name}} news.</p>',
        ]);
        $data = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame([], $data['recipientTokens']);
        $this->assertNull($data['recipientTokensMessage']);
    }

    public function testWithoutAModelOnlyTheDatesAreChecked(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE setting_key = 'ai_category_extraction'");

        $data = $this->check(false);

        $this->assertSame('off', $data['ai']);
        $this->assertSame([], $data['activities']);
        $this->assertNotEmpty($data['dates']);
        $this->assertSame([], FixtureProvider::$received);
    }

    public function testAModelThatFailsLeavesTheDates(): void
    {
        FixtureProvider::queue(CampaignEventExtraction::TASK, 'not json at all');

        $data = $this->check(false);

        $this->assertSame('unavailable', $data['ai']);
        $this->assertNotEmpty($data['dates']);
    }

    #[WithoutErrorHandler]
    public function testTheDecisionsAreKeptWithTheEmailWhenItGoes(): void
    {
        $data = $this->check();
        [$gathering, $party, $practice] = $data['checkIds'];

        $this->send([
            'campaign_check_ids' => $data['checkIds'],
            'campaign_check' => [
                $gathering => ['decision' => 'linked', 'club_event_id' => self::EVENT],
                $party => ['decision' => 'dismissed', 'reason' => 'someone_else'],
            ],
            'club_event_ids' => [self::EVENT],
        ]);

        $log = TableRegistry::getTableLocator()->get('EmailLogs')->find()->where(['email_template_id' => self::TEMPLATE])->firstOrFail();
        $rows = TableRegistry::getTableLocator()->get('AiSuggestions')->find()->where(['id IN' => $data['checkIds']])
            ->all()->indexBy('id')->toArray();
        $this->assertSame(AiSuggestionsTable::LINKED, $rows[$gathering]->status);
        $this->assertSame(self::EVENT, $rows[$gathering]->club_event_id);
        $this->assertSame(self::ADMIN, $rows[$gathering]->decided_by);
        $this->assertSame(AiSuggestionsTable::DISMISSED, $rows[$party]->status);
        $this->assertSame('someone_else', $rows[$party]->reason);
        $this->assertSame(AiSuggestionsTable::PROPOSED, $rows[$practice]->status, 'a practice change is an offer, not a decision');
        foreach ($rows as $row) {
            $this->assertSame($log->id, $row->subject_id);
        }
    }

    #[WithoutErrorHandler]
    public function testAnEmailThatAnnouncesNothingIsRecordedAsRead(): void
    {
        FixtureProvider::queue(CampaignEventExtraction::TASK, (string)json_encode(['activities' => []]));
        $data = $this->check(false);
        $this->assertCount(1, $data['checkIds']);

        $this->send(['campaign_check_ids' => $data['checkIds']]);

        $row = TableRegistry::getTableLocator()->get('AiSuggestions')->get($data['checkIds'][0]);
        $this->assertSame(AiSuggestionsTable::NOTHING_FOUND, $row->status);
        $this->assertNotNull($row->subject_id);
    }

    public function testAnEventIsCreatedFromAFindingThroughTheEventForm(): void
    {
        $data = $this->check();
        $party = $data['checkIds'][1];

        $this->signIn();
        $this->get('/admin/club/events/add?suggestion=' . $party . '&embed=1');
        $this->assertResponseOk();
        $this->assertResponseContains('Filled from the email');
        $this->assertResponseContains('Skating party');
        $this->assertResponseRegExp('/name="date"[^>]*value="' . $this->partyDay->format('Y-m-d') . '"/');
        $this->assertResponseRegExp('/<option value="' . self::SEASON . '" selected/');
        $this->assertResponseRegExp('/<option value="' . self::TYPE . '" selected/');
        $this->assertResponseContains('data-ai-fill-empty="1"', 'French is missing: translated on load');
        $this->assertResponseNotContains('app-sidebar', 'shown in a frame, without the admin chrome');

        $this->enableCsrfToken();
        $this->post('/admin/club/events/add?suggestion=' . $party . '&embed=1', [
            'season_id' => self::SEASON, 'club_event_type_id' => self::TYPE,
            'date' => $this->partyDay->format('Y-m-d'), 'start_time' => '13:00', 'end_time' => '15:00',
            '_translations' => ['en' => ['name' => 'Skating party'], 'fr' => ['name' => 'Patinage']],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('club-event-created');
        $this->assertResponseContains('"name":"Skating party"', 'the panel names the event it links to');

        $row = TableRegistry::getTableLocator()->get('AiSuggestions')->get($party);
        $this->assertSame(AiSuggestionsTable::CREATED, $row->status);
        $this->assertNotNull($row->club_event_id);
        $this->assertSame(self::ADMIN, $row->decided_by);
    }

    public function testAPracticeIsCancelledOrMovedOnlyWhenAsked(): void
    {
        $this->signIn();
        $this->enableCsrfToken();
        $practices = TableRegistry::getTableLocator()->get('SeasonPractices');

        $this->post('/admin/email/campaigns/practice-change', ['practice_id' => self::PRACTICE, 'change' => 'time', 'start' => '19:00', 'end' => '18:00']);
        $this->assertResponseCode(422);

        $this->post('/admin/email/campaigns/practice-change', ['practice_id' => self::PRACTICE, 'change' => 'time', 'start' => '19:00', 'end' => '20:00']);
        $this->assertResponseOk();
        $practice = $practices->get(self::PRACTICE);
        $this->assertSame('19:00', $practice->start_time->format('H:i'));
        $this->assertTrue((bool)$practice->is_not_regular_datetime, 'off its regular time, for the newsletter');

        $this->post('/admin/email/campaigns/practice-change', ['practice_id' => self::OTHER_PRACTICE, 'change' => 'cancel']);
        $this->assertResponseOk();
        $this->assertTrue((bool)$practices->get(self::OTHER_PRACTICE)->is_cancelled);
    }

    public function testAMemberReachesNeither(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::SWIMMER)]);
        $this->enableCsrfToken();

        $this->post('/admin/email/campaigns/check-calendar', ['body_content_en' => '<p>Hello</p>']);
        $this->assertRedirect();
        $this->post('/admin/email/campaigns/practice-change', ['practice_id' => self::PRACTICE, 'change' => 'cancel']);
        $this->assertRedirect();
        $this->assertFalse((bool)TableRegistry::getTableLocator()->get('SeasonPractices')->get(self::PRACTICE)->is_cancelled);
    }

    /**
     * Press Send: the check, with the model's recorded reading of the email.
     *
     * @return array<string, mixed>
     */
    private function check(bool $queue = true): array
    {
        $eventDay = $this->eventDay->format('l, F j');
        $partyDay = $this->partyDay->format('F j');
        $practiceDay = $this->practiceDay->format('l, F j');
        if ($queue) {
            $version = fn(string $name, Date $date, string $quote, array $times = [null, null, null, null]): array => [
                'name' => $name, 'description' => '', 'date' => $date->format('Y-m-d'), 'date_quote' => $quote,
                'end_date' => null, 'end_date_quote' => null,
                'start' => $times[0], 'start_quote' => $times[1], 'end' => $times[2], 'end_quote' => $times[3],
                'place' => null, 'place_quote' => null,
            ];
            $none = ['event_type' => null, 'cost' => null, 'cost_quote' => null, 'practice_group' => null, 'change' => null];
            FixtureProvider::queue(CampaignEventExtraction::TASK, (string)json_encode(['activities' => [
                ['kind' => 'club_event'] + $none + ['versions' => ['en' => $version('Holiday gathering', $this->eventDay, $eventDay)]],
                ['kind' => 'club_event', 'event_type' => 'Social'] + $none
                    + ['versions' => ['en' => $version('Skating party', $this->partyDay, $partyDay)]],
                ['kind' => 'practice_change'] + array_replace($none, ['practice_group' => 'Juniors', 'change' => 'time'])
                    + ['versions' => ['en' => $version('Juniors practice moved', $this->practiceDay, $practiceDay, ['19:00', '7:00', '20:00', '8:00'])]],
            ]]));
        }

        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/email/campaigns/check-calendar', [
            'subject_override' => ['en' => 'This month at the club', 'fr' => ''],
            'body_content_en' => "<p>Holiday gathering on {$eventDay}.</p><p>Skating party {$partyDay}!</p>"
                . "<p>Juniors: on {$practiceDay} practice runs 7:00 to 8:00.</p>",
            'body_content_fr' => '<p><br></p>',
        ]);
        $this->assertResponseOk();

        return json_decode((string)$this->_response->getBody(), true);
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function send(array $extra): void
    {
        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/email/campaigns/add', [
            'email_template_id' => self::TEMPLATE,
            'recipient_groups' => ['season_members'],
            'recipient_filter' => ['season_id' => self::SEASON],
            'subject_override' => ['en' => 'This month at the club'],
            'body_content_en' => '<p>Hello</p>',
        ] + $extra);
        $this->assertRedirect('/admin/email/logs');
    }

    private function signIn(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $users = "'" . self::ADMIN . "','" . self::SWIMMER . "'";
        $practices = self::PRACTICE . ',' . self::OTHER_PRACTICE;
        $c->execute("DELETE FROM ai_suggestions WHERE task = '" . CampaignEventExtraction::TASK . "'");
        $c->execute("DELETE FROM ai_runs WHERE task = '" . CampaignEventExtraction::TASK . "'");
        $c->execute('DELETE FROM email_logs WHERE email_template_id = ' . self::TEMPLATE);
        $c->execute('DELETE FROM email_templates WHERE id = ' . self::TEMPLATE);
        $c->execute("DELETE FROM content_translations WHERE model = 'EmailTemplates' AND foreign_key = " . self::TEMPLATE);
        $c->execute("DELETE FROM club_practice_groups_season_practices WHERE season_practice_id IN ($practices)");
        $c->execute("DELETE FROM season_practices WHERE id IN ($practices)");
        $c->execute("DELETE FROM content_translations WHERE model = 'ClubPracticeGroups' AND foreign_key = " . self::GROUP);
        $c->execute('DELETE FROM club_practice_groups WHERE id = ' . self::GROUP);
        $c->execute("DELETE FROM content_translations WHERE model = 'ClubEvents' AND foreign_key IN (SELECT id FROM club_events WHERE season_id = " . self::SEASON . ')');
        $c->execute('DELETE FROM club_events WHERE season_id = ' . self::SEASON);
        $c->execute("DELETE FROM content_translations WHERE model = 'ClubEventTypes' AND foreign_key = " . self::TYPE);
        $c->execute('DELETE FROM club_event_types WHERE id = ' . self::TYPE);
        $c->execute("DELETE FROM season_memberships WHERE user_id IN ($users)");
        $c->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $c->execute("DELETE FROM users WHERE id IN ($users)");
        $c->execute("DELETE FROM site_settings WHERE setting_key IN ('full_base_url', 'locales', 'ai_connection_1_type', 'ai_connection_1_model', 'ai_category_extraction', 'ai_category_translation')");
    }
}
