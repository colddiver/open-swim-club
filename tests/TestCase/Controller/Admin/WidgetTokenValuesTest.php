<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The widget's HTML and the words it displays, saved by one button.
 *
 * FB-0041: the code editor showed the markup and nothing else, so the only way to change what a
 * widget *said* — never mind what it said in French — was to leave the screen, find the key in
 * the token library and edit it there. The editor now carries a box per language for every
 * placeholder its markup names.
 *
 * What is worth pinning down here is the boundary rather than the boxes: the HTML in the POST is
 * also the list of keys that POST may write, so a row left over from before does not overwrite a
 * token the widget no longer uses, and a hand-made form cannot reach one it never had.
 */
class WidgetTokenValuesTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9b422000-0000-4000-8000-000000000001';
    private const MEMBER = '9b422000-0000-4000-8000-000000000002';
    private const TYPE = 94220;
    private const TEMPLATE = 94221;
    private const WIDGET = 94222;
    private const TOKEN = 94223;

    private const HTML = '<div class="p-5"><h1>{{fb41w.title}}</h1><p>{{fb41w.blurb}}</p></div>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        foreach ([[self::ADMIN, 'user', 'fb41-admin'], [self::MEMBER, 'user', 'fb41-member']] as [$id, $role, $username]) {
            $conn->insert('users', [
                'id' => $id, 'username' => $username, 'email' => $username . '@example.invalid',
                'password' => 'x', 'role' => $role, 'is_superuser' => 0, 'active' => 1,
                'first_name' => 'Fb', 'last_name' => 'Fortyone',
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }

        $conn->insert('cms_widget_types', [
            'id' => self::TYPE, 'name' => 'FB41 Jumbotron', 'slug' => 'jumbotron',
        ]);
        $conn->insert('cms_widget_templates', [
            'id' => self::TEMPLATE, 'cms_widget_type_id' => self::TYPE,
            'name' => 'FB41 template', 'template_html' => '<div>__TITLE__</div>', 'is_system' => 0,
        ]);
        $conn->insert('cms_widgets', [
            'id' => self::WIDGET, 'name' => 'FB41 Announcement',
            'cms_widget_type_id' => self::TYPE, 'cms_widget_template_id' => self::TEMPLATE,
            'html_content' => self::HTML, 'is_active' => 0, 'sort_order' => 0, 'position' => 'top',
        ]);

        $conn->insert('cms_tokens', [
            'id' => self::TOKEN, 'token_key' => 'fb41w.title', 'type' => 'text',
        ]);
        $conn->insert('content_translations', [
            'model' => 'CmsTokens', 'foreign_key' => self::TOKEN,
            'field' => 'value', 'locale' => 'en', 'content' => 'Registration is open',
        ]);
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheEditorOffersABoxPerLanguageForEveryPlaceholderTheMarkupUses(): void
    {
        $this->signInAs(self::ADMIN);
        $this->get('/admin/widgets/edit/' . self::WIDGET);

        $this->assertResponseOk();
        $this->assertResponseContains('token_values[fb41w.title][en]');
        $this->assertResponseContains('token_values[fb41w.title][fr]');
        $this->assertResponseContains('Registration is open');

        // A placeholder with nothing behind it is listed too, and saying so is the point.
        $this->assertResponseContains('token_values[fb41w.blurb][fr]');
        $this->assertResponseContains('not defined');
    }

    #[WithoutErrorHandler]
    public function testSavingTheWidgetSavesTheFrenchTyped(): void
    {
        $this->signInAs(self::ADMIN);
        $this->enableCsrfToken();
        $this->post('/admin/widgets/edit/' . self::WIDGET, [
            'html_content' => self::HTML,
            'token_values' => [
                'fb41w.title' => ['en' => 'Registration is open', 'fr' => 'Les inscriptions sont ouvertes'],
                'fb41w.blurb' => ['en' => 'Sign up before Friday', 'fr' => ''],
            ],
        ]);

        $this->assertRedirect('/admin/widgets/edit/' . self::WIDGET);
        $this->assertSame('Les inscriptions sont ouvertes', $this->stored('fb41w.title', 'fr'));
        $this->assertSame('Registration is open', $this->stored('fb41w.title', 'en'));
        $this->assertSame('Sign up before Friday', $this->stored('fb41w.blurb', 'en'));
        $this->assertNull($this->stored('fb41w.blurb', 'fr'), 'a blank box is no translation, not an empty one');
    }

    #[WithoutErrorHandler]
    public function testAValueIsOnlyWrittenForAPlaceholderTheSavedMarkupStillNames(): void
    {
        $this->signInAs(self::ADMIN);
        $this->enableCsrfToken();
        $this->post('/admin/widgets/edit/' . self::WIDGET, [
            // The title has been taken out of the markup, but its row is still in the POST.
            'html_content' => '<div class="p-5"><p>{{fb41w.blurb}}</p></div>',
            'token_values' => [
                'fb41w.title' => ['en' => 'Overwritten', 'fr' => 'Écrasé'],
                'fb41w.blurb' => ['en' => 'Sign up before Friday'],
            ],
        ]);

        $this->assertRedirect();
        $this->assertSame('Registration is open', $this->stored('fb41w.title', 'en'));
        $this->assertNull($this->stored('fb41w.title', 'fr'));
        $this->assertSame('Sign up before Friday', $this->stored('fb41w.blurb', 'en'));
    }

    #[WithoutErrorHandler]
    public function testTheMarkupItselfIsStillWhatIsSaved(): void
    {
        $this->signInAs(self::ADMIN);
        $this->enableCsrfToken();
        $this->post('/admin/widgets/edit/' . self::WIDGET, [
            'html_content' => '<div>{{fb41w.title}}</div>',
            'token_values' => [],
        ]);

        $this->assertRedirect();
        $widget = TableRegistry::getTableLocator()->get('CmsWidgets')->get(self::WIDGET);
        $this->assertSame('<div>{{fb41w.title}}</div>', $widget->html_content);
    }

    #[WithoutErrorHandler]
    public function testAMemberCanNeitherSeeTheEditorNorWriteThroughIt(): void
    {
        $this->signInAs(self::MEMBER);

        $this->get('/admin/widgets/edit/' . self::WIDGET);
        $this->assertRedirect();
        $this->assertResponseNotContains('token_values');

        $this->enableCsrfToken();
        $this->post('/admin/widgets/edit/' . self::WIDGET, [
            'html_content' => '<div>owned</div>',
            'token_values' => ['fb41w.title' => ['en' => 'Owned', 'fr' => 'Possédé']],
        ]);
        $this->assertRedirect();
        $this->assertSame('Registration is open', $this->stored('fb41w.title', 'en'));
        $this->assertSame(
            self::HTML,
            TableRegistry::getTableLocator()->get('CmsWidgets')->get(self::WIDGET)->html_content,
        );
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function signInAs(string $userId): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($userId)]);
    }

    private function stored(string $tokenKey, string $locale): ?string
    {
        $row = ConnectionManager::get('test')->execute(
            'SELECT t.content FROM content_translations t'
            . ' JOIN cms_tokens k ON k.id = t.foreign_key'
            . " WHERE t.model = 'CmsTokens' AND t.field = 'value' AND t.locale = ? AND k.token_key = ?",
            [$locale, $tokenKey],
        )->fetch('assoc');

        return $row === false ? null : (string)$row['content'];
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM content_translations WHERE model = 'CmsTokens' AND foreign_key IN "
            . "(SELECT id FROM cms_tokens WHERE token_key LIKE 'fb41w.%')");
        $conn->execute("DELETE FROM cms_tokens WHERE token_key LIKE 'fb41w.%'");
        $conn->execute('DELETE FROM cms_widgets WHERE id = ' . self::WIDGET);
        $conn->execute('DELETE FROM cms_widget_templates WHERE id = ' . self::TEMPLATE);
        $conn->execute('DELETE FROM cms_widget_types WHERE id = ' . self::TYPE);
        $conn->execute("DELETE FROM users WHERE id IN ('" . self::ADMIN . "', '" . self::MEMBER . "')");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
