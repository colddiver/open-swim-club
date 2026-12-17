<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Table\ContentTranslationsTable;
use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Behavior\TranslateBehavior;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * What somebody else typed is text, not markup, in the browser of whoever reads it.
 *
 * Each of these put a member's name, an address, a coach's workout or part of a link into an admin's
 * or a member's page as live HTML (December 2026 review, SEC-09 to SEC-14).
 */
class ScriptInjectionTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const BLOCK = 98401;
    private const ADMIN = '9c984000-0000-4000-8000-000000000001';
    private const MEMBER = '9c984000-0000-4000-8000-000000000002';
    private const NAMESAKE = '9c984000-0000-4000-8000-000000000003';
    private const MARK = '"><img src=x onerror=alert(98401)>';
    private const TAG = '<img src=x onerror=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        foreach ([self::ADMIN => [1, 'Sam'], self::MEMBER => [0, self::MARK]] as $id => [$super, $first]) {
            $c->insert('users', [
                'id' => $id, 'username' => 'inject-' . $super, 'email' => "inject-$super@example.test", 'password' => 'x',
                'role' => 'user', 'is_superuser' => $super, 'active' => 1, 'first_name' => $first, 'last_name' => 'Tester',
                'secret' => 'JBSWY3DPEHPK3PXP', 'secret_verified' => 1, 'date_of_birth' => '1990-01-01',
                'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('seasons', [
            'id' => self::BLOCK,
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d', strtotime('+300 days')),
        ]);
        $c->insert('club_coaches', ['id' => self::BLOCK, 'user_id' => self::MEMBER, 'season_id' => self::BLOCK]);
        $this->signInAs(self::ADMIN);
        $this->enableCsrfToken();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function backLinks(): array
    {
        return [
            'redirect, the shared back button' => ['/admin/season/membership-packages/add', 'redirect'],
            'redirect, purchase orders' => ['/admin/store/purchase-orders/add', 'redirect'],
            'back, committees' => ['/admin/club/committees/add', 'back'],
            'back, committee members' => ['/admin/club/committee-members/add', 'back'],
            'back, objectives' => ['/admin/club/committee-objectives/add', 'back'],
            'back, awards' => ['/admin/club/awards/add', 'back'],
            'back, award recipients' => ['/admin/club/award-recipients/add', 'back'],
        ];
    }

    /** SEC-09 and SEC-10: the link is sent by anybody, opened by staff. */
    #[WithoutErrorHandler]
    #[DataProvider('backLinks')]
    public function testABackLinkCannotCarryMarkup(string $url, string $parameter): void
    {
        // An ordinary name: these screens list the members in a script, where a tag is only text.
        ConnectionManager::get('test')->update('users', ['first_name' => 'Ada'], ['id' => self::MEMBER]);

        $this->get($url . '?' . http_build_query([$parameter => '/' . self::MARK]));

        $this->assertResponseOk();
        $this->assertResponseNotContains(self::TAG);
    }

    #[WithoutErrorHandler]
    #[DataProvider('backLinks')]
    public function testABackLinkStillLeadsBack(string $url, string $parameter): void
    {
        $this->get($url . '?' . http_build_query([$parameter => '/admin/season/season-manager/roles/1?a=1&b=2#coaches']));

        $this->assertResponseContains('href="/admin/season/season-manager/roles/1?a=1&amp;b=2#coaches"');
    }

    /** SEC-11 and SEC-12: the question and the page title, with the member's name in them. */
    #[WithoutErrorHandler]
    public function testANameIsTextOnTheDeleteConfirmation(): void
    {
        $this->get('/admin/users/delete/' . self::MEMBER);

        $this->assertResponseOk();
        $this->assertResponseNotContains(self::TAG);
        $this->assertResponseContains('&lt;img src=x onerror=');
    }

    #[WithoutErrorHandler]
    public function testANameIsTextWhenResettingTwoFactor(): void
    {
        $was = Configure::read('OneTimePasswordAuthenticator.login');
        Configure::write('OneTimePasswordAuthenticator.login', true);
        $this->get('/admin/users/view/' . self::MEMBER);
        Configure::write('OneTimePasswordAuthenticator.login', $was);

        $this->assertResponseContains('/users/two-factor-reset/');
        $this->assertResponseNotContains(self::TAG);
    }

    #[WithoutErrorHandler]
    public function testANameIsTextWhenPayingACoach(): void
    {
        $this->get('/admin/payment/staff-payouts/pay/' . self::BLOCK);

        $this->assertResponseOk();
        $this->assertResponseNotContains(self::TAG);
    }

    /** Any signed-in member can save an address. */
    #[WithoutErrorHandler]
    public function testAnAddressIsTextOnThePlacesPage(): void
    {
        ConnectionManager::get('test')->insert('locations', ['id' => self::BLOCK]);
        $this->translation('Locations', 'title', self::MARK);

        $this->get('/admin/places');

        $this->assertResponseOk();
        $this->assertResponseContains('/admin/locations/delete/' . self::BLOCK);
        $this->assertResponseNotContains(self::TAG);
    }

    /** A guest who could be one of two members: the question names the member. */
    #[WithoutErrorHandler]
    public function testANameIsTextWhenMatchingAGuest(): void
    {
        $this->practice();
        $c = ConnectionManager::get('test');
        $c->insert('users', [
            'id' => self::NAMESAKE, 'username' => 'inject-3', 'email' => 'inject-3@example.test', 'password' => 'x',
            'role' => 'user', 'is_superuser' => 0, 'active' => 1, 'first_name' => 'x', 'last_name' => 'x',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        foreach ([self::MEMBER, self::NAMESAKE] as $id) {
            $c->update('users', ['first_name' => 'Zedekiah', 'last_name' => self::MARK], ['id' => $id]);
            $c->insert('season_memberships', [
                'id' => $id, 'user_id' => $id, 'season_id' => self::BLOCK, 'total_cost' => 100, 'is_cancelled' => 0,
                'is_paid' => 1, 'created' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('season_practice_guests', ['season_practice_id' => self::BLOCK, 'name' => 'Zedekiah']);

        $this->get('/admin/season/season-manager/manage/' . self::BLOCK);

        $this->assertResponseOk();
        $this->assertResponseContains('Move this attendance to Zedekiah');
        $this->assertResponseNotContains(self::TAG);
    }

    /** A title some template already escaped is not escaped twice. */
    #[WithoutErrorHandler]
    public function testAnOrdinaryNameReadsAsItIsInATitle(): void
    {
        ConnectionManager::get('test')->update('users', ['first_name' => "Zoé & O'Neil"], ['id' => self::MEMBER]);

        $this->get('/admin/users/delete/' . self::MEMBER);

        $this->assertResponseContains('Zoé &amp; O&#039;Neil');
        $this->assertResponseNotContains('&amp;amp;');
    }

    /** SEC-13: what a coach posts by hand is cleaned on the way in. */
    #[WithoutErrorHandler]
    public function testACoachsWorkoutIsCleanedWhenSaved(): void
    {
        $this->practice();
        $this->signInAs(self::MEMBER);
        $this->post('/coaching/workout/' . self::BLOCK, [
            'club_workout_type_id' => self::BLOCK, 'distance' => 100, 'workout_json' => '{}',
            '_translations' => ['en' => ['description' => '<p><strong>Easy</strong></p><img src=x onerror=alert(1)>']],
        ]);

        $stored = TableRegistry::getTableLocator()->get('ContentTranslations')->find()
            ->where(['model' => 'ClubWorkouts', 'field' => 'description'])
            ->orderBy(['id' => 'DESC'])->first();
        $this->assertStringContainsString('<strong>Easy</strong>', (string)$stored?->get('content'));
        $this->assertStringNotContainsString('onerror', (string)$stored->get('content'));
    }

    /** Being on the list is not enough: committees and awards were, and were saved past it. */
    public function testEveryFieldOnTheListIsSavedThroughTheCleaning(): void
    {
        $locator = TableRegistry::getTableLocator();
        foreach (array_keys(ContentTranslationsTable::RICH_TEXT) as $model) {
            $translate = $locator->get($model)->getBehavior('Translate');
            $this->assertInstanceOf(TranslateBehavior::class, $translate);
            $this->assertInstanceOf(
                ContentTranslationsTable::class,
                $translate->getStrategy()->getTranslationTable(),
                $model,
            );
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function workoutPages(): array
    {
        $pages = [];
        foreach (
            [
                'the practice' => '/season-practices/view/', 'the workout' => '/workouts/view/',
                'the admin page' => '/admin/club/workouts/view/', 'the preview' => '/admin/club/workouts/preview/',
            ] as $name => $url
        ) {
            $pages[$name . ', stored before'] = [$url, '<p><b>Easy</b></p><img src=x onerror=alert(1)>'];
            $pages[$name . ', written as text'] = [$url, '<p><b>Easy</b></p>&lt;img src=x onerror=alert(1)&gt;'];
        }

        return $pages;
    }

    /** And on the way out: text stored before, or that only becomes a tag once decoded. */
    #[WithoutErrorHandler]
    #[DataProvider('workoutPages')]
    public function testAStoredWorkoutCannotRunScript(string $url, string $description): void
    {
        $this->practice();
        $this->workout($description);

        $this->get($url . self::BLOCK);

        $this->assertResponseOk();
        $this->assertResponseContains('<b>Easy</b>');
        $this->assertResponseNotContains(self::TAG);
    }

    /** SEC-14 */
    #[WithoutErrorHandler]
    public function testTheReportersNameIsTextInTriage(): void
    {
        ConnectionManager::get('test')->insert('feedback_reports', [
            'id' => self::BLOCK, 'kind' => 'bug', 'source' => 'user', 'status' => 'new', 'title' => 'A report',
            'user_id' => self::MEMBER, 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);

        $this->get('/feedback/triage/view/' . self::BLOCK);

        $this->assertResponseOk();
        $this->assertResponseNotContains(self::TAG);
        $this->assertResponseContains('&lt;img src=x onerror=');
    }

    private function signInAs(string $id): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($id)]);
    }

    private function practice(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('club_workout_types', ['id' => self::BLOCK]);
        $c->insert('places', ['id' => self::BLOCK, 'is_used_for_season_practices' => 1]);
        $c->insert('season_practices', [
            'id' => self::BLOCK, 'season_id' => self::BLOCK, 'place_id' => self::BLOCK, 'date' => date('Y-m-d'),
            'start_time' => '18:00:00', 'end_time' => '19:00:00', 'is_cancelled' => 0,
        ]);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    private function workout(string $description): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('club_workouts', [
            'id' => self::BLOCK, 'club_workout_type_id' => self::BLOCK, 'workout_json' => '{}', 'distance' => 100,
        ]);
        $c->update('season_practices', ['club_workout_id' => self::BLOCK], ['id' => self::BLOCK]);
        // Past the table, as rows stored before the cleaning are.
        $this->translation('ClubWorkouts', 'description', $description);
    }

    private function translation(string $model, string $field, string $content): void
    {
        ConnectionManager::get('test')->insert('content_translations', [
            'model' => $model, 'foreign_key' => self::BLOCK, 'field' => $field, 'locale' => 'en', 'content' => $content,
        ]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->delete('feedback_reports', ['id' => self::BLOCK]);
        $c->delete('season_practices', ['season_id' => self::BLOCK]);
        $c->delete('content_translations', ['model' => 'ClubWorkouts']);
        $c->delete('content_translations', ['foreign_key' => self::BLOCK]);
        $c->delete('places', ['id' => self::BLOCK]);
        $c->delete('season_practice_guests', ['season_practice_id' => self::BLOCK]);
        $c->delete('season_memberships', ['season_id' => self::BLOCK]);
        $c->delete('club_workouts', ['club_workout_type_id' => self::BLOCK]);
        $c->delete('club_workout_types', ['id' => self::BLOCK]);
        $c->delete('locations', ['id' => self::BLOCK]);
        $c->delete('club_coaches', ['id' => self::BLOCK]);
        $c->delete('seasons', ['id' => self::BLOCK]);
        $c->deleteQuery('users')->where(['id IN' => [self::ADMIN, self::MEMBER, self::NAMESAKE]])->execute();
        $c->delete('site_settings', ['setting_key' => 'locales']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
