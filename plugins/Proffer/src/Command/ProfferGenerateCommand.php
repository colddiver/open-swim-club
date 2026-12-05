<?php
declare(strict_types=1);

namespace Proffer\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Proffer\Lib\ImageTransform;
use Proffer\Lib\ProfferPath;
use Throwable;

/**
 * bin/cake proffer generate <table> [options]
 *
 * Regenerate thumbnails for all records in a table that has the Proffer behavior.
 */
class ProfferGenerateCommand extends Command
{
    use ProfferTableTrait;

    public static function defaultName(): string
    {
        return 'proffer generate';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser
            ->setDescription('Regenerate thumbnails for a specific table.')
            ->addArgument('table', [
                'help'     => 'The name of the table to regenerate thumbnails for.',
                'required' => true,
            ])
            ->addOption('path-class', [
                'short' => 'p',
                'help'  => 'Fully namespaced custom path class.',
            ])
            ->addOption('image-class', [
                'short' => 'i',
                'help'  => 'Fully namespaced custom image transform class.',
            ])
            ->addOption('remove-behaviors', [
                'help' => 'Comma-separated list of behaviors to remove before generating.',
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

        $verbose = (bool)$args->getOption('verbose');
        $failed = 0;

        foreach ($this->uploadFields($table) as $field => $settings) {
            if (empty($settings['thumbnailSizes'])) {
                continue;
            }
            $records = $table->find()
                ->select([$table->getPrimaryKey(), $field, $settings['dir']])
                ->where([
                    $table->aliasField($field) . ' IS NOT' => null,
                    $table->aliasField($field) . ' !=' => '',
                ]);

            foreach ($records as $item) {
                $id = $item->get($table->getPrimaryKey());
                if ($verbose) {
                    $io->out('Processing ' . $table->getAlias() . ' ' . $id);
                }

                if (!empty($args->getOption('path-class'))) {
                    $class = (string)$args->getOption('path-class');
                    $path  = new $class($table, $item, $field, $settings);
                } else {
                    $path = new ProfferPath($table, $item, $field, $settings);
                }

                if (!empty($args->getOption('image-class'))) {
                    $class     = (string)$args->getOption('image-class');
                    $transform = new $class($table, $path);
                } else {
                    $transform = new ImageTransform($table, $path);
                }

                // One file the image library cannot handle costs that file, not the rest of the run.
                try {
                    $transform->processThumbnails($settings);
                } catch (Throwable $e) {
                    $failed++;
                    $io->warning("Skipped {$table->getAlias()} $id: " . $e->getMessage());

                    continue;
                }

                if ($verbose) {
                    $io->out('Thumbnails regenerated for ' . $path->fullPath());
                } else {
                    $io->out('Thumbnails regenerated for ' . $table->getAlias() . ' ' . $item->get($field));
                }
            }
        }

        if ($failed > 0) {
            $io->out('');
            $io->warning("$failed file(s) skipped; see above.");

            return self::CODE_ERROR;
        }

        $io->out('');
        $io->success('Completed');

        return self::CODE_SUCCESS;
    }
}
