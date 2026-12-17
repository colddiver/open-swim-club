<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Controller\Admin\Meet\MeetsController;
use App\Model\Entity\Meet;
use App\Test\TestCase\AppTestCase;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\ORM\TableRegistry;
use Feedback\Service\PageContext;
use Laminas\Diactoros\UploadedFile;
use Proffer\Lib\ImageTransform;
use Proffer\Lib\ProfferPath;
use ReflectionMethod;

/**
 * Where an upload goes is decided by the server (Docs/plugin-audit-2026-10.md, P-H1 to P-H4, F-H1).
 *
 * A member's `photo_dir` and an executive's `_pkg_dir` came back from hidden fields and named the
 * folder Proffer wrote into and later emptied: `../../evil` put a PHP file where nginx would run it,
 * and a removal or a meet deletion emptied any folder the web server could write to. Each test is
 * named for what a stranger would otherwise have got.
 */
class UploadPathConfinementTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;

    /**
     * @var list<string>
     */
    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanup) as $path) {
            if (is_file($path)) {
                unlink($path);
            } elseif (is_dir($path)) {
                rmdir($path);
            }
        }
        parent::tearDown();
    }

    public function testAPostedFolderCannotPlaceAnUploadOutsideItsField(): void
    {
        $users = TableRegistry::getTableLocator()->get('Users');
        $user = $users->newEmptyEntity();
        $user->set('photo_dir', '../../evil');
        $user->set('photo', '../shell.php');

        $path = new ProfferPath($users, $user, 'photo', ['dir' => 'photo_dir', 'root' => WWW_ROOT . 'files']);

        $this->assertStringNotContainsString('..', $path->fullPath());
        $this->assertStringStartsWith(WWW_ROOT . 'files' . DS . 'users' . DS . 'photo' . DS, $path->fullPath());
        $this->assertSame('shell.php', $path->getFilename());
    }

    public function testRemovingAPhotoCannotEmptyAFolderElsewhere(): void
    {
        $victim = TMP . 'upload-confinement-' . bin2hex(random_bytes(4));
        mkdir($victim);
        file_put_contents($victim . DS . 'keep.txt', 'still here');
        $this->cleanup[] = $victim;
        $this->cleanup[] = $victim . DS . 'keep.txt';

        $users = TableRegistry::getTableLocator()->get('Users');
        $path = new ProfferPath($users, $users->newEmptyEntity(), 'photo', ['dir' => 'photo_dir']);

        $this->assertFalse($path->deleteFiles($victim, true));
        $this->assertFileExists($victim . DS . 'keep.txt');
    }

    public function testAFormCannotSetWhereAPhotoLives(): void
    {
        $users = TableRegistry::getTableLocator()->get('Users');
        $user = $users->patchEntity($users->newEmptyEntity(), [
            'first_name' => 'Path',
            'photo' => '../../../config/app_local.php',
            'photo_dir' => '../../evil',
        ], ['validate' => false]);

        $this->assertNull($user->get('photo'));
        $this->assertNull($user->get('photo_dir'));
        $this->assertSame('Path', $user->get('first_name'));
    }

    public function testAProgramIsNotAcceptedAsAPhoto(): void
    {
        $file = TMP . 'upload-confinement-' . bin2hex(random_bytes(4));
        file_put_contents($file, "<?php echo 'hello';");
        $this->cleanup[] = $file;
        $upload = new UploadedFile($file, (int)filesize($file), UPLOAD_ERR_OK, 'face.png', 'image/png');

        foreach (['Users', 'ClubAssets'] as $alias) {
            $table = TableRegistry::getTableLocator()->get($alias);
            $entity = $table->newEntity(['photo' => $upload]);
            $this->assertArrayHasKey('image', $entity->getError('photo'), $alias);
        }
    }

    public function testAMeetDocumentMustBeWhatItsNameSays(): void
    {
        $extension = new ReflectionMethod(MeetsController::class, 'packageExtension');

        $pdf = TMP . 'upload-confinement-' . bin2hex(random_bytes(4));
        file_put_contents($pdf, "%PDF-1.7\n%%EOF\n");
        $this->cleanup[] = $pdf;
        $this->assertSame('pdf', $extension->invoke(null, $this->upload($pdf, 'Trousse.pdf'), 'Trousse.pdf'));

        $php = TMP . 'upload-confinement-' . bin2hex(random_bytes(4));
        file_put_contents($php, "<?php system(\$_GET['c']);");
        $this->cleanup[] = $php;
        $this->assertNull($extension->invoke(null, $this->upload($php, 'shell.php'), 'shell.php'));
        $this->assertNull($extension->invoke(null, $this->upload($php, 'shell.pdf'), 'shell.pdf'));
        $this->assertNull($extension->invoke(null, $this->upload($pdf, 'page.html'), 'page.html'));
    }

    public function testAMeetCanOnlyKeepADocumentFolderThisSessionUploaded(): void
    {
        $session = new Session();
        $controller = new MeetsController(new ServerRequest(['session' => $session]));
        $fromWizard = new ReflectionMethod($controller, 'packageFromWizard');

        $dir = '9b960000-0000-4000-8000-000000000001';
        $folder = WWW_ROOT . 'files' . DS . 'meets' . DS . 'meet_package_file' . DS . $dir;
        if (!is_dir($folder)) {
            mkdir($folder, 0777, true);
        }
        file_put_contents($folder . DS . 'Package.pdf', '%PDF-1.7');
        $this->cleanup[] = $folder;
        $this->cleanup[] = $folder . DS . 'Package.pdf';

        $posted = ['_pkg_dir' => $dir, '_pkg_file' => 'Package.pdf'];

        // Another meet's folder, or one never uploaded here: refused.
        $this->assertSame([null, null], $fromWizard->invoke($controller, $posted));
        $this->assertSame([null, null], $fromWizard->invoke($controller, ['_pkg_dir' => '../../../media', '_pkg_file' => 'x.pdf']));

        // The meet's own folder, when editing it, and one this session uploaded.
        $this->assertSame(['Package.pdf', $dir], $fromWizard->invoke($controller, $posted, new Meet(['meet_package_dir' => $dir])));
        $session->write('MeetPackageUploads', [$dir]);
        $this->assertSame(['Package.pdf', $dir], $fromWizard->invoke($controller, $posted));

        // A file name that climbs out of the folder: refused.
        $this->assertSame([null, null], $fromWizard->invoke($controller, ['_pkg_file' => '../Package.pdf'] + $posted));
    }

    public function testAFeedbackLinkCannotCarryScript(): void
    {
        foreach (['javascript:alert(1)', '//evil.example/x', 'https://evil.example/', '/\\evil.example'] as $from) {
            $context = PageContext::fromTrigger(new ServerRequest(['query' => ['from' => $from]]));
            $this->assertNull($context['page_url'], $from);
        }

        $context = PageContext::fromTrigger(new ServerRequest(['query' => ['from' => '/meets/view/3?tab=events']]));
        $this->assertSame('/meets/view/3?tab=events', $context['page_url']);
    }

    public function testTheCleanupCommandFindsAFolderNoRecordOwns(): void
    {
        // Both commands died on start, on a `-v` that CakePHP already defines, and behind that read
        // the behaviour's `className` as an upload field and refused every table.
        $seed = '9b960000-0000-4000-8000-0000000000aa';
        $folder = WWW_ROOT . 'files' . DS . 'clubassets' . DS . 'photo' . DS . $seed;
        if (!is_dir($folder)) {
            mkdir($folder, 0777, true);
        }
        file_put_contents($folder . DS . 'left-behind.jpg', 'x');
        $this->cleanup[] = $folder;
        $this->cleanup[] = $folder . DS . 'left-behind.jpg';

        $this->exec('proffer cleanup ClubAssets --dry-run');
        $this->assertExitSuccess();
        $this->assertOutputContains("Would remove folder `$seed`");
        $this->assertFileExists($folder . DS . 'left-behind.jpg');

        $this->exec('proffer generate ClubAssets');
        $this->assertExitSuccess();
    }

    public function testAPhotographLosesItsMetadataOnTheWayIn(): void
    {
        // A JPEG carrying an EXIF block, as a phone writes one: APP1 straight after the start marker.
        $plain = TMP . 'exif-test-' . bin2hex(random_bytes(4)) . '.jpg';
        imagejpeg(imagecreatetruecolor(8, 8), $plain);
        $this->cleanup[] = $plain;
        $bytes = (string)file_get_contents($plain);
        $exif = "Exif\0\0" . 'MM' . str_repeat("\0", 20) . 'GPS-position-of-the-pool';
        $app1 = "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif;
        file_put_contents($plain, substr($bytes, 0, 2) . $app1 . substr($bytes, 2));
        $this->assertStringContainsString('GPS-position', (string)file_get_contents($plain));

        $this->assertTrue(ImageTransform::rewriteWithoutMetadata($plain));

        $after = (string)file_get_contents($plain);
        $this->assertStringNotContainsString('GPS-position', $after);
        $this->assertNotFalse(getimagesize($plain), 'still a picture');
    }

    /** Left as it came, a picture too large to decode kept the place it was taken. */
    public function testAPictureThatCannotBeCleanedIsNotKept(): void
    {
        $tmp = TMP . 'huge-' . bin2hex(random_bytes(4)) . '.png';
        // A PNG whose header says 30,000 by 30,000.
        $header = 'IHDR' . pack('NN', 30000, 30000) . "\x08\x02\0\0\0";
        file_put_contents($tmp, "\x89PNG\r\n\x1a\n" . pack('N', 13) . $header . pack('N', crc32($header)));
        $this->cleanup[] = $tmp;
        $users = TableRegistry::getTableLocator()->get('Users');
        $user = $users->newEmptyEntity();
        $user->set('photo', $this->upload($tmp, 'huge.png'), ['setter' => false]);

        $this->assertFalse($users->save($user, ['checkRules' => false]));

        $this->assertStringContainsString('smaller copy', implode(' ', $user->getError('photo')));
        $this->assertSame([], glob(WWW_ROOT . 'files/users/photo/' . ($user->get('photo_dir') ?: 'none') . '/*') ?: []);
    }

    /** The meets' other files are beside the one the meet names, and the cleaning took them all. */
    public function testCleaningUpKeepsTheOtherFilesOfAMeet(): void
    {
        $conn = ConnectionManager::get('test');
        $root = WWW_ROOT . 'files' . DS . 'meets' . DS . 'meet_package_file' . DS;
        $conn->execute('SET FOREIGN_KEY_CHECKS=0');
        $conn->insert('meet_files', [
            'id' => 99601, 'meet_id' => 99601, 'kind' => 'events', 'name' => 'events.ev3', 'dir' => 'test-kept-99601',
            'file' => 'events.ev3', 'sha256' => str_repeat('a', 64), 'created' => '2026-01-01', 'modified' => '2026-01-01',
        ]);
        $conn->execute('SET FOREIGN_KEY_CHECKS=1');
        foreach (['test-kept-99601', 'test-orphan-99601'] as $dir) {
            mkdir($root . $dir, 0775, true);
            file_put_contents($root . $dir . DS . 'events.ev3', 'x');
            $this->cleanup[] = $root . $dir;
            $this->cleanup[] = $root . $dir . DS . 'events.ev3';
        }

        $this->exec('proffer cleanup Meets --dry-run');
        $conn->execute('DELETE FROM meet_files WHERE id = 99601');

        $this->assertExitSuccess();
        $this->assertOutputContains('test-orphan-99601');
        $this->assertOutputNotContains('test-kept-99601');
    }

    private function upload(string $path, string $name): UploadedFile
    {
        return new UploadedFile($path, (int)filesize($path), UPLOAD_ERR_OK, $name, 'application/octet-stream');
    }
}
