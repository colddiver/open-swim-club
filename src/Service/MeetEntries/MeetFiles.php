<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Lib\Hytek\MeetEventsFile;
use App\Model\Entity\MeetFile;
use App\Model\Table\MeetFilesTable;
use Cake\ORM\Locator\LocatorAwareTrait;
use RuntimeException;
use Throwable;

/**
 * The host's files for a meet: its events files and its documents, as many of each as the host
 * publishes (one per day of a multi-day meet, and new versions when it corrects them).
 *
 * The rules, wherever a file arrives (Entry Files, the meet wizard, the package start page):
 *
 * - **An identical file is refused.** Identical means the same bytes (SHA-256), compared with every
 *   file the meet was ever given, a replaced or removed one included: uploading last week's
 *   version again is a mistake, not an update.
 * - **A newer version is never assumed.** A file that looks like a new version of a current one
 *   (an events file with mostly the same events, a document with the same name once version marks
 *   and dates are set aside, or nearly the same text) is kept as current beside it, and marked as
 *   suggesting it replaces it. The person decides: replace, which deletes the older file, or keep
 *   both, because a meet over several days can have a file for each. Nothing is lost by waiting.
 * - A replaced or removed file leaves the disk and keeps its row, so its fingerprint still counts.
 *   Removing an events file does not remove the events it brought: reading a file adds and
 *   corrects events, never takes one away.
 * - `meets.meet_package_dir/file` is kept as the newest current document, for what reads one.
 */
final class MeetFiles
{
    use LocatorAwareTrait;

    /** Events in common, as a share of the smaller file's, from which a file looks like a new version. */
    private const EVENTS_ALIKE = 0.6;

    /** Text alike (similar_text percent of the start of each document) from which it looks like a new version. */
    private const TEXT_ALIKE = 85.0;

    /** How much of each document's text is compared. */
    private const TEXT_COMPARED = 3000;

    private MeetFilesTable $files;

    public function __construct()
    {
        $this->files = $this->fetchTable('MeetFiles');
    }

    /**
     * Keep a file for a meet, unless it is one the meet already had.
     *
     * @return array{file: \App\Model\Entity\MeetFile|null, duplicate: \App\Model\Entity\MeetFile|null, suggests: \App\Model\Entity\MeetFile|null}
     *   `file` the new row; `duplicate` the earlier file it is identical to, when it is not kept;
     *   `suggests` the current file it looks like a new version of.
     */
    public function add(int $meetId, string $kind, string $name, string $bytes): array
    {
        $duplicate = $this->duplicateOf($meetId, hash('sha256', $bytes));
        if ($duplicate !== null) {
            return ['file' => null, 'duplicate' => $duplicate, 'suggests' => null];
        }
        $extension = self::extension($kind, $name);
        $stored = MeetPackage::storeDocument($name, $extension, $bytes);
        if ($stored === null) {
            throw new RuntimeException(__('The file {0} could not be stored.', $name));
        }

        return $this->keep($meetId, $kind, $name, $stored[0], $stored[1], $bytes);
    }

    /**
     * The extension a file is stored under. It is served from a public folder by it, and whoever
     * uploads a file names it, so only the kinds a meet's files come in are taken from the name.
     */
    private static function extension(string $kind, string $name): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($kind === MeetFilesTable::EVENTS) {
            return in_array($extension, ['ev3', 'hyv'], true) ? $extension : 'ev3';
        }

