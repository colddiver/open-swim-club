<?php
declare(strict_types=1);

namespace App\Lib;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A folder and everything in it.
 */
final class FolderTree
{
    /**
     * Remove it. A link is removed, not what it leads to. What cannot be removed is left, and is not
     * in the count.
     *
     * @return int How many files and links were removed.
     */
    public static function remove(string $dir): int
    {
        if (is_link($dir)) {
            return (int)self::quietly(unlink(...), $dir);
        }
        if (!is_dir($dir)) {
            return 0;
        }

        $removed = 0;
        $inside = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($inside as $item) {
            if ($item->isDir() && !$item->isLink()) {
                self::quietly(rmdir(...), $item->getPathname());
            } else {
                $removed += (int)self::quietly(unlink(...), $item->getPathname());
            }
        }
        self::quietly(rmdir(...), $dir);

        return $removed;
    }

    /**
     * @param callable(string): bool $remove
     */
    private static function quietly(callable $remove, string $path): bool
    {
        set_error_handler(static fn(): bool => true);
        try {
            return $remove($path);
        } finally {
            restore_error_handler();
        }
    }
}
