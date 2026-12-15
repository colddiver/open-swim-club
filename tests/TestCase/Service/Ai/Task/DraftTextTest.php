<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai\Task;

use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiSettings;
use App\Service\Ai\Drafting\Surface;
use App\Service\Ai\Drafting\Surfaces;
use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\DraftText;
use App\Test\TestCase\AppTestCase;
use Cake\ORM\TableRegistry;

/**
 * Drafting a screen's text in every language at once: what is sent, and what is refused
 * (Docs/ai-assistance.md, section 8).
 */
class DraftTextTest extends AppTestCase
{
    private const LOCALES = ['en', 'fr'];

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

    public function testEveryLanguageIsDraftedFromTheNotes(): void
    {
        $this->answer([
            'en' => ['title' => 'Pool closed Monday', 'message' => '<p>The pool is closed on Monday.</p><script>x()</script>'],
            'fr' => ['title' => 'Piscine fermée lundi', 'message' => '<p>La piscine est fermée lundi.</p>'],
        ]);

        $out = $this->task()->draft($this->surface(Surfaces::NEWS), 'pool closed monday, maintenance', [], self::LOCALES, [], 'u1', 7);

        $this->assertSame('Piscine fermée lundi', $out['fr']['title']);
        $this->assertSame('<p>The pool is closed on Monday.</p>', $out['en']['message'], 'HTML is sanitised');

        $request = FixtureProvider::$received[0];
        $sent = json_decode($request->prompt, true);
        $this->assertSame('pool closed monday, maintenance', $sent['notes']);
        $this->assertSame(['en' => 'English', 'fr' => 'French'], $sent['languages']);
        $this->assertArrayNotHasKey('current_text', $sent, 'empty fields are not sent');
        $this->assertArrayNotHasKey('tokens', $sent, 'a news article has no tokens');
        $this->assertSame(['purpose', 'languages', 'fields', 'notes'], array_keys($sent), 'nothing else is sent');
        $this->assertSame(['en', 'fr'], $request->schema['properties']['drafts']['required']);
        $this->assertSame(['drafting', 'news', 7], [$request->category, $request->recordSource, $request->recordId]);
    }

    public function testAPlainFieldLosesItsMarkupAndKeepsToItsLength(): void
    {
        $long = str_repeat('word ', 60);
        $this->answer([
            'en' => ['title' => "<b>Pool</b>\nclosed &amp; drained " . $long, 'message' => '<p>Closed.</p>'],
            'fr' => ['title' => 'Piscine fermée', 'message' => '<p>Fermée.</p>'],
        ]);

        $out = $this->task()->draft($this->surface(Surfaces::NEWS), 'notes', [], self::LOCALES);

        $this->assertStringStartsWith('Pool closed & drained word', $out['en']['title']);
        $this->assertLessThanOrEqual(200, mb_strlen($out['en']['title']));
        $this->assertStringEndsWith('word', $out['en']['title'], 'cut at a word');
    }

    public function testAnEmptyLanguageRefusesTheWholeDraft(): void
    {
        $this->answer([
            'en' => ['title' => 'Pool closed', 'message' => '<p>Closed.</p>'],
            'fr' => ['title' => 'Piscine fermée', 'message' => '<p> </p>'],
        ]);

        $this->expectException(AiRefusedException::class);
        $this->expectExceptionMessage('fr.message: empty');
        $this->task()->draft($this->surface(Surfaces::NEWS), 'notes', [], self::LOCALES);
    }

    /**
     * A group email goes to everyone at once, so a recipient token is not offered and a draft that
     * uses one is refused like any token nobody knows.
     */
    public function testATokenNotOfferedIsRefused(): void
    {
        $this->answer([
            'en' => ['subject' => 'Hello {{user.first_name}}', 'body' => '<p>Pay by {{user.balance}}.</p>'],
            'fr' => ['subject' => 'Bonjour {{user.first_name}}', 'body' => '<p>Payez.</p>'],
        ]);

        $this->expectException(AiRefusedException::class);
        $this->expectExceptionMessage('en.subject: unknown token user.first_name');
        $this->task()->draft($this->surface(Surfaces::CAMPAIGN), 'fees are due', [], self::LOCALES);
    }

