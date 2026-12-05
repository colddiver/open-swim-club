<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\ContentTokens;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;

/**
 * Reading the placeholders out of a piece of markup, and writing their values back.
 *
 * The case this exists for is the one FB-0041 reported: a widget whose French reads like its
 * English because there was nowhere to type the French. Two things have to be true for the panel
 * below the code editor to be worth having — it has to list exactly what the markup names, in
 * the order it names them, and saving a language has to leave the other languages alone.
 *
 * The third is subtler and is the reason for the blank-clears-it test: an empty French box must
 * not become an empty French *translation*, because the renderer reads
 * `$translations[$loc]->value ?? $enVal` and an empty string is a value. Storing one would make
 * the French page render nothing where the English page reads fine.
 */
class ContentTokensTest extends AppTestCase
{
    private const TOKEN_TEXT = 94210;
    private const TOKEN_COLOR = 94211;
    private const TOKEN_URL = 94212;
    private const MEDIA_TYPE = 94213;
    private const MEDIA = 94214;

    private ContentTokens $tokens;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tokens = new ContentTokens();
        $this->wipe();

        $conn = ConnectionManager::get('test');
        $conn->insert('cms_tokens', [
            'id' => self::TOKEN_TEXT, 'token_key' => 'fb41.tagline', 'type' => 'text',
            'description' => 'The line under the crest',
        ]);
        $conn->insert('cms_tokens', [
            'id' => self::TOKEN_COLOR, 'token_key' => 'fb41.accent', 'type' => 'color',
        ]);
        $conn->insert('cms_tokens', [
            'id' => self::TOKEN_URL, 'token_key' => 'fb41.signup', 'type' => 'url',
        ]);
        $this->translate(self::TOKEN_TEXT, 'en', 'Swim with us');
        $this->translate(self::TOKEN_TEXT, 'fr', 'Nagez avec nous');
        $this->translate(self::TOKEN_COLOR, 'en', '#0d6efd');

