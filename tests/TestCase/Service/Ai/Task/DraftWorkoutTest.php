<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai\Task;

use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiSettings;
use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\DraftWorkout;
use App\Test\TestCase\AppTestCase;
use Cake\ORM\TableRegistry;

/**
 * A coach's shorthand, or a photograph of the board, made into a workout: held to the shorthand's
 * own totals by code.
 */
class DraftWorkoutTest extends AppTestCase
{
    private const LOCALES = ['en', 'fr'];
    private const SHORTHAND = "400 free\n10x100 fr @1:40 desc 1-5\n200 easy";

    protected function setUp(): void
    {
        parent::setUp();
        FixtureProvider::reset();
        TableRegistry::getTableLocator()->get('AiRuns')->deleteAll([]);
    }

    protected function tearDown(): void
    {
        FixtureProvider::reset();
        TableRegistry::getTableLocator()->get('AiRuns')->deleteAll([]);
        parent::tearDown();
    }

    public function testTheShorthandBecomesTheBuildersWorkout(): void
    {
        $this->answer($this->sections(10));

        $out = $this->task()->draft(self::SHORTHAND, self::LOCALES, [], 'u1', 5);

        $main = $out['workout']['mainset'][0];
        $this->assertSame(10, $main['repetitions']);
        $expected = ['distance' => 100, 'stroke' => 0, 'strokeMod' => 0, 'pace' => 5, 'timeMin' => '1', 'timeSec' => '40'];
        $this->assertSame($expected, array_intersect_key($main['items'][0], $expected));
        $this->assertSame(1, $out['workout']['cooldown'][0]['items'][0]['pace'], 'a label becomes its index in the list');
        $this->assertSame(['distance' => 1600, 'intervals' => 1000], $out['totals']);
        $this->assertSame('<p>Descending 100s.</p>', $out['descriptions']['en']);
        $this->assertSame(self::SHORTHAND, $out['shorthand']);
        $sent = json_decode(FixtureProvider::$received[0]->prompt, true);
        $this->assertSame(['languages', 'instructions_language', 'shorthand'], array_keys($sent), 'only the shorthand is sent');
    }

    public function testAStructureThatDoesNotAddUpIsRefused(): void
    {
        $this->answer($this->sections(8));

        $this->expectException(AiRefusedException::class);
        $this->expectExceptionMessage('totals 1400 m / 800 s, shorthand 1600 m / 1000 s');
        $this->task()->draft(self::SHORTHAND, self::LOCALES);
    }

    public function testShorthandThatCannotBeCountedIsRefusedBeforeAnyCall(): void
    {
        try {
            $this->task()->draft('easy swim, coach choice', self::LOCALES);
            $this->fail('Nothing to count must be refused.');
        } catch (AiRefusedException $e) {
            $this->assertSame('Shorthand not counted.', $e->getMessage());
        }
        $this->assertSame([], FixtureProvider::$received);
    }

    public function testAPhotoIsHeldToItsOwnTranscription(): void
    {
        $image = [['media_type' => 'image/jpeg', 'data' => base64_encode('jpeg')]];
        $this->answer($this->sections(10), "400 free\n10x100 @1:40\n200 easy");

        $out = $this->task()->draft('', self::LOCALES, $image);

        $this->assertSame("400 free\n10x100 @1:40\n200 easy", $out['shorthand'], 'the coach is shown what was read');
        $this->assertSame($image, FixtureProvider::$received[0]->images);
        $this->assertArrayNotHasKey('shorthand', json_decode(FixtureProvider::$received[0]->prompt, true));

        $this->answer($this->sections(10), "400 free\n12x100 @1:40\n200 easy");
        $this->expectException(AiRefusedException::class);
        $this->task()->draft('', self::LOCALES, $image);
    }

    /**
     * @return array<string, mixed>
     */
    private function sections(int $reps): array
    {
        $item = fn(int $d, string $pace = '—', string $interval = '') => [
            'distance' => $d, 'stroke' => 'Free', 'modifier' => '—', 'pace' => $pace,
            'interval' => $interval, 'rest' => '', 'instructions' => '',
        ];

        return [
            'warmup' => [['repetitions' => 1, 'rest' => '', 'items' => [$item(400)]]],
            'mainset' => [['repetitions' => $reps, 'rest' => '', 'items' => [$item(100, 'Easy → Fast', '1:40')]]],
            'cooldown' => [['repetitions' => 1, 'rest' => '', 'items' => [$item(200, 'Easy')]]],
        ];
    }

    /**
     * @param array<string, mixed> $sections
     */
    private function answer(array $sections, string $shorthand = ''): void
    {
        FixtureProvider::queue(DraftWorkout::TASK, (string)json_encode([
            'shorthand' => $shorthand,
            'sections' => $sections,
            'descriptions' => ['en' => '<p>Descending 100s.</p>', 'fr' => '<p>100 en progression.</p>'],
        ]));
    }

    private function task(): DraftWorkout
    {
        return new DraftWorkout(new AiClient(new AiSettings([
            'ai_connection_1_type' => 'fixture',
            'ai_connection_1_model' => 'fixture-model',
            AiSettings::categoryKey('drafting') => json_encode(['connection' => 1]),
        ])));
    }
}
