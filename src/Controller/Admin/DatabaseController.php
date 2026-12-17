<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Auth\Staff;
use App\Controller\AppController;
use App\Lib\BackupManifest;
use App\Lib\FolderTree;
use App\Service\CakeCommand;
use App\Service\DatabaseDumpService;
use App\Service\RequestThrottle;
use App\Service\SetupAccess;
use App\Service\SiteBackupService;
use App\Service\SiteResetService;
use App\Service\SqlScriptFailedException;
use App\Service\SqlScriptRunner;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Log\Log;
use Cake\Utility\Text;
use Laminas\Diactoros\Stream;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;
use Throwable;
use ZipArchive;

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
        if (!Staff::isSuperuser($identity)) {
            throw new ForbiddenException(__('This area is restricted to superadministrators.'));
        }

        // Every tool here is irreversible, so a recent re-authentication is required (finding F12).
        $this->_requireStepUp($event, '/admin/database');
        if (!$event->isStopped() && $this->request->is('post')) {
            $this->_logUse();
        }
    }

    /**
     * Who used which tool, on what, before it runs. Nothing done here is in Change History, and a restore or
     * a reset replaces that as well, so it goes to error.log, which neither touches.
     */
    private function _logUse(): void
    {
        $action = (string)$this->request->getParam('action');
        $posted = function (string $field): string {
            $value = $this->request->getData($field);

            return is_string($value) ? $value : '';
        };
        $file = fn(string $field): string => (string)$this->request->getUploadedFile($field)?->getClientFilename();
        $on = match ($action) {
            'executeSql' => $posted('sql'),
            'partialExport' => implode(', ', array_filter((array)$this->request->getData('tables'), is_string(...))),
            'restore' => $file('sql_file'),
            'validateBackup' => $posted('stored') ?: $file('backup_file'),
            'confirmRestore' => $posted('stored') ?: 'the backup uploaded before',
            'downloadStoredBackup', 'deleteStoredBackup' => $posted('name'),
            default => '',
        };
        $identity = $this->request->getAttribute('identity');
        Log::warning(sprintf(
            '[Database tools] %s (%s) from %s used %s%s',
            (string)$identity?->get('username'),
            (string)$identity?->getIdentifier(),
            RequestThrottle::resolveClientIp($this->request) ?? 'unknown',
            $action,
            $on === '' ? '' : ': ' . $on,
        ));
    }

    /**
     * Whether the signed-in account is still a superuser's, after a restore has replaced the accounts.
     */
    private function _isSuperuserNow(): bool
    {
        return $this->fetchTable('Users')->exists([
            'id' => (string)$this->request->getAttribute('identity')?->getIdentifier(),
            'is_superuser' => true,
            'active' => true,
        ]);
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

        $this->_sendDump('full_backup_', fn($stream) => (new DatabaseDumpService())->writeFullDump($stream));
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

        $this->_sendDump(
            'partial_backup_',
            fn($stream) => (new DatabaseDumpService())->writePartialDump($stream, $tables, $modes),
        );

        return null;
    }

    /**
     * Send a database dump as a download, from a file that is gone once it is sent.
     *
     * @param callable(resource): void $write
     */
    private function _sendDump(string $prefix, callable $write): void
    {
        set_time_limit(0);
        // tmpfile() removes the file when the response lets go of it.
        $stream = tmpfile();
        if ($stream === false) {
            throw new RuntimeException('Could not allocate a temporary file for the dump.');
        }
        $write($stream);
        $this->_sendStream($stream, 'application/octet-stream', $prefix . date('Y-m-d_His') . '.sql');
    }

    /**
     * Send an open file. Read into memory instead, a large one could not be sent at all.
     *
     * @param resource $stream
     */
    private function _sendStream($stream, string $type, string $filename): void
    {
        $this->response = $this->response
            ->withType($type)
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withHeader('Content-Length', (string)(fstat($stream)['size'] ?? 0))
            ->withBody(new Stream($stream));
    }

    /**
     * Restore — executes an uploaded SQL file against the database.
     */
    public function restore(): ?Response
    {
        $this->request->allowMethod('post');

        $file = $this->request->getUploadedFile('sql_file');

        if (!$file || $file->getError() !== UPLOAD_ERR_OK) {
            $this->Flash->error($this->_uploadError($file));

            return $this->redirect(['action' => 'index']);
        }

        if ($file->getSize() === 0) {
            $this->Flash->error(__('The uploaded file is empty.'));

            return $this->redirect(['action' => 'index']);
        }

        // A whole dump can take minutes, and stopping halfway is the worst way for it to end.
        set_time_limit(0);
        ignore_user_abort(true);
        $path = (string)tempnam(sys_get_temp_dir(), 'osc_script_');
        $file->moveTo($path);
        $stream = fopen($path, 'rb');
        try {
            if ($stream === false) {
                throw new RuntimeException('Could not read the uploaded file.');
            }
            (new SqlScriptRunner())->run($stream);
            $this->Flash->success(__('The script ran. Every statement in it succeeded.'));
        } catch (SqlScriptFailedException $e) {
            // An administrator who has just been told a script failed needs to know whether the
            // database is now half-changed.
            // phpcs:ignore Generic.Files.LineLength.TooLong
            $partly = __('The script failed. What it did before that is still in place, because creating or dropping a table cannot be undone: {0}', $e->getMessage());
            $this->Flash->error(
                $e->changed ? $partly : __('The script failed and nothing was changed: {0}', $e->getMessage()),
            );
        } finally {
            if ($stream !== false) {
                fclose($stream);
            }
            if (is_file($path)) {
                unlink($path);
            }
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Why an upload did not arrive. Too large is worth saying: it is the one a person can act on.
     */
    private function _uploadError(?UploadedFileInterface $file): string
    {
        return $file?->getError() === UPLOAD_ERR_INI_SIZE
            ? __('The file is larger than this server accepts ({0} MB).', $this->_maxUpload())
            : __('No file uploaded or upload error occurred.');
    }

    /**
     * @return int The largest upload PHP takes, in megabytes.
     */
    private function _maxUpload(): int
    {
        return intdiv((int)Text::parseFileSize((string)ini_get('upload_max_filesize'), 0), 1048576);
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
            $this->request->getSession()->write(SetupAccess::SESSION, $summary['setupCode']);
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
        $this->_removeLeftovers();
        $this->set('title', __('Backup & Restore'));
        $this->set('storedBackups', $this->_listStoredBackups());
        $this->set('maxUpload', $this->_maxUpload());
    }

    /**
     * Remove what an earlier backup or restore left in the temporary folder a day ago or more: an upload
     * that was never confirmed, or the work of one that was cut off. Each holds the whole database.
     */
    private function _removeLeftovers(): void
    {
        foreach (['osc_restore_', 'osc_backup_', 'osc_dump_'] as $prefix) {
            foreach (glob(sys_get_temp_dir() . DS . $prefix . '*') ?: [] as $path) {
                if (is_link($path) || !is_writable($path) || (int)filemtime($path) > time() - 86400) {
                    continue;
                }
                is_dir($path) ? FolderTree::remove($path) : unlink($path);
            }
        }
    }

    /**
     * Remove the uploaded backup that is waiting to be confirmed.
     */
    private function _discardUpload(): void
    {
        $session = $this->request->getSession();
        $path = (string)$session->read('BackupRestoreTmpFile');
        if (is_file($path)) {
            unlink($path);
        }
        $session->delete('BackupRestoreTmpFile');
    }

    /**
     * Discard — the restore was cancelled, so the backup uploaded for it goes.
     */
    public function discardUpload(): Response
    {
        $this->request->allowMethod('post');
        $this->_discardUpload();

        return $this->response->withStatus(204);
    }

    /**
     * Server-side backups, saved before a site reset or a restore, newest first.
     *
     * @return array<int,array{name:string,size:int,modified:int}>
     */
    private function _listStoredBackups(): array
    {
        $dir = SiteBackupService::dir();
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
     * Where a stored backup is, from the name a form sent: only ever a file in the backups folder.
     */
    private function _storedBackup(string $field): ?string
    {
        $name = $this->request->getData($field);
        $name = is_string($name) ? basename($name) : '';
        $path = SiteBackupService::dir() . DS . $name;

        return str_ends_with($name, '.zip') && is_file($path) ? $path : null;
    }

    /**
     * Stream a stored server-side backup by name.
     */
    public function downloadStoredBackup(): void
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $path = $this->_storedBackup('name') ?? throw new NotFoundException(__('Backup not found.'));

        $this->response = $this->response
            ->withType('application/zip')
            // Sent from the disk: read into memory, a large one could not be fetched at all.
            ->withFile($path, ['download' => true, 'name' => basename($path)]);
    }

    /**
     * Delete a stored backup: each takes as much room as the site, and nothing else removes them.
     */
    public function deleteStoredBackup(): ?Response
    {
        $this->request->allowMethod('post');

        $path = $this->_storedBackup('name') ?? throw new NotFoundException(__('Backup not found.'));
        if (unlink($path)) {
            $this->Flash->success(__('The backup {0} was deleted.', basename($path)));
        } else {
            $this->Flash->error(__('The backup {0} could not be deleted.', basename($path)));
        }

        return $this->redirect(['action' => 'backup']);
    }

    /**
     * Download Backup — creates a ZIP archive with DB dump + assets and streams it.
     */
    public function downloadBackup(): ?Response
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        set_time_limit(0);
        try {
            $archive = (new SiteBackupService())->build();
        } catch (Throwable $e) {
            Log::error('The backup could not be made: ' . $e->getMessage(), ['exception' => $e]);
            $this->Flash->error(__('Could not create backup archive.'));

            return $this->redirect(['action' => 'backup']);
        }

        $stream = fopen($archive, 'rb');
        // Its name goes now; what is open is still sent, and nothing stays if the download is cut off.
        unlink($archive);
        if ($stream === false) {
            throw new RuntimeException('Could not read the backup archive.');
        }
        $this->_sendStream($stream, 'application/zip', 'open-swim-club-backup-' . date('Y-m-d_His') . '.zip');

        return null;
    }

    /**
     * Validate Backup — AJAX endpoint that validates an uploaded ZIP backup file.
     */
    public function validateBackup(): void
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        // One at a time: whatever was uploaded before this is not going to be restored.
        $this->_discardUpload();

        // A stored backup is read where it is; an upload is kept until the restore is confirmed.
        $stored = $this->request->getData('stored') !== null;
        if ($stored) {
            $path = $this->_storedBackup('stored');
            if ($path === null) {
                $this->response = $this->_json(['valid' => false, 'error' => __('Backup not found.')]);

                return;
            }
        } else {
            $file = $this->request->getUploadedFile('backup_file');

            if (!$file || $file->getError() !== UPLOAD_ERR_OK) {
                $this->response = $this->_json(['valid' => false, 'error' => $this->_uploadError($file)]);

                return;
            }

            if (!str_ends_with(strtolower((string)$file->getClientFilename()), '.zip')) {
                $this->response = $this->_json(['valid' => false, 'error' => __('File must be a .zip archive.')]);

                return;
            }

            // As for a backup: the reserved name itself, so nothing is left behind.
            $path = (string)tempnam(sys_get_temp_dir(), 'osc_restore_');
            $file->moveTo($path);
        }

        $refuse = function (string $error) use ($stored, $path): void {
            if (!$stored) {
                unlink($path);
            }
            $this->response = $this->_json(['valid' => false, 'error' => $error]);
        };

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            $refuse(__('Could not open ZIP archive.'));

            return;
        }

        $backupJsonContent = $zip->getFromName('backup.json');

        if ($backupJsonContent === false || $zip->locateName('database.sql') === false) {
            $zip->close();
            $refuse(__('Archive is missing backup.json or database.sql.'));

            return;
        }

        $meta = json_decode($backupJsonContent, true);
        if (!BackupManifest::isOurs($meta)) {
            $zip->close();
            $refuse(__('backup.json is invalid or not from this application.'));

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

        if (!$stored) {
            $this->request->getSession()->write('BackupRestoreTmpFile', $path);
        }

        $this->response = $this->_json([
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

        // Either one of the stored backups, which stays where it is, or the file uploaded just before,
        // which is removed however this ends.
        $stored = (string)$this->request->getData('stored') !== '';
        $source = $stored
            ? $this->_storedBackup('stored')
            : $this->request->getSession()->read('BackupRestoreTmpFile');
        $cleanUp = fn() => $stored ? null : $this->_discardUpload();

        if (!$source || !file_exists($source)) {
            $this->Flash->error($stored
                ? __('Backup not found.')
                : __('No validated backup found. Please upload and validate a backup file first.'));

            return $this->redirect(['action' => 'backup']);
        }

        $zip = new ZipArchive();
        if ($zip->open($source) !== true) {
            $this->Flash->error(__('Could not open backup archive.'));

            return $this->redirect(['action' => 'backup']);
        }

        set_time_limit(0);
        ignore_user_abort(true);

        // 0. Save the site as it is. A restore cannot be undone, and one that fails partway leaves
        //    nothing else to go back to. It can be turned off, because a full disk, or a database too
        //    broken to save, must not be what stops somebody repairing the site.
        $saved = null;
        if ($this->request->getData('save_first') !== '0') {
            try {
                $saved = basename((new SiteBackupService())->save(SiteBackupService::BEFORE_RESTORE));
            } catch (Throwable $e) {
                Log::error('No backup could be saved before a restore: ' . $e->getMessage(), ['exception' => $e]);
                $zip->close();
                $cleanUp();
                // phpcs:ignore Generic.Files.LineLength.TooLong
                $this->Flash->error(__('The restore did not start, because the site as it is now could not be saved first. Nothing was changed. {0}', $e->getMessage()));

                return $this->redirect(['action' => 'backup']);
            }
        }
        $goBack = $saved === null
            ? ''
            : ' ' . __('The site as it was before is saved under Stored Backups: {0}', $saved);

        // 1. Restore database. Nothing else is done if that fails: migrating a database that is part
        //    old and part new, and pruning the uploads to match, would only lose more.
        $failure = $this->_restoreDatabase($zip);
        if ($failure !== null) {
            $zip->close();
            $cleanUp();
            $this->Flash->error($failure . $goBack);

            return $this->redirect(['action' => 'backup']);
        }

        $errors = [];

        // 2. Run migrations. --no-lock skips regenerating the schema-dump lock,
        //    a dev artifact that is read-only/root-owned at runtime (writing it
        //    fails as www-data and is unnecessary for a restore).
        [$code, $out] = CakeCommand::run('migrations', 'migrate', '--no-lock');
        if ($code !== 0) {
            $errors[] = __('Migrations warning: {0}', implode(' ', $out));
        }

        // 3. Extract ZIP to temp dir
        $extractDir = sys_get_temp_dir() . DS . 'osc_restore_' . uniqid();
        // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- a failure is reported below
        $unpacked = @$zip->extractTo($extractDir);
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
        if (!$unpacked) {
            // A full disk, say. Copying the part that came out, and deleting what is not in it, would
            // lose uploads that are in the backup.
            $errors[] = __('The uploaded files could not be unpacked from the backup, so they were left as they are.');
            $assetMap = [];
        }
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
        [$cssCode, $cssOut] = CakeCommand::run('deploy_styles');
        if ($cssCode !== 0) {
            $errors[] = __('Style redeploy warning: {0}', implode(' ', $cssOut));
        }

        // 6. Clean up
        FolderTree::remove($extractDir);
        $cleanUp();

        // The backup of another site need not have this account in it. The message then goes with
        // them to the sign-in page, where the accounts that are in it work.
        $to = ['action' => 'backup'];
        if (!$this->_isSuperuserNow()) {
            $this->Authentication->logout();
            $to = '/login';
        }

        $assets = $assetReport ? __('Assets — {0}.', implode('; ', $assetReport)) : '';
        if (empty($errors)) {
            $this->Flash->success(trim(__('Backup restored successfully.') . ' ' . $assets) . $goBack);
        } else {
            $this->Flash->warning(trim(
                __('Restore completed with warnings: {0}', implode(' | ', $errors)) . ' ' . $assets
            ) . $goBack);
        }

        return $this->redirect($to);
    }

    /**
     * Run a backup's database.sql.
     *
     * @return string|null What went wrong, and the state that leaves the site in; null when it worked.
     */
    private function _restoreDatabase(ZipArchive $zip): ?string
    {
        $stream = $zip->getStream('database.sql');
        if ($stream === false) {
            return __('database.sql not found in archive.');
        }
        try {
            (new SqlScriptRunner())->run($stream);

            return null;
        } catch (SqlScriptFailedException $e) {
            // Logged as well: with the database in pieces, the message may never be shown.
            Log::error('A backup could not be restored: ' . $e->getMessage(), ['exception' => $e]);

            // phpcs:ignore Generic.Files.LineLength.TooLong
            $partly = __('The restore stopped partway through the database, which now holds part of the backup and part of what was there. Restore a complete backup before anybody uses the site. The uploaded files were not touched. {0}', $e->getMessage());

            return $e->changed ? $partly : __('The restore failed and nothing was changed: {0}', $e->getMessage());
        } finally {
            fclose($stream);
        }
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
            $this->response = $this->_json(['error' => 'No SQL provided.']);
            return;
        }

        try {
            $connection = ConnectionManager::get('default');
            // The admin SQL console: executing operator-supplied SQL verbatim IS
            // the feature, so there is deliberately no parsing, whitelist or ORM
            // layer here. The gate is this controller's beforeFilter() -- a
            // superuser with a recent step-up -- not the Admin prefix rule. A write
            // made here passes no behaviour and is in no Change History, so _logUse()
            // has put the statement and who ran it in the log.
            $stmt = $connection->execute($sql);

            $rows = $stmt->fetchAll('assoc');
            $affected = $stmt->rowCount();

            if (!empty($rows)) {
                $this->response = $this->_json([
                    'success' => true,
                    'rows'    => $rows,
                    'count'   => count($rows),
                ]);
            } else {
                $this->response = $this->_json([
                    'success'  => true,
                    'affected' => $affected,
                    'message'  => "Query OK, {$affected} row(s) affected.",
                ]);
            }
        } catch (\Exception $e) {
            $this->response = $this->_json(['error' => $e->getMessage()]);
        }
    }

    // -------------------------------------------------------------------------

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
}
