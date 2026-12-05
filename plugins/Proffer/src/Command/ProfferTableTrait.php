<?php
declare(strict_types=1);

namespace Proffer\Command;

use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Exception;

/**
 * Finding the table a Proffer command works on, and the upload fields configured on it.
 *
 * Both commands carried their own copy of this, and both copies read every entry of the behaviour's
 * config as an upload field -- including `className`, which CakePHP adds for a plugin-syntax behaviour
 * name -- so they refused every table there is.
 */
trait ProfferTableTrait
{
    /**
     * The table, with its Proffer config checked against its schema, or null after saying why not.
     */
    private function loadProfferTable(string $tableName, Arguments $args, ConsoleIo $io): ?Table
    {
        try {
            $table = TableRegistry::getTableLocator()->get($tableName);
        } catch (Exception $e) {
            $io->error($e->getMessage());

            return null;
        }

        if (!$table->hasBehavior('Proffer')) {
            $io->error("The table '{$table->getAlias()}' does not have the Proffer behavior attached.");

            return null;
        }

        foreach ($this->uploadFields($table) as $field => $settings) {
            if (!$table->hasField($field)) {
                $io->error("The table '{$table->getAlias()}' has no `$field` column for its upload field.");

                return null;
            }
            if (!$table->hasField($settings['dir'])) {
                $io->error("The table '{$table->getAlias()}' has no `{$settings['dir']}` column for its folder.");

                return null;
            }
        }

        if ($args->getOption('remove-behaviors')) {
            foreach (explode(',', (string)$args->getOption('remove-behaviors')) as $behavior) {
                $table->removeBehavior(trim($behavior));
            }
        }

        return $table;
    }

    /**
     * The configured upload fields: field => settings, without CakePHP's own config entries.
     *
     * @return array<string, array<string, mixed>>
     */
    private function uploadFields(Table $table): array
    {
        return array_filter(
            $table->behaviors()->get('Proffer')->getConfig(),
            static fn($settings): bool => is_array($settings) && isset($settings['dir']),
        );
    }
}
