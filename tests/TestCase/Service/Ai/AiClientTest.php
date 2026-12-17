<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai;

use App\Lib\EncryptedSetting;
use App\Model\Entity\AiRun;
use App\Model\Table\AiRunsTable;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiRequest;
use App\Service\Ai\AiSettings;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\Guards;
use App\Service\Ai\JsonAnswer;
use App\Service\Ai\Provider\FixtureProvider;
use App\Test\TestCase\AppTestCase;
use Cake\ORM\TableRegistry;
use RuntimeException;

/**
 * The gateway: what it refuses before sending, what it checks after, and that every call, failed
 * or not, is in the run log. The fixture provider stands in for a model; nothing leaves the machine.
 */
class AiClientTest extends AppTestCase
{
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

    public function testACategoryWithNoConnectionIsOffAndSaysSo(): void
    {
        $client = new AiClient(new AiSettings([]));

        $this->assertFalse($client->isEnabled('translation'));
        try {
            $client->run(new AiRequest('translate_record', 'translation', 'Bonjour'));
            $this->fail('An off category must not answer.');
        } catch (AiUnavailableException $e) {
            $this->assertNotInstanceOf(AiRefusedException::class, $e);
        }
        $this->assertSame(AiRunsTable::OUTCOME_OFF, $this->lastRun()->outcome);
        $this->assertSame([], FixtureProvider::$received);
    }

    /** A key need not start with `sk-`: an endpoint of one's own has any. */
    public function testTheConnectionsOwnKeyIsNotLeftInWhatWentWrong(): void
    {
        $settings = new AiSettings([
            'ai_connection_1_type' => 'fixture', 'ai_connection_1_model' => 'm',
            'ai_connection_1_key' => EncryptedSetting::encrypt('hunter2-of-the-club'),
            'ai_category_translation' => '{"connection":1}',
        ]);
        FixtureProvider::queue('t', new RuntimeException('HTTP 401: bad token hunter2-of-the-club'));
        try {
            (new AiClient($settings))->run(new AiRequest('t', 'translation', 'x'));
            $this->fail('It has to fail.');
        } catch (AiUnavailableException $e) {
            $this->assertStringNotContainsString('hunter2', AiClient::describe($e->getPrevious() ?? $e));
        }
        $this->assertStringContainsString('bad token', (string)$this->lastRun()->error);
        $this->assertStringNotContainsString('hunter2', (string)$this->lastRun()->error);
    }

    /** It held the person's session, so every other page of theirs waited for the model. */
    public function testTheSessionIsLetGoWhileTheModelThinks(): void
    {
        // In a process of its own, where a session can really be open.
        exec(PHP_BINARY . ' ' . escapeshellarg(ROOT . '/tests/Fixture/ai/session_while_asking.php') . ' 2>&1', $said);

        $this->assertSame(['before: held', 'while asking: free', 'after: kept'], $said);
    }

    public function testAnAnswerIsReturnedAndRecorded(): void
    {
        FixtureProvider::queue('translate_record', 'Hello');

        $response = $this->client()->run(new AiRequest(
            'translate_record',
            'translation',
            'Bonjour',
            recordSource: 'ClubEvents',
            recordId: 12,
        ));

        $this->assertSame('Hello', $response->text);
        $run = $this->lastRun();
        $this->assertSame($response->runId, $run->id);
        $this->assertSame(AiRunsTable::OUTCOME_OK, $run->outcome);
        $this->assertSame('fixture-model', $run->model, 'the category’s model override wins over the connection’s');
        $this->assertSame(1, $run->connection);
        $this->assertSame('ClubEvents', $run->record_source);
        $this->assertSame('12', $run->record_id);
        $this->assertNotNull($run->input_tokens);
    }

