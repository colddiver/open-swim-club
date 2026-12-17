<?php
declare(strict_types=1);

namespace App\Lib;

/**
 * A path from a request, if it is one this site can safely send somebody to or link to.
 *
 * Whatever comes from the browser can name any host, or close the attribute it is printed in and open
 * a tag. A real path has its quotes, brackets and spaces encoded, so one that carries them raw is
 * refused rather than repaired.
 */
final class LocalPath
{
    public static function from(mixed $path): ?string
    {
        $path = is_string($path) ? trim($path) : '';
        $isLocal = str_starts_with($path, '/')
            && !str_starts_with($path, '//')
            && preg_match('/[\x00-\x20\x7F"\'<>`\\\\]/', $path) === 0;

        return $isLocal ? $path : null;
    }
}
