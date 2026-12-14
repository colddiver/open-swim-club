<?php
declare(strict_types=1);

namespace App\Command;

use App\Model\Entity\ChecksFieldNamesTrait;
use App\Model\Entity\KnownFields;
use App\Service\EntityFields\TemplateScan;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use Throwable;

/**
 * Every field name an entity or table declares must be one its table has.
 *
 *   bin/cake audit_entity_fields
 *
 * A wrong name in a declaration fails in silence. In `$_accessible`, the form's value is dropped on
 * marshal, so it is never saved: the club-event travel flag was posted as `requiresTravel` for
 * years, into a column called `requires_travel`. In a validator, the rule guards nothing. In an
 * `@property` docblock, PHPStan believes the wrong name and stops complaining about it.
 *
 * Known names are columns, association properties, translated fields, accessors, virtual fields
 * and the entity's `TRANSIENT` list ({@see KnownFields}). Reads are the other half: those are
 * caught as they happen, while debug is on, by {@see ChecksFieldNamesTrait}, which this also
 * checks every application entity has.
 */
class AuditEntityFieldsCommand extends Command
{
    /**
     * @var list<string>
     */
    private array $findings = [];

    private int $tables = 0;

    private int $templateCount = 0;

    public static function defaultName(): string
    {
        return 'audit_entity_fields';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Check the field names in entities, validators and docblocks against the schema.')
            ->addOption('quiet', ['boolean' => true, 'help' => 'Exit code only.']);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $tables = [];
        foreach ($this->tableAliases() as $alias) {
            try {
                $table = TableRegistry::getTableLocator()->get($alias);
                $table->getSchema();
            } catch (Throwable $e) {
                $this->findings[] = "{$alias}: could not be loaded — " . $e->getMessage();
                continue;
            }
            $this->tables++;
            $tables[] = $table;
            $this->checkTable($alias, $table);
        }

        $scan = new TemplateScan($tables);
        foreach ($this->templates() as $path) {
            $label = str_replace(ROOT . DS, '', $path);
            array_push($this->findings, ...$scan->file($path, $label));
            $this->templateCount++;
        }

        $ignored = self::ignored();
        $before = count($this->findings);
        $this->findings = array_values(array_filter(
            $this->findings,
            fn(string $finding) => !self::isIgnored($finding, $ignored),
        ));
        $suppressed = $before - count($this->findings);
        $suffix = $suppressed ? sprintf(' (%d set aside by config/audit_ignore.php)', $suppressed) : '';

        if ($args->getOption('quiet')) {
            return $this->findings ? static::CODE_ERROR : static::CODE_SUCCESS;
        }
        if (!$this->findings) {
            $io->success(sprintf(
                'Field names check out in %d tables, their entities and %d templates.%s',
                $this->tables,
                $this->templateCount,
                $suffix,
            ));

            return static::CODE_SUCCESS;
        }
        $io->out('');
        foreach ($this->findings as $finding) {
            $io->out('  ' . $finding);
        }
        $io->out('');
        $io->out(sprintf(
            '%d finding(s) across %d tables and %d templates.%s',
            count($this->findings),
            $this->tables,
            $this->templateCount,
            $suffix,
        ));
        $io->out('Rename to the real field, remove it, or list a deliberate one in the entity\'s TRANSIENT.');

        return static::CODE_ERROR;
    }

    private function checkTable(string $alias, Table $table): void
    {
        $known = KnownFields::forTable($table);
        $class = $table->getEntityClass();
        if (!class_exists($class) || $class === 'Cake\\ORM\\Entity') {
            return;
        }
        $reflection = new ReflectionClass($class);
        $short = $reflection->getShortName();

        $checked = in_array(ChecksFieldNamesTrait::class, $this->traitsOf($class), true);
        if (str_starts_with($class, 'App\\') && !$checked) {
            $this->findings[] = "{$short}: extends neither AppEntity nor uses ChecksFieldNamesTrait, "
                . 'so a misread field on it goes unreported';
        }

        $accessible = (array)($reflection->getDefaultProperties()['_accessible'] ?? []);
        foreach (array_keys($accessible) as $field) {
            if ($field !== '*' && !isset($known[$field]) && $field[0] !== '_') {
                $this->findings[] = "{$short}: \$_accessible names `{$field}`, which {$alias} does not have"
                    . ' (the value is dropped on save)';
            }
        }

        foreach ($table->getValidator() as $field => $rules) {
            if (!isset($known[$field])) {
                $this->findings[] = "{$alias}Table: the validator checks `{$field}`, which {$alias} does not have";
            }
        }

        $this->checkOwnReads($reflection, $short, $alias, $known);

        $doc = (string)$reflection->getDocComment();
        if (preg_match_all('/@property(?:-read|-write)?\s+\S+\s+\$(\w+)/', $doc, $m)) {
            foreach (array_unique($m[1]) as $field) {
                if (!isset($known[$field])) {
                    $this->findings[] = "{$short}: docblock declares `\${$field}`, which {$alias} does not have";
                }
            }
        }
    }

