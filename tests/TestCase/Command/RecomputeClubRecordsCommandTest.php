<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\SwimResultsFixtureTrait;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;

/**
 * With no club code of our own every time counts. The command said so and changed nothing, so the
 * times left out when there was one stayed out of the records.
 */
class RecomputeClubRecordsCommandTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;
    use SwimResultsFixtureTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSwimResults();
        ConnectionManager::get('test')->execute('UPDATE swim_service_clubs SET is_own_club = 0');
    }

    protected function tearDown(): void
    {
        $this->wipeSwimResults();
        parent::tearDown();
    }

    public function testWithNoCodeOfOurOwnEveryTimeCounts(): void
    {
        $this->assertGreaterThan(0, $this->leftOut());

        $this->exec('recompute_club_records --dry-run');
        $this->assertExitSuccess();
        $this->assertGreaterThan(0, $this->leftOut());

        $this->exec('recompute_club_records');
        $this->assertExitSuccess();
        $this->assertSame(0, $this->leftOut());
    }

    private function leftOut(): int
    {
        return (int)ConnectionManager::get('test')
            ->execute('SELECT COUNT(*) FROM swim_time_entries WHERE counts_for_club_records = 0 AND club_records_locked = 0')
            ->fetch()[0];
    }
}