    public function testAJsonAnswerIsDecodedAndHeldToItsSchema(): void
    {
        $schema = [
            'type' => 'object',
            'properties' => ['title' => ['type' => 'string'], 'day' => ['type' => ['string', 'null']]],
            'required' => ['title', 'day'],
            'additionalProperties' => false,
        ];
        FixtureProvider::queue('extract', "Here it is:\n```json\n{\"title\": \"Holiday gathering\", \"day\": null}\n```");
        FixtureProvider::queue('extract', '{"title": 3, "day": null}');
        FixtureProvider::queue('extract', 'I could not find one.');

        $request = new AiRequest('extract', 'extraction', 'An email', schema: $schema);
        $this->assertSame(['title' => 'Holiday gathering', 'day' => null], $this->client()->run($request)->data);

        foreach (['$.title is not string', 'not a JSON object'] as $expected) {
            try {
                $this->client()->run($request);
                $this->fail('An answer off its schema must be refused.');
            } catch (AiRefusedException $e) {
                $this->assertStringContainsString($expected, $e->getMessage());
            }
            $this->assertSame(AiRunsTable::OUTCOME_REFUSED, $this->lastRun()->outcome);
        }
    }

    public function testTheTasksOwnCheckCanSetAnAnswerAside(): void
    {
        FixtureProvider::queue('translate_record', 'Bonjour {name}');

        $this->expectException(AiRefusedException::class);
        $this->client()->run(
            new AiRequest('translate_record', 'translation', 'Hello {first_name}'),
            fn($response) => Guards::translation('Hello {first_name}', $response->text),
        );
    }

    public function testMemberDataIsNotSentUnlessTheClubAllowsIt(): void
    {
        FixtureProvider::queue('assistant', 'ok');
        $request = new AiRequest('assistant', 'assistant', 'Who is registered?', memberData: true);

        try {
            $this->client()->run($request);
            $this->fail('Member data must stay home.');
        } catch (AiRefusedException) {
            $this->assertSame([], FixtureProvider::$received);
        }

        $this->assertSame('ok', $this->client([AiSettings::MEMBER_DATA => '1'])->run($request)->text);
    }

    public function testInputOverTheCategorysCapIsNotSent(): void
    {
        $this->expectException(AiRefusedException::class);
        try {
            $this->client()->run(new AiRequest('translate_record', 'translation', str_repeat('a', 101)));
        } finally {
            $this->assertSame([], FixtureProvider::$received);
            $this->assertStringContainsString('over the limit of 100', (string)$this->lastRun()->error);
        }
    }

    public function testAProviderFailureIsAnErrorWithoutTheKeyInIt(): void
    {
        FixtureProvider::queue('translate_record', new RuntimeException('HTTP 401: bad key sk-ant-abcd1234567890xyz'));

        try {
            $this->client()->run(new AiRequest('translate_record', 'translation', 'Bonjour'));
            $this->fail('A failure must surface as unavailable.');
        } catch (AiUnavailableException $e) {
            $this->assertNotInstanceOf(AiRefusedException::class, $e);
        }
        $run = $this->lastRun();
        $this->assertSame(AiRunsTable::OUTCOME_ERROR, $run->outcome);
        $this->assertStringContainsString('sk-ant-abcd…', (string)$run->error);
        $this->assertStringNotContainsString('1234567890', (string)$run->error);
    }

    public function testTheKeyIsReadDecrypted(): void
    {
        $settings = new AiSettings([
            'ai_connection_2_type' => 'anthropic',
            'ai_connection_2_key' => EncryptedSetting::encrypt('sk-ant-secret'),
        ]);

        $this->assertSame('sk-ant-secret', $settings->connection(2)?->key);
        $this->assertNull($settings->connection(1));
        $this->assertStringNotContainsString('secret', print_r($settings->connection(2), true));
    }

