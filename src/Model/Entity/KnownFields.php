<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Table;
use Cake\Utility\Inflector;
use Cake\View\Form\EntityContext;
use ReflectionClass;
use Throwable;

/**
 * The names an entity's fields may have: what its table really holds.
 *
 * A misspelt field name fails in silence. Read, it is null, so a card never shows
 * (`$event->event_participants`, when the property is `club_event_participants`). Written, it is
 * dropped, so a flag is never saved (`requiresTravel`, when the column is `requires_travel`).
 * Both shipped and stayed for years. These are the names that are real; `audit_entity_fields`
 * holds the declarations to them, and {@see ChecksFieldNamesTrait} holds every read to them while
 * debug is on.
 *
 * A name is real when it is a column, an association's property, a translated field, a virtual
 * field or one with an accessor, or one the entity lists in its `TRANSIENT` constant: a value
 * that is never stored but travels on the entity on purpose, such as a form's
 * `password_confirm` or a count a query selects alongside the row. Names starting with `_` are
 * CakePHP's own (`_joinData`, `_translations`).
 */
final class KnownFields
{
    use LocatorAwareTrait;

    /**
     * @var array<string, array<string, true>|null>
     */
    private static array $cache = [];

    /**
     * Whether the entity's table has a field of this name.
     *
     * True whenever the answer cannot be known (no table behind the entity), so that this never
     * accuses a field it cannot check.
     */
    public static function has(EntityInterface $entity, string $field): bool
    {
        if ($field === '' || $field[0] === '_' || str_contains($field, '.')) {
            return true;
        }
        $known = self::forEntity($entity);

        // An accessor answers to any casing that camelizes to its name, as Entity::has() does.
        return $known === null
            || isset($known[$field])
            || method_exists($entity, '_get' . Inflector::camelize($field));
    }

