<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai\Task;

use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiSettings;
use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\TranslateHelpTopic;
use App\Test\TestCase\AppTestCase;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\ORM\TableRegistry;

/**
 * Drafting a help topic in another language, and the command around it (section 4.4).
 */
class TranslateHelpTopicTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;

    private const SOURCE = <<<'MD'
        # Paying coaches

        A coach's fee is set per season. See [the season manager](/help/season-manager-tour).

        ![The fee column.](figures/fees.svg)

        1. Open *Coaches*.
        2. Type the fee, such as `250.00`.

        <!-- requires: ai:translation -->
        Hello {{coach.first_name}}.
        <!-- /requires -->

        | Fee | Paid |
        |---|---|
        | 250 | Yes |
        MD;

    protected function setUp(): void
    {
        parent::setUp();
        FixtureProvider::reset();
        TableRegistry::getTableLocator()->get('AiRuns')->deleteAll(['task' => TranslateHelpTopic::TASK]);
    }

    protected function tearDown(): void
    {
        FixtureProvider::reset();
        TableRegistry::getTableLocator()->get('AiRuns')->deleteAll(['task' => TranslateHelpTopic::TASK]);
        parent::tearDown();
    }

    public function testAFaithfulDraftPasses(): void
    {
        $draft = <<<'MD'
            # Payer les entraîneurs

            Le tarif d'un entraîneur est fixé par saison. Voir [le gestionnaire de saison](/help/season-manager-tour).

            ![La colonne des tarifs.](figures/fees.svg)

            1. Ouvrez *Entraîneurs*.
            2. Tapez le tarif, par exemple `250,00`.

            <!-- requires: ai:translation -->
            Bonjour {{coach.first_name}}.
            <!-- /requires -->

            | Tarif | Payé |
            |---|---|
            | 250 | Oui |
            MD;
        FixtureProvider::queue(TranslateHelpTopic::TASK, json_encode(['markdown' => $draft]));

        $out = $this->task()->translate(self::SOURCE, 'en', 'fr', 'paying-coaches');

        $this->assertSame($draft . "\n", $out);
        $this->assertSame(self::SOURCE, json_decode(FixtureProvider::$received[0]->prompt, true)['markdown']);
        $this->assertSame('help:paying-coaches', FixtureProvider::$received[0]->recordSource);
    }

    public function testStructureThatChangedIsNamed(): void
    {
        $swap = fn(string $from, string $to): ?string => TranslateHelpTopic::problem(self::SOURCE, str_replace($from, $to, self::SOURCE));

        $this->assertSame('headings changed', $swap('# Paying', '## Paying'));
        $this->assertSame('link and figure targets changed', $swap('/help/season-manager-tour', '/aide/tour'));
        $this->assertSame('link and figure targets changed', $swap('figures/fees.svg', 'figures/tarifs.svg'));
        $this->assertSame('list items changed', $swap('2. Type', 'Type'));
        $this->assertSame('table rows changed', $swap('| 250 | Yes |', ''));
        $this->assertSame('requires markers changed', $swap('<!-- /requires -->', ''));
        $this->assertSame('tokens changed', $swap('{{coach.first_name}}', '{{entraineur.prenom}}'));
        $this->assertNull($swap('`250.00`', '`250,00`'), 'an example in code may be localized');
    }

    public function testARefusedDraftIsNotReturned(): void
    {
        FixtureProvider::queue(TranslateHelpTopic::TASK, json_encode(['markdown' => '# Payer les entraîneurs']));

        $this->expectException(AiRefusedException::class);
        $this->task()->translate(self::SOURCE, 'en', 'fr');
    }

    public function testTheCommandNeverReplacesAReviewedTranslationUnasked(): void
    {
        $path = ROOT . '/resources/help/ai-assistance/fr.md';
        $before = (string)file_get_contents($path);

        $this->exec('ai_translate_help ai-assistance');
        $this->assertExitError();
        $this->assertErrorContains('Pass --force to replace it');

        // With --force it goes on, and stops at the model, which this database has not connected.
        $this->exec('ai_translate_help ai-assistance --force');
        $this->assertExitError();
        $this->assertErrorContains('No model is connected for translation');
        $this->assertSame($before, file_get_contents($path), 'nothing was written');
    }

    public function testTheCommandRefusesWhatIsNotATopic(): void
    {
        $this->exec('ai_translate_help ../../config');
        $this->assertExitError();
        $this->exec('ai_translate_help no-such-topic');
        $this->assertExitError();
        $this->assertErrorContains('No such topic');
    }

    private function task(): TranslateHelpTopic
    {
        return new TranslateHelpTopic(new AiClient(new AiSettings([
            'ai_connection_1_type' => 'fixture',
            'ai_connection_1_model' => 'fixture-model',
            AiSettings::categoryKey('translation') => json_encode(['connection' => 1]),
        ])));
    }
}
