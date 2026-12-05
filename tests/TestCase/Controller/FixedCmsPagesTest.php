<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Command\InstallFixedPagesCommand;
use App\Controller\PagesController;
use App\Test\TestCase\AppTestCase;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * /about and /contact take their words from a CMS page, so the club can edit them.
 *
 * They used to read a token named `page.about` / `page.contact`. Nothing ever created one, and
 * nothing in the admin said one was wanted, so both pages showed "Content coming soon" from the day
 * they were written and there was nowhere to go and change it.
 */
class FixedCmsPagesTest extends AppTestCase
{
    use IntegrationTestTrait;
    use ConsoleIntegrationTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        ConnectionManager::get('test')
            ->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /**
     * The whole point: write it in the admin, see it on the page.
     */
    #[WithoutErrorHandler]
    public function testTheAboutPageShowsWhatTheClubWrote(): void
    {
        $this->givenPage('about', 'Our Club', '<p>Founded in 1974 beside the old pool.</p>');

        $this->get('/about');
        $this->assertResponseOk();
        $this->assertResponseContains('Founded in 1974 beside the old pool.');
        $this->assertResponseContains('Our Club', 'the page title comes from the same record');
        $this->assertResponseNotContains('Content coming soon');
    }

    /**
     * Contact is a page and a form. The CMS page supplies the words; the form is not content.
     */
    #[WithoutErrorHandler]
    public function testTheContactPageKeepsItsFormBeneathTheWords(): void
    {
        $this->givenPage('contact', 'Reach us', '<p>We answer within a week.</p>');

        $this->get('/contact');
        $this->assertResponseOk();
        $this->assertResponseContains('We answer within a week.');
        $this->assertResponseContains('/contact/submit', 'the message form must still be there');
    }

    /**
     * A page still being written is not half-published to the public.
     */
    #[WithoutErrorHandler]
    public function testADraftIsNotShownToAVisitor(): void
    {
        $this->givenPage('about', 'Our Club', '<p>Half-written.</p>', 'draft');

        $this->get('/about');
        $this->assertResponseOk();
        $this->assertResponseNotContains('Half-written.');
        $this->assertResponseContains('Content coming soon', 'it falls back rather than showing a draft');
    }

    /**
     * One set of words, one address. /content/about would otherwise publish them twice, and for
     * Contact would show the page with its form missing.
     */
    #[WithoutErrorHandler]
    public function testTheContentAddressSendsYouToTheRealPage(): void
    {
        $this->givenPage('about', 'Our Club', '<p>Anything.</p>');

        $this->get('/content/about');
        $this->assertResponseCode(301);
        $this->assertRedirect('/about');
    }

    /**
     * The installer creates what is missing and, above all, never edits what is there: it runs on
     * every production start, and the content is the club's, not the command's.
     */
    public function testTheInstallerCreatesThePagesOnceAndNeverRewritesThem(): void
    {
        $this->exec('install_fixed_pages');
        $this->assertExitSuccess();

        $pages = TableRegistry::getTableLocator()->get('CmsPages');
        $this->assertTrue($pages->exists(['slug' => 'about']));
        $this->assertTrue($pages->exists(['slug' => 'contact']));

        // The club rewrites the page, the way they would in the admin.
        $page = $pages->find('translations')->where(['slug' => 'about'])->firstOrFail();
        $page->set('content', '<p>Our own words.</p>');
        $page->set('status', 'draft');
        $pages->saveOrFail($page);

        // A release ships.
        $this->exec('install_fixed_pages');
        $this->assertExitSuccess();

        $after = $pages->find('translations')->where(['slug' => 'about'])->firstOrFail();
        $this->assertSame('<p>Our own words.</p>', $after->get('content'));
        $this->assertSame('draft', $after->get('status'), 'a deploy must not republish a page taken down');
    }

    /**
     * A route that reads a CMS page must have words to start that page with.
     *
     * The command loops over the controller's list and reaches straight into its own. Both are
     * constants, so nothing at runtime can catch a route added to one and not the other -- this is
     * where it is caught, before the missing key becomes an error on a production deploy.
     */
    public function testEveryCmsBackedRouteHasStartingContent(): void
    {
        foreach (PagesController::CMS_BACKED as $slug) {
            $this->assertArrayHasKey(
                $slug,
                InstallFixedPagesCommand::PAGES,
                "'{$slug}' reads a CMS page but the installer has nothing to create it with",
            );
            foreach (['en', 'fr'] as $locale) {
                $this->assertNotEmpty(InstallFixedPagesCommand::PAGES[$slug][$locale]['title'] ?? '');
                $this->assertNotEmpty(InstallFixedPagesCommand::PAGES[$slug][$locale]['content'] ?? '');
            }
        }
    }

    private function givenPage(string $slug, string $title, string $content, string $status = 'published'): void
    {
        $pages = TableRegistry::getTableLocator()->get('CmsPages');
        $pages->saveOrFail($pages->newEntity([
            'slug' => $slug,
            'status' => $status,
            'title' => $title,
            'content' => $content,
        ], ['accessibleFields' => ['*' => true]]));
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM content_translations WHERE model = 'CmsPages'");
        $conn->execute('DELETE FROM cms_pages');
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
        TableRegistry::getTableLocator()->clear();
    }
}
