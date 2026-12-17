<?php
declare(strict_types=1);

namespace App\Service;

/**
 * Runs one of the site's own commands in a process of its own, from a request.
 */
final class CakeCommand
{
    /**
     * @return array{int, list<string>} The exit code, and what it printed.
     */
    public static function run(string ...$arguments): array
    {
        // PHP_BINARY is php-fpm in a request, which runs no script; the command-line one is beside it.
        $php = PHP_SAPI === 'cli' ? PHP_BINARY : PHP_BINDIR . DS . 'php';
        $command = array_map(escapeshellarg(...), [$php, ROOT . DS . 'bin' . DS . 'cake.php', ...$arguments]);
        exec('cd ' . escapeshellarg(ROOT) . ' && ' . implode(' ', $command) . ' 2>&1', $output, $code);

        return [$code, $output];
    }
}
