<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Store;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Laminas\Diactoros\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The product and variant forms save a product and a variant, not whatever hangs off them.
 *
 * Both took photos and variants out of the request, though neither shows a field for them. So an
 * executive could name any file on the server as a product's photo, and a superuser deleting that
 * photo deleted the file. They could also change the stock and price of another product's variant.
 */
class ProductFormScopeTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const EXECUTIVE = '9c9d0000-0000-4000-8000-000000000001';
    private const SUPERUSER = '9c9d0000-0000-4000-8000-000000000002';
    private const SEASON = 98921;
    private const PRODUCT = 98921;
    private const OTHER = 98922;
    private const PATH = '/files/store_product_photos/product/98921/real.jpg';

    private string $victim = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        foreach ([self::EXECUTIVE => 0, self::SUPERUSER => 1] as $id => $super) {
            $c->insert('users', [
                'id' => $id, 'username' => 'product-form-' . $super, 'email' => "product-form-$super@example.test",
                'password' => 'x', 'role' => 'user', 'is_superuser' => $super, 'active' => 1,
                'first_name' => 'Product', 'last_name' => 'Form', 'date_of_birth' => '1980-01-01',
                'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d', strtotime('+300 days')),
        ]);
        $c->insert('club_executives', [
            'user_id' => self::EXECUTIVE, 'season_id' => self::SEASON, 'club_executive_role_id' => 1,
        ]);
        foreach ([self::PRODUCT, self::OTHER] as $id) {
            $c->insert('store_products', [
                'id' => $id, 'base_price' => 25, 'is_active' => 1, 'is_discontinued' => 0,
            ]);
            $c->insert('store_product_variants', [
                'id' => $id, 'store_product_id' => $id, 'size' => 'M', 'price' => 25, 'quantity' => 5,
            ]);
        }
        $c->insert('store_product_photos', [
            'id' => self::PRODUCT, 'store_product_id' => self::PRODUCT, 'file_path' => self::PATH, 'display_order' => 0,
        ]);
        $this->victim = TMP . 'zz-victim-' . uniqid() . '.txt';
        file_put_contents($this->victim, 'not a photo');
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->signInAs(self::EXECUTIVE);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        if (is_file($this->victim)) {
            unlink($this->victim);
        }
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function forms(): array
    {
        return [
            'the product' => ['/admin/store/products/edit/' . self::PRODUCT],
            'a new product' => ['/admin/store/products/add'],
            'a variant' => ['/admin/store/product-variants/edit/' . self::PRODUCT],
        ];
    }

    #[WithoutErrorHandler]
    #[DataProvider('forms')]
    public function testNoFormNamesAPhotosFile(string $url): void
    {
        $forged = '/files/store_product_photos/../../../tmp/' . basename($this->victim);
        $this->post($url, $this->fields() + ['store_product_photos' => [
            ['id' => self::PRODUCT, 'file_path' => $forged],
            ['file_path' => $forged, 'display_order' => 1],
        ]]);
        $this->assertResponseCode(302);

        $photos = TableRegistry::getTableLocator()->get('StoreProductPhotos');
        $this->assertSame(0, $photos->find()->where(['file_path' => $forged])->count());
        $this->assertSame(self::PATH, $photos->get(self::PRODUCT)->file_path);
    }

    #[WithoutErrorHandler]
    public function testTheProductFormLeavesVariantsAlone(): void
    {
        $this->post('/admin/store/products/edit/' . self::PRODUCT, $this->fields() + ['store_product_variants' => [
            ['id' => self::PRODUCT, 'quantity' => 999, 'price' => 1],
            ['id' => self::OTHER, 'quantity' => 999, 'price' => 1],
        ]]);
        $this->assertResponseCode(302);

        $variants = TableRegistry::getTableLocator()->get('StoreProductVariants');
        foreach ([self::PRODUCT, self::OTHER] as $id) {
            $variant = $variants->get($id);
            $this->assertSame([5, $id], [(int)$variant->quantity, (int)$variant->store_product_id]);
        }
        $this->assertSame(30.0, (float)TableRegistry::getTableLocator()->get('StoreProducts')
            ->get(self::PRODUCT)->base_price, 'what the form does show is saved');
    }

    /** The gallery draws each photo from its `url`, which a product photo did not have. */
    #[WithoutErrorHandler]
    public function testTheGalleryIsToldWhereEachPhotoIs(): void
    {
        $this->get('/admin/store/products/edit/' . self::PRODUCT);
        $this->assertResponseOk();
        $this->assertResponseContains('"url":' . json_encode(self::PATH));

        $png = (string)tempnam(sys_get_temp_dir(), 'photo');
        imagepng(imagecreatetruecolor(1, 1), $png);
        $this->configRequest(['files' => [
            'photo' => new UploadedFile($png, (int)filesize($png), UPLOAD_ERR_OK, 'p.png', 'image/png'),
        ]]);
        $this->post('/admin/store/product-photos/upload/product/' . self::PRODUCT);
        $this->assertResponseOk();
        $photo = json_decode((string)$this->_response->getBody(), true)['photo'];
        $file = WWW_ROOT . ltrim((string)$photo['file_path'], '/');
        unlink($file);
        rmdir(dirname($file));
        $this->assertSame($photo['file_path'], $photo['url'] ?? null);
    }

    /** A path already planted is not followed out of the photo folder. */
    #[WithoutErrorHandler]
    public function testDeletingAPhotoDeletesOnlyAPhoto(): void
    {
        $folder = WWW_ROOT . 'files' . DS . 'store_product_photos' . DS . 'product' . DS . self::PRODUCT;
        mkdir($folder, 0775, true);
        file_put_contents($folder . DS . 'real.jpg', 'a photo');
        $photos = TableRegistry::getTableLocator()->get('StoreProductPhotos');
        ConnectionManager::get('test')->insert('store_product_photos', [
            'id' => self::OTHER, 'store_product_id' => self::OTHER, 'display_order' => 0,
            'file_path' => '/files/store_product_photos/../../../tmp/' . basename($this->victim),
        ]);
        $this->signInAs(self::SUPERUSER);

        try {
            $this->post('/admin/store/product-photos/delete/' . self::OTHER);
            $this->assertResponseOk();
            $this->assertSame(['success' => true, 'error' => null], json_decode((string)$this->_response->getBody(), true));
            $this->assertFileExists($this->victim);
            $this->assertFalse($photos->exists(['StoreProductPhotos.id' => self::OTHER]));

            $this->post('/admin/store/product-photos/delete/' . self::PRODUCT);
            $this->assertFileDoesNotExist($folder . DS . 'real.jpg');
            $this->assertFalse($photos->exists(['StoreProductPhotos.id' => self::PRODUCT]));
        } finally {
            if (is_file($folder . DS . 'real.jpg')) {
                unlink($folder . DS . 'real.jpg');
            }
            rmdir($folder);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function fields(): array
    {
        return [
            '_translations' => ['en' => ['name' => 'Club Cap', 'description' => '', 'color' => 'Navy']],
            'base_price' => '30', 'is_active' => '1', 'is_discontinued' => '0',
            'store_product_id' => self::PRODUCT, 'size' => 'M', 'price' => '25', 'quantity' => '5',
        ];
    }

    private function signInAs(string $id): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($id)]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $new = $c->selectQuery('id', 'store_products')->where(['created_by' => self::EXECUTIVE])->execute()->fetchAll();
        $ids = array_merge([self::PRODUCT, self::OTHER], array_column($new, 0));
        foreach ($ids as $id) {
            $c->delete('store_product_photos', ['store_product_id' => $id]);
            $c->delete('store_product_photos', ['store_product_variant_id' => $id]);
            $c->delete('store_product_variants', ['id' => $id]);
            $c->delete('store_products', ['id' => $id]);
            $c->delete('content_translations', ['model' => 'StoreProducts', 'foreign_key' => $id]);
            $c->delete('content_translations', ['model' => 'StoreProductVariants', 'foreign_key' => $id]);
        }
        $c->delete('club_executives', ['season_id' => self::SEASON]);
        $c->delete('seasons', ['id' => self::SEASON]);
        foreach ([self::EXECUTIVE, self::SUPERUSER] as $id) {
            $c->delete('users', ['id' => $id]);
        }
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