    /**
     * Report a field read that names nothing, when debug is on; otherwise do nothing.
     *
     * A warning rather than an exception: the page still renders, and the test suite and the smoke
     * test, which both run with debug on, fail on it.
     */
    public static function check(EntityInterface $entity, string $field): void
    {
        if (!Configure::read('debug') || self::has($entity, $field)) {
            return;
        }
        $trace = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 12);
        if (self::isFormBookkeeping($trace)) {
            return;
        }
        $caller = self::caller($trace);
        trigger_error(sprintf(
            '%s %s: %s has no field "%s"%s.',
            self::WARNING,
            $caller,
            $entity::class,
            $field,
            self::suggestion($entity, $field),
        ), E_USER_WARNING);
    }

    /**
     * The prefix of every warning, so that a collector can tell these from other warnings.
     */
    public const WARNING = 'Unknown entity field at';

    /**
     * The known names for one table, or null when the entity has no table to ask.
     *
     * @return array<string, true>|null
     */
    public static function forEntity(EntityInterface $entity): ?array
    {
        $source = $entity->getSource();
        if ($source === '') {
            // Built with `new`, so nobody told it its table: guess the conventional one.
            $class = $entity::class;
            $short = substr($class, (int)strrpos($class, '\\') + 1);
            $source = str_starts_with($class, 'App\\Model\\Entity\\') ? Inflector::pluralize($short) : '';
        }
        if ($source === '') {
            return null;
        }
        if (!array_key_exists($source, self::$cache)) {
            self::$cache[$source] = self::compute($source, $entity::class);
        }

        return self::$cache[$source];
    }

    /**
     * The known names for a table, given its alias.
     *
     * @return array<string, true>
     */
    public static function forTable(Table $table): array
    {
        return self::$cache[$table->getRegistryAlias()] ??= self::fromTable($table, $table->getEntityClass());
    }

    /**
     * @return array<string, true>|null
     */
    private static function compute(string $source, string $entityClass): ?array
    {
        try {
            $locator = (new self())->getTableLocator();
            if (!$locator->exists($source) && !class_exists(self::tableClass($source))) {
                return null;
            }

            return self::fromTable($locator->get($source), $entityClass);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, true>
     */
    private static function fromTable(Table $table, string $entityClass): array
    {
        $known = array_fill_keys($table->getSchema()->columns(), true);
        foreach ($table->associations() as $association) {
            $known[$association->getProperty()] = true;
        }
        if ($table->hasBehavior('Translate')) {
            foreach ((array)$table->getBehavior('Translate')->getConfig('fields') as $field) {
                $known[$field] = true;
            }
        }
        foreach ([$entityClass, $table->getEntityClass()] as $class) {
            if (class_exists($class)) {
                $known += self::declaredByEntity($class);
            }
        }

        return $known;
    }

    /**
     * Fields the entity class makes up itself: accessors, virtual fields, TRANSIENT.
     *
     * @param class-string $class
     * @return array<string, true>
     */
    public static function declaredByEntity(string $class): array
    {
        $known = [];
        $reflection = new ReflectionClass($class);
        foreach ($reflection->getMethods() as $method) {
            if (preg_match('/^_get(\w+)$/', $method->getName(), $m)) {
                $known[Inflector::underscore($m[1])] = true;
                $known[lcfirst($m[1])] = true;
            }
        }
        $defaults = $reflection->getDefaultProperties();
        foreach ((array)($defaults['_virtual'] ?? []) as $field) {
            $known[$field] = true;
        }
        if ($reflection->hasConstant('TRANSIENT')) {
            foreach ((array)$reflection->getConstant('TRANSIENT') as $field) {
                $known[$field] = true;
            }
        }

        return $known;
    }

    /**
     * Drop what has been learnt, for a test that changes a table's associations.
     */
    public static function reset(): void
    {
        self::$cache = [];
    }

    private static function tableClass(string $source): string
    {
        [$plugin, $alias] = pluginSplit($source);

        return ($plugin ?? 'App') . '\\Model\\Table\\' . $alias . 'Table';
    }

    /**
     * Whether the read is the form helper's bookkeeping rather than a control asking for its value.
     *
     * For every control the form context also looks the name up in the entity's errors, and
     * FormProtection's own hidden fields (`_Token[fields]`, `_Token[unlocked]`, `_Token[debug]`)
     * are looked up like any other. Neither is the template naming a field: a control that does,
     * and gives no value of its own, is caught when the context fetches its value (`val`).
     *
     * @param array<array<string, mixed>> $trace
     */
    private static function isFormBookkeeping(array $trace): bool
    {
        foreach ($trace as $frame) {
            if (($frame['class'] ?? '') === EntityContext::class) {
                return ($frame['function'] ?? '') !== 'val'
                    || str_starts_with((string)($frame['args'][0] ?? ''), '_');
            }
        }

        return false;
    }

    /**
     * Where the wrong name was written: the template if a template asked (through a helper or the
     * form context), otherwise the nearest frame outside the ORM and this class.
     *
     * @param array<array<string, mixed>> $trace
     */
    private static function caller(array $trace): string
    {
        $first = null;
        foreach ($trace as $frame) {
            $file = (string)($frame['file'] ?? '');
            if (
                $file === ''
                || str_contains($file, '/vendor/')
                || str_ends_with($file, '/KnownFields.php')
                || str_ends_with($file, '/ChecksFieldNamesTrait.php')
            ) {
                continue;
            }
            $where = str_replace(ROOT . DS, '', $file) . ':' . ($frame['line'] ?? 0);
            if (str_contains($file, '/templates/')) {
                return $first === null ? $where : $where . ' (through ' . $first . ')';
            }
            $first ??= $where;
        }

        return $first ?? '(unknown)';
    }

    /**
     * " (did you mean x?)" when a known name is close, else nothing.
     */
    private static function suggestion(EntityInterface $entity, string $field): string
    {
        $wanted = strtolower(Inflector::underscore($field));
        $best = null;
        $bestDistance = 4;
        foreach (array_keys(self::forEntity($entity) ?? []) as $name) {
            $candidate = strtolower((string)$name);
            $distance = str_ends_with($candidate, '_' . $wanted) ? 1 : levenshtein($wanted, $candidate);
            if ($distance < $bestDistance) {
                [$best, $bestDistance] = [$name, $distance];
            }
        }

        return $best === null ? '' : sprintf(' (did you mean "%s"?)', $best);
    }
}
