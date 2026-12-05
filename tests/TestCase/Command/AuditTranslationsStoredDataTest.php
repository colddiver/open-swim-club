<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Test\TestCase\AppTestCase;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;

/**
 * `audit_translations` checks 4, 5 and 6: what is actually stored in `content_translations`.
 *
 * Rows for a model that translates nothing, for a field no longer declared, in a locale the site
 * is not configured for, and rows whose parent record is gone.
 */
class AuditTranslationsStoredDataTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;

    /** Parent ids no meet has: the Meets rows below are orphans by construction. */
    private const ORPHAN = 99961;
    private const ANOTHER_ORPHAN = 99962;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        foreach (
            [
                ['NoSuchModels', self::ORPHAN, 'name', 'en'],
                ['Meets', self::ORPHAN, 'name', 'en'],
                ['Meets', self::ORPHAN, 'name', 'fr'],
                ['Meets', self::ANOTHER_ORPHAN, 'fb99_retired_field', 'en'],
                ['Meets', self::ANOTHER_ORPHAN, 'description', 'xx'],
            ] as [$model, $key, $field, $locale]
        ) {
            $conn->insert('content_translations', [
                'model' => $model, 'foreign_key' => $key, 'field' => $field, 'locale' => $locale,
                'content' => 'FB99 audit fixture',
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testStoredRowsThatNothingExplainsAreReported(): void
    {
        // Whatever else the test database holds, the audit's count of Meets orphans has to be
        // the physical one.
        $orphans = (int)ConnectionManager::get('test')->execute(
            "SELECT COUNT(*) c FROM content_translations ct LEFT JOIN meets m ON m.id = ct.foreign_key
              WHERE ct.model = 'Meets' AND m.id IS NULL",
        )->fetch('assoc')['c'];
        $this->assertGreaterThanOrEqual(4, $orphans);

        $this->exec('audit_translations');

        $this->assertExitError();
        $this->assertOutputContains('content_translations holds rows for a model that translates nothing');
        $this->assertOutputContains('NoSuchModels.name (1 row(s), locale en)');
        $this->assertOutputContains('content_translations holds rows for a field no longer declared translatable');
        $this->assertOutputContains("Meets.fb99_retired_field locale 'en' (1 row(s))");
        $this->assertOutputContains('content_translations holds an unconfigured locale');
        $this->assertOutputContains("Meets.description locale 'xx' (1 row(s)); configured: en, fr");
        $this->assertOutputContains('Orphaned content_translations rows (parent record gone)');
        $this->assertOutputContains("Meets: {$orphans} row(s)");
    }

    public function testAParentThatExistsIsNoOrphan(): void
    {
        $conn = ConnectionManager::get('test');
        $before = (int)$conn->execute(
            "SELECT COUNT(*) c FROM content_translations ct LEFT JOIN meets m ON m.id = ct.foreign_key
              WHERE ct.model = 'Meets' AND m.id IS NULL",
        )->fetch('assoc')['c'];
        $conn->execute('DELETE FROM content_translations WHERE foreign_key = ?', [self::ANOTHER_ORPHAN]);

        $this->exec('audit_translations');

        $this->assertOutputContains('Meets: ' . ($before - 2) . ' row(s)');
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute(
            'DELETE FROM content_translations WHERE foreign_key IN (?, ?)',
            [self::ORPHAN, self::ANOTHER_ORPHAN],
        );
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
