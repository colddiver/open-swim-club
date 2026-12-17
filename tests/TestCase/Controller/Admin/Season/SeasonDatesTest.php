<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Service\FinancialLockService;
use App\Service\Season\SeasonClosures;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventInterface;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * A season's dates, which season a day belongs to, what deleting one would take, and its closures.
 */
class SeasonDatesTest extends AppTestCase
{
    use IntegrationTestTrait;
    use SeasonChecksFixtureTrait;

    private const NEXT = 99403;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSeasons();
        $this->wipeClosures();
        $this->as(self::SUPER);
    }

    protected function tearDown(): void
    {
        $this->wipeClosures();
        $this->wipeSeasons();
        parent::tearDown();
    }

    /** BUG-121: in the plain form too. */
    #[WithoutErrorHandler]
    public function testASeasonCannotEndBeforeItStarts(): void
    {
        $end = $this->value('SELECT end_date FROM seasons WHERE id = ' . self::NOW);

        $this->post('/admin/season/seasons/edit/' . self::NOW, [
            'start_date' => Date::now()->subDays(60)->format('Y-m-d'),
            'end_date' => Date::now()->subDays(61)->format('Y-m-d'),
        ]);

        $this->assertSame($end, $this->value('SELECT end_date FROM seasons WHERE id = ' . self::NOW));
        $this->assertResponseOk();
        $this->assertResponseContains('The season must end on or after the day it starts.');
    }

    /** BUG-123. */
    #[WithoutErrorHandler]
    public function testASeasonWithMembersIsNotDeleted(): void
    {
        $this->post('/admin/season/seasons/delete/' . self::NOW);

        $this->assertSame('1', (string)$this->value('SELECT COUNT(*) FROM seasons WHERE id = ' . self::NOW));
        $this->assertSame('1', (string)$this->value(
            'SELECT COUNT(*) FROM season_memberships WHERE season_id = ' . self::NOW,
        ));
        $this->assertFlashMessage('This season was not deleted. It has 1 membership.');
    }

    #[WithoutErrorHandler]
    public function testASeasonThatIsOnlySetUpIsDeleted(): void
    {
        $this->following(Date::now()->addDays(200), Date::now()->addDays(300));
        $c = ConnectionManager::get('test');
        $c->insert('season_membership_packages', [
            'id' => self::NEXT, 'season_id' => self::NEXT, 'available_start_date' => '2027-01-01',
            'available_end_date' => '2027-02-01',
        ]);
        $c->insert('club_coaches', ['id' => self::NEXT, 'season_id' => self::NEXT, 'user_id' => self::COACH, 'fee' => 0]);

        $this->post('/admin/season/seasons/delete/' . self::NEXT);

        $this->assertFlashMessage('The record has been deleted.');
        $this->assertNull($this->value('SELECT id FROM club_coaches WHERE id = ' . self::NEXT));
    }

    /** BUG-124: the season after starts before this one ends, and this one's accounts are closed. */
    public function testOverlappingSeasonsAreReadTheSameEverywhere(): void
    {
        $this->following(Date::now()->subDays(5), Date::now()->addDays(200));
        ConnectionManager::get('test')->update(
            'seasons',
            ['financials_locked_at' => '2026-01-01 00:00:00'],
            ['id' => self::NOW],
        );
        $seasons = TableRegistry::getTableLocator()->get('Seasons');

        $this->assertSame(self::NEXT, $seasons->find('currentSeason')->first()?->get('id'));
        $this->assertFalse((new FinancialLockService())->forDate(Date::now()->format('Y-m-d'))['locked']);
        $this->assertTrue((new FinancialLockService())->forDate(Date::now()->subDays(6)->format('Y-m-d'))['locked']);
    }

    /** The order they were entered in says nothing: the one that started last is the one running. */
    public function testASeasonEnteredLateIsNotTheCurrentOne(): void
    {
        $this->following(Date::now()->subDays(300), Date::now()->addDays(10));

        $this->assertSame(
            self::NOW,
            TableRegistry::getTableLocator()->get('Seasons')->find('currentSeason')->first()?->get('id'),
        );
    }

    /** The wizards let a slot go without its place, and it then vanished from every list that names one. */
    #[WithoutErrorHandler]
    public function testAPracticeWithoutAPlaceIsOnTheSchedule(): void
    {
        ConnectionManager::get('test')->insert('season_practices', [
            'id' => 99401, 'season_id' => self::NOW, 'date' => Date::now()->addDays(3)->format('Y-m-d'),
            'start_time' => '06:05:00', 'end_time' => '07:00:00', 'is_cancelled' => 0,
        ]);
        $pages = [
            '/admin/season/season-manager/practices/' . self::NOW, '/admin/season/practices/view/99401',
            '/season-practices/view/99401',
        ];
        foreach ($pages as $page) {
            $this->get($page);
            $this->assertResponseOk($page);
            $this->assertResponseContains('6:05', $page);
        }
    }

    #[WithoutErrorHandler]
    public function testANewPoolCanBeMadeWhileAddingPractices(): void
    {
        $this->get('/admin/season/seasons/add-practices/' . self::NOW);

        $this->assertResponseOk();
        $this->assertIsArray($this->viewVariable('placeTypes'));
        $this->assertIsArray($this->viewVariable('swimCourses'));
    }

    /** BUG-122. */
    public function testAClosureHalfAppliedStaysProposed(): void
    {
        $day = Date::now()->addDays(10);
        $c = ConnectionManager::get('test');
        foreach ([99401 => '06:00:00', 99402 => '18:00:00'] as $id => $time) {
            $c->insert('season_practices', [
                'id' => $id, 'season_id' => self::NOW, 'date' => $day->format('Y-m-d'), 'start_time' => $time,
                'end_time' => '20:00:00', 'is_cancelled' => 0,
            ]);
        }
        $season = TableRegistry::getTableLocator()->get('Seasons')->get(self::NOW);
        $closures = new SeasonClosures(null);
        $closure = ['from' => $day->format('Y-m-d'), 'to' => $day->format('Y-m-d'), 'quote' => 'Closed'];
        $closures->record($season, [$closure], null);
        $key = $closures->proposals($season, Date::now())[0]['key'];
        $practices = TableRegistry::getTableLocator()->get('SeasonPractices');
        $refuse = function (EventInterface $event, $practice): void {
            if ($practice->get('id') === 99402) {
                $event->stopPropagation();
                $event->setResult(false);
            }
        };
        $practices->getEventManager()->on('Model.beforeSave', $refuse);

        $this->assertSame(1, $closures->apply($season, $key, self::SUPER, Date::now()));

        $practices->getEventManager()->off('Model.beforeSave', $refuse);
        $left = $closures->proposals($season, Date::now());
        $this->assertSame([$key], array_column($left, 'key'));
        $this->assertSame(1, $closures->apply($season, $key, self::SUPER, Date::now()));
        $this->assertSame([], $closures->proposals($season, Date::now()));
    }

    /** BUG-125: there is no third answer, for some screens to take for yes and others for no. */
    public function testAMembershipIsCancelledOrNot(): void
    {
        $schema = ConnectionManager::get('test')->getSchemaCollection();
        foreach (['season_memberships', 'season_practices'] as $table) {
            $column = $schema->describe($table, ['forceRefresh' => true])->getColumn('is_cancelled');
            $this->assertFalse((bool)$column['null'], $table);
        }
    }

    private function following(Date $from, Date $to): void
    {
        ConnectionManager::get('test')->insert('seasons', [
            'id' => self::NEXT, 'start_date' => $from->format('Y-m-d'), 'end_date' => $to->format('Y-m-d'),
        ]);
    }

    private function wipeClosures(): void
    {
        ConnectionManager::get('test')->execute(
            "DELETE FROM ai_suggestions WHERE subject_source = 'seasons' AND subject_id BETWEEN '99401' AND '99499'",
        );
    }
}
