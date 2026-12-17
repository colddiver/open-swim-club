<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Command\InstallBrandingDefaultsCommand;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Laminas\Diactoros\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * What an executive can do to the site's files through the media library: add pictures to it, and
 * change or remove those, and nothing outside it (December 2026 review, SEC-24 and SEC-25).
 */
class MediaLibraryTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const BLOCK = 98601;
    private const ADMIN = '9c986000-0000-4000-8000-000000000001';
    private const EXEC = '9c986000-0000-4000-8000-000000000002';
    private const SCRIPTED = '<svg xmlns="http://www.w3.org/2000/svg" width="9" height="9">'
        . '<script>alert(1)</script><rect width="9" height="9" onclick="alert(1)"/></svg>';

    /**
     * @var list<string> Files under webroot/media before the test, so that only its own are deleted.
     */
    private array $before = [];

    /**
     * @var list<int>
     */
    private array $typesAdded = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->before = $this->library();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        foreach ([self::ADMIN => 1, self::EXEC => 0] as $id => $super) {
            $c->insert('users', [
                'id' => $id, 'username' => 'medialib-' . $super, 'email' => "medialib-$super@example.test",
                'password' => 'x', 'role' => 'user', 'is_superuser' => $super, 'active' => 1,
                'first_name' => 'Sam', 'last_name' => 'Tester', 'date_of_birth' => '1990-01-01',
                'secret' => 'JBSWY3DPEHPK3PXP', 'secret_verified' => 1, 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $this->seatOnCommittee(self::EXEC);
        foreach ([1 => 'Image', 2 => 'File'] as $id => $name) {
            if (!TableRegistry::getTableLocator()->get('CmsMediaItemTypes')->exists(['CmsMediaItemTypes.id' => $id])) {
                $c->insert('cms_media_item_types', ['id' => $id]);
                $this->typesAdded[] = $id;
            }
        }
        file_put_contents(WWW_ROOT . 'media/img/medialib-old.png', 'old picture');
        file_put_contents(TMP . 'medialib-victim.txt', 'not the library\'s');
        $this->item('/media/img/medialib-old.png');
        $this->enableCsrfToken();
        $this->signIn(self::EXEC);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        foreach ($this->typesAdded as $id) {
            ConnectionManager::get('test')->delete('cms_media_item_types', ['id' => $id]);
        }
        foreach (array_diff($this->library(), $this->before) as $file) {
            unlink($file);
        }
        if (is_file(TMP . 'medialib-victim.txt')) {
            unlink(TMP . 'medialib-victim.txt');
        }
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function postedPaths(): array
    {
        $path = ['file_path' => '/../tmp/medialib-victim.txt'];

        return [
            'on the item' => [$path],
            'in a translation' => [['_translations' => ['en' => ['name' => 'medialib', ...$path]]]],
        ];
    }

    /**
     * SEC-24
     *
     * @param array<string, mixed> $data
     */
    #[WithoutErrorHandler]
    #[DataProvider('postedPaths')]
    public function testAPostedPathIsNotTheItemsFile(array $data): void
    {
        $this->post('/admin/media/edit/' . self::BLOCK, $data);

        $this->assertSame('/media/img/medialib-old.png', $this->stored()->file_path);
    }

    #[WithoutErrorHandler]
    public function testReplacingAFileDeletesTheItemsOwnOnly(): void
    {
        $this->upload('/admin/media/edit/' . self::BLOCK, ['file_path' => '/../tmp/medialib-victim.txt'], self::png());

        $this->assertFileExists(TMP . 'medialib-victim.txt');
        $this->assertFileDoesNotExist(WWW_ROOT . 'media/img/medialib-old.png');
        $this->assertMatchesRegularExpression('#^/media/img/[0-9a-f-]{36}\.png$#', $this->stored()->file_path);
        $this->assertFileExists(WWW_ROOT . ltrim($this->stored()->file_path, '/'));
    }

    /**
     * Rows that already point out of the library: one written before this was refused, and the logo
     * the site is shipped with.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function filesOutside(): array
    {
        return [
            'a file of the server' => ['/../tmp/medialib-victim.txt', TMP . 'medialib-victim.txt'],
            'by way of the library' => ['/media/img/../../../tmp/medialib-victim.txt', TMP . 'medialib-victim.txt'],
            'the logo the site comes with' => ['/img/logo.svg', WWW_ROOT . 'img/logo.svg'],
        ];
    }

    #[WithoutErrorHandler]
    #[DataProvider('filesOutside')]
    public function testNothingOutsideTheLibraryIsDeleted(string $path, string $file): void
    {
        $kept = (string)file_get_contents($file);
        ConnectionManager::get('test')->update('cms_media_items', ['file_path' => $path], ['id' => self::BLOCK]);

        $this->upload('/admin/media/edit/' . self::BLOCK, [], self::png());
        $afterReplacing = is_file($file);
        file_put_contents($file, $kept);
        ConnectionManager::get('test')->update('cms_media_items', ['file_path' => $path], ['id' => self::BLOCK]);
        $this->post('/admin/media/delete/' . self::BLOCK);
        $afterDeleting = is_file($file);
        file_put_contents($file, $kept);

        $this->assertTrue($afterReplacing, 'replacing the item’s file');
        $this->assertTrue($afterDeleting, 'deleting the item');
    }

    /** The old file goes once the new one is recorded, not before. */
    #[WithoutErrorHandler]
    public function testASaveThatFailsKeepsTheOldFileAndNotTheNew(): void
    {
        $this->item('/media/img/other.png', self::BLOCK + 1, 'taken');
        $before = $this->library();

        $this->upload('/admin/media/edit/' . self::BLOCK, ['_translations' => ['en' => ['name' => 'taken']]], self::png());

        $this->assertResponseOk();
        $this->assertSame('/media/img/medialib-old.png', $this->stored()->file_path);
        $this->assertSame($before, $this->library());
    }

    #[WithoutErrorHandler]
    public function testTheWordingIsStillSaved(): void
    {
        $this->post('/admin/media/edit/' . self::BLOCK, [
            '_translations' => ['en' => ['name' => 'medialib-2', 'alt_text' => 'A pool'], 'fr' => ['name' => 'medialib-2fr']],
        ]);

        $this->assertRedirect();
        $item = $this->stored();
        $this->assertSame('medialib-2', $item->translation('en')->name);
        $this->assertSame('A pool', $item->translation('en')->alt_text);
        $this->assertSame('medialib-2fr', $item->translation('fr')->name);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public static function doors(): array
    {
        return [
            'adding one' => ['/admin/media/upload', 'media_file', ['name' => 'medialib-new']],
            'importing several' => ['/admin/media/import', 'files', ['names' => ['medialib-new']]],
            'replacing a file' => ['/admin/media/edit/' . self::BLOCK, 'media_file', []],
            'the branding page' => ['/admin/branding/upload', 'media_file', ['slot' => 'favicon']],
        ];
    }

    /**
     * SEC-25
     *
     * @param array<string, mixed> $data
     */
    #[WithoutErrorHandler]
    #[DataProvider('doors')]
    public function testAnExecutiveCannotUploadAnSvg(string $url, string $field, array $data): void
    {
        $before = $this->library();

        $this->upload($url, $data, self::file('drawing.svg', self::SCRIPTED, 'image/svg+xml'), $field);

        $this->assertSame($before, $this->library(), 'nothing stored, nothing lost');
        $this->assertSame('/media/img/medialib-old.png', $this->stored()->file_path);
    }

    /** @param array<string, mixed> $data */
    #[WithoutErrorHandler]
    #[DataProvider('doors')]
    public function testASuperusersSvgIsCleaned(string $url, string $field, array $data): void
    {
        $this->signIn(self::ADMIN);

        $this->upload($url, $data, self::file('drawing.svg', self::SCRIPTED, 'image/svg+xml'), $field);

        $added = array_values(array_diff($this->library(), $this->before, [WWW_ROOT . 'media/img/medialib-old.png']));
        $this->assertCount(1, $added);
        $svg = (string)file_get_contents($added[0]);
        $this->assertStringContainsString('<rect', $svg);
        $this->assertStringNotContainsString('alert', $svg);
    }

    /** @param array<string, mixed> $data */
    #[WithoutErrorHandler]
    #[DataProvider('doors')]
    public function testAnExecutiveUploadsAPicture(string $url, string $field, array $data): void
    {
        $this->upload($url, $data, self::png(), $field);

        $this->assertCount(1, array_diff($this->library(), $this->before, [WWW_ROOT . 'media/img/medialib-old.png']));
    }

    /** The code that records a file itself still can: the logo and icon of a new site. */
    /**
     * A photograph in a news article is public, and a phone writes in it where it was taken.
     *
     * @param array<string, mixed> $data
     */
    #[WithoutErrorHandler]
    #[DataProvider('doors')]
    public function testAPhotoLosesWhereItWasTaken(string $url, string $field, array $data): void
    {
        $this->upload($url, $data, self::file('deck.jpg', self::photoWithPlace(), 'image/jpeg'), $field);

        $added = array_values(array_diff($this->library(), $this->before, [WWW_ROOT . 'media/img/medialib-old.png']));
        $this->assertCount(1, $added);
        $this->assertStringNotContainsString('GPS-position', (string)file_get_contents($added[0]));
        $this->assertSame(IMAGETYPE_JPEG, getimagesize($added[0])[2] ?? null);
    }

    /**
     * @param array<string, mixed> $data
     */
    #[WithoutErrorHandler]
    #[DataProvider('doors')]
    public function testWhatIsOnlyCalledAPictureIsRefused(string $url, string $field, array $data): void
    {
        $before = $this->library();

        $this->upload($url, $data, self::file('deck.jpg', '<?php echo 1;', 'image/jpeg'), $field);

        $this->assertSame($before, $this->library());
    }

    private static function photoWithPlace(): string
    {
        ob_start();
        imagejpeg(imagecreatetruecolor(8, 8));
        $jpeg = (string)ob_get_clean();
        $exif = "Exif\0\0MM" . str_repeat("\0", 20) . 'GPS-position-of-the-pool';

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
    }

    public function testTheDefaultLogoAndIconAreInstalled(): void
    {
        $counts = (new InstallBrandingDefaultsCommand())->install(false, ['en']);

        $this->assertSame(0, $counts['skipped'] ?? null);
        $this->assertGreaterThan(0, $counts['created']);
        $paths = TableRegistry::getTableLocator()->get('CmsMediaItems')->find()->all()->extract('file_path')->toList();
        $this->assertContains('/img/logo.svg', $paths);
    }

    private static function png(): UploadedFile
    {
        return self::file('pool.png', (string)base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
        ), 'image/png');
    }

    private static function file(string $name, string $bytes, string $type): UploadedFile
    {
        $handle = fopen('php://temp', 'r+');
        assert($handle !== false);
        fwrite($handle, $bytes);
        rewind($handle);

        return new UploadedFile($handle, strlen($bytes), UPLOAD_ERR_OK, $name, $type);
    }

    /** @param array<string, mixed> $data */
    private function upload(string $url, array $data, UploadedFile $file, string $field = 'media_file'): void
    {
        $this->configRequest(['files' => [$field => $field === 'files' ? [$file] : $file]]);
        $this->post($url, $data);
    }

    private function signIn(string $id): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($id)]);
    }

    /** @return \App\Model\Entity\CmsMediaItem */
    private function stored(): object
    {
        TableRegistry::getTableLocator()->clear();

        return TableRegistry::getTableLocator()->get('CmsMediaItems')->find('translations')
            ->where(['CmsMediaItems.id' => self::BLOCK])->firstOrFail();
    }

    private function item(string $path, int $id = self::BLOCK, string $name = 'medialib'): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('cms_media_items', [
            'id' => $id, 'cms_media_item_type_id' => 1, 'file_name' => basename($path), 'file_path' => $path,
            'mime_type' => 'image/png', 'file_size' => 1,
        ]);
        $c->insert('content_translations', [
            'model' => 'CmsMediaItems', 'foreign_key' => $id, 'field' => 'name', 'locale' => 'en', 'content' => $name,
        ]);
    }

    /** @return list<string> */
    private function library(): array
    {
        return array_values(array_filter(glob(WWW_ROOT . 'media/{img,files}/*', GLOB_BRACE) ?: [], is_file(...)));
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->delete('content_translations', ['model' => 'CmsMediaItems']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->delete('cms_media_items');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        $c->deleteQuery('users')->where(['id IN' => [self::ADMIN, self::EXEC]])->execute();
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
