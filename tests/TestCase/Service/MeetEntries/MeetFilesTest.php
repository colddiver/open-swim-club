<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\MeetEntries;

use App\Model\Entity\MeetFile;
use App\Model\Table\MeetFilesTable;
use App\Service\MeetEntries\MeetFiles;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Lib\Hytek\MeetEventsFileTest;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The host's files a meet holds: an identical file is refused, a new version is never assumed.
 */
class MeetFilesTest extends AppTestCase
{
    private const MEET = 96411;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        ConnectionManager::get('test')->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 1, 'start_datetime' => '2026-11-14 08:00:00',
            'end_datetime' => '2026-11-15 17:00:00', 'age_rule' => 'age_on_dec31', 'is_published' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testAnIdenticalFileIsRefusedEvenOnceItIsReplaced(): void
    {
        $files = new MeetFiles();
        $first = $files->add(self::MEET, MeetFilesTable::DOCUMENT, 'Meet Package.pdf', self::pdf('one'));
        $this->assertNotNull($first['file']);
        $this->assertFileExists(self::path($first['file']));

        $again = $files->add(self::MEET, MeetFilesTable::DOCUMENT, 'Copy of the package.pdf', self::pdf('one'));
        $this->assertNull($again['file']);
        $this->assertSame($first['file']->id, $again['duplicate']?->id, 'the same bytes under another name');

        $newer = $files->add(self::MEET, MeetFilesTable::DOCUMENT, 'Meet Package v2.pdf', self::pdf('two'));
        $this->assertSame($first['file']->id, $newer['suggests']?->id, 'a new version is suggested, not assumed');
        $this->assertCount(2, $files->current(self::MEET), 'both stay until the person decides');

        $files->replace($newer['file']);
        $this->assertSame(['Meet Package v2.pdf'], array_map(fn($f) => $f->name, $files->current(self::MEET)));
        $this->assertFileDoesNotExist(self::path($first['file']), 'the older copy is deleted');
        $meet = TableRegistry::getTableLocator()->get('Meets')->get(self::MEET);
        $this->assertSame($newer['file']->dir, $meet->meet_package_dir, 'the meet’s document is the newest');

        $old = $files->add(self::MEET, MeetFilesTable::DOCUMENT, 'Meet Package.pdf', self::pdf('one'));
        $this->assertNull($old['file'], 'last week’s version is not taken again');
        $this->assertSame(MeetFilesTable::REPLACED, $old['duplicate']?->status);
    }

    public function testAnotherDaysFileIsKeptBeside(): void
    {
        $files = new MeetFiles();
        $saturday = $files->add(self::MEET, MeetFilesTable::EVENTS, 'Day 1 events.ev3', MeetEventsFileTest::EV3);
        $sunday = $files->add(self::MEET, MeetFilesTable::EVENTS, 'Day 2 events.ev3', self::otherDay());
        $this->assertNull($sunday['suggests'], 'another day’s events are not a new version');

        $corrected = str_replace('09:00AM', '09:30AM', MeetEventsFileTest::EV3);
        $newer = $files->add(self::MEET, MeetFilesTable::EVENTS, 'Fall Open corrected.ev3', $corrected);
        $this->assertSame($saturday['file']?->id, $newer['suggests']?->id, 'the same events, moved: a new version of day 1');

        $files->keepBoth($newer['file']);
        $this->assertCount(3, $files->current(self::MEET));
        $this->assertNull($files->find(self::MEET, (int)$newer['file']->id)?->suggests_replacing_id);
    }

