<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Workouts;

use App\Service\Workouts\ShorthandTotals;
use App\Test\TestCase\AppTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Counting a coach's shorthand, which is what a workout drafted from it is held to.
 */
class ShorthandTotalsTest extends AppTestCase
{
    /**
     * @return array<string, array{0: string, 1: int, 2: int}>
     */
    public static function counted(): array
    {
        return [
            'one distance' => ['400 free', 400, 0],
            'reps and a send-off' => ['10x100 fr @1:40 desc 1-5', 1000, 1000],
            'times sign and seconds' => ['4 × 50 kick @:55', 200, 220],
            'star and no spaces' => ['8*25 sprint @:30', 200, 240],
            'a group' => ['3x(4x50 @1:00, 100 easy)', 900, 720],
            'a breakdown is not more distance' => ['4x100 (25 kick/75 swim) @1:45', 400, 420],
            'a rest is not a send-off' => ["200 r:20\n200 rest 0:30\n200 0:20 rest", 600, 0],
            'rounds over indented lines' => ["warm up 400\n3 rounds:\n  200 pull @3:00\n  4x50 @:50\ncool down 200", 1800, 1140],
            'a multiplier after the item' => ['100 free x4 @1:30, 50 kick x 2', 500, 360],
            'rounds in French' => ["3 fois :\n  4x50 @:50\n  100 souple", 900, 600],
            'bulleted lines' => ["2x:\n- 100 back\n- 100 breast", 400, 0],
            'a bare time is a send-off' => ['6x100 1:30', 600, 540],
            'send-off for each round of a group' => ['2x(100, 50) @3:00', 300, 360],
            'square brackets' => ['2x[50 fly, 50 free]', 200, 0],
            'a whole session' => ["WU: 400 swim, 4x50 drill @1:00\nMain: 10x100 @1:30 desc 1-5\nCD 200 easy", 1800, 1140],
        ];
    }

    #[DataProvider('counted')]
    public function testItCounts(string $shorthand, int $distance, int $intervals): void
    {
        $this->assertSame(['distance' => $distance, 'intervals' => $intervals], ShorthandTotals::count($shorthand));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refused(): array
    {
        return [
            'nothing to count' => ['easy swim, coach choice'],
            'a multiplier with nothing after it' => ['4x easy'],
            'x with nothing to multiply' => ['100 x easy'],
            'an unclosed group' => ['3x(4x50'],
            'a stray closing bracket' => ['400 free)'],
            'not a length of the pool' => ['10x110'],
        ];
    }

    #[DataProvider('refused')]
    public function testWhatItCannotCountIsRefused(string $shorthand): void
    {
        $this->assertNull(ShorthandTotals::count($shorthand));
    }
}
