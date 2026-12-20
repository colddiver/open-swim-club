<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Service\Email\EmailFixtureTrait;
use App\View\AppView;
use App\View\Helper\HtmlHelper;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * What the sweep of December 2026 found answering with a 500: every page was opened as each kind of
 * reader, and every form was sent empty and with values that make no sense.
 */
class RefusedNotCrashedTest extends AppTestCase
{
    use EmailFixtureTrait;
    use IntegrationTestTrait;

    private const ID = 99461;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEmail();
        $this->wipe();
        $this->enableCsrfToken();
        $this->enableSecurityToken();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        $this->unseedEmail();
        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function notThere(): array
    {
        return [
            'a record without its id' => ['/admin/club/committees/edit'],
            'another' => ['/admin/season/memberships/view'],
            'a step after the last, season' => ['/admin/season/seasons/edit-wizard/' . self::NOW . '/9'],
            'a new season' => ['/admin/season/seasons/wizard/9'],
            'a new meet' => ['/admin/meet/meets/wizard/0'],
            'a new product' => ['/admin/store/products/wizard/4'],
            'volunteering' => ['/meets/volunteer/1/4'],
            'a sign-in provider without its name' => ['/users/link-social'],
        ];
    }

    #[DataProvider('notThere')]
    #[WithoutErrorHandler]
    public function testAnAddressThatLeadsNowhereIsNotFound(string $address): void
    {
        $this->as(self::SUPER);
        $this->get($address);

        $this->assertResponseCode(404);
    }

    #[WithoutErrorHandler]
    public function testARecordInUseIsNotDeleted(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('cms_widget_types', ['id' => self::ID, 'name' => 'In use', 'slug' => 'in-use']);
        $c->insert('cms_widget_templates', [
            'id' => self::ID, 'cms_widget_type_id' => self::ID, 'name' => 'Uses it', 'template_html' => '',
        ]);
        $this->as(self::SUPER);

        $this->post('/admin/widget-types/delete/' . self::ID);

        $this->assertRedirect();
        $this->assertFlashMessage('Other records still use this one, so it was not deleted.');
        $this->assertTrue(TableRegistry::getTableLocator()->get('CmsWidgetTypes')->exists(['id' => self::ID]));
    }

    #[WithoutErrorHandler]
    public function testATypeOfPlaceCanBeAdded(): void
    {
        $this->as(self::SUPER);

        $this->post('/admin/places/quick-add-type', ['_translations' => ['en' => ['name' => 'Lake']]]);

        $this->assertResponseOk();
        $added = TableRegistry::getTableLocator()->get('PlaceTypes')->find()
            ->where(['PlaceTypes.created_by' => self::SUPER])->all();
        $this->assertCount(1, $added);
    }

    /** The season's editor looks up what its group order sells. */
    #[WithoutErrorHandler]
    public function testASeasonWithAGroupOrderCanBeEdited(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('store_order_statuses', ['id' => self::ID, 'code' => 'rnc-open']);
        $c->insert('store_products', ['id' => self::ID, 'base_price' => 20, 'is_active' => 1]);
        $c->insert('store_product_variants', ['id' => self::ID, 'store_product_id' => self::ID, 'quantity' => 1]);
        $order = '9cb95400-0000-4000-8000-0000000000c1';
        $c->insert('store_group_orders', [
            'id' => $order, 'season_id' => self::NOW, 'deadline' => date('Y-m-d H:i:s', strtotime('+9 days')),
            'store_order_status_id' => self::ID,
        ]);
        $c->insert('store_group_order_items', [
            'store_group_order_id' => $order, 'store_product_variant_id' => self::ID,
        ]);
        $this->as(self::SUPER);

        $this->get('/admin/season/seasons/edit-wizard/' . self::NOW);

        $this->assertResponseOk();
    }

    #[WithoutErrorHandler]
    public function testTheRecordsPageIsTheOneWithTheRecords(): void
    {
        $this->get('/pages/club-records');

        $this->assertRedirectContains('/club-records');
        $this->assertStringNotContainsString('/pages/', $this->_response->getHeaderLine('Location'));
    }

    #[WithoutErrorHandler]
    public function testAnEventNeedsWhatItIsMadeOf(): void
    {
        $this->as(self::SUPER);

        $this->post('/admin/swim/events/add', []);

        $this->assertResponseCode(200, 'the form again, with its errors');
    }

    public function testALinkToSomethingWithoutANameIsStillThere(): void
    {
        $html = new HtmlHelper(new AppView());

        $this->assertStringContainsString('>—</a>', $html->link(null, '/admin/club/committees/view/1'));
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->delete('store_group_order_items', ['store_product_variant_id' => self::ID]);
        $c->delete('store_group_orders', ['season_id' => self::NOW]);
        foreach (['cms_widget_templates', 'cms_widget_types', 'store_product_variants', 'store_products', 'store_order_statuses'] as $table) {
            $c->delete($table, ['id' => self::ID]);
        }
        $c->delete('place_types', ['created_by' => self::SUPER]);
        $c->delete('content_translations', ['model' => 'PlaceTypes', 'content' => 'Lake']);
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
    }
}
