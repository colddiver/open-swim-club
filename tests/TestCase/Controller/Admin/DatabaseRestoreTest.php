<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Lib\BackupManifest;
use App\Service\DatabaseDumpService;
use App\Service\SiteBackupService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Laminas\Diactoros\UploadedFile;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use ZipArchive;

/**
 * Putting a backup back: whatever members typed (BUG-42), however large it is (BUG-08), and what is
 * said and done when it fails part-way (BUG-43).
 *
 * Every restore here is of one table of its own, never of the application's.
 */
class DatabaseRestoreTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9c990000-0000-4000-8000-000000000001';
    private const TABLE = 'zz_restore_test';

    private string $asset = '';

    private string $sqlMode = '';

    /**
     * @var list<string>
     */
    private array $storedBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $c = ConnectionManager::get('test');
        $this->sqlMode = (string)$c->execute('SELECT @@SESSION.sql_mode')->fetchColumn(0);
        $this->storedBefore = $this->stored();
        $this->wipe();
        $c->execute('CREATE TABLE ' . self::TABLE . ' (id INT PRIMARY KEY, name LONGTEXT NULL)');
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'restore-admin', 'email' => 'restore@example.test', 'password' => 'x',
            'role' => 'user', 'is_superuser' => 1, 'active' => 1, 'first_name' => 'Restore', 'last_name' => 'Tester',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $this->asset = 'zz-restore-' . uniqid() . '.txt';
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN),
            'stepUpAt' => time(),
        ]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        array_map('unlink', $this->saved());
        ConnectionManager::get('test')->execute('SET SESSION sql_mode = ?', [$this->sqlMode]);
        if (is_file(WWW_ROOT . 'files' . DS . $this->asset)) {
            unlink(WWW_ROOT . 'files' . DS . $this->asset);
        }
        if (is_file(WWW_ROOT . 'files' . DS . 'zz-damaged.txt')) {
            unlink(WWW_ROOT . 'files' . DS . 'zz-damaged.txt');
        }
        parent::tearDown();
    }

    /**
     * What a member can type: each closes, or seems to close, the string around it.
     *
     * @return array<string, array{0: string|null}>
     */
    public static function typed(): array
    {
        return [
            'a backslash at the end' => ['Smith\\'],
            'two of them' => ['Smith\\\\'],
            'an apostrophe' => ["O'Brien"],
            'a backslash and an apostrophe' => ["\\'"],
            'a line that looks like a comment' => ["first\n-- second; it's the third\r\n"],
            'double quotes' => ['"quoted\\"; yes'],
            'a backtick' => ['`tick\\`;'],
            'nothing' => [''],
            'no value' => [null],
            'accents, and what looks like a parameter' => ['Élodie 🏊 ? :name'],
        ];
    }

    #[WithoutErrorHandler]
    #[DataProvider('typed')]
    public function testWhatMembersTypeComesBackAsItWas(?string $typed): void
    {
        // The row after it has what would end the statement too early.
        $rows = [1 => $typed, 2 => 'a; b'];
        foreach ($rows as $id => $name) {
            ConnectionManager::get('test')->insert(self::TABLE, ['id' => $id, 'name' => $name]);
        }
        $dump = $this->dump();
        ConnectionManager::get('test')->execute('DELETE FROM ' . self::TABLE);

        $this->runScript($dump);

        $this->assertFlashMessage('The script ran. Every statement in it succeeded.');
        $this->assertSame($rows, $this->names());
    }

    /** A table larger than the server takes in one statement. */
    #[WithoutErrorHandler]
    public function testATableLargerThanTheServersPacket(): void
    {
        $rows = $this->fillPastThePacket();
        $dump = $this->dump();
        ConnectionManager::get('test')->execute('DELETE FROM ' . self::TABLE);

        $this->runScript($dump);

        $this->assertFlashMessage('The script ran. Every statement in it succeeded.');
        $this->assertCount($rows, $this->names());
    }

    /** The same from a backup made when a table was written as one statement. */
    #[WithoutErrorHandler]
    public function testAnOlderBackupOfSuchATable(): void
    {
        $rows = $this->fillPastThePacket();
        $values = [];
        foreach ($this->names() as $id => $name) {
            $values[] = "('$id', '$name')";
        }
        ConnectionManager::get('test')->execute('DELETE FROM ' . self::TABLE);

        $this->runScript('INSERT INTO `' . self::TABLE . "` (`id`, `name`) VALUES\n" . implode(",\n", $values) . ';');

        $this->assertFlashMessage('The script ran. Every statement in it succeeded.');
        $this->assertCount($rows, $this->names());
    }

    #[WithoutErrorHandler]
    public function testAFailedFileOfInsertsChangesNothing(): void
    {
        $this->runScript('INSERT INTO ' . self::TABLE . " VALUES (1, 'kept?');\nINSERT INTO zz_no_such_table VALUES (1);");

        $this->assertStringContainsString('nothing was changed', $this->flash());
        $this->assertSame([], $this->names());
    }

    /** Creating or dropping a table commits what came before, so it cannot be taken back. */
    #[WithoutErrorHandler]
    public function testAFailureAfterATableWasReplacedSaysSo(): void
    {
        ConnectionManager::get('test')->insert(self::TABLE, ['id' => 1, 'name' => 'before']);

        $this->runScript($this->brokenDump());

        $this->assertStringNotContainsString('nothing was changed', $this->flash());
        $this->assertStringContainsString('zz_no_such_table', $this->flash());
        $this->assertStringContainsString('still in place', $this->flash());
        $this->assertSame([], $this->names());
    }

    /** The statement that fails can itself be the one that commits. */
    #[WithoutErrorHandler]
    public function testAFailureInCreatingATable(): void
    {
        $this->runScript('INSERT INTO ' . self::TABLE . " VALUES (1, 'kept');\nCREATE TABLE " . self::TABLE . ' (id INT);');

        $this->assertSame([1 => 'kept'], $this->names());
        $this->assertStringNotContainsString('nothing was changed', $this->flash());
    }

    #[WithoutErrorHandler]
    public function testABackupWhoseDatabaseFailsStopsThere(): void
    {
        $this->confirm($this->brokenDump());

        $this->assertFileDoesNotExist(WWW_ROOT . 'files' . DS . $this->asset, 'the uploads are left alone');
        $this->assertFlashElement('flash/error');
        $this->assertStringContainsString('zz_no_such_table', $this->flash());
        $this->assertStringContainsString('uploaded files were not touched', $this->flash());
        $this->assertSame('1', (string)ConnectionManager::get('test')->execute('SELECT @@foreign_key_checks')->fetchColumn(0));
    }

    #[WithoutErrorHandler]
    public function testTheSiteAsItWasIsSavedBeforeARestore(): void
    {
        ConnectionManager::get('test')->insert(self::TABLE, ['id' => 1, 'name' => 'as it was']);
        file_put_contents(WWW_ROOT . 'files' . DS . $this->asset, 'the upload as it was');

        $this->confirm($this->goodDump());

        $this->assertSame([1 => 'from the backup'], $this->names());
        $saved = $this->saved();
        $this->assertCount(1, $saved);
        $this->assertStringContainsString(basename($saved[0]), $this->flash());
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($saved[0]));
        $this->assertTrue(BackupManifest::isOurs(json_decode((string)$zip->getFromName('backup.json'), true)));
        $sql = (string)$zip->getFromName('database.sql');
        $this->assertStringContainsString("'as it was'", $sql);
        $this->assertStringContainsString('CREATE TABLE `users`', $sql);
        $this->assertSame('the upload as it was', $zip->getFromName('assets/files/' . $this->asset));
        $zip->close();

        // And it can be fetched, without being read into memory first.
        $this->post('/admin/backup/stored/download', ['name' => basename($saved[0])]);
        $this->assertResponseOk();
        $this->assertNotNull($this->_response->getFile());
    }

    #[WithoutErrorHandler]
    public function testAFailedRestoreNamesTheBackupToGoBackTo(): void
    {
        ConnectionManager::get('test')->insert(self::TABLE, ['id' => 1, 'name' => 'as it was']);

        $this->confirm($this->brokenDump());

        $this->assertCount(1, $this->saved());
        $this->assertStringContainsString(basename($this->saved()[0]), $this->flash());
    }

    #[WithoutErrorHandler]
    public function testNothingIsRestoredWhenTheSiteCannotBeSaved(): void
    {
        ConnectionManager::get('test')->insert(self::TABLE, ['id' => 1, 'name' => 'as it was']);
        $dir = SiteBackupService::dir();
        $aside = $dir . '-aside-' . uniqid();
        $moved = is_dir($dir) && rename($dir, $aside);
        file_put_contents($dir, 'not a folder');
        try {
            $this->confirm($this->goodDump());
        } finally {
            unlink($dir);
            if ($moved) {
                rename($aside, $dir);
            }
        }

        $this->assertFlashElement('flash/error');
        $this->assertStringContainsString('Nothing was changed', $this->flash());
        $this->assertSame([1 => 'as it was'], $this->names());
        $this->assertFileDoesNotExist(WWW_ROOT . 'files' . DS . $this->asset);
    }

    /** A disk that is full, or a database too broken to save, must not be what stops a repair. */
    #[WithoutErrorHandler]
    public function testSavingFirstCanBeTurnedOff(): void
    {
        $this->confirm($this->goodDump(), ['save_first' => '0']);

        $this->assertSame([1 => 'from the backup'], $this->names());
        $this->assertSame([], $this->saved());
    }

    /** A backup of another site: the result is shown where they can sign in with its accounts. */
    #[WithoutErrorHandler]
    public function testWhoeverIsNotInTheBackupIsSignedOut(): void
    {
        $path = $this->store($this->goodDump() . "DELETE FROM users WHERE id = '" . self::ADMIN . "';\n");

        $this->post('/admin/backup/restore', [
            'confirm' => 'RESTORE', 'prune_assets' => '0', 'stored' => basename($path),
        ]);

        $this->assertRedirectContains('/login');
        $this->assertStringContainsString('saved under Stored Backups', $this->flash());
        $this->assertNull($this->_requestSession->read('Auth'));
    }

    #[WithoutErrorHandler]
    public function testAStoredBackupIsRestoredWhereItIs(): void
    {
        $path = $this->store($this->goodDump());

        $this->post('/admin/backup/validate', ['stored' => basename($path)]);
        $answer = json_decode((string)$this->_response->getBody(), true);
        $this->assertTrue($answer['valid'], (string)($answer['error'] ?? ''));
        $this->assertSame(1, $answer['asset_counts']['files']);

        $this->post('/admin/backup/restore', [
            'confirm' => 'RESTORE', 'prune_assets' => '0', 'stored' => basename($path),
        ]);

        $this->assertRedirect('/admin/backup');
        $this->assertSame([1 => 'from the backup'], $this->names());
        $this->assertFileExists($path, 'a stored backup is kept');
        $this->assertCount(2, $this->saved(), 'and the site as it was is saved beside it');
    }

    #[WithoutErrorHandler]
    public function testAStoredBackupSurvivesARestoreThatFails(): void
    {
        $path = $this->store($this->brokenDump());

        $this->post('/admin/backup/restore', [
            'confirm' => 'RESTORE', 'prune_assets' => '0', 'stored' => basename($path),
        ]);

        $this->assertStringContainsString('zz_no_such_table', $this->flash());
        $this->assertFileExists($path);
    }

    /** One that is gone must not turn into a restore of whatever was uploaded earlier. */
    #[WithoutErrorHandler]
    public function testAStoredBackupThatIsGoneRestoresNothing(): void
    {
        $this->confirm($this->goodDump(), ['stored' => 'gone.zip'], kept: true);

        $this->assertFlashElement('flash/error');
        $this->assertSame([], $this->names());
        $this->assertSame([], $this->saved());
    }

    #[WithoutErrorHandler]
    public function testAStoredBackupCanBeDeleted(): void
    {
        $path = $this->store($this->goodDump());
        $other = $this->store($this->goodDump());
        $this->get('/admin/backup');
        $this->assertResponseContains('/admin/backup/stored/delete');

        $this->post('/admin/backup/stored/delete', ['name' => basename($path)]);

        $this->assertRedirect('/admin/backup');
        $this->assertFileDoesNotExist($path);
        $this->assertFileExists($other);
    }

    #[WithoutErrorHandler]
    public function testOnlyABackupCanBeDeleted(): void
    {
        $outside = TMP . 'zz-outside-' . uniqid() . '.zip';
        file_put_contents($outside, 'not in the folder');
        try {
            foreach (['../' . basename($outside), $outside, '', '.', '..'] as $name) {
                $this->post('/admin/backup/stored/delete', ['name' => $name]);
                $this->assertResponseCode(404, $name);
            }
            $this->post('/admin/backup/stored/delete', ['name' => ['x']]);
            $this->assertResponseCode(404);
            $this->assertFileExists($outside);
        } finally {
            unlink($outside);
        }
    }

    /** Half the uploads copied, and the others then deleted for not being there, would lose them. */
    #[WithoutErrorHandler]
    public function testUploadsThatCannotBeUnpackedAreLeftAlone(): void
    {
        $path = $this->store($this->goodDump(), 'a damaged upload');
        $bytes = (string)file_get_contents($path);
        file_put_contents($path, str_replace('a damaged upload', 'a DAMAGED upload', $bytes));

        $this->post('/admin/backup/restore', [
            'confirm' => 'RESTORE', 'prune_assets' => '0', 'stored' => basename($path),
        ]);

        $this->assertFlashElement('flash/warning');
        $this->assertStringContainsString('could not be unpacked', $this->flash());
        $this->assertFileDoesNotExist(WWW_ROOT . 'files' . DS . $this->asset);
    }

    /** An upload is a copy of the whole database, so one that is not used does not stay. */
    #[WithoutErrorHandler]
    public function testAnUploadThatIsCancelledIsRemoved(): void
    {
        $first = $this->validateUpload();
        $this->assertFileExists($first);

        // Another one takes its place.
        $this->session(['BackupRestoreTmpFile' => $first]);
        $second = $this->validateUpload();
        $this->assertFileDoesNotExist($first);

        $this->session(['BackupRestoreTmpFile' => $second]);
        $this->post('/admin/backup/discard');
        $this->assertResponseCode(204);
        $this->assertFileDoesNotExist($second);
        $this->assertSame('', $this->waitingUpload());
    }

    /** The window was closed instead, or the restore died with its files unpacked. */
    #[WithoutErrorHandler]
    public function testWhatWasLeftBehindIsRemovedADayLater(): void
    {
        $tmp = sys_get_temp_dir() . DS . 'osc_restore_' . uniqid();
        mkdir($tmp . 'dir');
        foreach ([$tmp . 'old', $tmp . 'new', $tmp . 'dir' . DS . 'upload.jpg'] as $file) {
            file_put_contents($file, 'x');
        }
        touch($tmp . 'old', time() - 90000);
        touch($tmp . 'dir', time() - 90000);

        $this->get('/admin/backup');

        $this->assertResponseOk();
        $this->assertFileDoesNotExist($tmp . 'old');
        $this->assertDirectoryDoesNotExist($tmp . 'dir');
        $this->assertFileExists($tmp . 'new', 'somebody may be about to confirm this one');
        unlink($tmp . 'new');
    }

    /** Sent from the disk. Held in memory, the backup of a large site could not be made at all. */
    #[WithoutErrorHandler]
    public function testABackupIsNotHeldInMemory(): void
    {
        ConnectionManager::get('test')->insert(self::TABLE, ['id' => 1, 'name' => 'in the backup']);
        $temporary = fn(): array => glob(sys_get_temp_dir() . DS . 'osc_*') ?: [];
        $before = $temporary();

        $this->post('/admin/backup/download');
        $this->assertResponseOk();
        $this->assertSame('plainfile', $this->_response->getBody()->getMetadata('wrapper_type'));
        $this->assertHeader('Content-Length', (string)$this->_response->getBody()->getSize());
        $path = (string)tempnam(sys_get_temp_dir(), 'osc_test_');
        file_put_contents($path, (string)$this->_response->getBody());
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path));
        $this->assertTrue(BackupManifest::isOurs(json_decode((string)$zip->getFromName('backup.json'), true)));
        $this->assertStringContainsString("'in the backup'", (string)$zip->getFromName('database.sql'));
        $zip->close();
        unlink($path);

        $this->post('/admin/database/export');
        $this->assertResponseOk();
        $this->assertSame('plainfile', $this->_response->getBody()->getMetadata('wrapper_type'));
        $this->assertStringContainsString("'in the backup'", (string)$this->_response->getBody());

        $this->assertSame($before, $temporary(), 'no copy of the database is left behind');
    }

    /** The container's limits have to let in what the page accepts, at the addresses it posts to. */
    #[WithoutErrorHandler]
    public function testTheServerTakesALargeBackupAtThePagesAddresses(): void
    {
        $this->get('/admin/backup');
        $this->assertResponseOk();
        $backup = (string)$this->_response->getBody();
        $this->assertSame(1, preg_match('~VALIDATE_URL = (".*?");~', $backup, $validate));
        $this->assertSame(1, preg_match('~id="restore-confirm-form" method="post" action="([^"]+)"~', $backup, $restore));
        $addresses = [json_decode($validate[1]), $restore[1], '/admin/database/restore'];

        $nginx = (string)file_get_contents(ROOT . '/docker/nginx.conf');
        preg_match_all('~location \^\~ (/admin/\S+) \{(.*?)\n        \}~s', $nginx, $m);
        $large = [];
        foreach ($m[1] as $i => $path) {
            if (preg_match('/client_max_body_size (\d+)M/', $m[2][$i], $size) && str_contains($m[2][$i], 'fastcgi_read_timeout 3600')) {
                $large[$path] = (int)$size[1];
            }
        }
        foreach ($addresses as $url) {
            $match = array_filter($large, fn(string $path): bool => str_starts_with($url, $path), ARRAY_FILTER_USE_KEY);
            $this->assertNotEmpty($match, $url);
            foreach (['php-prod.ini', 'php-dev.ini'] as $file) {
                $ini = (array)parse_ini_file(ROOT . '/docker/' . $file, false, INI_SCANNER_RAW);
                $this->assertGreaterThanOrEqual(200, (int)$ini['upload_max_filesize'], $file);
                // The body holds the file and the rest of the form.
                $this->assertGreaterThan((int)$ini['upload_max_filesize'], (int)$ini['post_max_size'], $file);
                $this->assertGreaterThanOrEqual((int)$ini['post_max_size'], min($match), $file);
            }
        }
    }

    private function fillPastThePacket(): int
    {
        $c = ConnectionManager::get('test');
        $packet = (int)$c->execute('SELECT @@max_allowed_packet')->fetchColumn(0);
        $rows = intdiv($packet, 1000000) + 2;
        for ($id = 0; $id < $rows; $id++) {
            $c->insert(self::TABLE, ['id' => $id, 'name' => str_repeat('x', 1000000)]);
        }

        return $rows;
    }

    private function dump(): string
    {
        $stream = fopen('php://temp', 'w+b');
        (new DatabaseDumpService())->writePartialDump($stream, [self::TABLE], [self::TABLE => 'full']);

        return (string)stream_get_contents($stream, null, 0);
    }

    private function goodDump(): string
    {
        return 'DROP TABLE IF EXISTS `' . self::TABLE . "`;\nCREATE TABLE `" . self::TABLE
            . "` (id INT PRIMARY KEY, name LONGTEXT NULL);\nINSERT INTO " . self::TABLE
            . " VALUES (1, 'from the backup');\n";
    }

    /**
     * @return list<string> The backups saved since the test began.
     */
    private function saved(): array
    {
        return array_values(array_diff($this->stored(), $this->storedBefore));
    }

    /**
     * @return list<string>
     */
    private function stored(): array
    {
        return glob(SiteBackupService::dir() . DS . '*.zip') ?: [];
    }

    private function brokenDump(): string
    {
        return 'DROP TABLE IF EXISTS `' . self::TABLE . "`;\nCREATE TABLE `" . self::TABLE
            . "` (id INT PRIMARY KEY, name LONGTEXT NULL);\nINSERT INTO zz_no_such_table VALUES (1);\n";
    }

    private function runScript(string $sql): void
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'osc_test_');
        file_put_contents($path, $sql);
        $this->configRequest(['files' => [
            'sql_file' => new UploadedFile($path, strlen($sql), UPLOAD_ERR_OK, 'script.sql', 'application/sql'),
        ]]);
        $this->post('/admin/database/restore');
        $this->assertRedirect('/admin/database');
        if (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * @param array<string, string> $choices
     */
    private function confirm(string $sql, array $choices = [], bool $kept = false): void
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'osc_test_');
        $this->archive($path, $sql);
        $this->session(['BackupRestoreTmpFile' => $path]);
        $this->post('/admin/backup/restore', $choices + ['confirm' => 'RESTORE', 'prune_assets' => '0']);
        $this->assertRedirect('/admin/backup');
        if ($kept) {
            unlink($path);
        }
        $this->assertFileDoesNotExist($path, 'a copy of the whole database is not left behind');
    }

    /** From the superglobal: reading the request's session empties it first (see StepUpTest). */
    private function waitingUpload(): string
    {
        return (string)($_SESSION['BackupRestoreTmpFile'] ?? '');
    }

    /**
     * Upload a backup and have it checked, without restoring it.
     */
    private function validateUpload(): string
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'osc_test_');
        $this->archive($path, $this->goodDump());
        $this->_request = []; // Two uploads in one test would be merged into one.
        $this->configRequest(['files' => [
            'backup_file' => new UploadedFile($path, (int)filesize($path), UPLOAD_ERR_OK, 'b.zip', 'application/zip'),
        ]]);
        $this->post('/admin/backup/validate');
        $this->assertResponseOk();
        $this->assertStringContainsString('"valid":true', (string)$this->_response->getBody());

        return $this->waitingUpload();
    }

    /**
     * Put a backup among the stored ones.
     */
    private function store(string $sql, string $damaged = ''): string
    {
        if (!is_dir(SiteBackupService::dir())) {
            mkdir(SiteBackupService::dir(), 0775, true);
        }
        $path = SiteBackupService::dir() . DS . 'zz-test-' . uniqid() . '.zip';
        $this->archive($path, $sql, $damaged);

        return $path;
    }

    /**
     * @param string $damaged The content of one more upload, stored as it is so that it can be found.
     */
    private function archive(string $path, string $sql, string $damaged = ''): void
    {
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('backup.json', (string)json_encode(['version' => '1', 'app' => BackupManifest::APP]));
        $zip->addFromString('database.sql', $sql);
        $zip->addFromString('assets/files/' . $this->asset, 'an upload');
        if ($damaged !== '') {
            $zip->addFromString('assets/files/zz-damaged.txt', $damaged);
            $zip->setCompressionName('assets/files/zz-damaged.txt', ZipArchive::CM_STORE);
        }
        $zip->close();
    }

    private function flash(): string
    {
        return (string)($this->_requestSession->read('Flash.flash.0.message') ?? '');
    }

    /**
     * @return array<int, string|null>
     */
    private function names(): array
    {
        return ConnectionManager::get('test')->selectQuery(['id', 'name'], self::TABLE)->orderBy(['id' => 'ASC'])
            ->execute()->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS = 1');
        $c->execute('DROP TABLE IF EXISTS ' . self::TABLE);
        $c->delete('users', ['id' => self::ADMIN]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
