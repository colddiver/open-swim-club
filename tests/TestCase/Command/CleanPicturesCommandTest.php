<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Lib\FolderTree;
use App\Test\TestCase\AppTestCase;
use Cake\Command\Command;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;

/**
 * The pictures uploaded before they were cleaned on the way in.
 */
class CleanPicturesCommandTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;

    private const FOLDER = WWW_ROOT . 'files' . DS . 'clean-pictures-99702';

    protected function setUp(): void
    {
        parent::setUp();
        mkdir(self::FOLDER, 0777, true);
        imagejpeg(imagecreatetruecolor(8, 8), self::FOLDER . DS . 'clean.jpg');
        $jpeg = (string)file_get_contents(self::FOLDER . DS . 'clean.jpg');
        $exif = "Exif\0\0MM" . str_repeat("\0", 20) . 'GPS-position';
        $told = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
        file_put_contents(self::FOLDER . DS . 'told.jpg', $told);
        file_put_contents(self::FOLDER . DS . 'broken.jpg', substr($told, 0, 80));
    }

    protected function tearDown(): void
    {
        FolderTree::remove(self::FOLDER);
        parent::tearDown();
    }

    public function testItNamesThemAndChangesNothing(): void
    {
        $before = file_get_contents(self::FOLDER . DS . 'told.jpg');

        $this->exec('clean_pictures files/clean-pictures-99702');

        $this->assertExitCode(Command::CODE_ERROR);
        $this->assertOutputContains('clean-pictures-99702' . DS . 'told.jpg');
        $this->assertOutputNotContains('clean-pictures-99702' . DS . 'clean.jpg');
        $this->assertSame($before, file_get_contents(self::FOLDER . DS . 'told.jpg'));
    }

    public function testItCleansThemWhereTheyAre(): void
    {
        $clean = file_get_contents(self::FOLDER . DS . 'clean.jpg');
        $broken = file_get_contents(self::FOLDER . DS . 'broken.jpg');

        $this->exec('clean_pictures --fix files/clean-pictures-99702');

        $this->assertStringNotContainsString('GPS', (string)file_get_contents(self::FOLDER . DS . 'told.jpg'));
        $this->assertNotFalse(getimagesize(self::FOLDER . DS . 'told.jpg'));
        $this->assertSame($clean, file_get_contents(self::FOLDER . DS . 'clean.jpg'), 'nothing to take out');
        $this->assertSame($broken, file_get_contents(self::FOLDER . DS . 'broken.jpg'), 'left for somebody to see to');
        $this->assertExitCode(Command::CODE_ERROR);
        $left = array_values(array_diff(scandir(self::FOLDER) ?: [], ['.', '..']));
        $this->assertSame(['broken.jpg', 'clean.jpg', 'told.jpg'], $left, 'no copy is left behind');
    }
}
