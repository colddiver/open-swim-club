<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\EditCode;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * *Edit with AI* beside the code editors (Docs/ai-assistance.md, section 8): where it is offered,
 * what it sends, what it refuses, and that only *Use this change* stores anything.
 */
class AiCodeTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SUPERUSER = '9a1a0000-0000-4000-8000-000000000001';
    private const EXECUTIVE = '9a1a0000-0000-4000-8000-000000000002';
    private const MEMBER = '9a1a0000-0000-4000-8000-000000000003';
    private const ID = 96411;
    private const CODE = "<div class=\"p-3\">\n  <h2>{{aic.title}}</h2>\n</div>";

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $stamps = ['created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00'];
        foreach ([self::SUPERUSER => 1, self::EXECUTIVE => 0, self::MEMBER => 0] as $id => $super) {
            $name = 'aic-' . substr($id, -1);
            $c->insert('users', [
                'id' => $id, 'username' => $name, 'email' => $name . '@example.test', 'password' => 'x',
                'role' => 'user', 'is_superuser' => $super, 'active' => 1, 'first_name' => 'Ai', 'last_name' => 'Coder',
                'info_confirmed_at' => '2026-01-01 00:00:00',
            ] + $stamps);
        }
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        $c->insert('cms_widget_types', ['id' => self::ID, 'slug' => 'aic-custom', 'name' => 'Custom'] + $stamps);
        $c->insert('cms_widget_templates', [
            'id' => self::ID, 'cms_widget_type_id' => self::ID, 'name' => 'Aic template', 'template_html' => self::CODE,
            'is_system' => 0,
        ] + $stamps);
        $c->insert('cms_widgets', [
            'id' => self::ID, 'cms_widget_type_id' => self::ID, 'cms_widget_template_id' => self::ID, 'name' => 'Aic widget',
            'html_content' => self::CODE, 'position' => 'top', 'is_active' => 0, 'sort_order' => 0,
        ] + $stamps);
        $c->insert('cms_theme_blocks', [
            'id' => self::ID, 'block_name' => 'aic_block', 'label' => 'Aic block', 'block_html' => self::CODE,
            'default_html' => '',
        ] + $stamps);
        $c->insert('cms_tokens', ['id' => self::ID, 'token_key' => 'aic.title', 'type' => 'text'] + $stamps);
        $c->insert('cms_tokens', [
            'id' => self::ID + 1, 'token_key' => 'aic.owned', 'type' => 'text', 'owner' => 'widget:1',
        ] + $stamps);
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        $this->enableCsrfToken();
        $this->seatOnCommittee(self::EXECUTIVE);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testEveryCodeEditorOffersItOnceAModelIsConnected(): void
    {
        $this->signIn(self::EXECUTIVE);
        $editors = [
            '/admin/widgets/edit/' . self::ID => 'widget',
            '/admin/widget-templates/edit/' . self::ID => 'widget_template',
            '/admin/settings/edit-theme-block/' . self::ID => 'theme_block',
            '/admin/settings/site-styles' => 'site_styles',
            '/admin/email/templates/add' => 'email_shell',
        ];
        foreach (array_keys($editors) as $url) {
            $this->get($url);
            $this->assertResponseOk();
            $this->assertResponseNotContains('ai-code-panel');
        }
        $this->connect();
        foreach ($editors as $url => $surface) {
            $this->get($url);
            $this->assertResponseOk();
            $this->assertResponseContains('id="ai-code-' . $surface . '"');
            $this->assertResponseContains('/js/ai-code.js');
        }
    }

    #[WithoutErrorHandler]
    public function testAChangeComesBackWithItsWordingAndNothingIsStored(): void
    {
        $this->connect();
        $this->signIn(self::EXECUTIVE);
        $this->answer(
            [['old' => '</h2>', 'new' => "</h2>\n  <a class=\"btn btn-primary\" href=\"/seasons\">{{new.join}}</a>"]],
            [['name' => 'join', 'type' => 'text', 'values' => ['en' => 'Join us', 'fr' => 'Joignez-vous à nous']]],
        );

        $this->ask(['surface' => 'widget', 'record' => self::ID, 'request' => 'Add a Join us button to /seasons']);

        $this->assertResponseOk();
        $answer = $this->json();
        $key = $answer['wording'][0]['key'];
        $this->assertMatchesRegularExpression('/^widget\.' . self::ID . '\.a[0-9a-f]{6}\.1-join$/', $key);
        $this->assertSame(
            str_replace('</h2>', "</h2>\n  <a class=\"btn btn-primary\" href=\"/seasons\">{{{$key}}}</a>", self::CODE),
            $answer['code'],
        );
        $this->assertFalse($answer['cleaned']);
        $this->assertSame('Joignez-vous à nous', $answer['wording'][0]['values']['fr']);
        $sent = FixtureProvider::$received[0]->prompt;
        $this->assertStringContainsString("<code>\n" . self::CODE . "\n</code>", $sent);
        $this->assertStringContainsString('aic.title', $sent);
        $this->assertStringNotContainsString('aic.owned', $sent, 'another block\'s wording');

        $tables = TableRegistry::getTableLocator();
        $this->assertSame(self::CODE, $tables->get('CmsWidgets')->get(self::ID)->html_content);
        $this->assertFalse($tables->get('CmsTokens')->exists(['token_key' => $key]));

        // The preview says it before it is stored, and pressing Use this change stores it.
        $this->post('/admin/block-editor/preview-html', [
            'kind' => 'widget', 'lang' => 'fr', 'html' => $answer['code'], 'wording' => json_encode($answer['wording']),
        ]);
        $this->assertResponseContains('Joignez-vous à nous');
        $this->postJson('wording', ['surface' => 'widget', 'record' => self::ID, 'wording' => $answer['wording']]);
        $this->assertResponseOk();
        $token = $tables->get('CmsTokens')->find('translations')->where(['token_key' => $key])->firstOrFail();
        $this->assertSame('widget:' . self::ID, $token->get('owner'));
        $this->assertSame('Joignez-vous à nous', $token->get('_translations')['fr']->value);

        $this->postJson('wording', ['surface' => 'widget', 'record' => self::ID, 'wording' => $answer['wording']]);
        $this->assertResponseCode(422, 'it is there already');
    }

    #[WithoutErrorHandler]
    public function testWordingIsOnlyEverANewTokenOfTheBlock(): void
    {
        $this->signIn(self::EXECUTIVE);
        foreach (['aic.title', 'widget.1.a123456.1-x', 'widget.' . self::ID . '.a123456.1-x.y', ''] as $key) {
            $this->postJson('wording', [
                'surface' => 'widget', 'record' => self::ID,
                'wording' => [['key' => $key, 'type' => 'text', 'values' => ['en' => 'Taken over', 'fr' => 'Pris']]],
            ]);
            $this->assertResponseCode(422, $key);
        }
        $this->postJson('wording', ['surface' => 'site_styles', 'wording' => [['key' => 'x', 'values' => ['en' => 'x']]]]);
        $this->assertResponseCode(422);
    }

    #[WithoutErrorHandler]
    public function testAnExecutiveIsShownTheCodeAsItWouldBeSaved(): void
    {
        $this->connect();
        $was = self::CODE . "\n<script>count()</script>";
        $edit = [['old' => '"p-3"', 'new' => '"p-5"']];

        $this->answer($edit);
        $this->signIn(self::EXECUTIVE);
        $this->ask(['surface' => 'widget', 'record' => self::ID, 'request' => 'More room', 'code' => $was]);
        $this->assertResponseOk();
        $this->assertTrue($this->json()['cleaned']);
        $this->assertStringNotContainsString('script', $this->json()['code']);
        $this->assertStringContainsString('p-5', $this->json()['code']);

        $this->answer($edit);
        $this->signIn(self::SUPERUSER);
        $this->ask(['surface' => 'widget', 'record' => self::ID, 'request' => 'More room', 'code' => $was]);
        $this->assertFalse($this->json()['cleaned']);
        $this->assertSame(str_replace('p-3', 'p-5', $was), $this->json()['code'], 'a superuser\'s script stays');
    }

    #[WithoutErrorHandler]
    public function testWhatBreaksARuleIsRefusedForASuperuserToo(): void
    {
        $this->connect();
        $this->signIn(self::SUPERUSER);
        $refused = [
            'a script' => ['</h2>', '</h2><script>x()</script>'],
            'a site nobody named' => ['</h2>', '</h2><img src="https://tracker.example/a.gif" alt="">'],
            'left open' => ['</h2>', '</h2><div>'],
            'no such token' => ['</h2>', '</h2>{{no.such}}'],
            'wording not given' => ['</h2>', '</h2>{{new.lost}}'],
            'not there' => ['<h3>', '<h4>'],
            'there twice' => ['div', 'section'],
        ];
        foreach ($refused as $why => [$old, $new]) {
            Cache::clear('rate_limit');
            $this->answer([['old' => $old, 'new' => $new]]);
            $this->ask(['surface' => 'widget', 'record' => self::ID, 'request' => 'Do it']);
            $this->assertResponseCode(422, $why);
            $this->assertArrayNotHasKey('code', $this->json(), $why);
        }
        $this->answer(
            [['old' => '</h2>', 'new' => '</h2>{{new.a}}']],
            [['name' => 'a', 'type' => 'text', 'values' => ['en' => '<img src=x onerror=alert(1)>', 'fr' => 'x']]],
        );
        $this->ask(['surface' => 'widget', 'record' => self::ID, 'request' => 'Do it']);
        $this->assertResponseCode(422, 'a handler in the wording');
    }

    #[WithoutErrorHandler]
    public function testAnEmailKeepsItsBodyAndStylesComeBackFilledIn(): void
    {
        $this->connect();
        $this->signIn(self::EXECUTIVE);
        $this->answer([['old' => '', 'new' => '<table><tr><td>Riverbend</td></tr></table>']], null);
        $this->ask(['surface' => 'email_shell', 'request' => 'Start again', 'code' => '<p>{{body}}</p>']);
        $this->assertResponseCode(422);
        $this->assertStringContainsString('cannot do without', $this->json()['error']);

        $this->answer([['old' => '', 'new' => 'body { background: {{color.aic}}; }']], null);
        $this->ask(['surface' => 'site_styles', 'request' => 'x', 'code' => 'a { color: {{color.aic}}; }']);
        $this->assertResponseOk();
        $this->assertSame('body { background: {{color.aic}}; }', $this->json()['styles'], 'no such colour is stored');
        $this->assertStringContainsString('<background>', FixtureProvider::$received[1]->prompt);

        $this->answer([['old' => 'red; }', 'new' => 'red;']], null);
        $this->ask(['surface' => 'site_styles', 'request' => 'x', 'code' => 'a { color: red; }']);
        $this->assertResponseCode(422, 'a brace left open');
    }

    #[WithoutErrorHandler]
    public function testNoChangeSaysWhyAndNothingAskedIsNotSent(): void
    {
        $this->connect();
        $this->signIn(self::EXECUTIVE);
        $this->ask(['surface' => 'widget', 'record' => self::ID, 'request' => ' ']);
        $this->assertResponseCode(422);
        $this->ask(['surface' => 'widget', 'record' => 999999, 'request' => 'x']);
        $this->assertResponseCode(422);
        $this->assertSame([], FixtureProvider::$received);

        $this->answer([], summary: 'The menu is changed in Admin > Content > Menu.');
        $this->ask(['surface' => 'widget', 'record' => self::ID, 'request' => 'Change the menu']);
        $this->assertResponseOk();
        $this->assertFalse($this->json()['changed']);
        $this->assertStringContainsString('Menu', $this->json()['summary']);
    }

    #[WithoutErrorHandler]
    public function testAMemberCannotCallIt(): void
    {
        $this->connect();
        $this->signIn(self::MEMBER);
        $this->ask(['surface' => 'widget', 'record' => self::ID, 'request' => 'x']);
        $this->assertResponseCode(302);
        $this->postJson('wording', ['surface' => 'widget', 'record' => self::ID, 'wording' => []]);
        $this->assertResponseCode(302);
        $this->assertSame([], FixtureProvider::$received);
    }

    /** Its form was inside the editor's, where the browser drops it: Delete saved the template instead. */
    #[WithoutErrorHandler]
    public function testDeletingATemplateHasAFormOfItsOwn(): void
    {
        $this->signIn(self::SUPERUSER);
        $this->get('/admin/widget-templates/edit/' . self::ID);
        $this->assertResponseOk();
        $html = (string)$this->_response->getBody();
        $open = 0;
        preg_match_all('/<(\/?)form\b/', $html, $tags);
        foreach ($tags[1] as $slash) {
            $open += $slash === '' ? 1 : -1;
            $this->assertLessThanOrEqual(1, $open, 'a form inside a form');
        }
        $this->assertMatchesRegularExpression('~<form[^>]*action="/admin/widgets/templates/delete/' . self::ID . '"~', $html);
    }

    private function connect(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'ai_connection_1_type', 'setting_value' => 'fixture']);
        $c->insert('site_settings', ['setting_key' => 'ai_connection_1_model', 'setting_value' => 'fixture-model']);
        $c->insert('site_settings', ['setting_key' => 'ai_category_drafting', 'setting_value' => '{"connection":1}']);
    }

    /**
     * @param list<array{old: string, new: string}> $edits
     * @param list<array<string, mixed>>|null $wording Null for an editor that takes none.
     */
    private function answer(array $edits, ?array $wording = [], string $summary = 'Done.'): void
    {
        $answer = compact('edits', 'summary') + ($wording !== null ? compact('wording') : []);
        FixtureProvider::queue(EditCode::TASK, (string)json_encode($answer));
    }

    /** @param array<string, mixed> $body */
    private function ask(array $body): void
    {
        $this->postJson('code', $body + ['code' => self::CODE]);
    }

    /** @param array<string, mixed> $body */
    private function postJson(string $action, array $body): void
    {
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $this->post('/admin/ai-drafts/' . $action, $body);
    }

    /** @return array<string, mixed> */
    private function json(): array
    {
        return (array)json_decode((string)$this->_response->getBody(), true);
    }

    private function signIn(string $id): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($id)]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $people = [self::SUPERUSER, self::EXECUTIVE, self::MEMBER];
        $c->deleteQuery('ai_runs')->where(['user_id IN' => $people])->execute();
        foreach (['cms_widgets', 'cms_widget_templates', 'cms_theme_blocks', 'cms_widget_types'] as $table) {
            $c->deleteQuery($table)->where(['id' => self::ID])->execute();
        }
        $tokens = TableRegistry::getTableLocator()->get('CmsTokens');
        $ids = $tokens->find()->select(['id'])->where(['OR' => [
            ['token_key LIKE' => 'aic.%'], ['token_key LIKE' => 'widget.' . self::ID . '.%'],
        ]])->all()->extract('id')->toList();
        if ($ids !== []) {
            $c->deleteQuery('content_translations')->where(['model' => 'CmsTokens', 'foreign_key IN' => $ids])->execute();
            $c->deleteQuery('cms_tokens')->where(['id IN' => $ids])->execute();
        }
        $c->deleteQuery('site_settings')->where(['OR' => [['setting_key LIKE' => 'ai\_%'], ['setting_key' => 'locales']]])->execute();
        $c->deleteQuery('users')->where(['id IN' => $people])->execute();
    }
}
