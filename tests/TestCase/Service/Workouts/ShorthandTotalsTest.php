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
            // A bare number after "@" or "on" is seconds, and what a set is swum at is no distance.
            'a send-off in seconds' => ['6x50 on 50', 300, 300],
            'a send-off in seconds, with @' => ["4x50 @ 50\n4x100 @ 75, 8x25 @30", 800, 740],
            'a pace to hold' => ['10x100 @ 1:40 hold 75', 1000, 1000],
            'a pace is not the send-off' => ['10x100 hold 1:15 @1:40', 1000, 1000],
            'a race pace' => ['8x50 @ 200 pace on 1:00', 400, 480],
            'a heart rate' => ['200 pull HR 150, 100 kick 125 bpm', 300, 0],
            'an effort' => ["4x100 free @ 75%\n2x50 @ 75-100%", 500, 0],
            'fifties at race pace' => ['8x50 pace @1:30', 400, 720],
            'a set on a set' => ['4x50 on 1:00, 100 easy', 300, 240],
            'square brackets' => ['2x[50 fly, 50 free]', 200, 0],
            'a whole session' => ["WU: 400 swim, 4x50 drill @1:00\nMain: 10x100 @1:30 desc 1-5\nCD 200 easy", 1800, 1140],
            // The three boards of December 2026, as the model is asked to write them.
            'twelve days, breakdowns in brackets' => [
                "Warm up\n12x50 (25 free / 25 non-free)\n11x25 drill (+ scull)\n10x25 kick build\n9x50 pull\n8x25 IM\n"
                    . "7x50 pull paddles\n6x25 (1 breast, 1 breast fly kick)\n5x50 fins (25 fly / 25 back)\n4x100 kick\n"
                    . "3x100 IM (1 full, 2 drill, 3 kick)\n2x25 build\n1x100 fast\nCool down",
                3375,
                0,
            ],
            'a broken swim with its rests in brackets' => [
                "2x:\n  150 swim choice\n  4x50 IM (25 kick / 25 drill)\n  4x25 V-sprints\n  50 easy\n"
                    . '200 IM broken (75 swim, rest 0:15, 75 swim, rest 0:15, 50 swim)',
                1200,
                0,
            ],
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
            'a range of repetitions' => ["3-4x:\n  4x50 kick\n  100 easy"],
            'a send-off of 1:30 or of 130 seconds' => ['10x100 @ 130'],
            'a range before a set' => ['3-4 x 100'],
        ];
    }

    #[DataProvider('refused')]
    public function testWhatItCannotCountIsRefused(string $shorthand): void
    {
        $this->assertNull(ShorthandTotals::count($shorthand));
    }
}
