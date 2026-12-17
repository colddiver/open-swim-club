<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use App\Service\Workouts\WorkoutFormat;
use Cake\I18n\I18n;
use Cake\View\View;

/**
 * The words in webroot/js are said by the page that loads the script: a file served to everybody has
 * no language, and the catalogues do not see it.
 */
class ScriptTextTest extends AppTestCase
{
    private string $localeBefore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->localeBefore = I18n::getLocale();
        I18n::setLocale('fr');
    }

    protected function tearDown(): void
    {
        I18n::setLocale($this->localeBefore);
        parent::tearDown();
    }

    public function testThePickersAskOnlyForWordsThePageSays(): void
    {
        $said = $this->wordsIn((new View())->element('pickers'));

        $this->assertSame([], array_diff($this->askedBy('osc-pickers'), array_keys($said)));
        $this->assertSame('Choisir une date…', $said['Select date…']);
        $this->assertSame('Mois', $said['Month']);
    }

    public function testTheWorkoutEditorToo(): void
    {
        $said = $this->wordsIn((new View())->element('workoutform', ['workout' => null]));

        $this->assertSame([], array_diff($this->askedBy('workout'), array_keys($said)));
        $this->assertSame('Battements', $said['Kick']);
        // Not "Retour", which is what the button says.
        $this->assertSame('Dos', $said['Back']);
    }

    /** A workout stores the place of a word in its list, so the script's lists must be the service's. */
    public function testTheScriptsListsAreInTheOrderOfTheFormat(): void
    {
        $script = (string)file_get_contents(WWW_ROOT . 'js/workout.js');
        $lists = ['STROKES' => WorkoutFormat::STROKES, 'STROKE_MODS' => WorkoutFormat::MODIFIERS];
        foreach ($lists + ['PACES' => WorkoutFormat::PACES] as $name => $expected) {
            $this->assertSame(1, preg_match("/const $name\\s*= \\[(.*?)\\];/s", $script, $m));
            preg_match_all("/'([^']+)'/", $m[1], $words);
            $this->assertSame($expected, $words[1], $name);
        }
        $this->assertCount(count(WorkoutFormat::STROKES), WorkoutFormat::strokeNames());
        $this->assertCount(count(WorkoutFormat::MODIFIERS), WorkoutFormat::modifierNames());
        $this->assertCount(count(WorkoutFormat::PACES), WorkoutFormat::paceNames());
    }

    public function testAWorkoutSaysBackstrokeInFrench(): void
    {
        $html = (new View())->element('workoutview', ['workoutData' => [
            'warmup' => [['repetitions' => 1, 'items' => [['distance' => 50, 'stroke' => 1]]]],
        ]]);

        $this->assertStringContainsString('Dos', $html);
        $this->assertStringNotContainsString('Retour', $html);
    }

    /** No script shows a word of its own: text that reaches the page goes through T() or comes with data. */
    public function testNoScriptSaysEnglishByItself(): void
    {
        $found = [];
        foreach ((array)glob(WWW_ROOT . 'js/*.js') as $file) {
            if (str_ends_with((string)$file, '.min.js')) {
                continue;
            }
            foreach ((array)file((string)$file) as $i => $line) {
                // Beside a data attribute, it is what shows when the page forgot to say it.
                if (str_contains($line, 'getAttribute(') || preg_match('/^\s*(\/\/|\*)/', $line)) {
                    continue;
                }
                if (preg_match('/(textContent|placeholder|title|text)\s*[:=]\s*[\'"][A-Z][a-z]|>[A-Z][a-z]+( [a-z]+)*</', $line)) {
                    $found[] = basename((string)$file) . ':' . ($i + 1) . ' ' . trim($line);
                }
            }
        }

        $this->assertSame([], $found);
    }

    /** @return list<string> */
    private function askedBy(string $script): array
    {
        $source = (string)file_get_contents(WWW_ROOT . "js/$script.js");
        preg_match_all("/\\bT\\('([^']+)'\\)/", $source, $asked);
        $this->assertNotSame([], $asked[1]);

        return array_values(array_unique($asked[1]));
    }

    /** @return array<string, string> */
    private function wordsIn(string $html): array
    {
        $this->assertSame(1, preg_match('/window\.oscText \|\| \{\}, (\{.*\})\);/', $html, $m));

        return (array)json_decode($m[1], true);
    }
}
