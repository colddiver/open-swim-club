<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\BackupManifest;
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
     * @return array{backup:string,tables:int,files:int}
     *   Absolute path of the saved backup, tables dropped, and files removed.
     */
    public function reset(): array
    {
        // Back up BEFORE anything is destroyed.
        $backup = $this->createBackup();

        $tables = $this->dropAllTables();
        $this->runMigrations();
        $files = $this->clearUploads();

        return compact('backup', 'tables', 'files');
    }

    /**
     * Absolute path of the directory where pre-reset backups are kept. Lives
     * under the app's tmp dir — writable by the web server user and NOT under
     * webroot, so it is neither web-served nor cleared by the file wipe.
     */
    public static function backupsDir(): string
    {
        return TMP . 'backups';
    }

    /**
     * Build a complete backup archive (DB dump + uploaded files + media) and
     * write it to the backups directory. Returns its absolute path.
     *
     * This is the reset's safety net, so it fails LOUDLY: every step is checked
     * and any problem throws, which (because reset() calls this first) aborts
     * the whole reset before a single table is dropped. The archive is built in
     * system temp — always writable — because ZipArchive::close() creates its
     * own temp file alongside the target and would fail on a read-only target
     * directory (only emitting a warning, not an exception).
     */
    private function createBackup(): string
    {
        $dir = self::backupsDir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Could not create the backups directory: ' . $dir);
        }
        if (!is_writable($dir)) {
            throw new \RuntimeException('Backups directory is not writable by the web server: ' . $dir);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'osc_reset_');
        if ($tmp === false) {
            throw new \RuntimeException('Could not allocate a temporary file for the backup.');
        }
        $tmpZip = $tmp . '.zip';
        @unlink($tmp);

        $zip = new \ZipArchive();
        if ($zip->open($tmpZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Could not create the pre-reset backup archive.');
        }

        $zip->addFromString('backup.json', (string)json_encode([
            'version'  => '1',
            'app'      => BackupManifest::APP,
            'date'     => date('c'),
            'timezone' => date_default_timezone_get(),
            'reason'   => 'pre-reset',
        ]));
        $zip->addFromString('database.sql', (new DatabaseDumpService())->fullDump());

        $this->addDirToZip($zip, WWW_ROOT . 'files', 'assets/files');
        $this->addDirToZip($zip, WWW_ROOT . 'media', 'assets/media');

        if (!$zip->close()) {
            @unlink($tmpZip);
            throw new \RuntimeException('Failed to finalize the pre-reset backup archive.');
        }

        $path = $dir . DS . 'open-swim-club-prereset-' . date('Y-m-d_His') . '.zip';
        if (!@rename($tmpZip, $path)) {
            // rename() can fail across filesystems (temp vs app volume).
            if (!@copy($tmpZip, $path)) {
                @unlink($tmpZip);
                throw new \RuntimeException('Could not move the backup into ' . $dir);
            }
            @unlink($tmpZip);
        }

        if (!is_file($path) || (int)filesize($path) === 0) {
            throw new \RuntimeException('The pre-reset backup was not written correctly.');
        }

        return $path;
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
                $removed += $this->removeDirectory($path);
            } elseif (@unlink($path)) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Recursively delete a directory, returning how many files were removed.
     */
    private function removeDirectory(string $dir): int
    {
        $removed  = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getRealPath());
            } elseif (@unlink($item->getRealPath())) {
                $removed++;
            }
        }
        @rmdir($dir);

        return $removed;
    }

    /**
     * Recursively add a directory's files to the archive under $zipPrefix.
     */
    private function addDirToZip(\ZipArchive $zip, string $dir, string $zipPrefix): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $base     = realpath($dir);
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $relative = str_replace('\\', '/', substr($file->getRealPath(), strlen($base) + 1));
                $zip->addFile($file->getRealPath(), $zipPrefix . '/' . $relative);
            }
        }
    }
}
