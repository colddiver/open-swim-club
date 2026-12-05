<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;

/**
 * A product photo is stored one way, whoever receives it (plugin audit P-M3).
 *
 * The new-product wizard handed its photo to Proffer, which the products table no longer uses, so
 * choosing a photo there ended in a 500 and the file stayed in TMP.
 */
class StoreProductPhotosStoreFileTest extends AppTestCase
{
    private const PRODUCT = 980001;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        ConnectionManager::get('test')->insert('store_products', [
            'id' => self::PRODUCT, 'base_price' => 10, 'is_active' => 1,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testAPhotoIsMovedIntoItsProductsFolderAndRecorded(): void
    {
        $source = TMP . 'store-file-test-' . bin2hex(random_bytes(4)) . '.png';
        imagepng(imagecreatetruecolor(1, 1), $source);

        $photo = TableRegistry::getTableLocator()->get('StoreProductPhotos')
            ->storeFile($source, 'png', self::PRODUCT, null);

        $this->assertNotNull($photo);
        $this->assertFileDoesNotExist($source);
        $this->assertStringStartsWith('/files/store_product_photos/product/' . self::PRODUCT . '/', $photo->file_path);
        $this->assertFileExists(WWW_ROOT . ltrim($photo->file_path, '/'));
        $this->assertSame(0, $photo->display_order);
    }

    public function testATypeThatIsNotAPictureIsRefused(): void
    {
        $source = TMP . 'store-file-test-' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($source, '<?php echo 1;');

        $photo = TableRegistry::getTableLocator()->get('StoreProductPhotos')
            ->storeFile($source, 'php', self::PRODUCT, null);

        $this->assertNull($photo);
        $this->assertFileDoesNotExist($source, 'refused, and not left behind');
    }

    private function wipe(): void
    {
        $folder = WWW_ROOT . 'files' . DS . 'store_product_photos' . DS . 'product' . DS . self::PRODUCT;
        foreach (glob($folder . DS . '*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($folder)) {
            rmdir($folder);
        }
        TableRegistry::getTableLocator()->get('StoreProductPhotos')->deleteAll(['store_product_id' => self::PRODUCT]);
        TableRegistry::getTableLocator()->get('StoreProducts')->deleteAll(['id' => self::PRODUCT]);
    }
}
