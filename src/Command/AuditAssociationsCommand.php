<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Database\Connection;
use Cake\Database\Schema\Collection;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Association;
use Cake\ORM\Association\BelongsTo;
use Cake\ORM\Association\BelongsToMany;
use Cake\ORM\Association\HasMany;
use Cake\ORM\Association\HasOne;
use Cake\ORM\TableRegistry;
use RuntimeException;

/**
 * Validates every declared association against the real schema.
 *
 *   bin/cake audit_associations
 *
 * Asks the ORM what it believes rather than parsing source, so it covers
 * belongsTo and belongsToMany as well as hasMany/hasOne, and picks up
 * associations added by behaviours.
 *
 * For each association it checks that the target table exists, that the foreign
 * key column exists **on the side that actually holds it**, and that the binding
 * key exists. For belongsToMany it also checks the join table and both of its
 * keys.
 *
 * This class of defect is silent until the association is used, and then fatal.
 * An ad-hoc version of this check found six of them in one pass — including
 * MeetEventCombos → MeetRegistrationEventCombos keyed on a non-existent
 * `combo_id` while marked `dependent`, so deletes broke too. Worth re-running
 * after any rename.
 */
class AuditAssociationsCommand extends Command
{
    private array $findings = [];
    private int $checked = 0;
    private int $ignoredCount = 0;

    public static function defaultName(): string
    {
        return 'audit_associations';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Validate every declared association against the schema.')
            ->addOption('quiet', ['boolean' => true, 'help' => 'Exit code only.']);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $columns = $this->columnMap();

        foreach ($this->tableAliases() as $alias) {
            try {
                $table = TableRegistry::getTableLocator()->get($alias);
                $ownTable = $table->getTable();
            } catch (\Throwable $e) {
                $this->add("{$alias}: table class could not be loaded — " . $e->getMessage());
                continue;
            }
            if (!isset($columns[$ownTable])) {
                $this->add("{$alias}: table `{$ownTable}` does not exist in the database");
                continue;
            }

            foreach ($table->associations() as $assoc) {
                $this->checked++;
                try {
                    $this->checkAssociation($alias, $ownTable, $assoc, $columns);
                } catch (\Throwable $e) {
                    $this->add("{$alias} → {$assoc->getName()}: could not resolve — " . $e->getMessage());
                }
            }
        }

        $suffix = $this->ignoredCount
            ? sprintf(' (%d suppressed by config/audit_ignore.php)', $this->ignoredCount)
            : '';

        if ($args->getOption('quiet')) {
            return $this->findings ? static::CODE_ERROR : static::CODE_SUCCESS;
        }

        if (!$this->findings) {
            $io->success(sprintf('%d associations check out against the schema.%s', $this->checked, $suffix));

            return static::CODE_SUCCESS;
        }

        $io->out('');
        foreach ($this->findings as $f) {
            $io->out('  ' . $f);
        }
        $io->out('');
        $io->out(sprintf('%d finding(s) across %d associations.%s', count($this->findings), $this->checked, $suffix));

        return static::CODE_ERROR;
    }

    /**
     * @param array<string, array<string, true>> $columns
     */
    private function checkAssociation(string $alias, string $ownTable, Association $assoc, array $columns): void
    {
        $name = $assoc->getName();
        $targetTable = $assoc->getTarget()->getTable();
        $label = "{$alias} → {$name}";

        if (!isset($columns[$targetTable])) {
            $this->add("{$label}: target table `{$targetTable}` does not exist");

            return;
        }

        $foreignKeys = (array)$assoc->getForeignKey();

        if ($assoc instanceof BelongsToMany) {
            $junction = $assoc->junction()->getTable();
            if (!isset($columns[$junction])) {
                $this->add("{$label}: join table `{$junction}` does not exist");

                return;
            }
            foreach ($foreignKeys as $fk) {
                if (!isset($columns[$junction][$fk])) {
                    $this->add("{$label}: join table `{$junction}` has no column `{$fk}` (foreignKey)");
                }
            }
            foreach ((array)$assoc->getTargetForeignKey() as $tfk) {
                if (!isset($columns[$junction][$tfk])) {
                    $this->add("{$label}: join table `{$junction}` has no column `{$tfk}` (targetForeignKey)");
                }
            }

            return;
        }

        // belongsTo keeps the key on its own table; hasMany/hasOne on the target.
        $keyHolder = $assoc instanceof BelongsTo ? $ownTable : $targetTable;
        $holderLabel = $assoc instanceof BelongsTo ? 'own table' : 'target table';
        if (!($assoc instanceof BelongsTo || $assoc instanceof HasMany || $assoc instanceof HasOne)) {
            return;   // unknown/custom association type; nothing reliable to assert
        }

        foreach ($foreignKeys as $fk) {
            if ($fk && !isset($columns[$keyHolder][$fk])) {
                $extra = '';
                if ($assoc instanceof HasMany && $assoc->getDependent()) {
                    $extra = ' — marked dependent, so cascading deletes fail too';
                }
                $this->add("{$label}: {$holderLabel} `{$keyHolder}` has no column `{$fk}` (foreignKey){$extra}");
            }
        }

        foreach ((array)$assoc->getBindingKey() as $bk) {
            $bindingHolder = $assoc instanceof BelongsTo ? $targetTable : $ownTable;
            if ($bk && !isset($columns[$bindingHolder][$bk])) {
                $this->add("{$label}: `{$bindingHolder}` has no column `{$bk}` (bindingKey)");
            }
        }
    }

    /**
     * Every column of every table (views included), as the database has it now.
     *
     * An uncached schema collection, not `getSchemaCollection()`: with metadata caching on, that
     * one answers from the cache, which describes the schema as it was when the cache was warmed
     * -- and drift between the schema and the associations is exactly what this audit looks for.
     *
     * @return array<string, array<string, true>> table => column => true
     */
    private function columnMap(): array
    {
        $connection = ConnectionManager::get('default');
        if (!$connection instanceof Connection) {
            throw new RuntimeException('audit_associations needs the default connection to be a SQL database.');
        }
        $schema = new Collection($connection);

        $out = [];
        foreach ($schema->listTables() as $table) {
            $out[$table] = array_fill_keys($schema->describe($table)->columns(), true);
        }

        return $out;
    }

    /** @return string[] */
    private function tableAliases(): array
    {
        $files = glob(APP . 'Model/Table/*Table.php') ?: [];
        foreach (glob(ROOT . '/plugins/*/src/Model/Table/*Table.php') ?: [] as $pluginTable) {
            $files[] = $pluginTable;
        }

        $out = [];
        foreach ($files as $file) {
            $alias = basename($file, 'Table.php');
            // Plugin tables must be addressed with their plugin prefix.
            if (str_contains($file, '/plugins/')) {
                preg_match('#/plugins/([^/]+)/#', $file, $m);
                $alias = $m[1] . '.' . $alias;
            }
            $out[] = $alias;
        }
        sort($out);

        return $out;
    }

    private function add(string $detail): void
    {
        foreach ($this->ignored() as $needle) {
            if (str_contains($detail, $needle)) {
                $this->ignoredCount++;

                return;
            }
        }
        $this->findings[] = $detail;
    }

    /** @return string[] */
    private function ignored(): array
    {
        static $list = null;
        if ($list === null) {
            $file = CONFIG . 'audit_ignore.php';
            $all = is_file($file) ? (array)require $file : [];
            $list = (array)($all[static::defaultName()] ?? []);
        }

        return $list;
    }
}
