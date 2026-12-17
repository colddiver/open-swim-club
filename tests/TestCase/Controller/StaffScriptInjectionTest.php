<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * What an executive writes cannot run as script for a superuser, a member or a visitor
 * (December 2026 review, SEC-26 to SEC-29).
 */
class StaffScriptInjectionTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const BLOCK = 98501;
    private const ADMIN = '9c985000-0000-4000-8000-000000000001';
    private const EXEC = '9c985000-0000-4000-8000-000000000002';
    private const BAD = '<p><b>Easy</b></p><img src="/a.png" onerror="alert(98501)"><script>alert(98501)</script>';
    private const ENCODED = '<p><b>Easy</b></p>&lt;img src=x onerror=alert(98501)&gt;';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        foreach ([self::ADMIN => 1, self::EXEC => 0] as $id => $super) {
            $c->insert('users', [
                'id' => $id, 'username' => 'staffinject-' . $super, 'email' => "staffinject-$super@example.test",
                'password' => 'x', 'role' => 'user', 'is_superuser' => $super, 'active' => 1,
                'first_name' => 'Sam', 'last_name' => 'Tester', 'date_of_birth' => '1990-01-01',
                'secret' => 'JBSWY3DPEHPK3PXP', 'secret_verified' => 1, 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('seasons', [
            'id' => self::BLOCK,
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d', strtotime('+300 days')),
        ]);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('club_executives', [
            'user_id' => self::EXEC, 'season_id' => self::BLOCK, 'club_executive_role_id' => 1,
        ]);
        $c->insert('cms_theme_blocks', ['id' => self::BLOCK, 'block_name' => 'site_footer', 'block_html' => '<p>Old</p>']);
        $c->insert('cms_widget_types', ['id' => self::BLOCK, 'name' => 'Custom', 'slug' => 'custom-98501']);
        $c->insert('cms_widgets', [
            'id' => self::BLOCK, 'name' => 'W', 'cms_widget_type_id' => self::BLOCK, 'cms_widget_template_id' => self::BLOCK,
            'html_content' => '<p>Old</p>', 'is_active' => 1, 'position' => 'top',
        ]);
        $c->insert('cms_widget_templates', [
            'id' => self::BLOCK, 'cms_widget_type_id' => self::BLOCK, 'name' => 'T', 'template_html' => '<p>Old</p>',
        ]);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        $this->enableCsrfToken();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function codeEditors(): array
    {
        return [
            'a theme block' => ['/admin/settings/edit-theme-block/', 'CmsThemeBlocks', 'block_html'],
            'a widget' => ['/admin/widgets/edit/', 'CmsWidgets', 'html_content'],
            'a widget template' => ['/admin/widget-templates/edit/', 'CmsWidgetTemplates', 'template_html'],
        ];
    }

    /** SEC-26 */
    #[WithoutErrorHandler]
    #[DataProvider('codeEditors')]
    public function testAnExecutivesCodeIsCleaned(string $url, string $model, string $field): void
    {
        $this->signInAs(self::EXEC);

        $this->post($url . self::BLOCK, [$field => self::BAD, 'name' => 'T']);

        $this->assertRedirect();
        $stored = (string)TableRegistry::getTableLocator()->get($model)->get(self::BLOCK)->get($field);
        $this->assertStringContainsString('<b>Easy</b>', $stored);
        $this->assertStringNotContainsString('alert', $stored);
        $this->assertSession('flash/warning', 'Flash.flash.0.element', 'the executive is told something was removed');
    }

    #[WithoutErrorHandler]
    #[DataProvider('codeEditors')]
    public function testASuperusersCodeIsKeptAsTyped(string $url, string $model, string $field): void
    {
        $this->signInAs(self::ADMIN);

        $this->post($url . self::BLOCK, [$field => self::BAD, 'name' => 'T']);

        $this->assertSame(self::BAD, TableRegistry::getTableLocator()->get($model)->get(self::BLOCK)->get($field));
    }

    /** Opening a superuser's block and pressing Save does not take the superuser's code out of it. */
    #[WithoutErrorHandler]
    #[DataProvider('codeEditors')]
    public function testSavingUnchangedLeavesASuperusersCodeAlone(string $url, string $model, string $field): void
    {
        $table = TableRegistry::getTableLocator()->get($model);
        $table->updateAll([$field => "<p>a</p>\n" . self::BAD], ['id' => self::BLOCK]);
        $this->signInAs(self::EXEC);

        $this->post($url . self::BLOCK, [$field => "<p>a</p>\r\n" . self::BAD, 'name' => 'T']);

        $this->assertStringContainsString(self::BAD, (string)$table->get(self::BLOCK)->get($field));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function tokens(): array
    {
        return [
            'in the text' => ['<p>{{t.x}}</p>', '<img src=x onerror=alert(98501)>'],
            'in an attribute' => ['<img src="/a.png" alt="{{t.x}}">', '" onerror=alert(98501) x="'],
            'as an address' => ['<a href="{{t.x}}">Go</a>', 'javascript:alert(98501)'],
        ];
    }

    /** SEC-26: the wording goes into the same HTML, and any executive can change it. */
    #[WithoutErrorHandler]
    #[DataProvider('tokens')]
    public function testWordingCannotCarryScriptIntoABlockOrAWidget(string $html, string $value): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('cms_tokens', ['id' => self::BLOCK, 'token_key' => 't.x', 'type' => 'text']);
        $this->translation('CmsTokens', 'value', $value);
        $c->update('cms_theme_blocks', ['block_html' => '<div>F</div>' . $html], ['id' => self::BLOCK]);
        $c->update('cms_widgets', ['html_content' => '<div>W</div>' . $html], ['id' => self::BLOCK]);

        $this->get('/');

        $this->assertResponseOk();
        $this->assertResponseContains('<div>F</div>');
        $this->assertResponseContains('<div>W</div>');
        $this->assertResponseNotRegExp('/<img src=x onerror|alt="" onerror|href="javascript:/');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function richPages(): array
    {
        $screens = [
            'news' => ['/news/view/', 'ClubNewsArticles', 'message'],
            'a club event' => ['/events/view/', 'ClubEvents', 'description'],
            'a club event, admin' => ['/admin/club/events/view/', 'ClubEvents', 'description'],
            'the coaches page' => ['/coaches', 'ClubCoaches', 'biography'],
            'a bylaw' => ['/admin/club/bylaw-docs/view/', 'ClubBylawDocs', 'body'],
            'a waiver' => ['/admin/club/liability-waivers/view/', 'ClubLiabilityWaivers', 'waiver_body'],
            'a policy' => ['/admin/club/privacy-policies/view/', 'ClubPrivacyPolicies', 'description'],
            'a CMS page' => ['/content/p98501', 'CmsPages', 'content'],
        ];
        $out = [];
        foreach ($screens as $name => $screen) {
            $out[$name . ', stored before'] = [...$screen, self::BAD];
            $out[$name . ', written as text'] = [...$screen, self::ENCODED];
        }

        return $out;
    }

    /** SEC-27: rows stored before the cleaning, and text that only becomes a tag once decoded. */
    #[WithoutErrorHandler]
    #[DataProvider('richPages')]
    public function testStoredTextCannotRunScript(string $url, string $model, string $field, string $text): void
    {
        $this->records();
        $this->translation($model, $field, $text);
        $this->signInAs(self::ADMIN);

        $this->get(str_ends_with($url, '/') ? $url . self::BLOCK : $url);

        $this->assertResponseOk();
        $this->assertResponseContains('<b>Easy</b>');
        $this->assertResponseNotRegExp('/<img[^>]*onerror="?alert|<script>alert/');
    }

    /** SEC-28: a name in the question asked before a delete. */
    #[WithoutErrorHandler]
    public function testAMenusNameIsTextInTheQuestion(): void
    {
        ConnectionManager::get('test')->insert('cms_menus', [
            'id' => self::BLOCK, 'label' => '"><img src=x onerror=alert(98501)>', 'handle' => 'm98501',
        ]);
        $this->signInAs(self::ADMIN);

        $this->get('/admin/cms/menus');

        $this->assertResponseOk();
        $this->assertResponseContains('&lt;img src=x onerror=');
        $this->assertResponseNotContains('"><img src=x onerror=');
    }

    /** The whole of the templates, so the next link written is held to it too. */
    public function testNoLinkSwitchesTheEscapingOffAltogether(): void
    {
        $found = [];
        foreach ([ROOT . '/templates', ROOT . '/plugins', ROOT . '/src/View'] as $dir) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (!preg_match('/\.(php|twig)$/', (string)$file) || str_contains((string)$file, '/tests/')) {
                    continue;
                }
                $code = (string)file_get_contents((string)$file);
                preg_match_all('/(?:Html->link|Form->postLink)\s*(\((?:[^()\']++|\'(?:[^\'\\\\]|\\\\.)*+\'|(?1))*+\))/s', $code, $calls, PREG_OFFSET_CAPTURE);
                foreach ($calls[1] as [$call, $at]) {
                    if (preg_match('/\'escape\'\s*=>\s*false/', $call)) {
                        $found[] = substr((string)$file, strlen(ROOT) + 1) . ':' . (substr_count(substr($code, 0, $at), "\n") + 1);
                    }
                }
            }
        }

        $this->assertSame([], $found, "Use 'escapeTitle' => false: 'escape' leaves the URL, title and question raw.");
    }

    /** SEC-28: an address that is a script, stored before it was refused. */
    #[WithoutErrorHandler]
    public function testAStoredScriptAddressIsNotALink(): void
    {
        $this->records();
        $this->translation('ClubEvents', 'url', 'javascript:alert(98501)');
        $this->signInAs(self::ADMIN);

        foreach (['/events/view/', '/admin/club/events/view/'] as $url) {
            $this->get($url . self::BLOCK);
            $this->assertResponseOk();
            $this->assertResponseNotContains('href="javascript:');
        }
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function addresses(): array
    {
        return [
            'a club event' => ['ClubEvents', ['url' => 'javascript:alert(1)']],
            'a club event, translated' => ['ClubEvents', ['_translations' => ['en' => ['url' => " java\tscript:alert(1)"]]]],
            'a meet' => ['Meets', ['_translations' => ['en' => ['url' => 'data:text/html,x']]]],
            'a place' => ['Places', ['_translations' => ['en' => ['url' => 'javascript:alert(1)']]]],
            'a menu item' => ['CmsMenuItems', ['url' => 'javascript:alert(1)']],
        ];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('addresses')]
    public function testAScriptAddressIsRefused(string $model, array $data): void
    {
        $table = TableRegistry::getTableLocator()->get($model);
        $entity = $table->patchEntity($table->newEmptyEntity(), $data, ['validate' => false]);
        $table->checkRules($entity);
        $this->assertNotEmpty($entity->getError('url'), 'refused');

        array_walk_recursive($data, function (&$value): void {
            $value = 'https://example.test/a?b=1#c';
        });
        $good = $table->patchEntity($table->newEmptyEntity(), $data, ['validate' => false]);
        $table->checkRules($good);
        $this->assertEmpty($good->getError('url'), 'a web address is accepted');
    }

    private function signInAs(string $id): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($id)]);
    }

    private function records(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $now = ['created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00'];
        $c->insert('club_news_articles', ['id' => self::BLOCK, 'season_id' => self::BLOCK] + $now);
        $c->insert('club_event_types', ['id' => self::BLOCK, 'icon' => 'bi-star']);
        $c->insert('club_events', [
            'id' => self::BLOCK, 'season_id' => self::BLOCK, 'club_event_type_id' => self::BLOCK,
            'date' => date('Y-m-d', strtotime('+3 days')), 'start_time' => '18:00:00', 'end_time' => '19:00:00',
        ]);
        $c->insert('club_coaches', ['id' => self::BLOCK, 'user_id' => self::ADMIN, 'season_id' => self::BLOCK]);
        $c->insert('club_bylaw_docs', ['id' => self::BLOCK] + $now);
        $c->insert('club_liability_waivers', ['id' => self::BLOCK] + $now);
        $c->insert('club_privacy_policies', ['id' => self::BLOCK] + $now);
        $c->insert('cms_pages', ['id' => self::BLOCK, 'slug' => 'p98501', 'status' => 'published'] + $now);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    private function translation(string $model, string $field, string $content): void
    {
        ConnectionManager::get('test')->insert('content_translations', [
            'model' => $model, 'foreign_key' => self::BLOCK, 'field' => $field, 'locale' => 'en', 'content' => $content,
        ]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (
            [
                'cms_theme_blocks', 'cms_widgets', 'cms_widget_types', 'cms_widget_templates', 'cms_tokens', 'cms_menus',
                'cms_pages', 'club_news_articles', 'club_events', 'club_event_types', 'club_coaches', 'club_bylaw_docs',
                'club_liability_waivers', 'club_privacy_policies', 'seasons',
            ] as $table
        ) {
            $c->delete($table, ['id' => self::BLOCK]);
        }
        $c->delete('club_executives', ['season_id' => self::BLOCK]);
        $c->delete('content_translations', ['foreign_key' => self::BLOCK]);
        $c->deleteQuery('users')->where(['id IN' => [self::ADMIN, self::EXEC]])->execute();
        $c->delete('site_settings', ['setting_key' => 'locales']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
