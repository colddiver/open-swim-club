<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\SwimTimeEntriesTable;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\SwimResultsFixtureTrait;
use Cake\ORM\TableRegistry;

/**
 * The club records board: the fastest valid meet swim for the club, per event, course and gender,
 * and the same again per age group.
 */
class ClubRecordsTest extends AppTestCase
{
    use SwimResultsFixtureTrait;

    private SwimTimeEntriesTable $entries;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSwimResults();
        $entries = TableRegistry::getTableLocator()->get('SwimTimeEntries');
        assert($entries instanceof SwimTimeEntriesTable);
        $this->entries = $entries;
    }

    protected function tearDown(): void
    {
        $this->wipeSwimResults();
        parent::tearDown();
    }

    public function testTheBoardHoldsTheFastestSwimForTheClub(): void
    {
        $records = $this->entries->clubRecords('en');
        $m = self::MALE;

        $this->assertSame([
            'FR' => [
                50 => [$m => [
                    // Blair's 29.90 was swum for another club; the practice time is no record.
                    self::SC => ['time' => 3050, 'swimmer' => 'Arsenault, Alex', 'meet' => 'Autumn Open', 'year' => 2025],
                    self::LC => ['time' => 3100, 'swimmer' => 'Arsenault, Alex', 'meet' => 'Spring Classic', 'year' => 2026],
                ]],
                100 => [$m => [
                    self::LC => ['time' => 6800, 'swimmer' => 'Arsenault, Alex', 'meet' => 'Spring Classic', 'year' => 2026],
                ]],
            ],
            'BK' => [
                50 => [$m => [
                    self::SC => ['time' => 3500, 'swimmer' => 'Arsenault, Alex', 'meet' => 'Autumn Open', 'year' => 2025],
                    self::LC => ['time' => 3300, 'swimmer' => 'Boudreau, Blair', 'meet' => 'Spring Classic', 'year' => 2026],
                ]],
            ],
            'IM' => [
                200 => [$m => [
                    self::SC => ['time' => 16000, 'swimmer' => 'Arsenault, Alex', 'meet' => 'Autumn Open', 'year' => 2025],
                ]],
            ],
        ], $this->sorted($records['absolute']));

        $this->assertSame(
            ['time' => 3050, 'swimmer' => 'Arsenault, Alex', 'meet' => 'Autumn Open', 'year' => 2025],
            $records['by_age_group']['FR'][50][$m][self::SC][self::OPEN],
        );
    }

    public function testMeetNamesAreInTheReadersLanguageAndFallBackToEnglish(): void
    {
        $records = $this->entries->clubRecords('fr')['absolute'];

        $this->assertSame("Omnium d'automne", $records['FR'][50][self::MALE][self::SC]['meet']);
        $this->assertSame('Spring Classic', $records['FR'][50][self::MALE][self::LC]['meet']);
    }

    /**
     * Keys in a settled order, so the comparison is about content.
     *
     * @param array<mixed> $tree
     * @return array<mixed>
     */
    private function sorted(array $tree): array
    {
        $order = ['FR' => 0, 'BK' => 1, 'BR' => 2, 'FL' => 3, 'IM' => 4];
        uksort($tree, fn($a, $b) => is_string($a) ? $order[$a] <=> $order[$b] : $a <=> $b);
        foreach ($tree as $k => $v) {
            if (is_array($v) && !isset($v['time'])) {
                $tree[$k] = $this->sorted($v);
            }
        }

        return $tree;
    }
}