    public function testTheSchemaCheckCoversWhatStructuredOutputsUse(): void
    {
        $schema = ['type' => 'object', 'properties' => [
            'events' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                'kind' => ['enum' => ['club_event', 'meet']],
            ], 'required' => ['kind']]],
        ]];

        $this->assertNull(JsonAnswer::problem(['events' => [['kind' => 'meet']]], $schema));
        $this->assertSame('$.events[0].kind is not one of the allowed values', JsonAnswer::problem(['events' => [['kind' => 'party']]], $schema));
        $this->assertSame('$.events[0].kind is missing', JsonAnswer::problem(['events' => [[]]], $schema));
    }

    public function testTheGuardsCatchWhatATranslationMustKeep(): void
    {
        $source = '<p>Hello {{member.first_name}}, see <a href="/events/view/4">the party</a> on {0}.</p>';

        $this->assertNull(Guards::translation($source, '<p>Bonjour {{member.first_name}}, voyez <a href="/events/view/4">la fête</a> le {0}.</p>'));
        $this->assertSame('tokens changed', Guards::translation($source, '<p>Bonjour {{membre.prenom}}, voyez <a href="/events/view/4">la fête</a> le {0}.</p>'));
        $this->assertSame('links changed', Guards::translation($source, '<p>Bonjour {{member.first_name}}, voyez <a href="/events">la fête</a> le {0}.</p>'));
        $this->assertSame('placeholders changed', Guards::translation($source, '<p>Bonjour {{member.first_name}}, voyez <a href="/events/view/4">la fête</a>.</p>'));
        $this->assertSame('HTML structure changed', Guards::translation($source, 'Bonjour {{member.first_name}}, voyez <a href="/events/view/4">la fête</a> le {0}.'));
        $this->assertNull(Guards::quotes(['Sunday,  December 13'], 'Join us on sunday, december 13 at the lodge'));
        $this->assertNotNull(Guards::quotes(['December 14'], 'Join us on Sunday, December 13'));
    }

    public function testTheImageTestPassesOnlyOnTheRightNumber(): void
    {
        FixtureProvider::queue('connection_image_test', 'The number is 482913.');
        FixtureProvider::queue('connection_image_test', '482 931');
        FixtureProvider::queue('connection_image_test', new AiUnavailableException('400: images are not supported'));

        $this->assertTrue($this->client()->testImages(1, null, '482913'));
        $this->assertFalse($this->client()->testImages(1, null, '482913'), 'a misread number fails');
        $this->assertFalse($this->client()->testImages(1, null, '482913'), 'a model that refuses images fails');

        $sent = FixtureProvider::$received[0];
        $this->assertCount(1, $sent->images);
        $this->assertSame('image/png', $sent->images[0]['media_type']);
        $this->assertNotFalse(imagecreatefromstring((string)base64_decode($sent->images[0]['data'])), 'the picture is a real PNG');
    }

    public function testACategoryReadsImagesOnlyWithTheModelThatPassed(): void
    {
        $stored = [
            'ai_connection_1_type' => 'fixture',
            'ai_connection_1_model' => 'seeing-model',
            'ai_connection_1_reads_images' => 'fixture||seeing-model',
            AiSettings::categoryKey('drafting') => json_encode(['connection' => 1]),
            AiSettings::categoryKey('extraction') => json_encode(['connection' => 1, 'model' => 'blind-model']),
        ];

        $settings = new AiSettings($stored);
        $this->assertTrue($settings->readsImages('drafting'));
        $this->assertFalse($settings->readsImages('extraction'), 'another model was not tested');
        $this->assertFalse($settings->readsImages('translation'), 'a category that is off reads nothing');
        $this->assertFalse((new AiSettings(['ai_connection_1_model' => 'new-model'] + $stored))->readsImages('drafting'), 'a changed model must be tested again');
        $this->assertFalse((new AiSettings(['ai_connection_1_reads_images' => ''] + $stored))->readsImages('drafting'));
    }

    /**
     * A client on a fixture connection: translation and extraction on it, with a small input cap
     * for translation.
     *
     * @param array<string, string> $extra
     */
    private function client(array $extra = []): AiClient
    {
        $category = fn(array $more = []) => json_encode(['connection' => 1] + $more);

        return new AiClient(new AiSettings($extra + [
            'ai_connection_1_type' => 'fixture',
            'ai_connection_1_model' => 'connection-model',
            AiSettings::categoryKey('translation') => $category(['model' => 'fixture-model', 'max_input_chars' => 100]),
            AiSettings::categoryKey('extraction') => $category(),
            AiSettings::categoryKey('assistant') => $category(),
        ]));
    }

    private function lastRun(): AiRun
    {
        $run = TableRegistry::getTableLocator()->get('AiRuns')->find()->orderBy(['id' => 'DESC'])->firstOrFail();
        assert($run instanceof AiRun);

        return $run;
    }
}
