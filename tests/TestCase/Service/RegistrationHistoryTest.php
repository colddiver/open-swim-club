<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\RegistrationHistory;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;

/**
 * New to the club, back from last season, or back after a gap.
 *
 * Three answers rather than two, because a swimmer who sat a year out is not the same as one who
 * has been here continuously and a registrar chasing renewals wants to tell them apart.
 *
 * The case that pins the definition: "returning" means they were here *before*. The count on this
 * screen used to include seasons the swimmer had not joined yet, so a past season's page claimed
 * 27 returning above a table in which 18 of them were.
 */
class RegistrationHistoryTest extends AppTestCase
{
    private const OLDEST = 9201;
    private const MIDDLE = 9202;
    private const PREVIOUS = 9203;
    private const CURRENT = 9204;

    private RegistrationHistory $history;

    protected function setUp(): void
    {
        parent::setUp();
        $this->history = new RegistrationHistory();
        $this->wipe();

        $conn = ConnectionManager::get('test');
        $calendar = [
            self::OLDEST => ['2023-09-01', '2023-12-15'],
            self::MIDDLE => ['2024-09-01', '2024-12-15'],
            self::PREVIOUS => ['2025-09-01', '2025-12-15'],
            self::CURRENT => ['2026-09-01', '2026-12-15'],
        ];
        foreach ($calendar as $id => [$from, $to]) {
            $conn->insert('seasons', ['id' => $id, 'start_date' => $from, 'end_date' => $to]);
            $conn->insert('content_translations', [
                'locale' => 'en', 'model' => 'Seasons', 'foreign_key' => $id,
                'field' => 'name', 'content' => 'Season ' . $id,
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testSomebodyWithNoEarlierSeasonIsNew(): void
    {
        $this->registered('u-new', self::CURRENT);

        $this->assertSame(
            ['kind' => 'new', 'season' => null],
            $this->forCurrent(['u-new'])['u-new'],
        );
    }

    public function testSomebodyFromLastSeasonIsSimplyReturning(): void
    {
        $this->registered('u-back', self::CURRENT);
        $this->registered('u-back', self::PREVIOUS);

        $this->assertSame(
            ['kind' => 'returning', 'season' => null],
            $this->forCurrent(['u-back'])['u-back'],
        );
    }

    public function testSomebodyWhoSatASeasonOutNamesTheirLastOne(): void
    {
        $this->registered('u-gap', self::CURRENT);
        $this->registered('u-gap', self::MIDDLE);

        $entry = $this->forCurrent(['u-gap'])['u-gap'];
        $this->assertSame('lapsed', $entry['kind']);
        $this->assertSame('Season ' . self::MIDDLE, $entry['season']);
    }

    public function testItNamesTheMostRecentGapNotTheFirstOne(): void
    {
        $this->registered('u-gap', self::CURRENT);
        $this->registered('u-gap', self::OLDEST);
        $this->registered('u-gap', self::MIDDLE);

        $this->assertSame('Season ' . self::MIDDLE, $this->forCurrent(['u-gap'])['u-gap']['season']);
    }

    public function testALaterSeasonDoesNotMakeSomebodyReturning(): void
    {
        // Asked about the *previous* season, somebody who first joined afterwards is new to it.
        $this->registered('u-later', self::PREVIOUS);
        $this->registered('u-later', self::CURRENT);

        $season = TableRegistry::getTableLocator()->get('Seasons')->get(self::PREVIOUS);
        $entry = $this->history->forSeason($season, ['u-later'])['u-later'];

        $this->assertSame('new', $entry['kind'], 'A season they had not joined yet cannot make '
            . 'them a returning swimmer.');
    }

    public function testACancelledRegistrationIsNotHavingBeenAMember(): void
    {
        $this->registered('u-quit', self::CURRENT);
        $this->registered('u-quit', self::PREVIOUS, cancelled: true);

        $this->assertSame('new', $this->forCurrent(['u-quit'])['u-quit']['kind']);
    }

    /** @param array<int, string> $userIds @return array<string, array<string, mixed>> */
    private function forCurrent(array $userIds): array
    {
        $season = TableRegistry::getTableLocator()->get('Seasons')->get(self::CURRENT);

        return $this->history->forSeason($season, $userIds);
    }

    private function registered(string $userId, int $seasonId, bool $cancelled = false): void
    {
        ConnectionManager::get('test')->insert('season_memberships', [
            'id' => $userId . '-' . $seasonId,
            'user_id' => $userId,
            'season_id' => $seasonId,
            'is_cancelled' => $cancelled ? 1 : 0,
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = implode(',', [self::OLDEST, self::MIDDLE, self::PREVIOUS, self::CURRENT]);
        $conn->execute("DELETE FROM season_memberships WHERE season_id IN ($ids)");
        $conn->execute("DELETE FROM content_translations WHERE model='Seasons' AND foreign_key IN ($ids)");
        $conn->execute("DELETE FROM seasons WHERE id IN ($ids)");
    }
}
