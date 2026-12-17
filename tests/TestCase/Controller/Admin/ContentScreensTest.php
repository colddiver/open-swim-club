<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Model\Entity\CmsToken;
use App\Service\Cms\TokenUsages;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Controller\Admin\Season\SeasonChecksFixtureTrait;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Event\EventManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The screens the club's wording is kept in.
 */
class ContentScreensTest extends AppTestCase
{
    use IntegrationTestTrait;
    use SeasonChecksFixtureTrait;

    private const ID = 97061;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSeasons();
        $this->wipeContent();
        $c = ConnectionManager::get('test');
        $c->insert('cms_widget_types', ['id' => self::ID, 'name' => 'Content test', 'slug' => 'carousel']);
        $c->insert('cms_widget_templates', [
            'id' => self::ID, 'cms_widget_type_id' => self::ID, 'name' => 'Content test',
            'template_html' => '<p>{{ctest.template}}</p>', 'is_system' => 0,
        ]);
        $c->insert('cms_widgets', [
            'id' => self::ID, 'name' => 'Content test', 'cms_widget_type_id' => self::ID,
            'cms_widget_template_id' => self::ID, 'html_content' => '<p>{{ ctest.widget }}</p>',
            'is_active' => 0, 'sort_order' => 0, 'position' => 'top',
        ]);
        $this->as(self::SUPER);
    }

    protected function tearDown(): void
    {
        $this->wipeContent();
        $this->wipeSeasons();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheCoachesAndTheRecordsHaveOneAddress(): void
    {
        $this->get('/pages/coaches');
        $this->assertRedirectContains('/coaches');
        $this->as(self::SUPER);
        $this->get('/pages/club_records');
        $this->assertRedirectContains('/club-records');
        $this->as(self::SUPER);
        $this->get('/club-records');
        $this->assertResponseOk();
    }

    /** The old About and Contact wording: saved, and back on the page it was saved from. */
    #[WithoutErrorHandler]
    public function testPageContentIsSaved(): void
    {
        $this->get('/admin/pages');
        $this->assertResponseOk();
        $this->assertSame(1, preg_match('/<form[^>]*action="([^"]+)"[^>]*>(?=.*?page\[about_en\])/s', (string)$this->_response->getBody(), $m));
        $this->assertSame('/admin/pages', parse_url($m[1], PHP_URL_PATH));

        $this->as(self::SUPER);
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->post('/admin/pages', ['page' => [
            'about_en' => '<p>Since 1974</p>', 'about_fr' => '', 'contact_en' => '', 'contact_fr' => '',
        ]]);

        $this->assertRedirect('/admin/pages');
        $this->assertSame(['en' => '<p>Since 1974</p>'], $this->wordsOf('page.about'));
    }

    /** A value of two lines, or with a quote, used to end the string it was written into. */
    #[WithoutErrorHandler]
    public function testTheWidgetEditorsScriptTakesAnyWording(): void
    {
        $this->token('ctest.widget', "First line\nIt's \"second\" </script>");

        $this->get('/admin/widgets/edit/' . self::ID);

        $this->assertResponseOk();
        $this->assertSame(1, preg_match('/var tokenSuggestions = \[(.*?)\n\s*\];/s', (string)$this->_response->getBody(), $m));
        $said = [];
        foreach (array_filter(array_map(trim(...), explode("\n", $m[1]))) as $line) {
            $one = json_decode(rtrim($line, ','), true);
            $this->assertIsArray($one, $line);
            $said[$one['label']] = $one['documentation'];
        }
        $this->assertSame("First line\nIt's \"second\" </script>", $said['{{ctest.widget}}']);
    }

    public function testAnythingThatFillsATokenInUsesIt(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('email_templates', [
            'id' => self::ID, 'slug' => 'ctest', 'name' => 'Content test', 'body_html' => '{{ctest.shell}}{{body}}',
            'subject' => 'x', 'default_body' => '',
        ]);
        $c->insert('content_translations', [
            'model' => 'EmailTemplates', 'foreign_key' => self::ID, 'field' => 'default_body', 'locale' => 'fr',
            'content' => '<p>{{ctest.french}}</p>',
        ]);
        $this->token('ctest.outer', 'Season {{ctest.inner}} and {{ctest.outer}}');

        $usages = new TokenUsages();
        $this->assertSame(
            [
                'ctest.widget' => 1, 'ctest.template' => 1, 'ctest.shell' => 1, 'ctest.french' => 1,
                'ctest.inner' => 1, 'ctest.outer' => 0, 'ctest.nowhere' => 0,
            ],
            $usages->counts([
                'ctest.widget', 'ctest.template', 'ctest.shell', 'ctest.french', 'ctest.inner', 'ctest.outer', 'ctest.nowhere',
            ]),
        );
        $this->assertTrue($usages->usedOutside('ctest.french', 'widget:' . self::ID));
        $this->assertFalse($usages->usedOutside('ctest.widget', 'widget:' . self::ID));
    }

    #[WithoutErrorHandler]
    public function testAUsedTokenIsNotDeletedAndItsPlacesAreListed(): void
    {
        $token = $this->token('ctest.template', 'Words');
        $this->enableCsrfToken();
        $this->post('/admin/tokens/delete/' . $token->id);
        $this->assertSame(['en' => 'Words'], $this->wordsOf('ctest.template'));

        $this->as(self::SUPER);
        $this->get('/admin/tokens/usages/' . $token->id);
        $this->assertResponseOk();
        $this->assertResponseContains('/admin/widgets/templates/edit/' . self::ID);
    }

    /** When one wording cannot be stored, what it was to replace is still there. */
    #[WithoutErrorHandler]
    public function testAFailedSaveInTheVisualEditorLosesNothing(): void
    {
        $slide = fn(string $uid, string $says): array => ['items' => [[
            'uid' => $uid, 'type' => 'slide',
            'fields' => ['image' => 'ctest-photo', 'heading' => ['values' => ['en' => $says]]],
            'children' => [],
        ]], 'settings' => [], 'meta' => []];
        $save = function (array $state): void {
            $this->as(self::SUPER);
            $this->enableCsrfToken();
            $this->enableSecurityToken();
            $this->post('/admin/block-editor/widget/' . self::ID, [
                'name' => 'Content test', 'position' => 'top', 'state' => json_encode($state),
            ]);
        };
        $save($slide('ctest1', 'Kept'));
        $kept = 'widget.' . self::ID . '.ctest1.heading';
        $this->assertSame(['en' => 'Kept'], $this->wordsOf($kept));
        $before = $this->value('SELECT html_content FROM cms_widgets WHERE id = ' . self::ID);

        $refuse = function (EventInterface $event, EntityInterface $entity): void {
            if ($entity instanceof CmsToken && str_contains((string)$entity->get('token_key'), 'ctest2')) {
                $entity->setError('value', 'Not this one');
            }
        };
        EventManager::instance()->on('Model.afterMarshal', $refuse);
        try {
            $save($slide('ctest2', 'Lost'));
        } finally {
            EventManager::instance()->off('Model.afterMarshal', $refuse);
        }

        $this->assertResponseOk();
        $this->assertResponseContains('ctest2.heading');
        $this->assertSame(['en' => 'Kept'], $this->wordsOf($kept));
        $this->assertSame($before, $this->value('SELECT html_content FROM cms_widgets WHERE id = ' . self::ID));
    }

    private function token(string $key, string $says): CmsToken
    {
        $table = TableRegistry::getTableLocator()->get('CmsTokens');
        /** @var \App\Model\Entity\CmsToken $token */
        $token = $table->newEntity(['token_key' => $key, 'type' => 'text']);
        $token->translation('en')->set('value', $says);
        $token->setDirty('_translations', true);
        $table->saveOrFail($token);

        return $token;
    }

    /** @return array<string, string> by language */
    private function wordsOf(string $key): array
    {
        $token = TableRegistry::getTableLocator()->get('CmsTokens')->find('translations')
            ->where(['token_key' => $key])->first();

        return array_map(
            fn(EntityInterface $said): string => (string)$said->get('value'),
            (array)$token?->get('_translations'),
        );
    }

    private function wipeContent(): void
    {
        $tokens = TableRegistry::getTableLocator()->get('CmsTokens');
        $tokens->deleteMany($tokens->find()->where(['OR' => [
            'token_key LIKE' => 'ctest.%', 'owner' => 'widget:' . self::ID, 'token_key IN' => ['page.about', 'page.contact'],
        ]])->all());
        $c = ConnectionManager::get('test');
        $c->delete('cms_widgets', ['id' => self::ID]);
        $c->delete('cms_widget_templates', ['id' => self::ID]);
        $c->delete('cms_widget_types', ['id' => self::ID]);
        $c->delete('email_templates', ['id' => self::ID]);
        $c->delete('content_translations', ['foreign_key' => self::ID]);
    }
}
