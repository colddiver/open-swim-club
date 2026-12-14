<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\PoolScheduleExtraction;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Service\Ai\Task\PoolScheduleExtractionTest;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;

/**
 * Step 3 of the season wizard reading a pool's schedule (Docs/ai-assistance.md, section 7.2).
 */
class SeasonScheduleReadTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9b962920-0000-4000-8000-000000000001';
    private const PLACE = 96292;
    private const GROUP = 96292;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        $c = ConnectionManager::get('test');
        $settings = ['full_base_url' => 'http://localhost', 'locales' => '["en","fr"]',
            'ai_connection_1_type' => 'fixture', 'ai_connection_1_model' => 'fixture-model',
            'ai_category_extraction' => '{"connection":1}'];
        foreach ($settings as $k => $v) {
            $c->insert('site_settings', ['setting_key' => $k, 'setting_value' => $v]);
        }
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'ss-admin', 'email' => 'ss-admin@example.invalid', 'password' => 'x',
            'role' => 'user', 'is_superuser' => 0, 'active' => 1, 'first_name' => 'Ss', 'last_name' => 'Admin',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('places', ['id' => self::PLACE, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0,
            'hourly_rental_rate' => 75, 'lanes' => 6]);
        $c->insert('club_practice_groups', ['id' => self::GROUP, 'sort_order' => 1]);
        foreach ([['Places', self::PLACE, 'Main pool', 'Bassin principal'], ['ClubPracticeGroups', self::GROUP, 'Masters', 'Maîtres']] as [$model, $id, $en, $fr]) {
            foreach (['en' => $en, 'fr' => $fr] as $locale => $content) {
                $c->insert('content_translations', ['locale' => $locale, 'model' => $model, 'foreign_key' => $id,
                    'field' => 'name', 'content' => $content]);
            }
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

    public function testTheScheduleIsReadAndItsPracticesAddedToTheStep(): void
    {
        $this->read();
        $this->assertSame(['ai' => 'ok', 'rows' => 3], json_decode((string)$this->_response->getBody(), true));
        $request = FixtureProvider::$received[0];
        $this->assertStringContainsString('"Main pool"', $request->prompt, 'the club’s names are sent');
        $this->assertStringContainsString("<schedule>\nLakeside Aquatic Centre", $request->prompt);

        $this->carry();
        $this->get('/admin/season/seasons/wizard/3');
        $this->assertResponseOk();
        $this->assertResponseContains('From the pool schedule');
        $this->assertResponseContains('Tuesday 18:00–19:30, Main pool (Masters) — lanes 1, 2, 3, 4');
        $this->assertResponseContains('The schedule also says: Closed on Family Day');
        $this->assertResponseContains('data-schedule-action="ai_add"');

        // What was typed on the step stays: a Monday practice, and Tuesday's 18:00 already there.
        $typed = ['days' => [
            1 => ['enabled' => '1', 'slots' => [['place_id' => (string)self::PLACE, 'start_time' => '07:00', 'end_time' => '08:00']]],
            2 => ['enabled' => '1', 'slots' => [['place_id' => (string)self::PLACE, 'start_time' => '18:00', 'end_time' => '19:30']]],
        ]];
        $this->post('/admin/season/seasons/wizard/3', $typed + ['_wizard_action' => 'ai_add']);
        $this->assertRedirect('/admin/season/seasons/wizard/3');
        $days = $_SESSION['SeasonWizard']['step3']['days'];
        $this->assertSame([1, 2, 4, 6], array_keys($days));
        $this->assertCount(1, $days[2]['slots'], 'Tuesday’s practice is not added twice');
        $thursday = $days[4]['slots'][0];
        $this->assertSame([(string)self::PLACE, '18:00', '19:30', [(string)self::GROUP], '[1,2,3,4]', '75'], [
            (string)$thursday['place_id'], $thursday['start_time'], $thursday['end_time'],
            $thursday['practice_group_ids'], $thursday['lanes'], (string)$thursday['pool_rental_fee_per_hour'],
        ]);
        $this->assertArrayNotHasKey('SeasonWizardSchedule', $_SESSION, 'offered once');
    }

    public function testReplacePutsTheScheduleInPlaceOfTheStepsOwn(): void
    {
        $this->read();
        $this->carry();
        $this->post('/admin/season/seasons/wizard/3', ['days' => [
            1 => ['enabled' => '1', 'slots' => [['place_id' => (string)self::PLACE, 'start_time' => '07:00', 'end_time' => '08:00']]],
        ], '_wizard_action' => 'ai_replace']);

        $this->assertSame([2, 4, 6], array_keys($_SESSION['SeasonWizard']['step3']['days']));
    }

    public function testDismissLeavesTheStepAsTyped(): void
    {
        $this->read();
        $this->carry();
        $typed = ['days' => [1 => ['enabled' => '1', 'slots' => [['place_id' => '', 'start_time' => '07:00', 'end_time' => '08:00']]]]];
        $this->post('/admin/season/seasons/wizard/3', $typed + ['_wizard_action' => 'ai_dismiss']);

        $this->assertSame($typed['days'], $_SESSION['SeasonWizard']['step3']['days']);
        $this->assertArrayNotHasKey('SeasonWizardSchedule', $_SESSION);
    }

    public function testNothingToReadIsSaidAndNothingIsSent(): void
    {
        $this->signIn();
        $this->post('/admin/season/seasons/wizard-read-schedule', ['text' => 'short']);

        $this->assertSame('unavailable', json_decode((string)$this->_response->getBody(), true)['ai']);
        $this->assertSame([], FixtureProvider::$received);
    }

    public function testWithoutAModelTheCardIsNotShown(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE setting_key = 'ai_category_extraction'");
        $this->signIn();
        $this->get('/admin/season/seasons/wizard/3');

        $this->assertResponseOk();
        $this->assertResponseNotContains('Read a pool schedule');
        $this->post('/admin/season/seasons/wizard-read-schedule', ['text' => PoolScheduleExtractionTest::TEXT]);
        $this->assertSame(['ai' => 'off'], json_decode((string)$this->_response->getBody(), true));
    }

    public function testTheCardIsOfferedWithAModel(): void
    {
        $this->signIn();
        $this->get('/admin/season/seasons/wizard/3');

        $this->assertResponseContains('Read a pool schedule');
    }

    private function read(): void
    {
        $row = fn(string $day, string $start, string $end, array $lanes, ?string $group, string $quote): array => [
            'day' => $day, 'start' => $start, 'end' => $end, 'facility' => 'Main pool', 'lanes' => $lanes,
            'group' => $group, 'quote' => $quote,
        ];
        FixtureProvider::queue(PoolScheduleExtraction::TASK, (string)json_encode([
            'rows' => [
                $row('tuesday', '18:00', '19:30', [1, 2, 3, 4], 'Masters', 'Tuesday    18:00-19:30  Main pool  lanes 1-4  Masters'),
                $row('thursday', '18:00', '19:30', [1, 2, 3, 4], 'Masters', 'Thursday   18:00-19:30  Main pool  lanes 1-4  Masters'),
                $row('saturday', '08:00', '10:00', [], null, 'Saturday   08:00-10:00  Main pool  all lanes'),
            ],
            'notes' => [['text' => 'Closed on Family Day', 'quote' => 'Closed Monday February 15 (Family Day).']],
        ]));
        $this->signIn();
        $this->post('/admin/season/seasons/wizard-read-schedule', ['text' => PoolScheduleExtractionTest::TEXT]);
        $this->assertResponseOk();
    }

    /** The session as the last request left it, into the next. */
    private function carry(): void
    {
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN),
            'SeasonWizard' => $_SESSION['SeasonWizard'] ?? $this->wizard(),
            'SeasonWizardSchedule' => $_SESSION['SeasonWizardSchedule'] ?? null,
        ]);
        $this->enableCsrfToken();
    }

    private function signIn(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN), 'SeasonWizard' => $this->wizard()]);
        $this->enableCsrfToken();
    }

    /**
     * @return array<string, mixed>
     */
    private function wizard(): array
    {
        return ['step1' => ['start_date' => '2027-01-04', 'end_date' => '2027-03-26']];
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute("DELETE FROM ai_runs WHERE task = '" . PoolScheduleExtraction::TASK . "'");
        $c->execute("DELETE FROM content_translations WHERE foreign_key = 96292 AND model IN ('Places','ClubPracticeGroups')");
        $c->execute('DELETE FROM club_practice_groups WHERE id = ' . self::GROUP);
        $c->execute('DELETE FROM places WHERE id = ' . self::PLACE);
        $c->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $c->execute("DELETE FROM site_settings WHERE setting_key IN ('full_base_url','locales','ai_connection_1_type','ai_connection_1_model','ai_category_extraction')");
    }
}
