<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\FolderTree;
use Cake\Database\Connection;
use Cake\Database\Schema\Collection;
use Cake\Datasource\ConnectionManager;
use Migrations\Migrations;

/**
 * Restores the site to a just-deployed / blank-database state so the first-run
 * setup wizard can rebuild everything from scratch.
 *
 * The reset is deliberately thorough and ordered so it can't leave the site in
 * a half-built state:
 *   1. A complete backup (SQL + uploaded files + media) is written to the
 *      tmp/backups directory FIRST, while all data still exists — this survives
 *      the wipe (only webroot is cleared) and is the restore path. If the backup
 *      cannot be written it throws, aborting the reset before anything is lost.
 *   2. Every table is dropped (a truly blank database).
 *   3. Migrations are re-run, rebuilding the schema exactly as a fresh deploy.
 *   4. Every uploaded/generated file is removed, keeping only the git-tracked
 *      default assets a fresh checkout ships.
 *
 * SetupController::run() then re-seeds reference data, site settings, branding
 * defaults and the first admin — so this service only blanks things.
 */
class SiteResetService
{
    /** Git-tracked default files a fresh deploy ships; never deleted. */
    private const KEEP = [
        'files' => ['empty'],
        'img'   => ['logo.svg', 'favicon.svg', 'favicon-32.png', 'apple-touch-icon.png', 'empty'],
        'media' => ['.gitkeep'],
    ];

    /**
     * Run the full reset.
     *
     * @return array{backup:string,tables:int,files:int,setupCode:string}
     *   Absolute path of the saved backup, tables dropped, files removed, and what the wizard will ask for.
     */
    public function reset(): array
    {
        // Back up BEFORE anything is destroyed.
        $backup = (new SiteBackupService())->save(SiteBackupService::BEFORE_RESET);

        // Before there is nothing left to say who may set the site up again.
        $setupCode = SetupAccess::requireCode();
        $tables = $this->dropAllTables();
        $this->runMigrations();
        $files = $this->clearUploads();

        return compact('backup', 'tables', 'files', 'setupCode');
    }

    /**
     * Drop every base table, giving a truly blank database. FK checks are
     * disabled so drop order doesn't matter.
     */
    private function dropAllTables(): int
    {
        $conn = $this->connection();
        $tables = $this->baseTables();

        // DDL and session settings: no ORM equivalent exists for either.
        $conn->execute('SET FOREIGN_KEY_CHECKS = 0');
        $count = 0;
        try {
            foreach ($tables as $table) {
                // $table comes from baseTables(), never user input.
                $conn->execute("DROP TABLE IF EXISTS `{$table}`");
                $count++;
            }
        } finally {
            // Always restore FK enforcement, even if a DROP throws.
            $conn->execute('SET FOREIGN_KEY_CHECKS = 1');
        }

        return $count;
    }

    /**
     * Every base table in the database, views excluded.
     *
     * @return array<int, string>
     */
    private function baseTables(): array
    {
        // Asked of the database, not the ORM: a reset must drop *every* table, including the
        // ones with no Table class (junctions, phinxlog, cake_seeds). Uncached, because a
        // stale table list would leave a table behind in a database that is meant to be blank.
        return (new Collection($this->connection()))->listTablesWithoutViews();
    }

    private function connection(): Connection
    {
        $connection = ConnectionManager::get('default');
        assert($connection instanceof Connection);

        return $connection;
    }

    /**
     * Rebuild the schema from scratch — identical to a fresh deploy. This also
     * recreates the migration bookkeeping table that dropAllTables() removed.
     */
    private function runMigrations(): void
    {
        (new Migrations())->migrate();
    }

    /**
     * Remove every uploaded / generated file, keeping only the git-tracked
     * defaults and directory placeholders.
     */
    private function clearUploads(): int
    {
        $removed = 0;

        // Proffer uploads (user photos, club assets, merchandise, meets, store).
        $removed += $this->purgeChildren(WWW_ROOT . 'files', self::KEEP['files']);

        // CMS + branding media — empty each subdir but keep it and its .gitkeep.
        $removed += $this->purgeChildren(WWW_ROOT . 'media' . DS . 'files', self::KEEP['media']);
        $removed += $this->purgeChildren(WWW_ROOT . 'media' . DS . 'img', self::KEEP['media']);

        // Any non-default files that slipped into webroot/img.
        $removed += $this->purgeChildren(WWW_ROOT . 'img', self::KEEP['img']);

        // Generated Site Styles artifact (layout tolerates its absence).
        $css = WWW_ROOT . 'css' . DS . 'custom.css';
        if (is_file($css) && @unlink($css)) {
            $removed++;
        }

        return $removed;
    }

    /**
     * Delete the direct children of $dir whose basename is not in $keep.
     * Files are unlinked; sub-directories are removed recursively.
     */
    private function purgeChildren(string $dir, array $keep): int
    {
        if (!is_dir($dir)) {
            return 0;
        }

        $removed = 0;
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..' || in_array($name, $keep, true)) {
                continue;
            }
            $path = $dir . DS . $name;
            if (is_dir($path)) {
                $removed += FolderTree::remove($path);
            } elseif (@unlink($path)) {
                $removed++;
            }
        }

        return $removed;
    }
}
