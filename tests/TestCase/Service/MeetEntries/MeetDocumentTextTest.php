<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\MeetEntries;

use App\Service\MeetEntries\MeetDocumentText;
use App\Test\TestCase\AppTestCase;
use ReflectionMethod;
use RuntimeException;
use ZipArchive;

/**
 * The text of a meet document: a PDF's text layer, a Word file's paragraphs, a scan's pages.
 */
class MeetDocumentTextTest extends AppTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . DS . 'meetdoc-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . DS . '*') ?: []);
        rmdir($this->dir);
        parent::tearDown();
    }

    public function testAPdfIsReadFromItsTextLayer(): void
    {
        file_put_contents($this->dir . DS . 'meet.pdf', MeetDocumentSample::pdf());

        $read = MeetDocumentText::read($this->dir . DS . 'meet.pdf');

        $this->assertFalse($read['scanned']);
        $this->assertSame(1, $read['pages']);
        $this->assertStringContainsString('Entry deadline: entries are due by January 30, 2027', $read['text']);
        $this->assertStringContainsString('3 Girls 13 & Over 50 Breaststroke', $read['text'], 'a table row stays on its line');
    }

    public function testAPdfWithNoTextIsAScanWhosePagesAreRendered(): void
    {
        file_put_contents($this->dir . DS . 'scan.pdf', MeetDocumentSample::scannedPdf());

        $read = MeetDocumentText::read($this->dir . DS . 'scan.pdf');
        $pages = MeetDocumentText::pageImages($this->dir . DS . 'scan.pdf');

        $this->assertTrue($read['scanned']);
        $this->assertSame('', $read['text']);
        $this->assertCount(1, $pages);
        $this->assertSame('image/png', $pages[0]['media_type']);
        $this->assertStringStartsWith("\x89PNG", (string)base64_decode($pages[0]['data']));
        $this->assertSame([], glob(sys_get_temp_dir() . DS . 'meetdoc-*' . DS . 'page*') ?: [], 'the rendered pages are not left behind');
    }

    public function testAWordDocumentIsReadParagraphByParagraph(): void
    {
        MeetDocumentSample::docx($this->dir . DS . 'meet.docx');

        $read = MeetDocumentText::read($this->dir . DS . 'meet.docx');

        $this->assertFalse($read['scanned']);
        $this->assertStringContainsString("Riverbend Winter Invitational\nDates:", $read['text']);
        $this->assertStringContainsString('3 Girls 13 & Over 50 Breaststroke', $read['text'], 'entities decoded');
    }

    public function testOlderFormatsAreNotRead(): void
    {
        file_put_contents($this->dir . DS . 'meet.doc', 'not read');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Only PDF and Word (.docx) documents can be read');
        MeetDocumentText::read($this->dir . DS . 'meet.doc');
    }

    public function testADamagedPdfSaysSo(): void
    {
        file_put_contents($this->dir . DS . 'bad.pdf', '%PDF-1.4 this is not a pdf');

        $this->expectException(RuntimeException::class);
        MeetDocumentText::read($this->dir . DS . 'bad.pdf');
    }

    /** A tool with a lot to complain of waited for somebody to listen, until it was stopped a minute later. */
    public function testAToolThatWarnsALotIsNotWaitedFor(): void
    {
        $run = new ReflectionMethod(MeetDocumentText::class, 'run');
        $started = microtime(true);

        $this->assertSame('read', $run->invoke(null, ['sh', '-c', 'head -c 300000 /dev/zero >&2; printf read']));
        $this->assertLessThan(10, microtime(true) - $started);
    }

    /** A few kilobytes of zip can hold gigabytes of nothing. */
    public function testAWordDocumentTooBigOnceOpenedIsRefused(): void
    {
        $path = $this->dir . DS . 'bomb.docx';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('word/document.xml', '<w:p>' . str_repeat('a', 21_000_000) . '</w:p>');
        $zip->close();
        $this->assertLessThan(100_000, filesize($path));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The Word document is too big to be read.');
        MeetDocumentText::read($path);
    }
}
