<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Controller\Admin\DatabaseController;
use App\Test\TestCase\AppTestCase;
use Cake\Http\ServerRequest;
use Laminas\Diactoros\UploadedFile;
use ZipArchive;

/**
 * Checking an uploaded backup leaves nothing in the temporary folder when it turns the archive
 * down. The name tempnam() reserves is a file of its own, so a path built from it (with .zip
 * added) used to leave that empty file behind every time.
 */
class DatabaseBackupTempFilesTest extends AppTestCase
{
    public function testARefusedArchiveLeavesNoTemporaryFile(): void
    {
        $upload = (string)tempnam(TMP, 'upload');
        $zip = new ZipArchive();
        $zip->open($upload, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('readme.txt', 'Not a backup.');
        $zip->close();
        $before = $this->leftovers();

        $request = (new ServerRequest(['environment' => ['REQUEST_METHOD' => 'POST']]))
            ->withUploadedFiles(['backup_file' => new UploadedFile($upload, (int)filesize($upload), UPLOAD_ERR_OK, 'backup.zip', 'application/zip')]);
        $controller = new DatabaseController($request);
        $controller->validateBackup();

        $answer = json_decode((string)$controller->getResponse()->getBody(), true);
        $this->assertFalse($answer['valid']);
        $this->assertSame($before, $this->leftovers());
        if (is_file($upload)) {
            unlink($upload);
        }
    }

    /**
     * @return list<string>
     */
    private function leftovers(): array
    {
        $files = glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'osc_restore_*') ?: [];
        sort($files);

        return $files;
    }
}