        $conn->insert('cms_media_item_types', ['id' => self::MEDIA_TYPE]);
        $conn->insert('cms_media_items', [
            'id' => self::MEDIA, 'cms_media_item_type_id' => self::MEDIA_TYPE,
            'file_name' => 'fb41.jpg', 'file_path' => '/img/fb41.jpg', 'mime_type' => 'image/jpeg',
        ]);
        $conn->insert('content_translations', [
            'model' => 'CmsMediaItems', 'foreign_key' => self::MEDIA,
            'field' => 'name', 'locale' => 'en', 'content' => 'fb41-pool',
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    // ── Reading the markup ───────────────────────────────────────────────────

    public function testEveryPlaceholderIsFoundOnceInTheOrderItAppears(): void
    {
        $html = '<h1>{{fb41.tagline}}</h1><img src="{{img.fb41-pool}}" alt="{{ fb41.tagline }}">'
              . '<a href="{{fb41.signup}}">{{meet.register_label}}</a>';

        $this->assertSame(
            ['fb41.tagline', 'img.fb41-pool', 'fb41.signup', 'meet.register_label'],
            ContentTokens::keysIn($html),
        );
    }

    public function testMarkupWithNoPlaceholdersYieldsNothing(): void
    {
        $this->assertSame([], ContentTokens::keysIn('<p>Plain words.</p>'));
        $this->assertSame([], ContentTokens::keysIn(null));
        $this->assertSame([], ContentTokens::keysIn('{{}}'));
    }

    public function testTheRendererComputesMeetSeasonAndYearKeys(): void
    {
        $this->assertTrue(ContentTokens::isComputed('meet.start_date'));
        $this->assertTrue(ContentTokens::isComputed('season.name'));
        $this->assertTrue(ContentTokens::isComputed('site.year'));
        $this->assertFalse(ContentTokens::isComputed('site.name'));
        $this->assertFalse(ContentTokens::isComputed('img.fb41-pool'));
    }

    public function testEachPlaceholderIsDescribedByWhatItIs(): void
    {
        $html = '<h1 style="color:{{fb41.accent}}">{{fb41.tagline}}</h1>'
              . '<img src="{{img.fb41-pool}}"><a href="{{fb41.signup}}">{{meet.name}}</a>'
              . '<p>{{fb41.nowhere}}</p>';

        $rows = $this->tokens->rowsFor($html, ['en', 'fr']);
        $byKey = array_column($rows, null, 'key');

        $this->assertCount(6, $rows);

        $this->assertSame('color', $byKey['fb41.accent']['kind']);
        $this->assertSame('#0d6efd', $byKey['fb41.accent']['values']['en']);

        $this->assertSame('text', $byKey['fb41.tagline']['kind']);
        $this->assertTrue($byKey['fb41.tagline']['known']);
        $this->assertSame('Nagez avec nous', $byKey['fb41.tagline']['values']['fr']);
        $this->assertSame('The line under the crest', $byKey['fb41.tagline']['description']);

        $this->assertSame('image', $byKey['img.fb41-pool']['kind']);
        $this->assertTrue($byKey['img.fb41-pool']['known']);
        $this->assertSame('/img/fb41.jpg', $byKey['img.fb41-pool']['media']->file_path);

        $this->assertSame('url', $byKey['fb41.signup']['kind']);
        $this->assertSame('computed', $byKey['meet.name']['kind']);

        // Nothing is stored for it, so it renders as its own braces — and it is editable here.
        $this->assertSame('text', $byKey['fb41.nowhere']['kind']);
        $this->assertFalse($byKey['fb41.nowhere']['known']);
        $this->assertSame(['en' => '', 'fr' => ''], $byKey['fb41.nowhere']['values']);
    }

    public function testAnUntranslatedLanguageComesBackEmptyWithEnglishAsTheHint(): void
    {
        $rows  = $this->tokens->rowsFor('{{fb41.signup}}', ['en', 'fr']);
        $this->translate(self::TOKEN_URL, 'en', 'https://example.invalid/join');

        $this->assertSame('', $rows[0]['values']['fr']);

        $rows = $this->tokens->rowsFor('{{fb41.signup}}', ['en', 'fr']);
        $this->assertSame('https://example.invalid/join', $rows[0]['fallback']);
        $this->assertSame('', $rows[0]['values']['fr'], 'the French box must not be pre-filled with English');
    }

    // ── Writing the values back ──────────────────────────────────────────────

    public function testOneLanguageIsSavedWithoutDisturbingTheOther(): void
    {
        $result = $this->tokens->save(
            ['fb41.tagline' => ['en' => 'Swim with us', 'fr' => 'Venez nager']],
            ['fb41.tagline'],
            ['en', 'fr'],
        );

        $this->assertSame(['fb41.tagline'], $result['saved']);
        $this->assertSame([], $result['failed']);
        $this->assertSame('Swim with us', $this->stored(self::TOKEN_TEXT, 'en'));
        $this->assertSame('Venez nager', $this->stored(self::TOKEN_TEXT, 'fr'));
    }

    public function testSavingTheSameWordingAgainWritesNothing(): void
    {
        $result = $this->tokens->save(
            ['fb41.tagline' => ['en' => 'Swim with us', 'fr' => 'Nagez avec nous']],
            ['fb41.tagline'],
            ['en', 'fr'],
        );

        $this->assertSame([], $result['saved']);
    }

    public function testBlankingALanguageRemovesItSoEnglishShowsThereAgain(): void
    {
        $this->tokens->save(
            ['fb41.tagline' => ['en' => 'Swim with us', 'fr' => '']],
            ['fb41.tagline'],
            ['en', 'fr'],
        );

        $this->assertSame('Swim with us', $this->stored(self::TOKEN_TEXT, 'en'));
        $this->assertNull(
            $this->stored(self::TOKEN_TEXT, 'fr'),
            'an empty French box must leave no French row, or the French page renders blank',
        );
    }

    public function testAPlaceholderWithNothingBehindItIsDefinedOnceItHasSomethingToSay(): void
    {
        $this->tokens->save(
            ['fb41.invented' => ['en' => '', 'fr' => '']],
            ['fb41.invented'],
            ['en', 'fr'],
        );
        $this->assertSame(0, $this->countTokens('fb41.invented'), 'empty boxes must not litter the library');

        $result = $this->tokens->save(
            ['fb41.invented' => ['en' => 'Season opens Monday', 'fr' => '']],
            ['fb41.invented'],
            ['en', 'fr'],
        );

        $this->assertSame(['fb41.invented'], $result['saved']);
        $this->assertSame(1, $this->countTokens('fb41.invented'));
        $rows = $this->tokens->rowsFor('{{fb41.invented}}', ['en', 'fr']);
        $this->assertTrue($rows[0]['known']);
        $this->assertSame('text', $rows[0]['kind']);
        $this->assertSame('Season opens Monday', $rows[0]['values']['en']);
    }

    public function testAValueForAKeyTheMarkupNoLongerNamesIsNotWritten(): void
    {
        // The token row is still on the page; the placeholder has been deleted from the HTML.
        $result = $this->tokens->save(
            ['fb41.tagline' => ['en' => 'Rewritten by a stale form', 'fr' => 'Réécrit']],
            ['fb41.signup'],
            ['en', 'fr'],
        );

        $this->assertSame([], $result['saved']);
        $this->assertSame('Swim with us', $this->stored(self::TOKEN_TEXT, 'en'));
    }

    public function testNothingIsStoredForComputedOrImagePlaceholders(): void
    {
        $result = $this->tokens->save(
            [
                'meet.name'      => ['en' => 'Not the meet name'],
                'img.fb41-pool'  => ['en' => '/img/somewhere-else.jpg'],
            ],
            ['meet.name', 'img.fb41-pool'],
            ['en', 'fr'],
        );

        $this->assertSame([], $result['saved']);
        $this->assertSame(0, $this->countTokens('meet.name'));
        $this->assertSame(0, $this->countTokens('img.fb41-pool'));
    }

    public function testTheLibraryOffersEveryTokenAndEveryImage(): void
    {
        $keys = array_column($this->tokens->library(['en', 'fr']), 'kind', 'key');

        $this->assertSame('text', $keys['fb41.tagline']);
        $this->assertSame('color', $keys['fb41.accent']);
        $this->assertSame('url', $keys['fb41.signup']);
        $this->assertSame('image', $keys['img.fb41-pool']);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function translate(int $tokenId, string $locale, string $content): void
    {
        ConnectionManager::get('test')->insert('content_translations', [
            'model' => 'CmsTokens', 'foreign_key' => $tokenId,
            'field' => 'value', 'locale' => $locale, 'content' => $content,
        ]);
    }

    private function stored(int $tokenId, string $locale): ?string
    {
        $row = ConnectionManager::get('test')
            ->execute(
                'SELECT content FROM content_translations WHERE model = ? AND foreign_key = ?'
                . ' AND field = ? AND locale = ?',
                ['CmsTokens', $tokenId, 'value', $locale],
            )
            ->fetch('assoc');

        return $row === false ? null : (string)$row['content'];
    }

    private function countTokens(string $key): int
    {
        $row = ConnectionManager::get('test')
            ->execute('SELECT COUNT(*) AS c FROM cms_tokens WHERE token_key = ?', [$key])
            ->fetch('assoc');

        return (int)($row['c'] ?? 0);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM content_translations WHERE model = 'CmsTokens' AND foreign_key IN ("
            . implode(',', [self::TOKEN_TEXT, self::TOKEN_COLOR, self::TOKEN_URL]) . ')');
        $conn->execute("DELETE FROM content_translations WHERE model = 'CmsTokens' AND foreign_key IN "
            . "(SELECT id FROM cms_tokens WHERE token_key LIKE 'fb41.%')");
        $conn->execute("DELETE FROM cms_tokens WHERE token_key LIKE 'fb41.%'");
        $conn->execute("DELETE FROM content_translations WHERE model = 'CmsMediaItems' AND foreign_key = " . self::MEDIA);
        $conn->execute('DELETE FROM cms_media_items WHERE id = ' . self::MEDIA);
        $conn->execute('DELETE FROM cms_media_item_types WHERE id = ' . self::MEDIA_TYPE);
    }
}
