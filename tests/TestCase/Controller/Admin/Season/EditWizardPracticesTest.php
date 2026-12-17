<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Saving the season's edit wizard leaves alone what nobody changed about its practices.
 *
 * The wizard never loaded a practice's swimmers per lane, and wrote back the blank it showed, over
 * the whole season. Regenerating the schedule brought cancelled practices back as running.
 */
class EditWizardPracticesTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const BLOCK = 98301;
    private const PAST = 98302;
    private const NEXT = 98303;
    private const LATER = 98304;
    private const ADMIN = '9c983000-0000-4000-8000-000000000001';
    private const WIZARD = '/admin/season/seasons/edit-wizard/' . self::BLOCK . '/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'practice-wizard', 'email' => 'practice-wizard@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Sam', 'last_name' => 'Tester', 'date_of_birth' => '1990-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        // No place types in the test database.
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('places', [
            'id' => self::BLOCK, 'place_type_id' => 1, 'lanes' => 4, 'lane_capacity' => 6, 'is_used_for_season_practices' => 1,
        ]);
        $c->insert('seasons', [
            'id' => self::BLOCK, 'start_date' => $this->day(-30), 'end_date' => $this->day(21),
        ]);
        $c->insert('content_translations', [
            'model' => 'Seasons', 'foreign_key' => self::BLOCK, 'field' => 'name', 'locale' => 'en', 'content' => 'Season 98301',
        ]);
        // The same weekday, time and pool, three times: one slot of the schedule.
        foreach ([self::PAST => -7, self::NEXT => 7, self::LATER => 14] as $id => $days) {
            $c->insert('season_practices', [
                'id' => $id, 'season_id' => self::BLOCK, 'date' => $this->day($days),
                'start_time' => '18:00:00', 'end_time' => '19:00:00', 'place_id' => self::BLOCK, 'place_type_id' => 1,
                'lanes' => '[1,2]', 'lane_capacity' => 5, 'is_cancelled' => 0,
            ]);
        }
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->enableCsrfToken();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /** BUG-35: opened and updated, nothing changed. One practice has lanes of its own. */
    #[WithoutErrorHandler]
    public function testAnUpdateThatChangesNothingLeavesTheLanesAlone(): void
    {
        $this->practiceIs(self::LATER, ['lanes' => '[3]', 'lane_capacity' => 8]);
        $this->open();

        $this->update();

        $this->assertSame(['[1,2]', 5], $this->lanes(self::PAST));
        $this->assertSame(['[1,2]', 5], $this->lanes(self::NEXT));
        $this->assertSame(['[3]', 8], $this->lanes(self::LATER));
    }

    /** The step's script ticks every lane and fills in the pool's usual number where there is none. */
    #[WithoutErrorHandler]
    public function testWhatTheStepFillsInByItselfIsNotAChange(): void
    {
        foreach ([self::PAST, self::NEXT, self::LATER] as $id) {
            $this->practiceIs($id, ['lanes' => null, 'lane_capacity' => null]);
        }
        $this->practiceIs(self::LATER, ['lanes' => '[3]']);
        $this->open();
        $this->scheduleStep(['lanes' => '[1,2,3,4]', 'lane_capacity' => '6']);

        $this->update();

        $this->assertSame([null, null], $this->lanes(self::NEXT));
        $this->assertSame(['[3]', null], $this->lanes(self::LATER));
    }

    /** What was changed, and only that, from today on. */
    #[WithoutErrorHandler]
    public function testAChangeReachesTheUpcomingPracticesOnly(): void
    {
        $this->practiceIs(self::LATER, ['lanes' => '[3]']);
        $this->open();
        $this->scheduleStep(['lane_capacity' => '9']);

        $this->update();

        $this->assertSame(['[1,2]', 5], $this->lanes(self::PAST));
        $this->assertSame(['[1,2]', 9], $this->lanes(self::NEXT));
        $this->assertSame(['[3]', 9], $this->lanes(self::LATER));
        $changed = ConnectionManager::get('test')->execute(
            "SELECT primary_key FROM audit_logs WHERE source = 'season_practices' AND user_id = '" . self::ADMIN . "' ORDER BY 1",
        )->fetchAll();
        $this->assertSame([(string)self::NEXT, (string)self::LATER], array_column($changed, 0), 'and Change History says so');
    }

    /** The past keeps the old number, so the step must not go on showing that one. */
    #[WithoutErrorHandler]
    public function testTheStepShowsWhatTheUpcomingPracticesHave(): void
    {
        $this->practiceIs(self::NEXT, ['lane_capacity' => 9]);

        $this->open();

        $this->assertSame('9', (string)$this->slot()['lane_capacity']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function reasonsToKeep(): array
    {
        return [
            'cancelled' => ['cancelled'],
            'a workout assigned' => ['workout'],
            'a photo of the board' => ['photo'],
            'times recorded' => ['time'],
        ];
    }

    /** BUG-36 */
    #[WithoutErrorHandler]
    #[DataProvider('reasonsToKeep')]
    public function testRegeneratingKeepsAPracticeWithSomethingToLose(string $reason): void
    {
        $c = ConnectionManager::get('test');
        match ($reason) {
            'cancelled' => $this->practiceIs(self::NEXT, ['is_cancelled' => 1]),
            'workout' => $this->practiceIs(self::NEXT, ['club_workout_id' => self::BLOCK]),
            'photo' => $c->insert('content_photos', [
                'model' => 'SeasonPractices', 'foreign_key' => (string)self::NEXT, 'file_path' => '/x.png',
            ]),
            'time' => $this->recordTime(),
        };
        $this->open();
        $this->scheduleStep([], ['regenerate_practices' => '1', 'regenerate_from' => 'today']);

        $this->update();

        $kept = $this->practice(self::NEXT);
        $this->assertNotNull($kept);
        $this->assertSame($reason === 'cancelled', $kept->get('is_cancelled'));
        $onTheDay = TableRegistry::getTableLocator()->get('SeasonPractices')->find()
            ->where(['season_id' => self::BLOCK, 'date' => $this->day(7)])->count();
        $this->assertSame(1, $onTheDay, 'not made a second time beside the one kept');
        $this->assertNull($this->practice(self::LATER), 'an ordinary one is still made again');
        $this->assertNotNull($this->practice(self::PAST));
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function moves(): array
    {
        return [
            'another time' => [['start_time' => '19:30', 'end_time' => '20:30']],
            'another day' => [['date' => '+9 days']],
            'a later end' => [['end_time' => '20:00']],
        ];
    }

    /** Moved on its own page, nothing ticked: it stays, and the usual one is not made beside it. */
    #[WithoutErrorHandler]
    #[DataProvider('moves')]
    public function testRegeneratingKeepsAMovedPracticeInsteadOfTheUsualOne(array $move): void
    {
        if (isset($move['date'])) {
            $move['date'] = date('Y-m-d', strtotime($move['date']));
        }
        $this->move($move);
        // The box was never there for some: not irregular either.
        $this->practiceIs(self::PAST, ['is_not_regular_datetime' => null]);
        $this->practiceIs(self::LATER, ['is_not_regular_datetime' => null]);

        $this->open();
        $this->assertSame(['18:00'], $this->startTimes(), 'the new time is not a slot for every week');
        $this->scheduleStep([], ['regenerate_practices' => '1', 'regenerate_from' => 'today']);
        $this->update();

        $kept = $this->practice(self::NEXT);
        $this->assertNotNull($kept);
        foreach ($move as $field => $value) {
            $this->assertSame($value, $kept->get($field)->format($field === 'date' ? 'Y-m-d' : 'H:i'));
        }
        $week = TableRegistry::getTableLocator()->get('SeasonPractices')->find()
            ->where(['season_id' => self::BLOCK, 'date >=' => $this->day(6), 'date <=' => $this->day(10)])
            ->count();
        $this->assertSame(1, $week, 'the usual one was made beside it');
        $this->assertNull($this->practice(self::LATER), 'an ordinary one is still made again');
    }

    #[WithoutErrorHandler]
    public function testAPracticeMovedBackIsAnOrdinaryOneAgain(): void
    {
        $this->move(['start_time' => '19:30', 'end_time' => '20:30']);
        $this->move(['start_time' => '19:45', 'end_time' => '20:45']);
        $this->assertSame('18:00', $this->practice(self::NEXT)?->get('regular_start_time')->format('H:i'));

        $this->move(['start_time' => '18:00', 'end_time' => '19:00']);

        $this->assertNull($this->practice(self::NEXT)->get('regular_date'));
    }

    /** One marked as an irregular time before its usual slot was recorded. */
    #[WithoutErrorHandler]
    public function testRegeneratingKeepsAPracticeMarkedIrregular(): void
    {
        $this->practiceIs(self::NEXT, ['start_time' => '19:30', 'end_time' => '20:30', 'is_not_regular_datetime' => 1]);
        $this->open();
        $this->assertSame(['18:00'], $this->startTimes());
        $this->scheduleStep([], ['regenerate_practices' => '1', 'regenerate_from' => 'today']);

        $this->update();

        $this->assertNotNull($this->practice(self::NEXT));
    }

    /**
     * @param array<string, string> $fields
     */
    private function move(array $fields): void
    {
        $this->post('/admin/season/practices/edit/' . self::NEXT, $fields);
        $this->assertRedirect();
    }

    /**
     * @return list<string>
     */
    private function startTimes(): array
    {
        $starts = [];
        foreach ($_SESSION['SeasonWizardEdit_' . self::BLOCK]['step3']['days'] as $day) {
            array_push($starts, ...array_column($day['slots'], 'start_time'));
        }

        return $starts;
    }

    private function recordTime(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('swim_time_entries', [
            'id' => self::BLOCK, 'practice_id' => self::NEXT, 'date' => $this->day(7), 'time' => 3000,
            'swim_age_group_id' => 1, 'swim_gender_id' => 1, 'swim_event_id' => 1,
        ]);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    private function day(int $days): string
    {
        return date('Y-m-d', strtotime(sprintf('%+d days', $days)));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function practiceIs(int $id, array $fields): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->update('season_practices', $fields, ['id' => $id]);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    private function practice(int $id): ?EntityInterface
    {
        return TableRegistry::getTableLocator()->get('SeasonPractices')->find()
            ->where(['SeasonPractices.id' => $id])->first();
    }

    /**
     * @return array{0: string|null, 1: int|null}
     */
    private function lanes(int $id): array
    {
        $practice = $this->practice($id);

        return [$practice?->get('lanes'), $practice?->get('lane_capacity')];
    }

    private function open(): void
    {
        $this->get(self::WIZARD . '3');
        $this->assertResponseOk();
        $this->keepSession();
    }

    /**
     * @return array<string, mixed>
     */
    private function slot(): array
    {
        $weekday = (int)date('N', strtotime('+7 days'));

        return $_SESSION['SeasonWizardEdit_' . self::BLOCK]['step3']['days'][$weekday]['slots'][0];
    }

    /**
     * @param array<string, string> $changes To the one slot.
     * @param array<string, string> $fields Beside the days.
     */
    private function scheduleStep(array $changes, array $fields = []): void
    {
        $weekday = (int)date('N', strtotime('+7 days'));
        $this->post(self::WIZARD . '3', $fields + [
            '_wizard_action' => 'next',
            'days' => [$weekday => ['enabled' => '1', 'slots' => [$changes + $this->slot()]]],
        ]);
        $this->keepSession();
    }

    private function update(): void
    {
        $this->post(self::WIZARD . '8', ['_wizard_action' => 'update']);
        $this->assertFlashMessage('The season has been updated successfully.');
    }

    private function keepSession(): void
    {
        $this->session((array)($_SESSION ?? []));
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->delete('swim_time_entries', ['id' => self::BLOCK]);
        $c->delete('content_photos', ['model' => 'SeasonPractices', 'foreign_key' => (string)self::NEXT]);
        $c->delete('season_practices', ['season_id' => self::BLOCK]);
        $c->delete('content_translations', ['model' => 'Seasons', 'foreign_key' => self::BLOCK]);
        $c->delete('seasons', ['id' => self::BLOCK]);
        $c->delete('places', ['id' => self::BLOCK]);
        $c->delete('users', ['id' => self::ADMIN]);
        $c->delete('audit_logs', ['user_id' => self::ADMIN]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
