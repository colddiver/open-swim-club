<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Pictures in a group email arrive as pictures.
 *
 * The Team Aquatic discount card went out as a line of alt text: the image was in the media
 * library, but email resolved neither the `{{img.name}}` token the library lists it under nor the
 * site-relative `/media/img/...` path the media picker inserts. Both now reach the recipient as an
 * absolute address. A pasted image -- an inline data: URI, which Gmail will not show -- cannot be
 * mended on the way out, so the send is refused while the author can still fix it.
 */
class CampaignImagesTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    private const ADMIN = '9b951000-0000-4000-8000-000000000001';
    private const MEDIA_TYPE = 95100;
    private const MEDIA = 95101;
    private const TEMPLATE = 95102;
    private const BASE = 'https://club.example.invalid';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('site_settings', ['setting_key' => 'full_base_url', 'setting_value' => self::BASE]);
        $conn->insert('users', [
            'id' => self::ADMIN, 'username' => 'fb-img-admin', 'email' => 'fb-img-admin@example.invalid',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Img', 'last_name' => 'Admin',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $conn->insert('cms_media_item_types', ['id' => self::MEDIA_TYPE]);
        $conn->insert('cms_media_items', [
            'id' => self::MEDIA, 'cms_media_item_type_id' => self::MEDIA_TYPE, 'file_name' => 'fb-card.png',
            'file_path' => '/media/img/fb-card.png', 'mime_type' => 'image/png', 'file_size' => 100,
        ]);
        $conn->insert('content_translations', [
            'model' => 'CmsMediaItems', 'foreign_key' => self::MEDIA,
            'field' => 'name', 'locale' => 'en', 'content' => 'fb-discount-card',
        ]);
        $conn->insert('email_templates', [
            'id' => self::TEMPLATE, 'slug' => 'fb-img-test', 'name' => 'FB image test',
            'category' => 'group', 'body_html' => '<div class="shell">{{body}}</div>', 'is_active' => 1,
        ]);
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAnImageTokenAndAMediaPathArriveAsAbsoluteImages(): void
    {
        $this->sendTest('<p>Card: {{img.fb-discount-card}}</p>'
            . '<p><img src="/media/img/fb-card.png" alt="picked"> <a href="/events">Events</a></p>');

        $this->assertResponseContains('"success":true');
        $this->assertMailCount(1);
        $this->assertMailContainsHtml(
            '<img src="' . self::BASE . '/media/img/fb-card.png" alt="fb-discount-card"',
        );
        $this->assertMailContainsHtml('<img src="' . self::BASE . '/media/img/fb-card.png" alt="picked">');
        $this->assertMailContainsHtml('<a href="' . self::BASE . '/events">');
    }

    #[WithoutErrorHandler]
    public function testATestSendWithAPastedImageIsRefused(): void
    {
        $this->sendTest('<p><img src="data:image/png;base64,iVBORw0KGgo="></p>');

        $this->assertResponseContains('"success":false');
        $this->assertResponseContains('pasted image');
        $this->assertMailCount(0);
    }

    #[WithoutErrorHandler]
    public function testTheRealSendWithAPastedImageIsRefusedBeforeAnyoneIsMailed(): void
    {
        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/email/campaigns/add', [
            'email_template_id' => self::TEMPLATE,
            'recipient_group'   => 'all_active',
            'body_content_en'   => '<p><img src="data:image/png;base64,iVBORw0KGgo="></p>',
        ]);

        $this->assertRedirect('/admin/email/campaigns/add');
        $this->assertFlashMessageAt(0, 'The message contains a pasted image that was never uploaded, '
            . 'and most email programs will not show it. Remove it, then add it again with the image button.');
        $this->assertMailCount(0);
    }

    #[WithoutErrorHandler]
    public function testAPastedImageInTheTemplateIsNamedAsTheTemplates(): void
    {
        ConnectionManager::get('test')->update(
            'email_templates',
            ['body_html' => '<div><img src="data:image/png;base64,iVBORw0KGgo=">{{body}}</div>'],
            ['id' => self::TEMPLATE],
        );

        $this->sendTest('<p>Hello</p>');

        $this->assertResponseContains('"success":false');
        $this->assertResponseContains('FB image test');
        $this->assertMailCount(0);
    }

    private function sendTest(string $body): void
    {
        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/email/campaigns/send-test', [
            'email_template_id' => self::TEMPLATE,
            'test_email'        => 'fb-img-recipient@example.invalid',
            'body_content_en'   => $body,
        ]);
    }

    private function signIn(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM content_translations WHERE model = 'CmsMediaItems' AND foreign_key = " . self::MEDIA);
        $conn->execute('DELETE FROM cms_media_items WHERE id = ' . self::MEDIA);
        $conn->execute('DELETE FROM cms_media_item_types WHERE id = ' . self::MEDIA_TYPE);
        $conn->execute('DELETE FROM email_logs WHERE email_template_id = ' . self::TEMPLATE);
        $conn->execute('DELETE FROM email_templates WHERE id = ' . self::TEMPLATE);
        $conn->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'full_base_url'");
    }
}
