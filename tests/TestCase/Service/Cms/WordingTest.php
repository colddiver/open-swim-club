<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Cms;

use App\Mailer\BroadcastMailer;
use App\Model\Entity\EmailTemplate;
use App\Service\Cms\MenuTree;
use App\Service\Cms\SiteLayout;
use App\Service\Cms\SiteTokens;
use App\Service\Cms\StyleTokens;
use App\Service\Cms\Wording;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\I18n;
use Cake\ORM\Entity;
use Cake\ORM\TableRegistry;

/**
 * What stands in for a missing language is the club's main one, which need not be English.
 */
class WordingTest extends AppTestCase
{
    private const KEY = 'wording.test';
    private const COLOUR = 'wording.colour';
    private const MENU = 97041;

    private string $localeBefore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->localeBefore = I18n::getLocale();
        $this->wipe();
        $this->languages('["fr","en"]');
        $this->token(self::KEY, ['fr' => 'Bonjour']);
        $this->token(self::COLOUR, ['en' => '#123456']);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        I18n::setLocale($this->localeBefore);
        parent::tearDown();
    }

    public function testTheMainLanguageStandsIn(): void
    {
        $this->assertSame(['fr', 'en'], Wording::languages());
        $english = new Wording('en');
        $this->assertSame('Bonjour', $english->among(['en' => ' ', 'fr' => 'Bonjour']));
        $this->assertSame('Hello', $english->among(['en' => 'Hello', 'fr' => 'Bonjour']));
        $this->assertSame('Hola', $english->among(['es' => 'Hola']), 'better than nothing');
        $this->assertSame('', $english->among([]));
    }

    public function testTokensOnTheSiteInItsStylesAndInEmails(): void
    {
        $this->assertSame('Bonjour', (new SiteTokens())->map('en')[self::KEY]);
        $this->assertSame('#123456', (new SiteTokens())->map('fr')[self::COLOUR]);
        $strings = (new SiteLayout('en', ['fr', 'en']))->strings();
        $this->assertSame('Bonjour', $strings['en'][self::KEY]);
        $this->assertSame('#123456', $strings['fr'][self::COLOUR]);
        $this->assertSame('a{color:#123456}', (new StyleTokens())->resolve('a{color:{{' . self::COLOUR . '}}}'));
        $this->assertSame('Bonjour', (new BroadcastMailer())->resolveText('{{' . self::KEY . '}}', [], 'en'));
    }

    public function testAnEmailWrittenInFrenchOnly(): void
    {
        $template = new EmailTemplate([
            '_translations' => ['fr' => new Entity(['subject' => 'Bienvenue', 'default_body' => '<p>Salut</p>'])],
        ]);

        $this->assertSame('Bienvenue', $template->subjectForLocale('en'));
        $this->assertSame('<p>Salut</p>', $template->defaultBodyForLocale('en'));
    }

    public function testAMenuLabelInFrenchOnly(): void
    {
        $menus = TableRegistry::getTableLocator()->get('CmsMenus');
        $menus->insertQuery()->insert(['id', 'handle'])
            ->values(['id' => self::MENU, 'handle' => 'wording-test'])->execute();
        $items = TableRegistry::getTableLocator()->get('CmsMenuItems');
        $item = $items->newEntity(['cms_menu_id' => self::MENU, 'link_type' => 'url', 'url' => '/x', 'is_visible' => true]);
        $item->translation('fr')->set('label', 'Horaire');
        $item->setDirty('_translations', true);
        $items->saveOrFail($item, ['checkRules' => false]);

        I18n::setLocale('en');

        $this->assertSame('Horaire', (new MenuTree())->items('wording-test')[0]->get('label'));
    }

    private function languages(string $json): void
    {
        $settings = TableRegistry::getTableLocator()->get('SiteSettings');
        $settings->deleteAll(['setting_key' => 'locales']);
        ConnectionManager::get('test')->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => $json]);
        $settings->remember();
    }

    /** @param array<string, string> $values */
    private function token(string $key, array $values): void
    {
        $table = TableRegistry::getTableLocator()->get('CmsTokens');
        $token = $table->newEntity(['token_key' => $key, 'type' => 'text']);
        foreach ($values as $locale => $value) {
            $token->translation($locale)->set('value', $value);
        }
        $token->setDirty('_translations', true);
        $table->saveOrFail($token);
    }

    private function wipe(): void
    {
        $locator = TableRegistry::getTableLocator();
        $tokens = $locator->get('CmsTokens');
        $tokens->deleteMany($tokens->find()->where(['token_key IN' => [self::KEY, self::COLOUR]])->all());
        $items = $locator->get('CmsMenuItems');
        $items->deleteMany($items->find()->where(['cms_menu_id' => self::MENU])->all());
        $locator->get('CmsMenus')->deleteAll(['id' => self::MENU]);
        $locator->get('SiteSettings')->deleteAll(['setting_key' => 'locales']);
        $locator->get('SiteSettings')->remember();
    }
}
