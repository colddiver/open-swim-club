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

    public function testWhatIsOnlyCalledAPictureIsRefused(): void
    {
        $source = TMP . 'store-file-test-' . bin2hex(random_bytes(4)) . '.jpg';
        file_put_contents($source, '<?php echo 1;');

        $this->assertNull(TableRegistry::getTableLocator()->get('StoreProductPhotos')
            ->storeFile($source, 'jpg', self::PRODUCT, null));
        $this->assertFileDoesNotExist($source);
    }

    /** Photographed at somebody's kitchen table, and shown to everybody who opens the store. */
    public function testAPhotoLosesWhereItWasTaken(): void
    {
        $source = TMP . 'store-file-test-' . bin2hex(random_bytes(4)) . '.jpg';
        imagejpeg(imagecreatetruecolor(8, 8), $source);
        $jpeg = (string)file_get_contents($source);
        unlink($source);
        $source = substr($source, 0, -4); // As the photo manager keeps it: with no extension.
        $exif = "Exif\0\0MM" . str_repeat("\0", 20) . 'GPS-position-of-the-kitchen';
        $app1 = "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif;
        file_put_contents($source, substr($jpeg, 0, 2) . $app1 . substr($jpeg, 2));

        $photo = TableRegistry::getTableLocator()->get('StoreProductPhotos')->storeFile($source, 'jpg', self::PRODUCT, null);

        $this->assertNotNull($photo);
        $this->assertStringNotContainsString('GPS-position', (string)file_get_contents((string)$photo->absolute_path));
    }

    /** The photos of a product's variants as well as its own, files and records both. */
    public function testDeletingAProductDeletesItsPhotosFiles(): void
    {
        [$own, $ofVariant] = $this->productWithTwoPhotos();
        $products = TableRegistry::getTableLocator()->get('StoreProducts');

        $this->assertTrue($products->delete($products->get(self::PRODUCT)));

        foreach ([$own, $ofVariant] as $photo) {
            $this->assertFileDoesNotExist((string)$photo->absolute_path);
            $this->assertSame(0, TableRegistry::getTableLocator()->get('StoreProductPhotos')
                ->find()->where(['StoreProductPhotos.id' => $photo->id])->count());
        }
    }

    public function testDeletingAVariantDeletesOnlyItsOwnPhotosFiles(): void
    {
        [$own, $ofVariant] = $this->productWithTwoPhotos();
        $variants = TableRegistry::getTableLocator()->get('StoreProductVariants');

        $this->assertTrue($variants->delete($variants->get(self::PRODUCT)));

        $this->assertFileDoesNotExist((string)$ofVariant->absolute_path);
        $this->assertFileExists((string)$own->absolute_path);
    }

    /**
     * @return array<int, \App\Model\Entity\StoreProductPhoto>
     */
    private function productWithTwoPhotos(): array
    {
        ConnectionManager::get('test')->insert('store_product_variants', [
            'id' => self::PRODUCT, 'store_product_id' => self::PRODUCT, 'size' => 'M', 'quantity' => 1,
        ]);
        $photos = [];
        foreach ([[self::PRODUCT, null], [null, self::PRODUCT]] as [$product, $variant]) {
            $source = TMP . 'store-file-test-' . bin2hex(random_bytes(4)) . '.png';
            imagepng(imagecreatetruecolor(1, 1), $source);
            $photo = TableRegistry::getTableLocator()->get('StoreProductPhotos')
                ->storeFile($source, 'png', $product, $variant);
            $this->assertNotNull($photo);
            $this->assertFileExists((string)$photo->absolute_path);
            $photos[] = $photo;
        }

        return $photos;
    }

    private function wipe(): void
    {
        foreach (['product', 'variant'] as $owner) {
            $folder = WWW_ROOT . 'files' . DS . 'store_product_photos' . DS . $owner . DS . self::PRODUCT;
            foreach (glob($folder . DS . '*') ?: [] as $file) {
                unlink($file);
            }
            if (is_dir($folder)) {
                rmdir($folder);
            }
        }
        $c = ConnectionManager::get('test');
        $c->delete('store_product_photos', ['store_product_variant_id' => self::PRODUCT]);
        $c->delete('store_product_variants', ['id' => self::PRODUCT]);
        TableRegistry::getTableLocator()->get('StoreProductPhotos')->deleteAll(['store_product_id' => self::PRODUCT]);
        TableRegistry::getTableLocator()->get('StoreProducts')->deleteAll(['id' => self::PRODUCT]);
    }
}
