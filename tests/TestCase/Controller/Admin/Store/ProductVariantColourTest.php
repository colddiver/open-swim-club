<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Store;

use App\Model\Entity\StoreProductVariant;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * A store product variant is one size and one colour of a product, and the colour is translated.
 *
 * It lives in content_translations, like a product's name. The Translate behaviour on the variants
 * table was dropped by accident in April 2026, after which the colour looked missing -- the wizard
 * took one and threw it away, and the product page's Colour column could only read "—" -- while
 * every colour entered before then sat unread in content_translations. Two variants can share a
 * size, so a variant is named by both wherever it is shown.
 */
class ProductVariantColourTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const PRODUCT = 8446;
    private const ADMIN = '8b446000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        $conn->insert('store_products', [
            'id' => self::PRODUCT, 'base_price' => 25.00, 'is_active' => 1, 'is_discontinued' => 0,
        ]);
        $conn->insert('content_translations', [
            'locale' => 'en', 'model' => 'StoreProducts', 'foreign_key' => self::PRODUCT,
            'field' => 'name', 'content' => 'Club Cap',
        ]);
        $conn->insert('users', [
            'id' => self::ADMIN, 'username' => 'store-admin-fb', 'email' => 'store-admin-fb@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Store', 'last_name' => 'Admin',
            'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testAVariantIsNamedByItsSizeAndColour(): void
    {
        $this->assertSame('Large / Navy', (new StoreProductVariant(['size' => 'Large', 'color' => 'Navy']))->variant_name);
        $this->assertSame('Navy', (new StoreProductVariant(['size' => '', 'color' => 'Navy']))->variant_name);
        $this->assertSame('Large', (new StoreProductVariant(['size' => 'Large', 'color' => null]))->variant_name);
        $this->assertSame('', (new StoreProductVariant([]))->variant_name, 'a one-size product has nothing to tell apart');
        $this->assertSame('Default', (new StoreProductVariant([]))->label);
    }

    #[WithoutErrorHandler]
    public function testAColourIsEnteredInEachLanguageAndShownInTheCurrentOne(): void
    {
        $this->get('/admin/store/product-variants/add?product_id=' . self::PRODUCT);
        $this->assertResponseOk();
        $this->assertResponseContains('name="_translations[en][color]"');
        $this->assertResponseContains('name="_translations[fr][color]"');

        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->post('/admin/store/product-variants/add', [
            'store_product_id' => self::PRODUCT, 'size' => 'Large', 'quantity' => 4,
            '_translations' => ['en' => ['color' => 'Navy'], 'fr' => ['color' => 'Marine']],
        ]);
        $this->assertRedirectContains('/admin/store/products/view/' . self::PRODUCT);

        $variant = TableRegistry::getTableLocator()->get('StoreProductVariants')
            ->find('translations')->where(['store_product_id' => self::PRODUCT])->firstOrFail();
        $this->assertSame('Navy', $variant->translation('en')->color);
        $this->assertSame('Marine', $variant->translation('fr')->color);

        $this->get('/admin/store/products/view/' . self::PRODUCT);
        $this->assertResponseOk();
        $this->assertResponseContains('Navy');
    }

    /**
     * A colour stored before the behaviour went missing comes back without anybody re-entering it.
     */
    #[WithoutErrorHandler]
    public function testAColourAlreadyInContentTranslationsIsReadAgain(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('store_product_variants', ['store_product_id' => self::PRODUCT, 'size' => 'Medium', 'quantity' => 2]);
        $variantId = (int)$conn->execute(
            'SELECT id FROM store_product_variants WHERE store_product_id = ' . self::PRODUCT,
        )->fetchColumn(0);
        $conn->insert('content_translations', [
            'locale' => 'en', 'model' => 'StoreProductVariants', 'foreign_key' => $variantId,
            'field' => 'color', 'content' => 'Crimson',
        ]);

        $variant = TableRegistry::getTableLocator()->get('StoreProductVariants')->get($variantId);
        $this->assertSame('Medium / Crimson', $variant->variant_name);

        $this->get('/admin/store/products/view/' . self::PRODUCT);
        $this->assertResponseOk();
        $this->assertResponseContains('Crimson');
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM content_translations WHERE model = 'StoreProductVariants' AND foreign_key IN "
            . '(SELECT id FROM store_product_variants WHERE store_product_id = ' . self::PRODUCT . ')');
        $conn->execute('DELETE FROM store_product_variants WHERE store_product_id = ' . self::PRODUCT);
        $conn->execute("DELETE FROM content_translations WHERE model = 'StoreProducts' AND foreign_key = " . self::PRODUCT);
        $conn->execute('DELETE FROM store_products WHERE id = ' . self::PRODUCT);
        $conn->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
