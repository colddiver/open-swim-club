<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai\Task;

use App\Service\Ai\Task\PoolScheduleExtraction;
use App\Test\TestCase\AppTestCase;

/**
 * A pool's schedule read into weekly practices: each row held to its words and to what a weekly
 * practice can be.
 */
class PoolScheduleExtractionTest extends AppTestCase
{
    public const TEXT = <<<'TXT'
Lakeside Aquatic Centre — Lane rentals, winter 2027
Renter: Riverbend Aquatic Club
Tuesday    18:00-19:30  Main pool  lanes 1-4  Masters
Thursday   18:00-19:30  Main pool  lanes 1-4  Masters
Saturday   08:00-10:00  Main pool  all lanes
Renter: Harbour Triathlon
Wednesday  06:00-07:00  Main pool  lanes 5-6
Closed Monday February 15 (Family Day).
TXT;

    public function testRowsThatHoldAreKept(): void
    {
        $checked = PoolScheduleExtraction::check($this->answer(), self::TEXT);

        $this->assertSame(0, $checked['dropped']);
        $this->assertSame([
            'day' => 'tuesday', 'start' => '18:00', 'end' => '19:30', 'facility' => 'Main pool',
            'lanes' => [1, 2, 3, 4], 'group' => 'Masters', 'quote' => 'Tuesday    18:00-19:30  Main pool  lanes 1-4  Masters',
        ], $checked['rows'][0]);
        $this->assertSame([], $checked['rows'][2]['lanes']);
        $this->assertSame('Closed on Family Day', $checked['notes'][0]['text']);
    }

    public function testRowsThatCannotBeRightAreDropped(): void
    {
        $answer = $this->answer();
        $answer['rows'][0]['quote'] = 'Tuesday 6 to 7:30 pm';
        $answer['rows'][1]['end'] = '17:00';
        $answer['rows'][] = $answer['rows'][2];
        $answer['rows'][2]['lanes'] = [0, 4, 99, 2, 4];
        $answer['notes'][] = ['text' => 'Closed at Easter', 'quote' => 'Closed Easter weekend'];

        $checked = PoolScheduleExtraction::check($answer, self::TEXT);

        $this->assertSame(['saturday'], array_column($checked['rows'], 'day'));
        $this->assertSame([2, 4], $checked['rows'][0]['lanes'], 'lane numbers that cannot be are dropped');
        $this->assertSame(3, $checked['dropped'], 'a quote not in the text, an end before the start, a repeat');
        $this->assertCount(1, $checked['notes']);
    }

    /**
     * @return array<string, mixed>
     */
    private function answer(): array
    {
        $row = fn(string $day, string $start, string $end, array $lanes, ?string $group, string $quote): array => [
            'day' => $day, 'start' => $start, 'end' => $end, 'facility' => 'Main pool', 'lanes' => $lanes,
            'group' => $group, 'quote' => $quote,
        ];

        return [
            'rows' => [
                $row('tuesday', '18:00', '19:30', [1, 2, 3, 4], 'Masters', 'Tuesday    18:00-19:30  Main pool  lanes 1-4  Masters'),
                $row('thursday', '18:00', '19:30', [1, 2, 3, 4], 'Masters', 'Thursday   18:00-19:30  Main pool  lanes 1-4  Masters'),
                $row('saturday', '8:00', '10:00', [], null, 'Saturday   08:00-10:00  Main pool  all lanes'),
            ],
            'notes' => [['text' => 'Closed on Family Day', 'quote' => 'Closed Monday February 15 (Family Day).']],
        ];
    }
}
