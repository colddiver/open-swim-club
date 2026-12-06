<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Lib\Hytek\MeetEventsFile;
use Cake\Http\Session;
use RuntimeException;

/**
 * A meet events file between the request that read it and the one that uses it.
 *
 * The wizard reads the package on step 1 and makes the events when the meet is saved, several
 * pages later; Entry Files reads it, shows how the meet differs, and applies what was chosen.
 * Only the events file is kept, never the package (and the meet document, when a meet is made in
 * one go from the package), under a random name, for the session that uploaded it. It is deleted
 * when it is used or forgotten -- or, left behind by a closed tab, after a day.
 */
final class PendingEventsFiles
{
    private const SESSION_KEY = 'MeetEventsFiles';
    private const COMPARE_KEY = 'MeetEventsCompare';

    public function __construct(private readonly Session $session)
    {
    }

    /** Keep a file; the token names it from now on. */
    public function put(string $name, string $bytes): string
    {
        $token = bin2hex(random_bytes(16));
        file_put_contents(self::dir() . $token, $bytes);
        $held = (array)$this->session->read(self::SESSION_KEY);
        $held[$token] = $name;
        $this->session->write(self::SESSION_KEY, array_slice($held, -10, null, true));

        return $token;
    }

    /**
     * The file a token names, read; null if it is not this session's or is gone.
     *
     * @return array{meet: array<string, mixed>, events: list<array<string, mixed>>, format: string}|null
     */
    public function read(?string $token): ?array
    {
        $path = $this->path($token);
        if ($path === null) {
            return null;
        }
        $name = (string)((array)$this->session->read(self::SESSION_KEY))[(string)$token];
        try {
            return MeetEventsFile::read((string)file_get_contents($path), $name);
        } catch (RuntimeException) {
            return null;
        }
    }

    /**
     * A file kept as it came, not read as events: the meet document that came in the package.
     *
     * @return array{name: string, bytes: string}|null
     */
    public function bytes(?string $token): ?array
    {
        $path = $this->path($token);
        if ($path === null) {
            return null;
        }

        return [
            'name' => (string)((array)$this->session->read(self::SESSION_KEY))[(string)$token],
            'bytes' => (string)file_get_contents($path),
        ];
    }

    public function forget(?string $token): void
    {
        $path = $this->path($token);
        if ($path !== null) {
            unlink($path);
        }
        $held = (array)$this->session->read(self::SESSION_KEY);
        unset($held[(string)$token]);
        $this->session->write(self::SESSION_KEY, $held);
    }

    /** Keep a file's comparison with a meet for its Entry Files page to show. */
    public function compareLater(int $meetId, string $token): void
    {
        $this->session->write(self::COMPARE_KEY . '.' . $meetId, $token);
    }

    /** The file waiting to be compared with a meet, if there is one. */
    public function comparisonFor(int $meetId): ?string
    {
        $token = $this->session->read(self::COMPARE_KEY . '.' . $meetId);

        return is_string($token) && $this->path($token) !== null ? $token : null;
    }

    /** The comparison is done with: the file goes. */
    public function endComparison(int $meetId): void
    {
        $this->forget($this->comparisonFor($meetId));
        $this->session->delete(self::COMPARE_KEY . '.' . $meetId);
    }

    private function path(?string $token): ?string
    {
        if ($token === null || preg_match('/^[0-9a-f]{32}$/', $token) !== 1) {
            return null;
        }
        if (!array_key_exists($token, (array)$this->session->read(self::SESSION_KEY))) {
            return null;
        }
        $path = self::dir() . $token;

        return is_file($path) ? $path : null;
    }

    /** The folder they wait in; files older than a day are cleared on the way. */
    private static function dir(): string
    {
        $dir = TMP . 'meet_events' . DS;
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        foreach (glob($dir . '*') ?: [] as $old) {
            if (is_file($old) && filemtime($old) < time() - 86400) {
                unlink($old);
            }
        }

        return $dir;
    }
}