    /**
     * The entity's own reads, in its accessors and helpers: `$this->get('x')` and `$this->x`.
     *
     * An accessor that reads a renamed column returns its fallback forever, and the page that
     * shows it looks merely empty (`ClubCommitteeMember::_getCommitteeName()` read
     * `committee_id`, which is `club_committee_id`).
     *
     * @param \ReflectionClass<\Cake\Datasource\EntityInterface> $reflection
     * @param array<string, true> $known
     */
    private function checkOwnReads(ReflectionClass $reflection, string $short, string $alias, array $known): void
    {
        $file = (string)$reflection->getFileName();
        if (!str_starts_with($file, ROOT . DS)) {
            return;
        }
        $source = (string)file_get_contents($file);
        $properties = [];
        foreach ($reflection->getProperties() as $property) {
            $properties[$property->getName()] = true;
        }
        $re = '/\$this->(?:get\(\s*[\'"](\w+)[\'"]\s*\)|([a-zA-Z]\w*+)(?!\s*\())/';
        if (!preg_match_all($re, $source, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return;
        }
        $seen = [];
        foreach ($m as $match) {
            $field = ($match[1][0] ?? '') !== '' ? $match[1][0] : ($match[2][0] ?? '');
            if ($field === '' || $field[0] === '_' || isset($properties[$field])) {
                continue;
            }
            if (isset($known[$field]) || isset($seen[$field])) {
                continue;
            }
            if (method_exists($reflection->getName(), '_get' . str_replace('_', '', ucwords($field, '_')))) {
                continue;
            }
            $seen[$field] = true;
            $line = substr_count($source, "\n", 0, $match[0][1]) + 1;
            $this->findings[] = sprintf(
                '%s:%d: %s reads `%s`, which %s does not have',
                str_replace(ROOT . DS, '', $file),
                $line,
                $short,
                $field,
                $alias,
            );
        }
    }

    /**
     * Every trait the class and its parents use.
     *
     * @return list<string>
     */
    private function traitsOf(string $class): array
    {
        $traits = [];
        foreach ([$class, ...array_values(class_parents($class) ?: [])] as $each) {
            array_push($traits, ...array_values(class_uses($each) ?: []));
        }

        return $traits;
    }

    /**
     * The substrings in config/audit_ignore.php under this command's name.
     *
     * @return list<string>
     */
    public static function ignored(): array
    {
        $file = CONFIG . 'audit_ignore.php';
        $all = is_file($file) ? (array)require $file : [];

        return array_values((array)($all[static::defaultName()] ?? []));
    }

    /**
     * @param list<string> $ignored
     */
    public static function isIgnored(string $finding, array $ignored): bool
    {
        foreach ($ignored as $needle) {
            if (str_contains($finding, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every template of the application and its plugins.
     *
     * @return list<string>
     */
    private function templates(): array
    {
        $out = [];
        foreach ([ROOT . '/templates', ...(glob(ROOT . '/plugins/*/templates') ?: [])] as $root) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            );
            foreach ($files as $file) {
                if ($file->getExtension() === 'php') {
                    $out[] = $file->getPathname();
                }
            }
        }
        sort($out);

        return $out;
    }

    /**
     * @return list<string>
     */
    private function tableAliases(): array
    {
        $out = [];
        foreach (glob(APP . 'Model/Table/*Table.php') ?: [] as $file) {
            $out[] = basename($file, 'Table.php');
        }
        foreach (glob(ROOT . '/plugins/*/src/Model/Table/*Table.php') ?: [] as $file) {
            preg_match('#/plugins/([^/]+)/#', $file, $m);
            $out[] = $m[1] . '.' . basename($file, 'Table.php');
        }
        sort($out);

        return $out;
    }
}