    public function testTheTokensOnOfferAreSentAndUsable(): void
    {
        $this->answer([
            'en' => ['subject' => 'News from {{site.name}}', 'body' => '<p>See {{site.url}}.</p>'],
            'fr' => ['subject' => 'Nouvelles de {{ site.name }}', 'body' => '<p>Voir {{site.url}}.</p>'],
        ]);

        $out = $this->task()->draft($this->surface(Surfaces::CAMPAIGN), 'fees are due', [], self::LOCALES);

        $this->assertSame('Nouvelles de {{ site.name }}', $out['fr']['subject']);
        $sent = json_decode(FixtureProvider::$received[0]->prompt, true);
        $this->assertArrayHasKey('site.name', $sent['tokens']);
        $this->assertArrayNotHasKey('user.first_name', $sent['tokens'], 'a group email goes to everyone at once');
        $this->assertArrayNotHasKey('body', $sent['tokens'], 'the message is what fills {{body}}');
        $this->assertArrayNotHasKey('meet.name', $sent['tokens'], 'a campaign is about no meet');
    }

    public function testATemplateRewordingKeepsEveryTokenOfItsText(): void
    {
        $current = [
            'subject' => ['en' => 'Welcome, {{user.first_name}}', 'fr' => 'Bienvenue, {{user.first_name}}'],
            'default_body' => ['en' => '<p>Sign in at {{site.url}}.</p>', 'fr' => '<p>Connectez-vous sur {{site.url}}.</p>'],
        ];
        $this->answer([
            'en' => ['subject' => 'Welcome aboard, {{user.first_name}}', 'default_body' => '<p>You can now sign in.</p>'],
            'fr' => ['subject' => 'Bienvenue, {{user.first_name}}', 'default_body' => '<p>Connectez-vous sur {{site.url}}.</p>'],
        ]);

        try {
            $this->task()->draft($this->surface(Surfaces::EMAIL_TEMPLATE), '', $current, self::LOCALES);
            $this->fail('A rewording that drops a token is refused.');
        } catch (AiRefusedException $e) {
            $this->assertStringContainsString('en.default_body: dropped token site.url', $e->getMessage());
        }
        $sent = json_decode(FixtureProvider::$received[0]->prompt, true);
        $this->assertSame($current, $sent['current_text'], 'the current text is what gets reworded');
        $this->assertArrayNotHasKey('notes', $sent);
    }

    public function testATokenAlreadyInTheTextMayStay(): void
    {
        // A club's text can hold a token the list no longer offers; keeping it is not inventing it.
        $current = ['subject' => ['en' => 'Hi {{legacy.token}}'], 'body' => []];
        $this->answer([
            'en' => ['subject' => 'Hello {{legacy.token}}', 'body' => '<p>Hi.</p>'],
            'fr' => ['subject' => 'Bonjour {{legacy.token}}', 'body' => '<p>Salut.</p>'],
        ]);

        $out = $this->task()->draft($this->surface(Surfaces::CAMPAIGN), '', $current, self::LOCALES);

        $this->assertSame('Bonjour {{legacy.token}}', $out['fr']['subject']);
    }

    public function testNothingToDraftFromIsRefusedBeforeAnyCall(): void
    {
        $this->expectException(AiRefusedException::class);
        $this->expectExceptionMessage('Nothing to draft from.');
        try {
            $this->task()->draft($this->surface(Surfaces::NEWS), '  ', ['title' => ['en' => '<p></p>']], self::LOCALES);
        } finally {
            $this->assertSame([], FixtureProvider::$received);
        }
    }

    public function testFactsAreSentAsTheyAre(): void
    {
        $this->answer([
            'en' => ['title' => 'Winter Invitational', 'message' => '<p>Entries close Jan 5.</p>'],
            'fr' => ['title' => 'Invitation d\'hiver', 'message' => '<p>Inscriptions jusqu\'au 5 janvier.</p>'],
        ]);

        $this->task()->draft($this->surface(Surfaces::NEWS), '', [], self::LOCALES, ['deadline' => '2027-01-05']);

        $this->assertSame(['deadline' => '2027-01-05'], json_decode(FixtureProvider::$received[0]->prompt, true)['facts']);
    }

    private function surface(string $name): Surface
    {
        $surface = (new Surfaces(self::LOCALES))->get($name);
        $this->assertNotNull($surface);

        return $surface;
    }

    /**
     * @param array<string, array<string, string>> $drafts
     */
    private function answer(array $drafts): void
    {
        FixtureProvider::queue(DraftText::TASK, (string)json_encode(['drafts' => $drafts]));
    }

    private function task(): DraftText
    {
        return new DraftText(new AiClient(new AiSettings([
            'ai_connection_1_type' => 'fixture',
            'ai_connection_1_model' => 'fixture-model',
            AiSettings::categoryKey('drafting') => json_encode(['connection' => 1]),
        ])));
    }
}
