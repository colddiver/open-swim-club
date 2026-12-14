<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The way from a photographed board to *Build with AI*: the practice page offers it, the coaching
 * workout page opens with the photo chosen and returns to the practice, and the season manager
 * lists the practices still waiting for theirs.
 */
class WorkoutFromBoardLinksTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const COACH = '9a1c0000-0000-4000-8000-000000000001';
    private const ADMIN = '9a1c0000-0000-4000-8000-000000000002';
    private const SEASON = 96341;
    private const PLACE = 96341;
    private const PRACTICE = 96341;
    private const PHOTO = 96341;
    private const TYPE = 96341;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        $users = [self::COACH => ['wb-coach', 'coach', 0], self::ADMIN => ['wb-admin', 'superuser', 1]];
        foreach ($users as $id => [$name, $role, $super]) {
            $c->insert('users', [
                'id' => $id, 'username' => $name, 'email' => $name . '@example.test', 'password' => 'x',
                'role' => $role, 'is_superuser' => $super, 'active' => 1,
                'first_name' => 'Wb', 'last_name' => 'Tester', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d', strtotime('+300 days')),
        ]);
        $c->insert('places', ['id' => self::PLACE, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0]);
        $c->insert('club_coaches', ['user_id' => self::COACH, 'season_id' => self::SEASON]);
        $c->insert('season_practices', [
            'id' => self::PRACTICE, 'season_id' => self::SEASON, 'place_id' => self::PLACE, 'date' => date('Y-m-d'),
            'start_time' => '18:00:00', 'end_time' => '19:00:00', 'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);
        $c->insert('content_photos', [
            'id' => self::PHOTO, 'model' => 'SeasonPractices', 'foreign_key' => (string)self::PRACTICE,
            'file_path' => '/files/practice_photos/none/board.png', 'display_order' => 0,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('club_workout_types', [
            'id' => self::TYPE, 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->enableCsrfToken();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testThePracticePageOffersTheBoardOnlyToAModelThatReadsImages(): void
    {
        $this->connect(false);
        $this->signIn(self::COACH);
        $this->get('/season-practices/view/' . self::PRACTICE);
        $this->assertResponseOk();
        $this->assertResponseContains('href="/coaching/workout/' . self::PRACTICE . '?from=practice"', 'Add Workout opens the coaching page');
        $this->assertResponseNotContains('Build the workout from the board photo');

        $this->connect(true);
        $this->get('/season-practices/view/' . self::PRACTICE);
        $this->assertResponseContains('Build the workout from the board photo');
        $this->assertResponseContains('/coaching/workout/' . self::PRACTICE . '?from=practice&amp;photo=' . self::PHOTO);
    }

    #[WithoutErrorHandler]
    public function testTheCoachingPageOpensWithThePhotoChosenAndSavesBackToThePractice(): void
    {
        $this->connect(true);
        $this->signIn(self::COACH);
        $url = '/coaching/workout/' . self::PRACTICE . '?from=practice&photo=' . self::PHOTO;
        $this->get($url);
        $this->assertResponseOk();
        $this->assertResponseContains('Back to the practice');
        $this->assertMatchesRegularExpression('/value="' . self::PHOTO . '"[^>]*checked/', (string)$this->_response->getBody());

        $this->enableRetainFlashMessages();
        $this->post($url, [
            'club_workout_type_id' => self::TYPE,
            'distance' => 1400,
            'workout_json' => '{"warmup":[],"mainset":[{"repetitions":3,"items":[{"distance":400}]},'
                . '{"repetitions":2,"items":[{"repetitions":4,"distance":25}]}],"cooldown":[]}',
            'built_from_photo' => (string)self::PHOTO,
        ]);
        $this->assertRedirectContains('/season-practices/view/' . self::PRACTICE);
        $this->assertFlashElement('flash/board_photo', 'flash', 'the photo read is offered for deletion');
        $practice = TableRegistry::getTableLocator()->get('SeasonPractices')->get(self::PRACTICE);
        $this->assertNotNull($practice->club_workout_id);

        $this->get('/season-practices/view/' . self::PRACTICE);
        $this->assertResponseNotContains('Build the workout from the board photo', 'there is a workout now');
        $this->assertResponseContains('Total 1,400 m', "the workout's total, from its sets");
        $this->assertResponseContains('<strong>4×25 m</strong>', 'an item repeated inside a repeated series');
    }

    #[WithoutErrorHandler]
    public function testTheSeasonManagerListsPracticesWithAPhotoAndNoWorkout(): void
    {
        $this->signIn(self::ADMIN);
        $this->get('/admin/season/season-manager/practices/' . self::SEASON);
        $this->assertResponseOk();
        $this->assertResponseContains('Photo, no workout');
        $this->assertResponseContains('One practice has a photo of the board and no workout');

        ConnectionManager::get('test')->insert('club_workouts', [
            'id' => self::TYPE, 'club_workout_type_id' => self::TYPE, 'distance' => 400, 'workout_json' => '{}',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        TableRegistry::getTableLocator()->get('SeasonPractices')
            ->updateAll(['club_workout_id' => self::TYPE], ['id' => self::PRACTICE]);
        $this->get('/admin/season/season-manager/practices/' . self::SEASON);
        $this->assertResponseNotContains('Photo, no workout');
        $this->assertResponseNotContains('photo of the board and no workout');
    }

    private function connect(bool $readsImages): void
    {
        $c = ConnectionManager::get('test');
        $c->deleteQuery('site_settings')->where(['setting_key LIKE' => 'ai\_%'])->execute();
        $c->insert('site_settings', ['setting_key' => 'ai_connection_1_type', 'setting_value' => 'fixture']);
        $c->insert('site_settings', ['setting_key' => 'ai_connection_1_model', 'setting_value' => 'fixture-model']);
        $c->insert('site_settings', ['setting_key' => 'ai_category_drafting', 'setting_value' => '{"connection":1}']);
        if ($readsImages) {
            $c->insert('site_settings', ['setting_key' => 'ai_connection_1_reads_images', 'setting_value' => 'fixture||fixture-model']);
        }
    }

    private function signIn(string $id): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($id)]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->deleteQuery('content_photos')->where(['id' => self::PHOTO])->execute();
        $c->deleteQuery('season_practices')->where(['id' => self::PRACTICE])->execute();
        $c->deleteQuery('club_workouts')->where(['club_workout_type_id' => self::TYPE])->execute();
        $c->deleteQuery('club_workout_types')->where(['id' => self::TYPE])->execute();
        $c->deleteQuery('club_coaches')->where(['season_id' => self::SEASON])->execute();
        $c->deleteQuery('places')->where(['id' => self::PLACE])->execute();
        $c->deleteQuery('seasons')->where(['id' => self::SEASON])->execute();
        $c->deleteQuery('site_settings')->where(['OR' => [['setting_key LIKE' => 'ai\_%'], ['setting_key' => 'locales']]])->execute();
        $c->deleteQuery('users')->where(['id IN' => [self::COACH, self::ADMIN]])->execute();
    }
}
