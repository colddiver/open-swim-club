<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\SvgSanitizer;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Check that every stored SVG is still clean (audit finding F7).
 *
 * SVGs are sanitised when uploaded, but a file on disk could later be replaced -- by a separate
 * upload-path flaw, a mistaken restore, a hand-edit on the server. This re-runs the sanitiser over
 * each stored SVG and reports any whose on-disk content differs from what the sanitiser would
 * produce: either it was tampered with, or it predates the sanitiser. It is the practical form of
 * "notice if a file changed", without routing every image request through PHP -- and the nginx
 * sandbox header already stops a swapped-in SVG from running script in the meantime.
 *
 *   bin/cake check_svg_integrity          # report anything that differs
 *   bin/cake check_svg_integrity --fix    # re-clean the ones that differ
 */
class CheckSvgIntegrityCommand extends Command
{
    /** Where uploaded SVGs live. The shipped defaults under webroot/img are the app's own. */
    private const ROOTS = ['media', 'files'];

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Re-check every stored SVG against the sanitiser; report or fix drift.')
            ->addOption('fix', [
                'boolean' => true,
                'help' => 'Re-clean any SVG whose stored content differs from the sanitised form.',
            ]);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $fix = (bool)$args->getOption('fix');
        $scanned = 0;
        $drift = 0;

        foreach (self::ROOTS as $root) {
            $base = WWW_ROOT . $root;
            if (!is_dir($base)) {
                continue;
            }
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            );
            foreach ($files as $file) {
                if (strtolower($file->getExtension()) !== 'svg') {
                    continue;
                }
                $scanned++;
                $path = $file->getPathname();
                $current = is_readable($path) ? (string)file_get_contents($path) : '';
                $tmp = $path . '.integrity';
                copy($path, $tmp);
                $ok = SvgSanitizer::cleanFile($tmp);
                $cleaned = $ok && is_readable($tmp) ? (string)file_get_contents($tmp) : '';
                if (is_file($tmp)) {
                    unlink($tmp);
                }

                if ($ok && $cleaned === $current) {
                    continue;
                }
                $drift++;
                $shown = str_replace(WWW_ROOT, '', $path);
                $io->out(sprintf('  %s %s', $ok ? 'differs from clean:' : 'is not valid SVG:', $shown));
                if ($fix && $ok) {
                    file_put_contents($path, $cleaned);
                }
            }
        }

        $io->out('');
        if ($drift === 0) {
            $io->success(sprintf('Scanned %d SVG file(s); all match the sanitiser.', $scanned));

            return static::CODE_SUCCESS;
        }
        if ($fix) {
            $io->success(sprintf('Re-cleaned %d of %d SVG file(s).', $drift, $scanned));

            return static::CODE_SUCCESS;
        }
        $io->warning(sprintf('%d of %d SVG file(s) differ. Re-run with --fix to re-clean them.', $drift, $scanned));

        return static::CODE_ERROR;
    }
}
