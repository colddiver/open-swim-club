<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\ServableImage;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Take out of the pictures already on the site what a camera wrote in them, the place they were
 * taken included. Those uploaded now are cleaned on the way in; older ones were not.
 *
 *   bin/cake clean_pictures          # name the ones that carry any
 *   bin/cake clean_pictures --fix    # rewrite them where they are, under the same name
 */
class CleanPicturesCommand extends Command
{
    private const ROOTS = ['media', 'files'];
    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'avif'];

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Find stored pictures that still say where or how they were taken.')
            ->addArgument('folder', [
                'help' => 'Only this folder of webroot, such as files/users. All of them otherwise.',
            ])
            ->addOption('fix', ['boolean' => true, 'help' => 'Take it out of them. Make a backup first.']);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $found = $cleaned = 0;
        $folder = $args->getArgument('folder');
        foreach ($folder !== null ? [trim($folder, '/')] : self::ROOTS as $root) {
            foreach ($this->pictures(WWW_ROOT . $root) as $path) {
                if (!$this->saysHowItWasTaken($path)) {
                    continue;
                }
                $found++;
                $done = $args->getOption('fix') && $this->clean($path);
                $cleaned += (int)$done;
                $io->out(sprintf('  %s %s', $done ? 'cleaned:' : 'found:  ', str_replace(WWW_ROOT, '', $path)));
            }
        }

        if ($found === $cleaned) {
            $io->success(sprintf('%d picture(s) cleaned; none left that says where it was taken.', $cleaned));

            return static::CODE_SUCCESS;
        }
        $io->warning($args->getOption('fix')
            ? sprintf('%d of %d could not be cleaned: replace them by hand.', $found - $cleaned, $found)
            : sprintf('%d picture(s) found. Run again with --fix to clean them.', $found));

        return static::CODE_ERROR;
    }

    /**
     * @return iterable<string>
     */
    private function pictures(string $folder): iterable
    {
        if (!is_dir($folder)) {
            return;
        }
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
        );
        foreach ($files as $file) {
            if ($file->isFile() && in_array(strtolower($file->getExtension()), self::EXTENSIONS, true)) {
                yield $file->getPathname();
            }
        }
    }

    /** The marks of EXIF, in a JPEG, a PNG, a WebP or an AVIF, and of XMP. */
    private function saysHowItWasTaken(string $path): bool
    {
        $marks = '/Exif\x00\x00|eXIf|EXIF|infe.{8}Exif|rdf:RDF|rdf\+xml/s';

        return is_readable($path) && preg_match($marks, (string)file_get_contents($path)) === 1;
    }

    /** On a copy, so a picture that cannot be rewritten stays as it was. */
    private function clean(string $path): bool
    {
        $copy = dirname($path) . DS . 'cleaning-' . basename($path);
        copy($path, $copy);
        if (ServableImage::withoutMetadata($copy) && !$this->saysHowItWasTaken($copy)) {
            $mode = fileperms($path);
            rename($copy, $path);
            chmod($path, $mode === false ? 0644 : $mode & 0777);

            return true;
        }
        unlink($copy);

        return false;
    }
}
