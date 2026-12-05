<?php
declare(strict_types=1);

namespace App\Test\TestCase\Lib;

use App\Command\TimeUnitsReportCommand;
use App\Lib\SwimTime;
use App\Test\TestCase\AppTestCase;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every stored time is centiseconds, read by one parser and printed by one formatter.
 *
 * The units drifted apart once already: practice times were saved in centiseconds and shown as if
 * they were milliseconds, timekeeper laps were saved as the running total, and a seed time's unit
 * depended on which screen had entered it.
 */
class SwimTimeTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;

    /** @return array<string, array{0: string, 1: ?int}> */
    public static function written(): array
    {
        return [
            'seconds and hundredths'      => ['31.25', 3125],
            'minutes'                     => ['1:05.32', 6532],
            'one digit of hundredths'     => ['65.3', 6530],
            'more digits than hundredths' => ['59.876', 5987],
            'whole seconds'               => ['42', 4200],
            'whole minutes'               => ['2:00', 12000],
            'hours'                       => ['1:02:03.45', 372345],
            'a decimal comma'             => ['31,25', 3125],
            'a decimal comma and minutes' => ['1:05,3', 6530],
            'spaces round it'             => ['  31.25 ', 3125],
            'disqualified'                => ['DQ', null],
            'no time'                     => ['nt', null],
            'nothing'                     => ['', null],
            'seconds past 59'             => ['1:75.00', null],
            'not a time'                  => ['fast', null],
            'two decimal points'          => ['31.2.5', null],
        ];
    }

    #[DataProvider('written')]
    public function testParse(string $text, ?int $centiseconds): void
    {
        $this->assertSame($centiseconds, SwimTime::parse($text));
    }

    public function testFormat(): void
    {
        $this->assertSame('31.00', SwimTime::format(3100));
        $this->assertSame('0.07', SwimTime::format(7));
        $this->assertSame('1:03.45', SwimTime::format(6345));
        $this->assertSame('10:00.00', SwimTime::format(60000));
        $this->assertSame('1:02:03.45', SwimTime::format(372345));
        $this->assertNull(SwimTime::format(null));
    }

    public function testWhatIsPrintedReadsBackTheSame(): void
    {
        foreach ([7, 3100, 6345, 60000, 372345] as $cs) {
            $this->assertSame($cs, SwimTime::parse((string)SwimTime::format($cs)));
        }
    }

    public function testADifferenceAlwaysCarriesItsSign(): void
    {
        $this->assertSame('+1.42', SwimTime::formatDifference(142));
        $this->assertSame('-0.08', SwimTime::formatDifference(-8));
        $this->assertSame('+0.00', SwimTime::formatDifference(0));
        $this->assertSame('-1:00.50', SwimTime::formatDifference(-6050));
    }

    /** The clock at each wall is cumulative; a lap is the difference, whatever order they came in. */
    public function testSplitsAreLapsBetweenClockReadings(): void
    {
        $this->assertSame([
            '50'  => ['lap' => 3010, 'cumulative' => 3010],
            '100' => ['lap' => 3250, 'cumulative' => 6260],
            '150' => ['lap' => 3300, 'cumulative' => 9560],
        ], SwimTime::splits(['150' => 9560, '50' => 3010, '100' => 6260]));
        $this->assertSame([], SwimTime::splits([]));
    }

    /** The two readings of a stored seed differ tenfold; the pace for the distance picks one. */
    public function testASeedsUnitIsTheOneThatIsASwim(): void
    {
        $cs = TimeUnitsReportCommand::CENTISECONDS;
        $ms = TimeUnitsReportCommand::MILLISECONDS;

        $this->assertSame($cs, TimeUnitsReportCommand::classify(3125, 50), '31.25 for a 50');
        $this->assertSame($ms, TimeUnitsReportCommand::classify(31250, 50), 'the same swim in milliseconds');
        $this->assertSame($cs, TimeUnitsReportCommand::classify(110000, 1500), '18:20 for a 1500');
        $this->assertSame($ms, TimeUnitsReportCommand::classify(1100000, 1500), 'the same in milliseconds');
        $this->assertSame($cs, TimeUnitsReportCommand::classify(8000, 25), 'a slow 25 breaststroke, 1:20');
    }

    /** Neither reading a swim, or no distance to judge it by: listed for a person, not guessed. */
    public function testAnUnplaceableSeedIsLeftForAPerson(): void
    {
        $unknown = TimeUnitsReportCommand::UNKNOWN;

        $this->assertSame($unknown, TimeUnitsReportCommand::classify(400, 50), '4 s or 0.4 s for a 50');
        $this->assertSame($unknown, TimeUnitsReportCommand::classify(20000, 50), '3:20 or 20 s for a 50');
        $this->assertSame($unknown, TimeUnitsReportCommand::classify(3125, 0));
        $this->assertSame($unknown, TimeUnitsReportCommand::classify(0, 50));
    }

    public function testTheReportWritesNothing(): void
    {
        $this->exec('time_units_report');
        $this->assertExitSuccess();
        $this->assertOutputContains('meet_registration_events.seed_time');
        $this->assertOutputContains('Report only — nothing written.');
    }
}
