<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Lib\Hytek\MeetEventsFile;
use App\Lib\ZipBytes;
use Cake\Utility\Text;
use RuntimeException;
use ZipArchive;

/**
 * A meet package, as the host's site hands it over: what in it can be used, and nothing else.
 *
 * It arrives as a zip of the meet events file in both its layouts (`.ev3` and `.hyv`), sometimes
 * with the meet's PDF beside them; as a bare `.ev3` or `.hyv`; or as one of those renamed
 * `.ev3.txt` by a browser that did not know the type. open() takes any of them and returns the
 * events file (the `.ev3` if there is one) and the meet's document, if any, and the names of what
 * it left alone; and under `files`, every events file and document in it, for a zip that holds one
 * of each per day of a meet (an `.ev3` and a `.hyv` of the same name are the same events).
 *
 * Nothing is extracted to disk. The zip is opened from one temporary copy, deleted before
 * returning, and each file read out of it is read into memory with a size cap -- so neither a
 * name like `../../x.php` nor a zip bomb can do anything here. A document must start with the
 * bytes its type always starts with, as one uploaded on its own must.
 */
final class MeetPackage
{
    /** What a meet document's first bytes always are, by its extension. Office's new formats are zips. */
    public const DOCUMENT_SIGNATURES = [
        'pdf' => '%PDF-',
        'doc' => "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1",
        'xls' => "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1",
        'docx' => "PK\x03\x04",
        'xlsx' => "PK\x03\x04",
    ];

    /** As MeetEventsFile allows. */
    private const EVENTS_BYTES = 1_000_000;

    /** Bigger than any meet package PDF yet seen. */
    private const DOCUMENT_BYTES = 20_000_000;

    /** How many documents one package may bring, and how much they may come to. */
    public const MAX_DOCUMENTS = 20;
    private const DOCUMENTS_BYTES = 60_000_000;

    /** How many zips inside the zip are opened. */
    private const MAX_INNER_ZIPS = 5;

    /**
     * @return array{
     *     events: array{name: string, bytes: string}|null,
     *     document: array{name: string, extension: string, bytes: string}|null,
     *     ignored: list<string>,
     *     files: list<array{kind: string, name: string, bytes: string}>,
     * }
     * @throws \RuntimeException When there is nothing in it this can use.
     */
    public static function open(string $bytes, string $fileName): array
    {
        $name = self::withoutTxt(basename(str_replace('\\', '/', $fileName)));
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $out = ['events' => null, 'document' => null, 'ignored' => [], 'files' => []];

        if (isset(self::DOCUMENT_SIGNATURES[$extension])) {
            $document = self::document($name, $bytes);
            if ($document === null) {
                throw new RuntimeException(__('That file is not the kind its name says it is.'));
            }
            $out['document'] = $document;
            $out['files'][] = ['kind' => 'document', 'name' => $document['name'], 'bytes' => $document['bytes']];

            return $out;
        }
        if (str_starts_with($bytes, "PK\x03\x04") || $extension === 'zip') {
            return self::fromZip($bytes);
        }
        if (preg_match('/^A0.{9}V3/', $bytes) === 1 || in_array($extension, ['sd3', 'cl2', 'hy3'], true)) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            throw new RuntimeException(__('That is a club’s entry file, not the host’s list of events (.ev3 or .hyv). Entries for a meet the club hosts are read on the meet’s Entry Files page.'));
        }
        if (strlen($bytes) > self::EVENTS_BYTES) {
            throw new RuntimeException(__('That file is too big to be a list of a meet’s events.'));
        }
        // A bare events file, whatever it is called: reading it is the test.
        MeetEventsFile::read($bytes, $name);
        $out['events'] = ['name' => $name, 'bytes' => $bytes];
        $out['files'][] = ['kind' => 'events', 'name' => $name, 'bytes' => $bytes];

