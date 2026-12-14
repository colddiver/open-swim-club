<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Workouts;

use App\Service\Workouts\WorkoutFormat;
use App\Test\TestCase\AppTestCase;

/**
 * The builder's stored format, counted: an item repeated on its own inside a repeated series,
 * and workouts saved before items could repeat, which must count exactly as they did.
 */
class WorkoutFormatTest extends AppTestCase
{
    public function testAWorkoutSavedBeforeItemsCouldRepeatCountsAsItDid(): void
    {
        $saved = [
            'warmup' => [['repetitions' => 1, 'restMin' => '', 'restSec' => '', 'items' => [
                ['distance' => 400, 'stroke' => 0, 'timeMin' => '', 'timeSec' => ''],
            ]]],
            'mainset' => [['repetitions' => 10, 'items' => [
                ['distance' => 100, 'timeMin' => '1', 'timeSec' => '40'],
            ]]],
        ];

        $this->assertSame(['distance' => 1400, 'intervals' => 1000], WorkoutFormat::totals($saved));
        $this->assertSame(1400, WorkoutFormat::distance($saved));
    }

    public function testAnItemRepeatedInsideARepeatedSeries(): void
    {
        $workout = ['mainset' => [['repetitions' => 2, 'items' => [
            ['repetitions' => 1, 'distance' => 150],
            ['repetitions' => 4, 'distance' => 25, 'timeMin' => '0', 'timeSec' => '30'],
            ['distance' => 50],
        ]]]];

        $this->assertSame(['distance' => 600, 'intervals' => 240], WorkoutFormat::totals($workout));
        $this->assertSame(8, WorkoutFormat::times($workout['mainset'][0], $workout['mainset'][0]['items'][1]));
    }

    public function testAModelsItemRepetitionsReachTheBuilder(): void
    {
        $built = WorkoutFormat::toBuilder(['mainset' => [['repetitions' => 2, 'rest' => '', 'items' => [
            ['repetitions' => 4, 'distance' => 25, 'stroke' => 'Free', 'interval' => '0:30'],
            ['repetitions' => 0, 'distance' => 50, 'stroke' => 'Back'],
            ['distance' => 100],
        ]]]]);

        $this->assertSame([4, 1, 1], array_column($built['mainset'][0]['items'], 'repetitions'));
    }
}
