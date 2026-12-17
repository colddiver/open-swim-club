<?php
declare(strict_types=1);

namespace App\Lib;

use RuntimeException;
use ZipArchive;

/**
 * A zip somebody sent, read from its bytes. PHP opens only files, so it is put in one for the
 * length of the read.
 */
final class ZipBytes
{
    /**
     * @template T
     * @param callable(\ZipArchive): T $read
     * @return T
     */
    public static function read(string $bytes, callable $read): mixed
    {
        $tmp = tempnam(sys_get_temp_dir(), 'zip');
        if ($tmp === false) {
            throw new RuntimeException(__('The zip could not be opened.'));
        }
        try {
            file_put_contents($tmp, $bytes);
            $zip = new ZipArchive();
            if ($zip->open($tmp) !== true) {
                throw new RuntimeException(__('That is not a zip file that can be opened.'));
            }
            try {
                return $read($zip);
            } finally {
                $zip->close();
            }
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }

    /**
     * The first file with one of these extensions, the extensions in order of preference.
     *
     * @param list<string> $extensions Lower case.
     * @param int $limit Files larger than this are passed over.
     * @return array{0: string, 1: string}|null What is in it, and its name.
     */
    public static function first(string $bytes, array $extensions, int $limit): ?array
    {
        return self::read($bytes, function (ZipArchive $zip) use ($extensions, $limit): ?array {
            $found = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i) ?: [];
                $name = (string)($stat['name'] ?? '');
                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (in_array($extension, $extensions, true) && (int)($stat['size'] ?? 0) <= $limit) {
                    $found[$extension] ??= $name;
                }
            }
            foreach ($extensions as $extension) {
                if (isset($found[$extension])) {
                    // Its size is what the zip says it is, so what is read is measured as well.
                    $content = $zip->getFromName($found[$extension], $limit + 1);

                    return is_string($content) && strlen($content) <= $limit ? [$content, $found[$extension]] : null;
                }
            }

            return null;
        });
    }
}