        return $out;
    }

    /**
     * @return array{events: array{name: string, bytes: string}|null, document: array{name: string, extension: string, bytes: string}|null, ignored: list<string>, files: list<array{kind: string, name: string, bytes: string}>}
     */
    private static function fromZip(string $bytes): array
    {
        $events = [];
        $documents = [];
        $ignored = [];
        $taken = 0;
        $inner = [];
        $take = function (ZipArchive $zip, bool $outer) use (&$events, &$documents, &$ignored, &$taken, &$inner): void {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = (string)$zip->getNameIndex($i);
                if ($entry === '' || str_ends_with($entry, '/') || str_starts_with(basename($entry), '.')) {
                    continue;
                }
                $name = self::withoutTxt(basename($entry));
                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (in_array($extension, ['ev3', 'hyv'], true)) {
                    $content = $zip->getFromIndex($i, self::EVENTS_BYTES + 1);
                    if (is_string($content) && strlen($content) <= self::EVENTS_BYTES) {
                        $events[strtolower(pathinfo($name, PATHINFO_FILENAME))][$extension] = [
                            'name' => $name, 'bytes' => $content,
                        ];
                        continue;
                    }
                } elseif (isset(self::DOCUMENT_SIGNATURES[$extension])) {
                    // Its size is what the zip says it is, so what is read is measured as well.
                    $room = count($documents) >= self::MAX_DOCUMENTS
                        ? 0
                        : min(self::DOCUMENT_BYTES, self::DOCUMENTS_BYTES - $taken);
                    $fits = ($zip->statIndex($i)['size'] ?? PHP_INT_MAX) <= $room;
                    $content = $fits ? $zip->getFromIndex($i, $room + 1) : false;
                    $document = is_string($content) && strlen($content) <= $room
                        ? self::document($name, $content)
                        : null;
                    if ($document !== null) {
                        $taken += strlen($document['bytes']);
                        $documents[] = $document;
                        continue;
                    }
                } elseif ($outer && $extension === 'zip' && count($inner) < self::MAX_INNER_ZIPS) {
                    // The events zip inside the package's: hosts send both in one. One level, no deeper.
                    $content = $zip->getFromIndex($i, self::DOCUMENT_BYTES + 1);
                    if (is_string($content) && strlen($content) <= self::DOCUMENT_BYTES) {
                        $inner[] = ['name' => basename($entry), 'bytes' => $content];
                        continue;
                    }
                }
                $ignored[] = basename($entry);
            }
        };
        ZipBytes::read($bytes, fn(ZipArchive $zip) => $take($zip, true));
        foreach ($inner as $one) {
            try {
                ZipBytes::read($one['bytes'], fn(ZipArchive $zip) => $take($zip, false));
            } catch (RuntimeException) {
                $ignored[] = $one['name'];
            }
        }

        // An .ev3 and a .hyv of one name are the same events in two layouts: the .ev3 has more.
        $files = [];
        foreach ($events as $layouts) {
            $chosen = $layouts['ev3'] ?? $layouts['hyv'];
            MeetEventsFile::read($chosen['bytes'], $chosen['name']);
            $files[] = ['kind' => 'events', 'name' => $chosen['name'], 'bytes' => $chosen['bytes']];
        }
        if ($files === [] && $documents === []) {
            throw new RuntimeException(__('That zip has no meet events file (.ev3 or .hyv) in it.'));
        }
        foreach ($documents as $document) {
            $files[] = ['kind' => 'document', 'name' => $document['name'], 'bytes' => $document['bytes']];
        }
        $first = array_values(array_filter($files, fn(array $f): bool => $f['kind'] === 'events'))[0] ?? null;
        $chosen = $first !== null ? ['name' => $first['name'], 'bytes' => $first['bytes']] : null;
        $document = $documents[0] ?? null;

        return ['events' => $chosen, 'document' => $document, 'ignored' => $ignored, 'files' => $files];
    }

    /**
     * The document, if its bytes are what its name says.
     *
     * @return array{name: string, extension: string, bytes: string}|null
     */
    private static function document(string $name, string $bytes): ?array
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $signature = self::DOCUMENT_SIGNATURES[$extension] ?? null;
        if ($signature === null || !str_starts_with($bytes, $signature)) {
            return null;
        }

        return ['name' => $name, 'extension' => $extension, 'bytes' => $bytes];
    }

    /** `events.ev3.txt` is `events.ev3`; a plain `events.txt` stays as it is. */
    private static function withoutTxt(string $name): string
    {
        return (string)preg_replace('/\.(ev3|hyv)\.txt$/i', '.$1', $name);
    }

    /**
     * Keep a meet document where meets' documents live (Proffer's folders for `meet_package_file`),
     * as [dir, file] for the meet's `meet_package_dir` and `meet_package_file`; null if it cannot be.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function storeDocument(string $original, string $extension, string $bytes): ?array
    {
        $stem = preg_replace('/[^\p{L}\p{N}\-_]+/u', '_', pathinfo($original, PATHINFO_FILENAME)) ?: 'package';
        $safeName = mb_substr($stem, 0, 120) . '.' . $extension;
        $uuid = Text::uuid();
        $destDir = WWW_ROOT . 'files' . DS . 'meets' . DS . 'meet_package_file' . DS . $uuid;
        if (!is_dir($destDir) && !mkdir($destDir, 0755, true)) {
            return null;
        }
        if (file_put_contents($destDir . DS . $safeName, $bytes) === false) {
            return null;
        }

        return [$uuid, $safeName];
    }
}