    /**
     * The folder is public: an events file that is also a web page must not be served as one. The
     * uploader chooses the name, so the name does not choose the extension.
     */
    #[DataProvider('extensions')]
    public function testAnEventsFileIsNeverStoredAsAPage(string $name, string $expected): void
    {
        $added = (new MeetFiles())->add(self::MEET, MeetFilesTable::EVENTS, $name, MeetEventsFileTest::EV3);

        $this->assertSame($expected, pathinfo((string)$added['file']?->file, PATHINFO_EXTENSION));
        $this->assertSame($name, $added['file']?->name, 'it is still listed under the name it came with');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function extensions(): array
    {
        return [
            'its own' => ['events.ev3', 'ev3'],
            'the older layout' => ['events.HYV', 'hyv'],
            'a page' => ['events.xml', 'ev3'],
            'an image that runs script' => ['events.svg', 'ev3'],
            'none' => ['events', 'ev3'],
        ];
    }

    public function testARemovedFileLeavesTheDiskAndKeepsItsFingerprint(): void
    {
        $files = new MeetFiles();
        $added = $files->add(self::MEET, MeetFilesTable::DOCUMENT, 'Meet Package.pdf', self::pdf('one'));
        $files->remove($added['file']);
        $this->assertSame([], $files->current(self::MEET));
        $this->assertFileDoesNotExist(self::path($added['file']));
        $this->assertNull(TableRegistry::getTableLocator()->get('Meets')->get(self::MEET)->meet_package_file);
        $this->assertSame(MeetFilesTable::REMOVED, $files->add(self::MEET, MeetFilesTable::DOCUMENT, 'x.pdf', self::pdf('one'))['duplicate']?->status);
    }

    public function testDeletingTheMeetDeletesItsFiles(): void
    {
        $added = (new MeetFiles())->add(self::MEET, MeetFilesTable::DOCUMENT, 'Meet Package.pdf', self::pdf('one'));
        $meets = TableRegistry::getTableLocator()->get('Meets');
        $meets->delete($meets->get(self::MEET));
        $this->assertFileDoesNotExist(self::path($added['file']));
        $this->assertSame(0, TableRegistry::getTableLocator()->get('MeetFiles')->find()->where(['meet_id' => self::MEET])->count());
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function names(): array
    {
        return [
            'a version mark' => ['Winter Open.pdf', 'Winter Open v2.pdf', true],
            'a browser copy' => ['Winter Open.pdf', 'Winter Open (1).pdf', true],
            'a date and final' => ['winter-open.pdf', 'Winter_Open_FINAL 2026-12-14.pdf', true],
            'French' => ['Invitation.pdf', 'Invitation révisée.pdf', true],
            'another day' => ['Winter Open Day 1.ev3', 'Winter Open Day 2.ev3', false],
            'another document' => ['Winter Open.pdf', 'Warm-up lanes.pdf', false],
        ];
    }

    #[DataProvider('names')]
    public function testAStemSetsVersionsAside(string $a, string $b, bool $same): void
    {
        $this->assertSame($same, MeetFiles::stem($a) === MeetFiles::stem($b));
    }

    /** A PDF whose bytes differ by `$text`, and whose text layer is too short to compare. */
    private static function pdf(string $text): string
    {
        return "%PDF-1.4\n% " . $text . "\n%%EOF\n";
    }

    /** Day 2 of the meet: other events. */
    private static function otherDay(): string
    {
        $lines = explode("\r\n", MeetEventsFileTest::EV3);

        return $lines[0] . "\r\n"
            . "4;4;F;1;I;F;0;109;100;B;0;;;N;0;;;;;;;3;4;2;09:00AM;S;6;5;2;0*>\r\n"
            . "5;5;F;1;I;M;0;109;400;E;0;;;N;0;;;;;;;3;5;2;09:00AM;S;6;5;2;0*>\r\n";
    }

    private static function path(MeetFile $file): string
    {
        return WWW_ROOT . 'files' . DS . 'meets' . DS . 'meet_package_file' . DS . $file->dir . DS . $file->file;
    }

    private function wipe(): void
    {
        $files = TableRegistry::getTableLocator()->get('MeetFiles');
        foreach ($files->find()->where(['meet_id' => self::MEET])->all() as $file) {
            $files->delete($file);
        }
        ConnectionManager::get('test')->deleteQuery('meets')->where(['id' => self::MEET])->execute();
    }
}
