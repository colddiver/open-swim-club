<?php
declare(strict_types=1);

namespace Proffer\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * bin/cake proffer cleanup <table> [options]
 *
 * Clean up files on the filesystem that are no longer linked in the database.
 */
class ProfferCleanupCommand extends Command
{
    use ProfferTableTrait;

    public static function defaultName(): string
    {
        return 'proffer cleanup';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser
            ->setDescription('Clean up old images on the file system which are not linked in the database.')
            ->addArgument('table', [
                'help'     => 'The name of the table to clean up files for.',
                'required' => true,
            ])
            ->addOption('dry-run', [
                'short'   => 'd',
                'help'    => 'Do a dry run and don\'t delete any files.',
                'boolean' => true,
                'default' => false,
            ])
            ->addOption('remove-behaviors', [
                'help' => 'Comma-separated list of behaviors to remove before cleanup.',
            ]);

        return $parser;
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $tableName = (string)$args->getArgument('table');
        $table     = $this->loadProfferTable($tableName, $args, $io);
        if ($table === null) {
            return self::CODE_ERROR;
        }

        $dryRun  = (bool)$args->getOption('dry-run');
        $verbose = (bool)$args->getOption('verbose');

        if (!$dryRun) {
            $confirm = $io->askChoice('Are you sure? This will irreversibly delete files', ['y', 'n'], 'n');
            if (strtolower((string)$confirm) !== 'y') {
                $io->out('Aborted, no files deleted.');
                return self::CODE_SUCCESS;
            }
        } else {
            $io->out('Performing dry run cleanup.');
            $io->out('');
        }

        $tableFolder = strtolower($table->getAlias());
        foreach ($this->uploadFields($table) as $field => $settings) {
            // The folder Proffer writes this field to (ProfferPath::getFolder()), not one assumed.
            $root = rtrim((string)($settings['root'] ?? WWW_ROOT . 'files'), DS);
            $seedFolders = glob($root . DS . $tableFolder . DS . $field . DS . '*', GLOB_ONLYDIR) ?: [];

            // Folders something else keeps its files in, next to this field's.
            $others = isset($settings['othersFolders']) ? array_flip($settings['othersFolders']()) : [];

            foreach ($seedFolders as $seedFolder) {
                $seed = basename($seedFolder);
                if (isset($others[$seed])) {
                    continue;
                }
                $record = $table->unhydratedFind()
                    ->select([$field, $settings['dir']])
                    ->where([$table->aliasField($settings['dir']) => $seed])
                    ->first();

                if ($record === null) {
                    if ($dryRun) {
                        $io->out($verbose ? "Would remove folder `$seedFolder`" : "Would remove folder `$seed`");
                    } else {
                        array_map('unlink', glob($seedFolder . DS . '*') ?: []);
                        rmdir($seedFolder);
                        $io->out('Removed `' . ($verbose ? $seedFolder : $seed) . '` and its contents');
                    }

                    continue;
                }

                $targets = [(string)$record[$field]];
                foreach (array_keys($settings['thumbnailSizes'] ?? []) as $prefix) {
                    $targets[] = $prefix . '_' . $record[$field];
                }
                $filenames = array_map('basename', glob($seedFolder . DS . '*') ?: []);

                foreach (array_diff($filenames, $targets) as $file) {
                    if ($dryRun) {
                        $io->out($verbose ? "Would delete `$seedFolder" . DS . "$file`" : "Would delete `$file`");
                    } else {
                        unlink($seedFolder . DS . $file);
                        $io->out($verbose ? "Deleted `$seedFolder" . DS . "$file`" : "Deleted `$file`");
                    }
                }
            }
        }

        $io->out('');
        $io->success('Completed');

        return self::CODE_SUCCESS;
    }
}
