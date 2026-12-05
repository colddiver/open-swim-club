<?php
declare(strict_types=1);

namespace App\Test\TestCase\View;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Every icon a page declares has to be the same icon.
 *
 * A browser is offered all of them and picks one, and which one is not something the page decides:
 * a PNG at a stated size can win over an SVG, and the choice shifts with the cache and with the
 * navigation. The element used to emit the club's favicon and then the shipped Open Swim Club PNG
 * and apple-touch icon beside it, whatever the club had set -- so two of the three were the wrong
 * brand, and the club's icon appeared on some pages and not others.
 */
class FaviconTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const MEDIA = 9950;
    private const MEDIA_TYPE = 9951;
    private const BRANDED = '/media/img/club-mark.svg';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        ConnectionManager::get('test')
            ->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /**
     * A club that has set an icon is not also advertising somebody else's.
     */
    #[WithoutErrorHandler]
    public function testOnlyTheClubsOwnIconIsDeclaredWhenOneIsSet(): void
    {
        $this->givenBrandingFavicon(self::BRANDED);

        $this->get('/');
        $this->assertResponseOk();
        $this->assertResponseContains('rel="icon" href="' . self::BRANDED . '" type="image/svg+xml"');
        $this->assertResponseContains('rel="apple-touch-icon" href="' . self::BRANDED . '"');
        $this->assertResponseNotContains(
            '/img/favicon-32.png',
            "the shipped icon must not be offered beside the club's own",
        );
        $this->assertResponseNotContains('/img/apple-touch-icon.png');
    }

    /**
     * A club that has not set one gets the shipped set, whole.
     */
    #[WithoutErrorHandler]
    public function testTheShippedIconsAreUsedWhenNothingIsBranded(): void
    {
        $this->get('/');
        $this->assertResponseOk();
        $this->assertResponseContains('/img/favicon-32.png');
        $this->assertResponseContains('/img/apple-touch-icon.png');
    }

    /**
     * Every icon the unbranded page declares has to be a file that exists.
     *
     * `/img/favicon.svg` was deleted from webroot/img while the setup wizard kept pointing the
     * favicon media item at it, so the only icon declared was a 404 on every page. Asking the page
     * what it declares, rather than listing the files here, keeps the two from drifting again.
     */
    #[WithoutErrorHandler]
    public function testEveryDeclaredShippedIconIsActuallyShipped(): void
    {
        $this->get('/');
        $this->assertResponseOk();
        preg_match_all('/<link rel="(?:icon|apple-touch-icon)" href="(\/img\/[^"]+)"/', (string)$this->_response->getBody(), $m);
        $this->assertNotEmpty($m[1], 'the unbranded page declares no shipped icon');
        foreach ($m[1] as $href) {
            $this->assertFileExists(WWW_ROOT . ltrim(str_replace('/', DS, $href), DS));
        }
        $this->assertFileExists(WWW_ROOT . 'favicon.ico');
    }

    /**
     * The setup wizard installs a favicon media item pointing at the shipped SVG. That is the
     * default, not branding, so the page gets the whole shipped set -- PNG and apple-touch icon
     * included -- rather than an SVG that iOS ignores.
     */
    #[WithoutErrorHandler]
    public function testAMediaItemPointingAtTheShippedIconGetsTheShippedSet(): void
    {
        $this->givenBrandingFavicon('/img/favicon.svg');

        $this->get('/');
        $this->assertResponseOk();
        $this->assertResponseContains('rel="icon" href="/img/favicon.svg" type="image/svg+xml"');
        $this->assertResponseContains('/img/favicon-32.png');
        $this->assertResponseContains('rel="apple-touch-icon" href="/img/apple-touch-icon.png"');
    }

    private function givenBrandingFavicon(string $path): void
    {
        ConnectionManager::get('test')->insert('cms_media_item_types', [
            'id' => self::MEDIA_TYPE,
            'created' => '2026-01-01 00:00:00',
            'modified' => '2026-01-01 00:00:00',
        ]);
        $media = TableRegistry::getTableLocator()->get('CmsMediaItems');
        $media->saveOrFail($media->newEntity([
            'id' => self::MEDIA,
            'cms_media_item_type_id' => self::MEDIA_TYPE,
            'file_name' => basename($path),
            'file_path' => $path,
            'mime_type' => 'image/svg+xml',
            'name' => 'favicon',
        ], ['accessibleFields' => ['*' => true]]));
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM content_translations WHERE model = 'CmsMediaItems' AND foreign_key = " . self::MEDIA);
        $conn->execute('DELETE FROM cms_media_items WHERE id = ' . self::MEDIA);
        $conn->execute('DELETE FROM cms_media_item_types WHERE id = ' . self::MEDIA_TYPE);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
        TableRegistry::getTableLocator()->clear();
    }
}
