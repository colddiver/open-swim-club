<?php
declare(strict_types=1);

namespace App\Test\TestCase\Auth;

use App\Auth\Staff;
use App\Service\Email\RecipientResolver;
use App\Service\PhotoOwners;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Controller\Admin\Season\SeasonChecksFixtureTrait;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;

/**
 * Until when a season's coaches and executives count as such, which every screen and every email asks
 * the same way.
 */
class ClubRolesTest extends AppTestCase
{
    use SeasonChecksFixtureTrait;

    private const PRACTICE = 99401;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSeasons();
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('season_practices', [
            'id' => self::PRACTICE, 'season_id' => self::NOW, 'place_id' => 99401, 'date' => date('Y-m-d'),
            'start_time' => '18:00:00', 'end_time' => '19:00:00', 'is_cancelled' => 0,
        ]);
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
    }

    protected function tearDown(): void
    {
        $this->wipeSeasons();
        parent::tearDown();
    }

    public function testThisSeasonsCoachesAndExecutivesLead(): void
    {
        $this->assertSame(
            [true, true, true, false],
            array_map($this->leads(...), [self::EXEC, self::COACH, self::SUPER, self::MEMBER]),
        );
    }

    /** Who coached once, or sat on a committee once, read every practice's times for good. */
    public function testWhoLedLongAgoLeadsNoLonger(): void
    {
        $this->move(self::COACH, 'club_coaches', self::PAST);
        ConnectionManager::get('test')->insert('club_executives', [
            'season_id' => self::PAST, 'user_id' => self::STRANGER, 'club_executive_role_id' => 99401,
        ]);

        $this->assertFalse($this->leads(self::COACH));
        $this->assertFalse($this->leads(self::STRANGER));
        $this->assertFalse(PhotoOwners::mayManage('SeasonPractices', (string)self::PRACTICE, $this->account(self::COACH)));
        $this->assertTrue(PhotoOwners::mayManage('SeasonPractices', (string)self::PRACTICE, $this->account(self::EXEC)));
    }

    /** A season nobody closed is open for nothing once it has ended. */
    public function testASeasonThatEndedWithoutBeingClosedGivesACoachNothing(): void
    {
        $this->season(-90, -5);

        $this->assertFalse($this->leads(self::COACH));
        $seasons = TableRegistry::getTableLocator()->get('Seasons');
        $this->assertNull($seasons->find('currentRegistrationSeason')->first());
        $this->assertCount(0, $seasons->find('openForRegistration')->all());
    }

    /** Between two seasons the last committee is the one that sets up the next, until there is another. */
    public function testTheCommitteeKeepsItsAccessUntilThereIsAnother(): void
    {
        $this->season(-90, -5);
        $this->assertTrue(Staff::is($this->account(self::EXEC)));

        $today = Date::now();
        $c = ConnectionManager::get('test');
        $c->insert('seasons', [
            'id' => 99403, 'start_date' => $today->addDays(20)->format('Y-m-d'),
            'end_date' => $today->addDays(90)->format('Y-m-d'),
        ]);
        $this->assertTrue(Staff::is($this->account(self::EXEC)), 'the next season has nobody yet');

        $c->insert('club_executives', ['season_id' => 99403, 'user_id' => self::STRANGER, 'club_executive_role_id' => 99401]);
        $this->assertFalse(Staff::is($this->account(self::EXEC)));
        $this->assertTrue(Staff::is($this->account(self::STRANGER)));
    }

    /** An email about a season with no committee yet, or about none, goes to the one there is. */
    public function testTheExecutivesAreWrittenToBetweenSeasons(): void
    {
        $this->season(-90, -5);
        $c = ConnectionManager::get('test');
        $today = Date::now();
        $c->insert('seasons', [
            'id' => 99403, 'start_date' => $today->addDays(20)->format('Y-m-d'),
            'end_date' => $today->addDays(90)->format('Y-m-d'),
        ]);
        $seasons = TableRegistry::getTableLocator()->get('Seasons');
        $membership = TableRegistry::getTableLocator()->get('SeasonMemberships')
            ->newEntity(['season_id' => 99403], ['validate' => false]);

        $to = fn(array $roles, $about): array => array_column((new RecipientResolver('en'))->resolve($roles, $about), 'email');
        $this->assertSame(['sc-exec@example.test'], $to(['executives'], $membership));
        $this->assertSame(['sc-exec@example.test'], $to(['executives'], $this->account(self::STRANGER)));
        $this->assertSame([], $to(['coaches'], $membership));
        $this->assertSame(['sc-super@example.test'], $to(['superusers'], $seasons->get(99403)));
    }

    private function leads(string $id): bool
    {
        return Staff::leads($this->account($id));
    }

    private function account(string $id): mixed
    {
        return TableRegistry::getTableLocator()->get('Users')->get($id);
    }

    private function season(int $from, int $to): void
    {
        $today = Date::now();
        ConnectionManager::get('test')->update('seasons', [
            'start_date' => $today->addDays($from)->format('Y-m-d'), 'end_date' => $today->addDays($to)->format('Y-m-d'),
        ], ['id' => self::NOW]);
    }

    private function move(string $user, string $table, int $season): void
    {
        $c = ConnectionManager::get('test');
        $c->execute("DELETE FROM $table WHERE user_id = '$user'");
        $c->insert($table, ['user_id' => $user, 'season_id' => $season, 'fee' => 0]);
    }
}
