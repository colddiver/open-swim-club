<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\BackupManifest;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Saves the whole site on the server before something that cannot be undone: a reset, or a restore.
 *
 * It is what there is to go back to, so it fails loudly: whatever goes wrong throws, and the caller
 * stops before anything is lost.
 */
class SiteBackupService
{
    public const BEFORE_RESET = 'prereset';
    public const BEFORE_RESTORE = 'prerestore';

    /**
     * Where they are kept: under the app's tmp directory, which the web server can write to, and not
     * under webroot, so it is neither served nor cleared with the uploads.
     */
    public static function dir(): string
    {
        return TMP . 'backups';
    }

    /**
     * Save the database, the uploaded files and the media library.
     *
     * @param self::BEFORE_* $reason Goes in the file's name.
     * @return string The absolute path of the archive.
     */
    public function save(string $reason): string
    {
        $dir = self::dir();
        // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- its failure is the exception below
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Could not create the backups directory: ' . $dir);
        }
        if (!is_writable($dir)) {
            throw new RuntimeException('Backups directory is not writable by the web server: ' . $dir);
        }

        $archive = $this->build($reason);
        try {
            $path = $dir . DS . 'open-swim-club-' . $reason . '-' . date('Y-m-d_His') . '.zip';
            // Not rename(), which warns between the two filesystems and keeps tempnam()'s permissions.
            // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- its failure is the exception below
            if (!@copy($archive, $path) || filesize($path) !== filesize($archive)) {
                if (is_file($path)) {
                    unlink($path);
                }
                throw new RuntimeException('Could not write the backup into ' . $dir);
            }

            return $path;
        } finally {
            unlink($archive);
        }
    }

    /**
     * Make the archive in the system's temporary directory, for the caller to keep or send, and remove.
     *
     * There because ZipArchive::close() makes a file of its own beside the archive, and only warns
     * when it cannot.
     *
     * @param self::BEFORE_*|null $reason Why it was saved, or null when somebody asked for it.
     * @return string The absolute path of the archive.
     */
    public function build(?string $reason = null): string
    {
        $sql = (string)tempnam(sys_get_temp_dir(), 'osc_dump_');
        $archive = (string)tempnam(sys_get_temp_dir(), 'osc_backup_');
        try {
            $this->dump($sql);
            $this->archive($archive, $sql, $reason);

            return $archive;
        } catch (Throwable $e) {
            if (is_file($archive)) {
                unlink($archive);
            }
            throw $e;
        } finally {
            unlink($sql);
        }
    }

    private function dump(string $path): void
    {
        $stream = fopen($path, 'wb');
        if ($stream === false) {
            throw new RuntimeException('Could not allocate a temporary file for the backup.');
        }
        try {
            (new DatabaseDumpService())->writeFullDump($stream);
        } finally {
            fclose($stream);
        }
    }

    private function archive(string $path, string $sql, ?string $reason): void
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the backup archive.');
        }
        $zip->addFromString('backup.json', (string)json_encode(array_filter([
            'version' => '1',
            'app' => BackupManifest::APP,
            'date' => date('c'),
            'timezone' => date_default_timezone_get(),
            'reason' => $reason,
        ])));
        $added = $zip->addFile($sql, 'database.sql')
            && $this->addDirectory($zip, WWW_ROOT . 'files', 'assets/files')
            && $this->addDirectory($zip, WWW_ROOT . 'media', 'assets/media');
        // The files are read only now, so this is where a full disk or an unreadable file shows.
        // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- its failure is the exception below
        if (!@$zip->close() || !$added) {
            throw new RuntimeException('Could not finish the backup archive.');
        }
    }

    private function addDirectory(ZipArchive $zip, string $dir, string $prefix): bool
    {
        $base = realpath($dir);
        if ($base === false) {
            return true;
        }
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY,
        );
        foreach ($files as $file) {
            $path = $file->getPathname();
            if ($file->isFile() && !$zip->addFile($path, $prefix . '/' . substr($path, strlen($base) + 1))) {
                return false;
            }
        }

        return true;
    }
}
