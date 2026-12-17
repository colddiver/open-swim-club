<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use RuntimeException;
use ZipArchive;

/**
 * The text of a meet document, for the model to read (Docs/ai-assistance.md, section 6.1).
 *
 * A PDF goes through `pdftotext -layout` (poppler-utils, in the image's base stage), which keeps a
 * table's columns on one line; a `.docx` is read from its `word/document.xml`. Older formats
 * (`.doc`, `.xls`) are not read. A PDF with no text layer is a scan: `pageImages()` renders its
 * first pages for a model that reads images to transcribe.
 */
final class MeetDocumentText
{
    /** Fewer letters and digits than this in the whole text layer, and the PDF is a scan. */
    private const SCAN_BELOW = 200;

    /** A scan is transcribed this many pages at most: a meet package's facts are near the front. */
    public const MAX_SCAN_PAGES = 8;

    /** Resolution of a rendered page: enough for a model to read a table, small enough to send. */
    private const SCAN_DPI = 110;

    /** The text of a Word document, unzipped, at most: hundreds of pages. */
    private const DOCX_BYTES = 20_000_000;

    /** Seconds a poppler tool may take on one document. */
    private const TOOL_SECONDS = 60;

    /**
     * Read a document.
     *
     * @return array{text: string, scanned: bool, pages: int}
     * @throws \RuntimeException With a sentence for the page, when the document cannot be read
     */
    public static function read(string $path): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === 'pdf') {
            $text = self::run(['pdftotext', '-layout', '-enc', 'UTF-8', $path, '-']);
            $pages = self::pages($path);
            $scanned = mb_strlen((string)preg_replace('/[^\p{L}\p{N}]+/u', '', $text)) < self::SCAN_BELOW;

            return ['text' => $scanned ? '' : self::tidy($text), 'scanned' => $scanned, 'pages' => $pages];
        }
        if ($extension === 'docx') {
            return ['text' => self::tidy(self::docx($path)), 'scanned' => false, 'pages' => 0];
        }

        throw new RuntimeException(__('Only PDF and Word (.docx) documents can be read; this one is {0}.', $extension));
    }

    /**
     * A scanned PDF's first pages as PNG images, base64-encoded, for AiRequest::$images.
     *
     * @return list<array{media_type: string, data: string}>
     */
    public static function pageImages(string $path, int $maxPages = self::MAX_SCAN_PAGES): array
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'meetdoc-' . bin2hex(random_bytes(6));
        if (!mkdir($dir, 0700)) {
            throw new RuntimeException('Could not make a folder for the pages.');
        }
        try {
            self::run([
                'pdftoppm', '-png', '-gray', '-r', (string)self::SCAN_DPI,
                '-f', '1', '-l', (string)$maxPages, $path, $dir . DIRECTORY_SEPARATOR . 'page',
            ]);
            $files = glob($dir . DIRECTORY_SEPARATOR . 'page*.png') ?: [];
            natsort($files);
            $images = [];
            foreach ($files as $file) {
                $images[] = ['media_type' => 'image/png', 'data' => base64_encode((string)file_get_contents($file))];
            }

            return $images;
        } finally {
            array_map('unlink', glob($dir . DIRECTORY_SEPARATOR . '*') ?: []);
            rmdir($dir);
        }
    }

    /** How many pages a PDF has; 0 when poppler cannot say. */
    private static function pages(string $path): int
    {
        try {
            $info = self::run(['pdfinfo', $path]);
        } catch (RuntimeException) {
            return 0;
        }

        return preg_match('/^Pages:\s+(\d+)/m', $info, $m) === 1 ? (int)$m[1] : 0;
    }

    /** The paragraphs of a Word document, one per line. */
    private static function docx(string $path): string
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException(__('The Word document could not be opened.'));
        }
        $xml = $zip->getFromName('word/document.xml', self::DOCX_BYTES + 1);
        $zip->close();
        if ($xml === false) {
            throw new RuntimeException(__('The Word document could not be opened.'));
        }
        if (strlen($xml) > self::DOCX_BYTES) {
            throw new RuntimeException(__('The Word document is too big to be read.'));
        }
        $xml = str_replace(['</w:p>', '<w:br/>', '<w:tab/>', '</w:tc>'], ["\n", "\n", "\t", "\t"], $xml);

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** Trailing spaces off, runs of blank lines down to one, form feeds (page breaks) to a blank line. */
    private static function tidy(string $text): string
    {
        $text = str_replace("\f", "\n\n", $text);
        $text = (string)preg_replace('/[ \t]+$/m', '', $text);

        return trim((string)preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /**
     * Run a poppler tool with its arguments (never through a shell) and return what it printed.
     *
     * @param list<string> $command
     */
    private static function run(array $command): string
    {
        $process = proc_open(
            array_merge(['timeout', (string)self::TOOL_SECONDS], $command),
            // Its warnings go nowhere: unread in a pipe, enough of them would stop it.
            [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        if (!is_resource($process)) {
            throw new RuntimeException(__('The document could not be read on this server.'));
        }
        $out = (string)stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $code = proc_close($process);
        if ($code === 127) {
            throw new RuntimeException(
                __('The document could not be read on this server: {0} is not installed.', $command[0]),
            );
        }
        if ($code !== 0) {
            throw new RuntimeException(__('The document could not be read. It may be damaged or protected.'));
        }

        return $out;
    }
}
