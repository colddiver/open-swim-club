<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Lib\FolderTree;
use App\Service\SiteResetService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use ReflectionMethod;

/**
 * What the reset would drop, and how it empties a folder. Nothing here drops a table.
 */
class SiteResetServiceTest extends AppTestCase
{
    public function testItWouldDropEveryBaseTableAndNoView(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DROP VIEW IF EXISTS v9981_reset_probe');
        $conn->execute('CREATE VIEW v9981_reset_probe AS SELECT 1 AS one');
        try {
            $expected = array_column($conn->execute(
                "SELECT TABLE_NAME AS t FROM information_schema.TABLES
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'",
            )->fetchAll('assoc'), 't');

            $tables = (new ReflectionMethod(SiteResetService::class, 'baseTables'))
                ->invoke(new SiteResetService());
        } finally {
            $conn->execute('DROP VIEW IF EXISTS v9981_reset_probe');
        }

        sort($expected);
        sort($tables);
        $this->assertSame($expected, $tables);
        $this->assertContains('users', $tables);
        $this->assertNotContains('v9981_reset_probe', $tables);
    }

    /** A folder kept on another disk is linked to. The link goes; what it leads to is not the site's to empty. */
    public function testAFolderIsEmptiedWithoutFollowingALink(): void
    {
        $root = TMP . 'reset-99702-' . bin2hex(random_bytes(4));
        mkdir($root . '/uploads/photos/2026', 0777, true);
        mkdir($root . '/elsewhere');
        touch($root . '/uploads/photos/2026/a.jpg');
        touch($root . '/uploads/.gitkeep');
        touch($root . '/elsewhere/kept.txt');
        symlink($root . '/elsewhere', $root . '/uploads/photos/linked');
        symlink($root . '/elsewhere', $root . '/uploads/also-linked');

        $removed = (new ReflectionMethod(SiteResetService::class, 'purgeChildren'))
            ->invoke(new SiteResetService(), $root . '/uploads', ['.gitkeep']);

        $left = array_values(array_diff(scandir($root . '/uploads') ?: [], ['.', '..']));
        $kept = is_file($root . '/elsewhere/kept.txt');
        FolderTree::remove($root);
        $this->assertTrue($kept, 'the file behind the link is still there');
        $this->assertSame(['.gitkeep'], $left);
        $this->assertSame(3, $removed);
        $this->assertDirectoryDoesNotExist($root);
    }
}
