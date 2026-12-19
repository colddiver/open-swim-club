<?php
declare(strict_types=1);

namespace App\Service;

/**
 * The browser libraries kept in the web root, and their versions, read from the files themselves: a list
 * written by hand is wrong at the next update.
 */
class FrontendLibraries
{
    /** Those older than `webroot/lib`, whose version is only in the comment a file begins with. */
    private const ELSEWHERE = [
        'monaco-editor' => ['monaco-editor/min/vs/loader.js', '/Version: ([\w.-]+)/'],
        'pickr' => ['pickr/pickr.min.js', '/Pickr ([\w.-]+)/'],
    ];

    /**
     * @param string $webroot The web root, ending in a separator
     * @return array<string, string> Version by name
     */
    public static function versions(string $webroot = WWW_ROOT): array
    {
        $found = [];
        foreach (glob($webroot . 'lib/*', GLOB_ONLYDIR) ?: [] as $folder) {
            // webroot/lib/<name>-<version>
            if (preg_match('/^(.+?)-(\d[\w.-]*)$/', basename($folder), $m)) {
                $found[$m[1]] = $m[2];
            }
        }
        foreach (self::ELSEWHERE as $name => [$file, $pattern]) {
            $start = is_readable($webroot . $file) ? (string)file_get_contents($webroot . $file, length: 1000) : '';
            if (preg_match($pattern, $start, $m)) {
                $found[$name] = $m[1];
            }
        }
        ksort($found);

        return $found;
    }
}
