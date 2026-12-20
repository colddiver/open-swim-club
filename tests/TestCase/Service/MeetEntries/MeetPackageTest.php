<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\MeetEntries;

use App\Service\MeetEntries\MeetPackage;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Lib\Hytek\MeetEventsFileTest;
use App\Test\TestCase\Lib\Sdif\SdifReaderTest;
use RuntimeException;
use ZipArchive;

/**
 * A meet package as the host's site hands it over, in each shape it comes in.
 */
class MeetPackageTest extends AppTestCase
{
    public function testTheZipGivesItsEv3AndItsDocumentAndNothingElse(): void
    {
        $package = MeetPackage::open(self::zip([
            'Meet Events-Riverbend.hyv' => MeetEventsFileTest::HYV,
            'Meet Events-Riverbend.ev3' => MeetEventsFileTest::EV3,
            'Riverbend Fall Open.pdf' => '%PDF-1.7 the meet package',
            'notes.pdf' => '<html>not a PDF at all</html>',
            '../../webroot/x.php' => '<?php echo 1;',
            '__MACOSX/' => '',
        ]), 'Meet Events-Riverbend.zip');

        $this->assertSame('Meet Events-Riverbend.ev3', $package['events']['name'], 'the ev3 over the hyv');
        $this->assertSame(MeetEventsFileTest::EV3, $package['events']['bytes']);
        $this->assertSame(['Riverbend Fall Open.pdf', 'pdf'], [$package['document']['name'], $package['document']['extension']]);
        $this->assertSame(['notes.pdf', 'x.php'], $package['ignored'], 'a document that is not what it says, and anything else');
    }

    public function testAnEv3RenamedTxtByTheBrowserIsAnEv3(): void
    {
        $package = MeetPackage::open(MeetEventsFileTest::EV3, 'Meet Events-Riverbend.ev3.txt');

        $this->assertSame('Meet Events-Riverbend.ev3', $package['events']['name']);
        $this->assertNull($package['document']);
    }

    public function testAnyOtherFileIsAnEventsFileOnlyIfItReadsAsOne(): void
    {
        $this->assertNotNull(MeetPackage::open(MeetEventsFileTest::EV3, 'download.txt')['events']);

        $this->expectException(RuntimeException::class);
        MeetPackage::open("Dear swimmers,\r\nsee you there.\r\n", 'letter.txt');
    }

    public function testADocumentOnItsOwnIsTheMeetsDocument(): void
    {
        $package = MeetPackage::open('%PDF-1.4 the meet package', 'package.pdf');

        $this->assertNull($package['events']);
        $this->assertSame('package.pdf', $package['document']['name']);

        $this->expectException(RuntimeException::class);
        MeetPackage::open('<script>alert(1)</script>', 'package.pdf');
    }

    public function testAZipWithNothingUsableIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        MeetPackage::open(self::zip(['readme.html' => '<p>hi</p>']), 'package.zip');
    }

    /** A host sends one zip with the events' own zip in it: that one was left aside, and the meet had no events. */
    public function testTheEventsZipInsideThePackagesIsOpened(): void
    {
        $events = self::zip(['Meet Events.hyv' => MeetEventsFileTest::HYV, 'Meet Events.ev3' => MeetEventsFileTest::EV3, 'deeper.zip' => self::zip(['x.pdf' => '%PDF-1.7'])]);
        $package = MeetPackage::open(self::zip(['Package/Meet Events.zip' => $events, 'Package/report.pdf' => '%PDF-1.7 sessions', 'bad.zip' => 'not a zip']), 'p.zip');

        $this->assertSame(['Meet Events.ev3', 'report.pdf'], array_column($package['files'], 'name'));
        $this->assertSame(['deeper.zip', 'bad.zip'], $package['ignored'], 'one level, no deeper');
    }

    public function testAnEntryFileIsSaidToBeOne(): void
    {
        $this->expectExceptionMessage('entry file');
        MeetPackage::open(SdifReaderTest::file('PECBAC', 'Example Masters Club'), 'entries.SD3');
    }

    /** Each is held in memory until it is stored: a zip of hundreds is not a meet package. */
    public function testOnlySoManyDocumentsAreTaken(): void
    {
        $files = [];
        for ($i = 1; $i <= MeetPackage::MAX_DOCUMENTS + 3; $i++) {
            $files[sprintf('document-%02d.pdf', $i)] = '%PDF-1.7 the meet package';
        }

        $package = MeetPackage::open(self::zip($files), 'package.zip');

        $this->assertCount(MeetPackage::MAX_DOCUMENTS, $package['files']);
        $this->assertCount(3, $package['ignored'], 'and the page says which were left');
    }

    public function testDocumentsTooBigTogetherAreNotAllTaken(): void
    {
        $big = '%PDF-1.7 ' . str_repeat(' ', 19_000_000);
        $package = MeetPackage::open(self::zip(['a.pdf' => $big, 'b.pdf' => $big, 'c.pdf' => $big, 'd.pdf' => $big]), 'p.zip');

        $this->assertCount(3, $package['files']);
        $this->assertSame(['d.pdf'], $package['ignored']);
    }

    /** @param array<string, string> $files */
    private static function zip(array $files): string
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            str_ends_with($name, '/') ? $zip->addEmptyDir($name) : $zip->addFromString($name, $content);
        }
        $zip->close();
        $bytes = (string)file_get_contents($path);
        unlink($path);

        return $bytes;
    }
}
