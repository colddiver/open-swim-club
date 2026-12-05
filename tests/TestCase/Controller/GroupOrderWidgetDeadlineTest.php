<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\DateTime;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * A group-order banner stays up until the order's deadline, on the club's clock.
 *
 * `store_group_orders.deadline` is a wall-clock column: it reads 18:00 because somebody typed six
 * in the evening, in the club's timezone. The widget query compared it with SQL `NOW()`, which on
 * this connection is UTC (`'timezone' => 'UTC'` in config/app.php) -- so in Halifax every banner
 * came down three or four hours before the order actually closed, while the store page itself,
 * which compares with a PHP `DateTime`, still took orders.
 */
class GroupOrderWidgetDeadlineTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const TYPE = 99931;
    private const TEMPLATE = 99932;
    private const OPEN_WIDGET = 99933;
    private const CLOSED_WIDGET = 99934;
    private const PLAIN_WIDGET = 99935;
    private const OPEN_ORDER = '9b991000-0000-4000-8000-000000000031';
    private const CLOSED_ORDER = '9b991000-0000-4000-8000-000000000032';

    private string $timezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->timezone = date_default_timezone_get();
        $this->wipe();

        $conn = ConnectionManager::get('test');
        // The club's timezone, which config/bootstrap.php reads into PHP's default on each request.
        $conn->insert('site_settings', ['setting_key' => 'timezone', 'setting_value' => 'America/Halifax']);
        date_default_timezone_set('America/Halifax');

        $conn->insert('cms_widget_types', ['id' => self::TYPE, 'name' => 'FB99 Jumbotron', 'slug' => 'fb99-jumbotron']);
        $conn->insert('cms_widget_templates', [
            'id' => self::TEMPLATE, 'cms_widget_type_id' => self::TYPE,
            'name' => 'FB99 template', 'template_html' => '<div></div>', 'is_system' => 0,
        ]);

        // On the club's clock: one order closes in an hour, the other closed an hour ago.
        $clubNow = new DateTime('now', 'America/Halifax');
        $conn->insert('store_group_orders', [
            'id' => self::OPEN_ORDER, 'deadline' => $clubNow->modify('+1 hour')->format('Y-m-d H:i:s'),
        ]);
        $conn->insert('store_group_orders', [
            'id' => self::CLOSED_ORDER, 'deadline' => $clubNow->modify('-1 hour')->format('Y-m-d H:i:s'),
        ]);

        foreach (
            [
                [self::OPEN_WIDGET, self::OPEN_ORDER, 'fb99-open-order-banner'],
                [self::CLOSED_WIDGET, self::CLOSED_ORDER, 'fb99-closed-order-banner'],
                [self::PLAIN_WIDGET, null, 'fb99-plain-banner'],
            ] as [$id, $order, $marker]
        ) {
            $conn->insert('cms_widgets', [
                'id' => $id, 'name' => $marker, 'cms_widget_type_id' => self::TYPE,
                'cms_widget_template_id' => self::TEMPLATE, 'store_group_order_id' => $order,
                'html_content' => '<p>' . $marker . '</p>', 'is_active' => 1, 'sort_order' => 0,
                'position' => 'top',
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        date_default_timezone_set($this->timezone);
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testABannerStaysUpUntilItsOrdersDeadlineOnTheClubsClock(): void
    {
        $this->get('/');

        $widgets = implode("\n", (array)$this->viewVariable('activeWidgets'));
        $this->assertStringContainsString('fb99-open-order-banner', $widgets, 'The order is still open for an hour.');
        $this->assertStringNotContainsString('fb99-closed-order-banner', $widgets);
        $this->assertStringContainsString('fb99-plain-banner', $widgets, 'A widget with no order is not affected.');
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM cms_widgets WHERE id IN (?, ?, ?)', [
            self::OPEN_WIDGET, self::CLOSED_WIDGET, self::PLAIN_WIDGET,
        ]);
        $conn->execute('DELETE FROM store_group_orders WHERE id IN (?, ?)', [self::OPEN_ORDER, self::CLOSED_ORDER]);
        $conn->execute('DELETE FROM cms_widget_templates WHERE id = ?', [self::TEMPLATE]);
        $conn->execute('DELETE FROM cms_widget_types WHERE id = ?', [self::TYPE]);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'timezone'");
    }
}