        return isset(MeetPackage::DOCUMENT_SIGNATURES[$extension]) ? $extension : 'bin';
    }

    /**
     * Keep a document the meet wizard has already stored (its own upload folder), unless the meet
     * already had it; a duplicate's folder is deleted.
     *
     * @return array{file: \App\Model\Entity\MeetFile|null, duplicate: \App\Model\Entity\MeetFile|null, suggests: \App\Model\Entity\MeetFile|null}
     */
    public function adopt(int $meetId, string $dir, string $file, ?string $name = null): array
    {
        $path = self::path($dir, $file);
        $bytes = is_file($path) ? (string)file_get_contents($path) : '';
        if ($bytes === '') {
            return ['file' => null, 'duplicate' => null, 'suggests' => null];
        }
        $existing = $this->files->find()
            ->where(['MeetFiles.meet_id' => $meetId, 'MeetFiles.dir' => $dir, 'MeetFiles.file' => $file])
            ->first();
        if ($existing instanceof MeetFile) {
            // The meet's own document, shown again by its editor: nothing new.
            return ['file' => null, 'duplicate' => null, 'suggests' => null];
        }
        $duplicate = $this->duplicateOf($meetId, hash('sha256', $bytes));
        if ($duplicate !== null) {
            MeetFilesTable::deleteFromDisk(new MeetFile(['dir' => $dir, 'file' => $file]));

            return ['file' => null, 'duplicate' => $duplicate, 'suggests' => null];
        }

        return $this->keep($meetId, MeetFilesTable::DOCUMENT, $name ?? $file, $dir, $file, $bytes);
    }

    /** The file the meet already had with these bytes, current or not. */
    public function duplicateOf(int $meetId, string $sha256): ?MeetFile
    {
        $found = $this->files->find()
            ->where(['MeetFiles.meet_id' => $meetId, 'MeetFiles.sha256' => $sha256])
            ->orderBy(['MeetFiles.id' => 'ASC'])
            ->first();

        return $found instanceof MeetFile ? $found : null;
    }

    /**
     * The newer file takes the place of the one it suggested replacing, whose copy is deleted.
     */
    public function replace(MeetFile $newer): void
    {
        $older = $newer->suggests_replacing_id !== null
            ? $this->files->find()->where(['MeetFiles.id' => $newer->suggests_replacing_id])->first()
            : null;
        if (!$older instanceof MeetFile) {
            $this->keepBoth($newer);

            return;
        }
        $this->files->getConnection()->transactional(function () use ($newer, $older): void {
            $older->status = MeetFilesTable::REPLACED;
            $older->replaced_by_id = $newer->id;
            $this->files->saveOrFail($older);
            $newer->suggests_replacing_id = null;
            $this->files->saveOrFail($newer);
            // Another file that suggested replacing the one now gone has nothing left to replace.
            // A suggestion that no longer stands, not an edit: not in Change History.
            $this->files->updateAll(
                ['suggests_replacing_id' => null],
                ['suggests_replacing_id' => $older->id],
            );
        });
        MeetFilesTable::deleteFromDisk($older);
        $this->syncDocument($newer->meet_id);
    }

    /** Both stay: a file per day, not a new version. */
    public function keepBoth(MeetFile $newer): void
    {
        $newer->suggests_replacing_id = null;
        $this->files->saveOrFail($newer);
    }

    /** The file is no longer the meet's; its copy is deleted, its row kept for its fingerprint. */
    public function remove(MeetFile $file): void
    {
        $file->status = MeetFilesTable::REMOVED;
        $file->suggests_replacing_id = null;
        $this->files->saveOrFail($file);
        // A suggestion that no longer stands, not an edit: not in Change History.
        $this->files->updateAll(['suggests_replacing_id' => null], ['suggests_replacing_id' => $file->id]);
        MeetFilesTable::deleteFromDisk($file);
        $this->syncDocument($file->meet_id);
    }

    /**
     * The meet's current files, events files first, oldest first, with what each suggests replacing.
     *
     * @return list<\App\Model\Entity\MeetFile>
     */
    public function current(int $meetId, ?string $kind = null): array
    {
        $query = $this->files->find()
            ->contain(['SuggestsReplacing', 'Creators'])
            ->where(['MeetFiles.meet_id' => $meetId, 'MeetFiles.status' => MeetFilesTable::CURRENT])
            ->orderBy(['MeetFiles.kind' => 'DESC', 'MeetFiles.created' => 'ASC', 'MeetFiles.id' => 'ASC']);
        if ($kind !== null) {
            $query->where(['MeetFiles.kind' => $kind]);
        }

        /** @var list<\App\Model\Entity\MeetFile> */
        return $query->all()->toList();
    }

    /**
     * The files the meet no longer holds, newest first.
     *
     * @return list<\App\Model\Entity\MeetFile>
     */
    public function history(int $meetId): array
    {
        /** @var list<\App\Model\Entity\MeetFile> */
        return $this->files->find()
            ->contain(['Creators'])
            ->where(['MeetFiles.meet_id' => $meetId, 'MeetFiles.status !=' => MeetFilesTable::CURRENT])
            ->orderBy(['MeetFiles.modified' => 'DESC', 'MeetFiles.id' => 'DESC'])
            ->all()
            ->toList();
    }

    /** One of the meet's files, or null. */
    public function find(int $meetId, int $fileId): ?MeetFile
    {
        $file = $this->files->find()
            ->where(['MeetFiles.id' => $fileId, 'MeetFiles.meet_id' => $meetId])
            ->first();

        return $file instanceof MeetFile ? $file : null;
    }

    /** A current file's bytes, or null when it is not on disk. */
    public static function bytes(MeetFile $file): ?string
    {
        $path = self::path((string)$file->dir, (string)$file->file);
        if ($file->status !== MeetFilesTable::CURRENT || !is_file($path)) {
            return null;
        }

        return (string)file_get_contents($path);
    }

    /**
     * The name a file goes by once what versions it are set aside: "Winter Open v2 (1).pdf" and
     * "winter-open_FINAL 2026-12-14.pdf" are both "winteropen". A day ("Day 1") is kept: it is
     * what tells one day's file from another's.
     */
    public static function stem(string $name): string
    {
        $stem = mb_strtolower(pathinfo(preg_replace('/\.txt$/i', '', $name) ?? $name, PATHINFO_FILENAME));
        // An underscore is a word character: as a separator, it would hide "_final" from \b.
        $stem = str_replace('_', ' ', $stem);
        $patterns = [
            '/\(\d+\)/u',
            '/\b\d{4}[-_.]?\d{2}[-_.]?\d{2}\b/u',
            '/\b\d{1,2}[-_.]\d{1,2}[-_.]\d{2,4}\b/u',
            '/\b(v|ver|version|rev|revision|revised|révisé|révisée|updated?|final|draft|new|nouveau|nouvelle'
                . '|maj|mise[ _-]?à[ _-]?jour|copy|copie)[ _.-]*\d*\b/u',
        ];
        $stem = (string)preg_replace($patterns, ' ', $stem);

        return (string)preg_replace('/[^\p{L}\p{N}]+/u', '', $stem);
    }

    /**
     * @return array{file: \App\Model\Entity\MeetFile, duplicate: null, suggests: \App\Model\Entity\MeetFile|null}
     */
    private function keep(int $meetId, string $kind, string $name, string $dir, string $stored, string $bytes): array
    {
        $older = $this->likelyOlder($meetId, $kind, $name, $bytes);
        $row = $this->files->newEntity([
            'meet_id' => $meetId,
            'kind' => $kind,
            'name' => mb_substr($name, 0, 255),
            'dir' => $dir,
            'file' => $stored,
            'sha256' => hash('sha256', $bytes),
            'size' => strlen($bytes),
            'status' => MeetFilesTable::CURRENT,
            'suggests_replacing_id' => $older?->id,
        ]);
        $this->files->saveOrFail($row);
        if ($kind === MeetFilesTable::DOCUMENT) {
            $this->syncDocument($meetId);
        }

        return ['file' => $row, 'duplicate' => null, 'suggests' => $older];
    }

    /** The current file of the kind that this one looks most like a new version of, or null. */
    private function likelyOlder(int $meetId, string $kind, string $name, string $bytes): ?MeetFile
    {
        $best = null;
        $bestScore = 0.0;
        $stem = self::stem($name);
        $text = null;
        foreach ($this->current($meetId, $kind) as $file) {
            $score = 0.0;
            if ($stem !== '' && self::stem($file->name) === $stem) {
                $score = 1.0;
            } elseif ($kind === MeetFilesTable::EVENTS) {
                $alike = self::eventsAlike((string)self::bytes($file), $file->name, $bytes, $name);
                $score = $alike >= self::EVENTS_ALIKE ? $alike : 0.0;
            } else {
                $text ??= self::text($bytes, $name);
                $theirs = self::text((string)self::bytes($file), $file->name);
                if ($text !== '' && $theirs !== '') {
                    similar_text($text, $theirs, $percent);
                    $score = $percent >= self::TEXT_ALIKE ? $percent / 100 : 0.0;
                }
            }
            if ($score > $bestScore) {
                $best = $file;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * The share of events two events files have in common (by number, distance, stroke and sex),
     * of the smaller one's: a corrected file keeps most of them, another day's has few or none.
     */
    private static function eventsAlike(string $a, string $aName, string $b, string $bName): float
    {
        try {
            $keys = fn(array $events): array => array_values(array_unique(array_map(
                fn(array $e): string => $e['number'] . '|' . $e['distance'] . '|' . $e['stroke'] . '|' . $e['sex'],
                $events,
            )));
            $x = $keys(MeetEventsFile::read($a, $aName)['events']);
            $y = $keys(MeetEventsFile::read($b, $bName)['events']);
        } catch (Throwable) {
            return 0.0;
        }
        $smaller = min(count($x), count($y));

        return $smaller > 0 ? count(array_intersect($x, $y)) / $smaller : 0.0;
    }

    /** The start of a document's text, whitespace folded; empty for a scan or what cannot be read. */
    private static function text(string $bytes, string $name): string
    {
        if ($bytes === '') {
            return '';
        }
        $tmp = tempnam(sys_get_temp_dir(), 'doc');
        if ($tmp === false) {
            return '';
        }
        $path = $tmp . '.' . strtolower(pathinfo($name, PATHINFO_EXTENSION));
        try {
            file_put_contents($path, $bytes);
            $document = MeetDocumentText::read($path);
            if ($document['scanned']) {
                return '';
            }

            return mb_substr((string)preg_replace('/\s+/u', ' ', $document['text']), 0, self::TEXT_COMPARED);
        } catch (Throwable) {
            return '';
        } finally {
            foreach ([$tmp, $path] as $f) {
                if (is_file($f)) {
                    unlink($f);
                }
            }
        }
    }

    /** The meet's document for what reads one: its newest current document, or none. */
    public function syncDocument(int $meetId): void
    {
        $newest = $this->files->find()
            ->where([
                'MeetFiles.meet_id' => $meetId,
                'MeetFiles.kind' => MeetFilesTable::DOCUMENT,
                'MeetFiles.status' => MeetFilesTable::CURRENT,
            ])
            ->orderBy(['MeetFiles.created' => 'DESC', 'MeetFiles.id' => 'DESC'])
            ->first();
        // Bookkeeping, not an edit of the meet: no behaviour (Proffer would try to upload it).
        // Change History has the file.
        $this->fetchTable('Meets')->updateAll(
            [
                'meet_package_dir' => $newest instanceof MeetFile ? $newest->dir : null,
                'meet_package_file' => $newest instanceof MeetFile ? $newest->file : null,
            ],
            ['id' => $meetId],
        );
    }

    private static function path(string $dir, string $file): string
    {
        return WWW_ROOT . 'files' . DS . 'meets' . DS . 'meet_package_file' . DS . $dir . DS . basename($file);
    }
}
