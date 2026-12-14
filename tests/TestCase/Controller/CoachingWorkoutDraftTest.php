<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\DraftWorkout;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The coach's *Build with AI* on the workout page (Docs/ai-assistance.md, section 8): shorthand or
 * a photograph of the board in, the builder's workout and a description out, held to the
 * shorthand's own totals.
 */
class CoachingWorkoutDraftTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const COACH = '9a1a0000-0000-4000-8000-000000000001';
    private const MEMBER = '9a1a0000-0000-4000-8000-000000000002';
    private const SEASON = 96321;
    private const PLACE = 96321;
    private const PRACTICE = 96321;
    private const OTHER_PRACTICE = 96322;
    private const PHOTO = 96321;
    private const DIR = 'ai-workout-test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        foreach ([self::COACH => ['wd-coach', 'coach'], self::MEMBER => ['wd-member', 'user']] as $id => [$name, $role]) {
            $c->insert('users', [
                'id' => $id, 'username' => $name, 'email' => $name . '@example.test', 'password' => 'x',
                'role' => $role, 'is_superuser' => 0, 'active' => 1, 'first_name' => 'Wd', 'last_name' => 'Tester',
                'info_confirmed_at' => '2026-01-01 00:00:00', 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d', strtotime('+300 days')),
        ]);
        $c->insert('places', ['id' => self::PLACE, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0]);
        $c->insert('club_coaches', ['user_id' => self::COACH, 'season_id' => self::SEASON]);
        foreach ([self::PRACTICE, self::OTHER_PRACTICE] as $practice) {
            $c->insert('season_practices', [
                'id' => $practice, 'season_id' => self::SEASON, 'place_id' => self::PLACE, 'date' => date('Y-m-d'),
                'start_time' => '18:00:00', 'end_time' => '19:00:00', 'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
            ]);
        }
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        $this->enableCsrfToken();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testWithAiOffThereIsNoPanelButTheDescriptionIsThere(): void
    {
        $this->signIn(self::COACH);
        $this->get('/coaching/workout/' . self::PRACTICE);
        $this->assertResponseOk();
        $this->assertResponseNotContains('ai-workout-panel');
        $this->assertResponseContains('data-ai-field="description" data-ai-locale="fr"', 'the coach writes the description too');

        $this->postJson(['shorthand' => '400 free']);
        $this->assertResponseCode(503);
        $this->assertSame([], FixtureProvider::$received);
    }

    #[WithoutErrorHandler]
    public function testTheShorthandIsBuiltAndCountedAndNothingIsSaved(): void
    {
        $this->connect();
        $this->signIn(self::COACH);
        $this->get('/coaching/workout/' . self::PRACTICE);
        $this->assertResponseContains('ai-workout-panel');
        $this->assertResponseNotContains('ai-workout-photo', 'no model that reads images');

        FixtureProvider::queue(DraftWorkout::TASK, $this->answer(10));
        $this->postJson(['shorthand' => "400 free\n10x100 @1:40\n200 easy"]);

        $this->assertResponseOk();
        $body = $this->json();
        $this->assertSame(['distance' => 1600, 'intervals' => 1000], $body['totals']);
        $this->assertSame(10, $body['workout']['mainset'][0]['repetitions']);
        $this->assertSame('<p>Progression sur les 100.</p>', $body['descriptions']['fr']);
        $practice = TableRegistry::getTableLocator()->get('SeasonPractices')->get(self::PRACTICE);
        $this->assertNull($practice->club_workout_id, 'the form saves, not the aid');
        $run = TableRegistry::getTableLocator()->get('AiRuns')->find()->where(['user_id' => self::COACH])->firstOrFail();
        $this->assertSame(['ok', 'season_practices', (string)self::PRACTICE], [$run->outcome, $run->record_source, $run->record_id]);
    }

    #[WithoutErrorHandler]
    public function testAWorkoutThatDoesNotAddUpOrShorthandThatCannotBeCountedIsRefused(): void
    {
        $this->connect();
        $this->signIn(self::COACH);

        $this->postJson(['shorthand' => 'easy swim, coach choice']);
        $this->assertResponseCode(422);
        $this->assertStringContainsString('could not be counted', $this->json()['error']);
        $this->assertSame([], FixtureProvider::$received);

        FixtureProvider::queue(DraftWorkout::TASK, $this->answer(8));
        FixtureProvider::queue(DraftWorkout::TASK, $this->answer(8));
        $this->postJson(['shorthand' => "400 free\n10x100 @1:40\n200 easy"]);
        $this->assertResponseCode(422);
        $this->assertArrayNotHasKey('workout', $this->json());
        $this->assertStringContainsString('did not add up', $this->json()['error']);
    }

    #[WithoutErrorHandler]
    public function testABoardPhotographIsReadOnlyByAModelThatPassedAndOnlyFromThisPractice(): void
    {
        $this->connect();
        $c = ConnectionManager::get('test');
        $dir = WWW_ROOT . 'files' . DS . 'practice_photos' . DS . self::DIR;
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        imagepng(imagecreatetruecolor(60, 40), $dir . DS . 'board.png');
        $c->insert('content_photos', [
            'id' => self::PHOTO, 'model' => 'SeasonPractices', 'foreign_key' => (string)self::PRACTICE,
            'file_path' => '/files/practice_photos/' . self::DIR . '/board.png', 'display_order' => 0,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->signIn(self::COACH);

        $this->postJson(['photo' => (string)self::PHOTO]);
        $this->assertResponseCode(503, 'not tested with a picture');

        $c->insert('site_settings', ['setting_key' => 'ai_connection_1_reads_images', 'setting_value' => 'fixture||fixture-model']);
        $this->get('/coaching/workout/' . self::PRACTICE);
        $this->assertResponseContains('ai-workout-photo');

        FixtureProvider::queue(DraftWorkout::TASK, $this->answer(10, "400 free\n10x100 @1:40\n200 easy"));
        $this->postJson(['photo' => (string)self::PHOTO]);
        $this->assertResponseOk();
        $this->assertSame("400 free\n10x100 @1:40\n200 easy", $this->json()['shorthand']);
        $this->assertSame('image/jpeg', FixtureProvider::$received[0]->images[0]['media_type']);

        $this->post('/coaching/workout-draft/' . self::OTHER_PRACTICE, ['photo' => (string)self::PHOTO]);
        $this->assertResponseCode(422, "another practice's photograph is not read");

        FixtureProvider::queue(DraftWorkout::TASK, $this->answer(10, "400 free\n12x100 @1:40\n200 easy"));
        FixtureProvider::queue(DraftWorkout::TASK, $this->answer(10, "400 free\n12x100 @1:40\n200 easy"));
        $this->postJson(['photo' => (string)self::PHOTO]);
        $this->assertResponseCode(422);
        $this->assertSame("400 free\n12x100 @1:40\n200 easy", $this->json()['shorthand'], 'what was read reaches the coach');
        $this->assertArrayNotHasKey('workout', $this->json());
    }

    #[WithoutErrorHandler]
    public function testAMemberCannotCallIt(): void
    {
        $this->connect();
        $this->signIn(self::MEMBER);

        $this->postJson(['shorthand' => '400 free']);

        $this->assertResponseCode(302);
        $this->assertSame([], FixtureProvider::$received);
    }

    private function answer(int $reps, string $shorthand = ''): string
    {
        $item = fn(int $d, string $interval = '') => [
            'repetitions' => 1, 'distance' => $d, 'stroke' => 'Free', 'modifier' => '—', 'pace' => '—',
            'interval' => $interval, 'rest' => '', 'instructions' => '',
        ];

        return (string)json_encode([
            'shorthand' => $shorthand,
            'sections' => [
                'warmup' => [['repetitions' => 1, 'rest' => '', 'items' => [$item(400)]]],
                'mainset' => [['repetitions' => $reps, 'rest' => '', 'items' => [$item(100, '1:40')]]],
                'cooldown' => [['repetitions' => 1, 'rest' => '', 'items' => [$item(200)]]],
            ],
            'descriptions' => ['en' => '<p>Building 100s.</p>', 'fr' => '<p>Progression sur les 100.</p>'],
        ]);
    }

    private function connect(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'ai_connection_1_type', 'setting_value' => 'fixture']);
        $c->insert('site_settings', ['setting_key' => 'ai_connection_1_model', 'setting_value' => 'fixture-model']);
        $c->insert('site_settings', ['setting_key' => 'ai_category_drafting', 'setting_value' => '{"connection":1}']);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function postJson(array $body): void
    {
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $this->post('/coaching/workout-draft/' . self::PRACTICE, $body);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        return (array)json_decode((string)$this->_response->getBody(), true);
    }

    private function signIn(string $id): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($id)]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->deleteQuery('ai_runs')->where(['user_id IN' => [self::COACH, self::MEMBER]])->execute();
        $c->deleteQuery('content_photos')->where(['id' => self::PHOTO])->execute();
        $c->deleteQuery('season_practices')->where(['id IN' => [self::PRACTICE, self::OTHER_PRACTICE]])->execute();
        $c->deleteQuery('club_coaches')->where(['season_id' => self::SEASON])->execute();
        $c->deleteQuery('places')->where(['id' => self::PLACE])->execute();
        $c->deleteQuery('seasons')->where(['id' => self::SEASON])->execute();
        $dir = WWW_ROOT . 'files' . DS . 'practice_photos' . DS . self::DIR;
        if (is_file($dir . DS . 'board.png')) {
            unlink($dir . DS . 'board.png');
        }
        if (is_dir($dir)) {
            rmdir($dir);
        }
        $c->deleteQuery('site_settings')->where(['OR' => [['setting_key LIKE' => 'ai\_%'], ['setting_key' => 'locales']]])->execute();
        $c->deleteQuery('users')->where(['id IN' => [self::COACH, self::MEMBER]])->execute();
    }
}
