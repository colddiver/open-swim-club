<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Test\TestCase\AppTestCase;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;

/**
 * The one-off sweep of stored rich text: it reports without --apply and cleans with it.
 */
class SweepHtmlContentCommandTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;

    private const ID = 99811;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        ConnectionManager::get('test')->insert('content_translations', [
            'id' => self::ID, 'locale' => 'en', 'model' => 'CmsPages', 'foreign_key' => 99811,
            'field' => 'content', 'content' => '<p>Practice is on</p><script>alert(1)</script>',
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testItOnlyReportsWithoutApply(): void
    {
        $this->exec('sweep_html_content');

        $this->assertExitSuccess();
        $this->assertOutputContains('CmsPages.content #' . self::ID);
        $this->assertStringContainsString('<script>', $this->content());
    }

    public function testApplyWritesTheCleanedValue(): void
    {
        $this->exec('sweep_html_content --apply');

        $this->assertExitSuccess();
        $this->assertSame('<p>Practice is on</p>', $this->content());
    }

    private function content(): string
    {
        return (string)ConnectionManager::get('test')
            ->execute('SELECT content FROM content_translations WHERE id = ?', [self::ID])
            ->fetch('assoc')['content'];
    }

    private function wipe(): void
    {
        ConnectionManager::get('test')->execute('DELETE FROM content_translations WHERE id = ?', [self::ID]);
    }
}
