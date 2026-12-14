<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\ClosureNoticeExtraction;
use App\Service\Season\HolidayCalendar;
use App\Service\Season\SeasonClosures;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;

/**
 * Proposed practice cancellations on the season manager's practices tab (Docs/ai-assistance.md,
 * section 7.3): the province's holidays, and closures read from a pool's notice.
 *
 * The season runs from tomorrow for a year, so the holiday used is the first New Brunswick one in
 * it, whatever the day the suite runs.
 */
class SeasonClosuresTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9b962930-0000-4000-8000-000000000001';
    private const SEASON = 96293;
    private const PLACE = 96293;
    /** Practices 96293..96296: two on the holiday, one the day after, one cancelled already. */
    private const PRACTICES = [96293, 96294, 96295, 96296];

    private string $holiday;
    private string $holidayName;
    private string $dayAfter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        $start = Date::now()->addDays(1);
        $end = Date::now()->addDays(366);
        $first = HolidayCalendar::for('CAN', 'NB')->between($start, $end)[0];
        $this->holiday = $first['date'];
        $this->holidayName = $first['name'];
        $this->dayAfter = (new Date($this->holiday))->addDays(1)->format('Y-m-d');

        $c = ConnectionManager::get('test');
        $settings = ['full_base_url' => 'http://localhost', 'locales' => '["en","fr"]',
            'base_location_country_code' => 'CAN', 'base_location_state' => 'NB',
            'ai_connection_1_type' => 'fixture', 'ai_connection_1_model' => 'fixture-model',
            'ai_category_extraction' => '{"connection":1}'];
        foreach ($settings as $k => $v) {
            $c->insert('site_settings', ['setting_key' => $k, 'setting_value' => $v]);
        }
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'sc-admin', 'email' => 'sc-admin@example.invalid', 'password' => 'x',
            'role' => 'user', 'is_superuser' => 0, 'active' => 1, 'first_name' => 'Sc', 'last_name' => 'Admin',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('places', ['id' => self::PLACE, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0]);
        $c->insert('content_translations', ['locale' => 'en', 'model' => 'Places', 'foreign_key' => self::PLACE,
            'field' => 'name', 'content' => 'Closures Test Pool']);
        $c->insert('seasons', ['id' => self::SEASON, 'start_date' => $start->format('Y-m-d'), 'end_date' => $end->format('Y-m-d')]);
        foreach (
            [
                [self::PRACTICES[0], $this->holiday, '07:00:00', 0],
                [self::PRACTICES[1], $this->holiday, '18:00:00', 0],
                [self::PRACTICES[2], $this->dayAfter, '18:00:00', 0],
                [self::PRACTICES[3], $this->dayAfter, '07:00:00', 1],
            ] as [$id, $date, $time, $cancelled]
        ) {
            $c->insert('season_practices', ['id' => $id, 'season_id' => self::SEASON, 'place_id' => self::PLACE,
                'date' => $date, 'start_time' => $time, 'end_time' => $time, 'lanes' => '[]',
                'is_cancelled' => $cancelled, 'is_not_regular_datetime' => 0]);
        }
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        parent::tearDown();
    }

    public function testTheHolidayIsProposedAndApplyingItCancelsItsPractices(): void
    {
        $this->signIn();
        $this->get('/admin/season/season-manager/practices/' . self::SEASON);
        $this->assertResponseOk();
        $this->assertResponseContains('Proposed cancellations');
        $this->assertResponseContains($this->holidayName);
        $this->assertResponseContains('2 practices still on:');
        $this->assertResponseContains('value="holiday:' . $this->holiday . '"');

        $this->signIn();
        $this->post('/admin/season/season-manager/closure/' . self::SEASON, ['key' => 'holiday:' . $this->holiday, 'decision' => 'apply']);

        $this->assertRedirect();
        $this->assertSame([1, 1, 0, 1], $this->cancelled());
        $row = TableRegistry::getTableLocator()->get('AiSuggestions')->find()
            ->where(['task' => SeasonClosures::TASK, 'subject_id' => self::SEASON])->firstOrFail();
        $this->assertSame(['applied', self::ADMIN, $this->holiday], [$row->status, $row->decided_by, $row->payload['date']]);

        $this->signIn();
        $this->get('/admin/season/season-manager/practices/' . self::SEASON);
        $this->assertResponseNotContains('value="holiday:' . $this->holiday . '"', 'not offered again');
    }

    public function testKeepingThePracticesIsRemembered(): void
    {
        $this->signIn();
        $this->post('/admin/season/season-manager/closure/' . self::SEASON, ['key' => 'holiday:' . $this->holiday, 'decision' => 'dismiss']);

        $this->assertSame([0, 0, 0, 1], $this->cancelled());
        $this->signIn();
        $this->get('/admin/season/season-manager/practices/' . self::SEASON);
        $this->assertResponseNotContains('value="holiday:' . $this->holiday . '"');
    }

    public function testAKeyThatNamesNoProposalChangesNothing(): void
    {
        $this->signIn();
        $this->post('/admin/season/season-manager/closure/' . self::SEASON, ['key' => 'holiday:' . $this->dayAfter, 'decision' => 'apply']);

        $this->assertSame([0, 0, 0, 1], $this->cancelled());
        $this->assertFlashMessage('That proposal is no longer open.');
    }

    public function testANoticeIsReadIntoProposedClosures(): void
    {
        $notice = 'The pool is closed on ' . $this->dayAfter . ' for maintenance. Lane 3 is closed all season.';
        FixtureProvider::queue(ClosureNoticeExtraction::TASK, (string)json_encode([
            'closures' => [
                ['from' => $this->dayAfter, 'to' => $this->dayAfter, 'quote' => 'closed on ' . $this->dayAfter],
                ['from' => $this->dayAfter, 'to' => $this->dayAfter, 'quote' => 'closed all week'],
            ],
            'notes' => [['text' => 'Lane 3 is out', 'quote' => 'Lane 3 is closed all season.']],
        ]));

        $this->signIn();
        $this->post('/admin/season/season-manager/read-closure-notice/' . self::SEASON, ['text' => $notice]);

        $this->assertRedirect();
        $this->assertFlashMessage('The notice was read: 1 closure in the season, proposed below if it falls on a practice still to come. It also says: Lane 3 is out (“Lane 3 is closed all season.”) '
            . '1 closure(s) were left out: the words given for them are not in the notice, or their dates are not in the season.');
        $prompt = FixtureProvider::$received[0]->prompt;
        $this->assertStringContainsString("<notice>\n" . $notice, $prompt);
        $this->assertStringNotContainsString('Closures Test Pool', $prompt, 'only the notice and the dates');

        $this->signIn();
        $this->get('/admin/season/season-manager/practices/' . self::SEASON);
        $this->assertResponseContains('From the notice');
        $this->assertResponseContains('“closed on ' . $this->dayAfter . '”');
        $this->assertResponseContains('1 practice still on:', 'the one already cancelled is not counted');

        $id = TableRegistry::getTableLocator()->get('AiSuggestions')->find()
            ->where(['task' => SeasonClosures::TASK, 'kind' => 'notice', 'subject_id' => self::SEASON])->firstOrFail()->id;
        $this->signIn();
        $this->post('/admin/season/season-manager/closure/' . self::SEASON, ['key' => 'notice:' . $id, 'decision' => 'apply']);
        $this->assertSame([0, 0, 1, 1], $this->cancelled());
    }

    public function testWithoutAModelHolidaysAreStillProposedButNoNoticeIsRead(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE setting_key = 'ai_category_extraction'");
        $this->signIn();
        $this->get('/admin/season/season-manager/practices/' . self::SEASON);

        $this->assertResponseContains($this->holidayName);
        $this->assertResponseNotContains('Read a closure notice');

        $this->signIn();
        $this->post('/admin/season/season-manager/read-closure-notice/' . self::SEASON, ['text' => 'The pool is closed all of next week.']);
        $this->assertRedirect();
        $this->assertSame([], FixtureProvider::$received);
    }

    public function testWithoutAProvinceNoHolidayIsProposed(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE setting_key = 'base_location_state'");
        $this->signIn();
        $this->get('/admin/season/season-manager/practices/' . self::SEASON);

        $this->assertResponseNotContains($this->holidayName);
        $this->assertResponseContains('Holidays are offered once the club’s province is set');
    }

    /**
     * @return list<int> is_cancelled for each practice, in order.
     */
    private function cancelled(): array
    {
        $rows = TableRegistry::getTableLocator()->get('SeasonPractices')->find()
            ->where(['id IN' => self::PRACTICES])->orderBy(['id' => 'ASC'])->all();

        return array_map(fn($p): int => (int)$p->is_cancelled, $rows->toList());
    }

    private function signIn(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->enableCsrfToken();
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute("DELETE FROM ai_suggestions WHERE task = '" . SeasonClosures::TASK . "' AND subject_id = " . self::SEASON);
        $c->execute("DELETE FROM ai_runs WHERE task = '" . ClosureNoticeExtraction::TASK . "'");
        $c->execute('DELETE FROM season_practices WHERE id IN (' . implode(',', self::PRACTICES) . ')');
        $c->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $c->execute("DELETE FROM content_translations WHERE model = 'Places' AND foreign_key = " . self::PLACE);
        $c->execute('DELETE FROM places WHERE id = ' . self::PLACE);
        $c->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $c->execute("DELETE FROM site_settings WHERE setting_key IN ('full_base_url','locales','base_location_country_code',"
            . "'base_location_state','ai_connection_1_type','ai_connection_1_model','ai_category_extraction')");
    }
}
