<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The visual editor's screens: a widget edited as elements, the preview, the hand-over to the
 * code editor and back, and the menu editor.
 */
class BlockEditorTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9b961000-0000-4000-8000-000000000001';
    private const MEMBER = '9b961000-0000-4000-8000-000000000002';
    private const TYPE = 96110;
    private const TEMPLATE = 96111;
    private const WIDGET = 96112;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        foreach ([[self::ADMIN, 'user', 'vbe-admin'], [self::MEMBER, 'user', 'vbe-member']] as [$id, $role, $username]) {
            $conn->insert('users', [
                'id' => $id, 'username' => $username, 'email' => $username . '@example.invalid',
                'password' => 'x', 'role' => $role, 'is_superuser' => 0, 'active' => 1,
                'first_name' => 'Vb', 'last_name' => 'Editor',
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $conn->insert('cms_widget_types', ['id' => self::TYPE, 'name' => 'VBE Carousel', 'slug' => 'carousel']);
        $conn->insert('cms_widget_templates', [
            'id' => self::TEMPLATE, 'cms_widget_type_id' => self::TYPE,
            'name' => 'VBE', 'template_html' => '<div></div>', 'is_system' => 0,
        ]);
        $conn->insert('cms_widgets', [
            'id' => self::WIDGET, 'name' => 'VBE Slides',
            'cms_widget_type_id' => self::TYPE, 'cms_widget_template_id' => self::TEMPLATE,
            'html_content' => null, 'is_active' => 0, 'sort_order' => 0, 'position' => 'top',
        ]);
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheOldWizardAddressOpensTheVisualEditor(): void
    {
        $this->signInAs(self::ADMIN);
        $this->get('/admin/widgets/setup/' . self::WIDGET);
        $this->assertRedirectContains('/admin/block-editor/widget/' . self::WIDGET);
    }

    #[WithoutErrorHandler]
    public function testTheEditorShowsTheCarouselsSchema(): void
    {
        $this->signInAs(self::ADMIN);
        $this->get('/admin/block-editor/widget/' . self::WIDGET);

        $this->assertResponseOk();
        $this->assertResponseContains('id="be-data"');
        $this->assertResponseContains('"addMany"');
        $this->assertResponseContains('block-editor.js');
    }

    #[WithoutErrorHandler]
    public function testSavingBuildsTheHtmlAndTheTokens(): void
    {
        $this->signInAs(self::ADMIN);
        $this->enableCsrfToken();
        $this->post('/admin/block-editor/widget/' . self::WIDGET, [
            'name'     => 'VBE Slides renamed',
            'position' => 'main-top',
            'state'    => json_encode(['items' => [[
                'uid' => 'vbe001', 'type' => 'slide',
                'fields' => ['image' => 'vbe-photo', 'heading' => ['values' => ['en' => 'Hello', 'fr' => 'Bonjour']]],
            ]]]),
        ]);

        $this->assertRedirect('/admin/block-editor/widget/' . self::WIDGET);
        $widget = TableRegistry::getTableLocator()->get('CmsWidgets')->get(self::WIDGET);
        $this->assertSame('carousel', $widget->builder);
        $this->assertSame('VBE Slides renamed', $widget->name);
        $this->assertSame('main-top', $widget->position);
        $this->assertStringContainsString('{{img.vbe-photo}}', (string)$widget->html_content);
        $this->assertStringContainsString('{{widget.' . self::WIDGET . '.vbe001.heading}}', (string)$widget->html_content);
        $this->assertSame(sha1((string)$widget->html_content), $widget->generated_hash);
        $this->assertSame('vbe001', $widget->config['items'][0]['uid']);
    }

    #[WithoutErrorHandler]
    public function testSavingChangedHtmlInTheCodeEditorHandsTheWidgetOver(): void
    {
        $this->testSavingBuildsTheHtmlAndTheTokens();
        $html = (string)TableRegistry::getTableLocator()->get('CmsWidgets')->get(self::WIDGET)->html_content;

        // Unchanged markup: still the visual editor's.
        $this->post('/admin/widgets/edit/' . self::WIDGET, ['html_content' => $html, 'token_values' => []]);
        $this->assertSame('carousel', TableRegistry::getTableLocator()->get('CmsWidgets')->get(self::WIDGET)->builder);

        $this->post('/admin/widgets/edit/' . self::WIDGET, ['html_content' => $html . '<p>extra</p>', 'token_values' => []]);
        $widget = TableRegistry::getTableLocator()->get('CmsWidgets')->get(self::WIDGET);
        $this->assertNull($widget->builder);
        $this->assertNotNull($widget->config, 'the description is kept, for the visual editor to offer back');

        $this->get('/admin/block-editor/widget/' . self::WIDGET);
        $this->assertResponseOk();
        $this->assertResponseContains('being edited as HTML');
    }

    #[WithoutErrorHandler]
    public function testThePreviewShowsUnsavedWordingInTheChosenLanguage(): void
    {
        $this->signInAs(self::ADMIN);
        $this->enableCsrfToken();
        $this->post('/admin/block-editor/preview', [
            'kind'  => 'widget',
            'id'    => self::WIDGET,
            'lang'  => 'fr',
            'state' => json_encode(['items' => [[
                'uid' => 'vbe002', 'type' => 'slide',
                'fields' => ['image' => 'vbe-photo', 'heading' => ['values' => ['en' => 'Hello', 'fr' => 'Bonjour']]],
            ]]]),
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('Bonjour');
        $this->assertResponseNotContains('{{widget.');
        $this->assertNull(
            TableRegistry::getTableLocator()->get('CmsTokens')->find()->where(['token_key LIKE' => 'widget.' . self::WIDGET . '.%'])->first(),
            'a preview writes nothing',
        );
    }

    #[WithoutErrorHandler]
    public function testAMemberCannotReachTheEditor(): void
    {
        $this->signInAs(self::MEMBER);
        $this->get('/admin/block-editor/widget/' . self::WIDGET);
        $this->assertRedirect();
        $this->assertResponseNotContains('be-data');

        $this->enableCsrfToken();
        $this->post('/admin/block-editor/widget/' . self::WIDGET, ['state' => json_encode(['items' => []])]);
        $this->assertNull(TableRegistry::getTableLocator()->get('CmsWidgets')->get(self::WIDGET)->builder);
    }

    #[WithoutErrorHandler]
    public function testTheMenuEditorSavesNestedLinksWithTheirAddresses(): void
    {
        $this->signInAs(self::ADMIN);
        $this->enableCsrfToken();
        $this->post('/admin/cms/menus/create/footer');
        $menu = TableRegistry::getTableLocator()->get('CmsMenus')->find()->where(['handle' => 'footer'])->firstOrFail();
        $this->assertRedirect('/admin/cms/menus/view/' . $menu->id);

        $this->post('/admin/cms/menus/view/' . $menu->id, ['state' => json_encode(['items' => [[
            'type' => 'item',
            'fields' => ['label' => ['values' => ['en' => 'Club', 'fr' => 'Club']], 'is_visible' => true],
            'items' => [[
                'type' => 'item',
                'fields' => [
                    'label' => ['values' => ['en' => 'About', 'fr' => 'À propos']],
                    'url' => ['values' => ['en' => '/about', 'fr' => '/a-propos']],
                    'link_type' => 'url', 'is_visible' => true,
                ],
            ]],
        ]]])]);

        $this->assertRedirect('/admin/cms/menus/view/' . $menu->id);
        $items = TableRegistry::getTableLocator()->get('CmsMenuItems')->find('translations')
            ->where(['CmsMenuItems.cms_menu_id' => $menu->id])->orderBy(['CmsMenuItems.parent_id' => 'ASC'])->all()->toList();
        $this->assertCount(2, $items);
        $this->assertNull($items[0]->parent_id);
        $this->assertSame($items[0]->id, $items[1]->parent_id);
        $this->assertSame('/about', $items[1]->url);
        $this->assertSame('/a-propos', $items[1]->get('_translations')['fr']->localized_url);

        $this->get('/admin/cms/menus/view/' . $menu->id);
        $this->assertResponseOk();
        $this->assertResponseContains('À propos');
    }

    #[WithoutErrorHandler]
    public function testInsertLinkMakesBothTokensInOneStep(): void
    {
        $this->signInAs(self::ADMIN);
        $this->enableCsrfToken();
        $this->post('/admin/block-editor/insert-link', [
            'kind' => 'widget', 'id' => self::WIDGET, 'same_url' => '1',
            'label' => ['en' => 'Contact us', 'fr' => 'Nous joindre'],
            'url' => ['en' => '/contact', 'fr' => '/ignored-because-same'],
        ]);

        $this->assertResponseOk();
        $json = json_decode((string)$this->_response->getBody(), true);
        $this->assertTrue($json['success']);
        $tokens = TableRegistry::getTableLocator()->get('CmsTokens');
        $text = $tokens->find('translations')->where(['CmsTokens.token_key' => $json['text']])->firstOrFail();
        $url  = $tokens->find('translations')->where(['CmsTokens.token_key' => $json['url']])->firstOrFail();
        $this->assertSame('Nous joindre', $text->get('_translations')['fr']->value);
        $this->assertSame('url', $url->type);
        $this->assertSame('/contact', $url->get('_translations')['en']->value);
        $this->assertArrayNotHasKey('fr', $url->get('_translations'));
        $this->assertSame('widget:' . self::WIDGET, $url->owner);
    }

    #[WithoutErrorHandler]
    public function testTheCodeEditorPreviewResolvesPlaceholders(): void
    {
        $this->signInAs(self::ADMIN);
        $this->enableCsrfToken();
        $this->post('/admin/block-editor/preview-html', ['kind' => 'widget', 'lang' => 'en', 'html' => '<p>{{site.year}}</p>']);

        $this->assertResponseOk();
        $this->assertResponseContains('<p>' . date('Y') . '</p>');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function signInAs(string $userId): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($userId)]);
    }

    private function wipe(): void
    {
        $locator = TableRegistry::getTableLocator();
        $tokens = $locator->get('CmsTokens');
        foreach ($tokens->find()->where(['token_key LIKE' => 'widget.' . self::WIDGET . '.%'])->all() as $token) {
            $tokens->delete($token);
        }
        $menus = $locator->get('CmsMenus');
        foreach ($menus->find()->where(['handle' => 'footer'])->all() as $menu) {
            $locator->get('CmsMenuItems')->deleteAll(['cms_menu_id' => $menu->id]);
            $menus->delete($menu);
        }
        $locator->get('ContentTranslations')->deleteAll(['model' => 'CmsMenuItems']);
        $locator->get('CmsWidgets')->deleteAll(['id' => self::WIDGET]);
        $locator->get('CmsWidgetTemplates')->deleteAll(['id' => self::TEMPLATE]);
        $locator->get('CmsWidgetTypes')->deleteAll(['id' => self::TYPE]);
        $locator->get('Users')->deleteAll(['id IN' => [self::ADMIN, self::MEMBER]]);
        $locator->get('SiteSettings')->deleteAll(['setting_key' => 'locales']);
    }
}
