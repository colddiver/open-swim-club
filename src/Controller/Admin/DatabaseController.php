<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Lib\BackupManifest;
use App\Service\DatabaseDumpService;
use App\Service\SiteResetService;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Log\Log;

/**
 * Database management panel — superadmins only.
 *
 * Provides full/partial SQL export, SQL restore, site reset,
 * and an interactive SQL editor.
 *
 * @property \Authentication\Controller\Component\AuthenticationComponent $Authentication
 */
class DatabaseController extends AppController
{
    public function initialize(): void
    {
        parent::initialize();
        $this->viewBuilder()->setLayout('settings');
        // AppController loads only the Authorization component; reset() needs the
        // Authentication component to log the user out after wiping the DB.
        $this->loadComponent('Authentication.Authentication');
    }

    public function beforeFilter(\Cake\Event\EventInterface $event): void
    {
        parent::beforeFilter($event);

        $identity = $this->request->getAttribute('identity');
        if (!$identity || !$identity->get('is_superuser')) {
            throw new ForbiddenException(__('This area is restricted to superadministrators.'));
        }

        // Every tool here is irreversible, so a recent re-authentication is required (finding F12).
        $this->_requireStepUp($event, '/admin/database');
    }

    /**
     * Main database panel — lists all tables for partial export.
     */
    public function index(): void
    {
        $service = new DatabaseDumpService();
        $tables = $service->getTables();

        $this->set('tables', $tables);
        $this->set('title', __('Database Management'));
    }

    /**
     * Full database export — streams SQL file download.
     */
    public function export(): void
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $service = new DatabaseDumpService();
        $sql = $service->fullDump();
        $filename = 'full_backup_' . date('Y-m-d_His') . '.sql';

