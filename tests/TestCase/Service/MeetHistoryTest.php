<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\ProfileSectionLoader;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\SwimResultsFixtureTrait;
use Cake\I18n\I18n;

/**
 * The meet history section of a swimmer's profile: every meet they swam, newest first, with their
 * individual swims in the order the sport lists them.
 */
class MeetHistoryTest extends AppTestCase
{
    use SwimResultsFixtureTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSwimResults();
    }

    protected function tearDown(): void
    {
        $this->wipeSwimResults();
        I18n::setLocale('en');
        parent::tearDown();
    }

    public function testEveryMeetNewestFirstWithItsSwims(): void
    {
        $history = (new ProfileSectionLoader())->load('meet-history', self::ALEX, 'en')['meetHistory'];

        $this->assertSame([self::NO_COURSE, self::SPRING, self::WINTER, self::AUTUMN], array_keys($history));
        $this->assertSame([
            'meet_id' => self::AUTUMN,
            'name' => 'Autumn Open',
            'date' => '2025-11-15',
            'course' => self::SC,
            'club_code' => 'RBS',
            'counts_for_club_records' => true,
            // Freestyle before backstroke before medley, shortest first; no relay leg, no
            // disqualified swim.
            'entries' => [
                ['stroke' => 'FR', 'distance' => 25, 'time' => 1400],
                ['stroke' => 'FR', 'distance' => 50, 'time' => 3050],
                ['stroke' => 'BK', 'distance' => 50, 'time' => 3500],
                ['stroke' => 'IM', 'distance' => 200, 'time' => 16000],
            ],
        ], $history[self::AUTUMN]);
        // No time, no line.
        $this->assertSame(
            [['stroke' => 'FR', 'distance' => 50, 'time' => 3100], ['stroke' => 'FR', 'distance' => 100, 'time' => 6800]],
            $history[self::SPRING]['entries'],
        );
        $this->assertSame(0, $history[self::NO_COURSE]['course']);
        $this->assertNull($history[self::NO_COURSE]['club_code']);
    }

    public function testInFrenchTheNamesAreFrenchAndTheDatesStillMachineDates(): void
    {
        I18n::setLocale('fr');
        $history = (new ProfileSectionLoader())->load('meet-history', self::ALEX, 'fr')['meetHistory'];

        $this->assertSame("Omnium d'automne", $history[self::AUTUMN]['name']);
        $this->assertSame('Spring Classic', $history[self::SPRING]['name'], 'English when there is no French');
        $this->assertSame('2026-01-20', $history[self::WINTER]['date']);
        $this->assertSame("Sprint d'hiver", $history[self::WINTER]['name']);
    }
}