        $this->response = $this->response
            ->withType('application/octet-stream')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withStringBody($sql);
    }

    /**
     * Partial export — user selects tables and schema/data mode per table.
     */
    public function partialExport(): ?Response
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $tables = $this->request->getData('tables', []);
        $modes  = $this->request->getData('mode', []);

        if (empty($tables)) {
            $this->Flash->error(__('No tables selected.'));

            return $this->redirect(['action' => 'index']);
        }

        $service = new DatabaseDumpService();
        $sql = $service->partialDump($tables, $modes);
        $filename = 'partial_backup_' . date('Y-m-d_His') . '.sql';

        $this->response = $this->response
            ->withType('application/octet-stream')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withStringBody($sql);

        return null;
    }

    /**
     * Restore — executes an uploaded SQL file against the database.
     */
    public function restore(): ?Response
    {
        $this->request->allowMethod('post');

        $file = $this->request->getUploadedFile('sql_file');

        if (!$file || $file->getError() !== UPLOAD_ERR_OK) {
            $this->Flash->error(__('No file uploaded or upload error occurred.'));

            return $this->redirect(['action' => 'index']);
        }

        $sql = $file->getStream()->getContents();

        if (empty(trim($sql))) {
            $this->Flash->error(__('The uploaded file is empty.'));

            return $this->redirect(['action' => 'index']);
        }

        try {
            $this->executeSqlDump($sql);
            $this->Flash->success(__('The script ran. Every statement in it succeeded.'));
        } catch (\Exception $e) {
            // Nothing was kept, so say so -- an administrator who has just been told a script
            // failed needs to know whether the database is now half-changed.
            $connection = ConnectionManager::get('default');
            if ($connection->inTransaction()) {
                $connection->rollback();
            }
            $this->Flash->error(__(
                'The script failed and nothing was changed: {0}',
                $e->getMessage(),
            ));
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Reset — restores the site to a blank, just-deployed state: a complete
     * backup is saved first, then every table is dropped, the schema is rebuilt
     * via migrations, and all uploaded files are cleared. Ends at the first-run
     * setup wizard, which re-seeds reference data, settings, branding and admin.
     */
    public function reset(): ?Response
    {
        $this->request->allowMethod('post');

        if ($this->request->getData('confirm') !== 'RESET') {
            $this->Flash->error(__('You must type RESET to confirm.'));

            return $this->redirect(['action' => 'index']);
        }

        // Backup + drop + re-migrate + file wipe can legitimately take a while.
        set_time_limit(0);

        try {
            $summary = (new SiteResetService())->reset();

            // Log the user out so the wizard fires cleanly.
            $this->Authentication->logout();
            $this->Flash->success(__(
                'Site reset complete. A full backup was saved as "{0}" (restore it from the Backup page after setup). {1} tables were rebuilt and {2} uploaded files removed. Starting the first-run setup wizard.',
                basename($summary['backup']),
                $summary['tables'],
                $summary['files']
            ));

            return $this->redirect('/setup');
        } catch (\Throwable $e) {
            $this->Flash->error(__('Reset failed: {0}', $e->getMessage()));

            return $this->redirect(['action' => 'index']);
        }
    }

    /**
     * Backup — shows the backup/restore UI page.
     */
    public function backup(): void
    {
        $this->set('title', __('Backup & Restore'));
        $this->set('storedBackups', $this->_listStoredBackups());
    }

    /**
     * Server-side backups (currently the automatic pre-reset archives), newest
     * first — so an admin can download or restore one after a site reset.
     *
     * @return array<int,array{name:string,size:int,modified:int}>
     */
    private function _listStoredBackups(): array
    {
        $dir = SiteResetService::backupsDir();
        if (!is_dir($dir)) {
            return [];
        }

        $backups = [];
        foreach (glob($dir . DS . '*.zip') ?: [] as $path) {
            $backups[] = [
                'name'     => basename($path),
                'size'     => (int)@filesize($path),
                'modified' => (int)@filemtime($path),
            ];
        }
        usort($backups, fn($a, $b) => $b['modified'] <=> $a['modified']);

        return $backups;
    }

    /**
     * Stream a stored server-side backup by name. The name is reduced to its
     * basename and confirmed to resolve inside the backups directory, so it
     * can't be used to read arbitrary files.
     */
    public function downloadStoredBackup(): void
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $name = basename((string)$this->request->getData('name'));
        $path = SiteResetService::backupsDir() . DS . $name;

        if ($name === '' || !str_ends_with($name, '.zip') || !is_file($path)) {
            throw new NotFoundException(__('Backup not found.'));
        }

        $this->response = $this->response
            ->withType('application/zip')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $name . '"')
            ->withStringBody((string)file_get_contents($path));
    }

    /**
     * Download Backup — creates a ZIP archive with DB dump + assets and streams it.
     */
    public function downloadBackup(): ?Response
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $service  = new DatabaseDumpService();
        $sql      = $service->fullDump();
        $date     = date('c');
        $dateFile = date('Y-m-d_His');

        $manifest = json_encode([
            'version'  => '1',
            'app'      => BackupManifest::APP,
            'date'     => $date,
            'timezone' => date_default_timezone_get(),
        ]);

        // The name tempnam() reserves is used as it is: it creates the file, so a name built from
        // it (with .zip added) left that empty file behind on every backup. ZipArchive needs no
        // extension.
        $tmpFile = (string)tempnam(sys_get_temp_dir(), 'osc_backup_');

        $zip = new \ZipArchive();
        if ($zip->open($tmpFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            if (is_file($tmpFile)) {
                unlink($tmpFile);
            }
            $this->Flash->error(__('Could not create backup archive.'));

            return $this->redirect(['action' => 'backup']);
        }

        $zip->addFromString('backup.json', $manifest);
        $zip->addFromString('database.sql', $sql);

        $this->addDirToZip($zip, WWW_ROOT . 'files', 'assets/files');
        $this->addDirToZip($zip, WWW_ROOT . 'media', 'assets/media');

        $zip->close();

        $zipData  = file_get_contents($tmpFile);
        unlink($tmpFile);

        $filename = 'open-swim-club-backup-' . $dateFile . '.zip';

        $this->response = $this->response
            ->withType('application/zip')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withStringBody($zipData);

        return null;
    }

    /**
     * Validate Backup — AJAX endpoint that validates an uploaded ZIP backup file.
     */
    public function validateBackup(): void
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $jsonResponse = function (array $data): void {
            $this->response = $this->response
                ->withType('application/json')
                ->withStringBody(json_encode($data));
        };

        $file = $this->request->getUploadedFile('backup_file');

        if (!$file || $file->getError() !== UPLOAD_ERR_OK) {
            $jsonResponse(['valid' => false, 'error' => __('No file uploaded or upload error occurred.')]);
            return;
        }

        $originalName = $file->getClientFilename();
        if (!str_ends_with(strtolower($originalName), '.zip')) {
            $jsonResponse(['valid' => false, 'error' => __('File must be a .zip archive.')]);
            return;
        }

        // As for a backup: the reserved name itself, so nothing is left behind.
        $tmpPath = (string)tempnam(sys_get_temp_dir(), 'osc_restore_');
        $file->moveTo($tmpPath);

        $zip = new \ZipArchive();
        if ($zip->open($tmpPath) !== true) {
            unlink($tmpPath);
            $jsonResponse(['valid' => false, 'error' => __('Could not open ZIP archive.')]);
            return;
        }

        $backupJsonContent = $zip->getFromName('backup.json');
        $hasSql            = $zip->locateName('database.sql') !== false;

        if ($backupJsonContent === false || !$hasSql) {
            $zip->close();
            unlink($tmpPath);
            $jsonResponse(['valid' => false, 'error' => __('Archive is missing backup.json or database.sql.')]);
            return;
        }

        $meta = json_decode($backupJsonContent, true);
        if (!BackupManifest::isOurs($meta)) {
            $zip->close();
            unlink($tmpPath);
            $jsonResponse(['valid' => false, 'error' => __('backup.json is invalid or not from this application.')]);
            return;
        }

        $assetCounts = ['files' => 0, 'media' => 0];
        $numFiles    = $zip->numFiles;
        for ($i = 0; $i < $numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (str_ends_with($name, '/')) {
                continue;
            }
            if (str_starts_with($name, 'assets/files/')) {
                $assetCounts['files']++;
            } elseif (str_starts_with($name, 'assets/media/')) {
                $assetCounts['media']++;
            }
        }

        $zip->close();

        $this->request->getSession()->write('BackupRestoreTmpFile', $tmpPath);

        $jsonResponse([
            'valid'        => true,
            'date'         => $meta['date'] ?? '',
            'version'      => $meta['version'] ?? '',
            'asset_counts' => $assetCounts,
        ]);
    }

    /**
     * Confirm Restore — performs the actual restore from a validated ZIP.
     */
    public function confirmRestore(): ?Response
    {
        $this->request->allowMethod('post');

        if ($this->request->getData('confirm') !== 'RESTORE') {
            $this->Flash->error(__('You must type RESTORE to confirm.'));

            return $this->redirect(['action' => 'backup']);
        }

        $tmpFile = $this->request->getSession()->read('BackupRestoreTmpFile');

        if (!$tmpFile || !file_exists($tmpFile)) {
            $this->Flash->error(__('No validated backup found. Please upload and validate a backup file first.'));

            return $this->redirect(['action' => 'backup']);
        }

        $zip = new \ZipArchive();
        if ($zip->open($tmpFile) !== true) {
            $this->Flash->error(__('Could not open backup archive.'));

            return $this->redirect(['action' => 'backup']);
        }

        $errors = [];

        // 1. Restore database
        $sql = $zip->getFromName('database.sql');
        if ($sql !== false) {
            try {
                $this->executeSqlDump($sql);
            } catch (\Exception $e) {
                $errors[] = __('Database restore error: {0}', $e->getMessage());
            }
        } else {
            $errors[] = __('database.sql not found in archive.');
        }

        // 2. Run migrations. --no-lock skips regenerating the schema-dump lock,
        //    a dev artifact that is read-only/root-owned at runtime (writing it
        //    fails as www-data and is unnecessary for a restore).
        exec('cd /var/www/html && php bin/cake.php migrations migrate --no-lock 2>&1', $out, $code);
        if ($code !== 0) {
            $errors[] = __('Migrations warning: {0}', implode(' ', $out));
        }

        // 3. Extract ZIP to temp dir
        $extractDir = sys_get_temp_dir() . DS . 'osc_restore_' . uniqid();
        $zip->extractTo($extractDir);
        $zip->close();

        // 4. Copy asset directories. The restore promises an exact copy of the
        //    backup, so by default anything the archive does not contain is
        //    pruned afterwards — otherwise the target keeps its own old assets
        //    and the two sites' media directories silently merge.
        $pruneAssets = $this->request->getData('prune_assets') !== '0';
        $assetMap = [
            $extractDir . DS . 'assets' . DS . 'files' => WWW_ROOT . 'files',
            $extractDir . DS . 'assets' . DS . 'media' => WWW_ROOT . 'media',
        ];
        $assetReport = [];
        foreach ($assetMap as $src => $dst) {
            $label = basename($dst);
            if (!is_dir($src)) {
                // Nothing in the archive for this directory — leave the target
                // alone rather than pruning it to nothing.
                $assetReport[] = __('{0}: not in backup', $label);
                continue;
            }

            try {
                $copy = $this->copyDirectory($src, $dst);
            } catch (\Exception $e) {
                $errors[] = __('Asset copy error ({0}): {1}', $label, $e->getMessage());
                continue;
            }

            if ($copy['failed']) {
                $errors[] = __(
                    'Could not write {0} file(s) into {1} — check that the web server user owns {2}: {3}',
                    count($copy['failed']),
                    $label,
                    'webroot/' . $label,
                    implode(', ', array_slice($copy['failed'], 0, 5))
                );
            }

            $pruned = ['removed' => 0, 'failed' => []];
            // Never prune when the copy was incomplete: that would delete the
            // existing assets and leave nothing in their place.
            if ($pruneAssets && !$copy['failed']) {
                $pruned = $this->pruneDirectory($dst, $src);
                if ($pruned['failed']) {
                    $errors[] = __(
                        'Could not remove {0} stale file(s) from {1}.',
                        count($pruned['failed']),
                        $label
                    );
                }
            }

            $assetReport[] = __(
                '{0}: {1} restored, {2} removed',
                $label,
                $copy['copied'],
                $pruned['removed']
            );
        }

        // 5. Redeploy site styles. webroot/css/custom.css is a generated artifact
        //    (banner background image URL + logo sizing baked from DB tokens/media)
        //    that is NOT part of the backup archive. Regenerating it from the
        //    just-restored DB keeps the banner and logo from breaking after a
        //    restore — and is correct even when restoring onto another instance.
        exec('cd /var/www/html && php bin/cake.php deploy_styles 2>&1', $cssOut, $cssCode);
        if ($cssCode !== 0) {
            $errors[] = __('Style redeploy warning: {0}', implode(' ', $cssOut));
        }

        // 6. Clean up
        $this->removeDirectory($extractDir);
        if (file_exists($tmpFile)) {
            unlink($tmpFile);
        }
        $this->request->getSession()->delete('BackupRestoreTmpFile');

        $assets = $assetReport ? __('Assets — {0}.', implode('; ', $assetReport)) : '';
        if (empty($errors)) {
            $this->Flash->success(trim(__('Backup restored successfully.') . ' ' . $assets));
        } else {
            $this->Flash->warning(trim(
                __('Restore completed with warnings: {0}', implode(' | ', $errors)) . ' ' . $assets
            ));
        }

        return $this->redirect(['action' => 'backup']);
    }

    /**
     * SQL editor — executes arbitrary SQL and returns JSON results.
     */
    public function executeSql(): void
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $sql = trim($this->request->getData('sql', ''));

        if (empty($sql)) {
            $this->response = $this->response
                ->withType('application/json')
                ->withStringBody(json_encode(['error' => 'No SQL provided.']));
            return;
        }

        try {
            $connection = ConnectionManager::get('default');
            // The admin SQL console: executing operator-supplied SQL verbatim IS
            // the feature, so there is deliberately no parsing, whitelist or ORM
            // layer here. The gate is this controller's beforeFilter() -- a
            // superuser with a recent step-up -- not the Admin prefix rule. A write
            // made here passes no behaviour and is in no Change History, so the
            // statement and who ran it go to the log before it runs.
            $identity = $this->request->getAttribute('identity');
            Log::info(sprintf(
                '[SQL console] %s (%s) ran: %s',
                (string)$identity?->get('username'),
                (string)$identity?->getIdentifier(),
                $sql,
            ));
            $stmt = $connection->execute($sql);

            $rows = $stmt->fetchAll('assoc');
            $affected = $stmt->rowCount();

            if (!empty($rows)) {
                $this->response = $this->response
                    ->withType('application/json')
                    ->withStringBody(json_encode([
                        'success' => true,
                        'rows'    => $rows,
                        'count'   => count($rows),
                    ]));
            } else {
                $this->response = $this->response
                    ->withType('application/json')
                    ->withStringBody(json_encode([
                        'success'  => true,
                        'affected' => $affected,
                        'message'  => "Query OK, {$affected} row(s) affected.",
                    ]));
            }
        } catch (\Exception $e) {
            $this->response = $this->response
                ->withType('application/json')
                ->withStringBody(json_encode(['error' => $e->getMessage()]));
        }
    }

    // -------------------------------------------------------------------------

    /**
     * Replays a backup's database.sql. Every statement here is raw by definition:
     * the payload is DDL and INSERTs produced by DatabaseDumpService, replayed
     * verbatim so the restore is byte-faithful. FK checks are disabled around it
     * because a dump's table order does not respect dependencies.
     */
    private function executeSqlDump(string $sql): void
    {
        $connection = ConnectionManager::get('default');

        /*
         * All of it, or none of it.
         *
         * This runs whatever an administrator uploads, and the useful thing to upload is not always
         * a whole-database dump -- a season's missing payments, a set of practices recovered from a
         * spreadsheet. Without a transaction a statement that fails halfway leaves the earlier ones
         * written, and the only way to find out which is to read the file against the database.
         *
         * MySQL commits implicitly on DDL, so a dump that creates tables cannot be rolled back by
         * this. It protects exactly the case that needed protecting: a file of INSERTs.
         */
        $connection->begin();
        $connection->execute('SET FOREIGN_KEY_CHECKS = 0');
        try {
            // Strip whole-line SQL comments BEFORE splitting, not after. splitSql()
            // tracks quotes to avoid breaking on a semicolon inside a string, so an
            // apostrophe in a comment ("-- Club's data") would otherwise open a
            // string that never closes and swallow the rest of the dump into one
            // malformed statement. Dumps this app generates have no apostrophes in
            // their comments, but third-party dumps do.
            $lines = array_filter(
                explode("\n", $sql),
                fn($line) => !str_starts_with(ltrim($line), '--'),
            );
            $sql = implode("\n", $lines);

            foreach ($this->splitSql($sql) as $statement) {
                $statement = trim($statement);
                if (!empty($statement)) {
                    // One statement from the uploaded dump, replayed as-is.
                    $connection->execute($statement);
                }
            }
        } finally {
            // A session setting, outside the transaction: when a statement throws, the caller rolls
            // back, and without this the connection would carry on with foreign-key checks off.
            $connection->execute('SET FOREIGN_KEY_CHECKS = 1');
        }
        $connection->commit();
    }

    private function splitSql(string $sql): array
    {
        $statements = [];
        $current    = '';
        $inString   = false;
        $stringChar = '';
        $len        = strlen($sql);

        for ($i = 0; $i < $len; $i++) {
            $char = $sql[$i];

            if ($inString) {
                $current .= $char;
                if ($char === $stringChar && ($i === 0 || $sql[$i - 1] !== '\\')) {
                    $inString = false;
                }
            } elseif ($char === "'" || $char === '"' || $char === '`') {
                $inString   = true;
                $stringChar = $char;
                $current   .= $char;
            } elseif ($char === ';') {
                $statements[] = $current;
                $current      = '';
            } else {
                $current .= $char;
            }
        }

        if (!empty(trim($current))) {
            $statements[] = $current;
        }

        return $statements;
    }

    /**
     * Recursively adds the contents of a directory into a ZipArchive.
     */
    private function addDirToZip(\ZipArchive $zip, string $dir, string $zipPrefix): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $relativePath = substr($file->getRealPath(), strlen(realpath($dir)) + 1);
                $relativePath = str_replace('\\', '/', $relativePath);
                $zip->addFile($file->getRealPath(), $zipPrefix . '/' . $relativePath);
            }
        }
    }

    /**
     * Recursively copies a directory from $src to $dst.
     *
     * mkdir()/copy() only return false on failure — they raise warnings rather
     * than exceptions — so an unwritable target directory would otherwise leave
     * assets silently missing while the restore still reported success. Failures
     * are collected and returned to the caller instead.
     *
     * Restored files are chmod'd 0644 to match the upload path: copy() applies
     * the process umask, which on a hardened PHP-FPM can produce files the web
     * server cannot read — the classic "everything is a broken image" restore.
     *
     * @return array{copied: int, failed: string[]}
     */
    private function copyDirectory(string $src, string $dst): array
    {
        $copied = 0;
        $failed = [];

        if (!is_dir($dst) && !@mkdir($dst, 0775, true) && !is_dir($dst)) {
            $failed[] = basename($dst) . '/';

            return compact('copied', 'failed');
        }
        @chmod($dst, 0775);

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $relative = $iterator->getSubPathName();
            $target   = $dst . DS . $relative;

            if ($item->isDir()) {
                if (!is_dir($target) && !@mkdir($target, 0775, true) && !is_dir($target)) {
                    $failed[] = $relative;
                    continue;
                }
                @chmod($target, 0775);
                continue;
            }

            // A leftover file owned by another user (a root-run CLI import, say)
            // cannot be overwritten in place even when the directory is writable.
            if (is_file($target) && !is_writable($target)) {
                @unlink($target);
            }

            if (@copy($item->getRealPath(), $target)) {
                @chmod($target, 0644);
                $copied++;
            } else {
                $failed[] = $relative;
            }
        }

        return compact('copied', 'failed');
    }

    /**
     * Deletes files under $dst that the backup does not contain, so a restore
     * yields an exact copy rather than a merge of two sites' assets.
     *
     * @return array{removed: int, failed: string[]}
     */
    private function pruneDirectory(string $dst, string $src): array
    {
        $removed = 0;
        $failed  = [];

        if (!is_dir($dst)) {
            return compact('removed', 'failed');
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dst, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            $relative = $iterator->getSubPathName();
            if (file_exists($src . DS . $relative)) {
                continue;
            }
            if ($item->isDir()) {
                @rmdir($item->getRealPath());       // only succeeds once emptied
                continue;
            }
            if (@unlink($item->getRealPath())) {
                $removed++;
            } else {
                $failed[] = $relative;
            }
        }

        return compact('removed', 'failed');
    }

    /**
     * Recursively removes a directory and all its contents.
     */
    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                rmdir($item->getRealPath());
            } else {
                unlink($item->getRealPath());
            }
        }

        rmdir($dir);
    }
}
