<?php
declare(strict_types=1);

namespace App\Service\EntityFields;

use App\Model\Entity\KnownFields;
use Cake\ORM\Association;
use Cake\ORM\Table;

/**
 * Reads of entity fields in templates, checked without rendering anything.
 *
 * The runtime check ({@see \App\Model\Entity\ChecksFieldNamesTrait}) only sees what a page renders,
 * and the smoke test can only render what the reference data has rows for: a misspelt field on
 * the edit screen of a record the reference club never made goes unseen. This reads the source
 * instead, as far as a template says what its variables are:
 *
 * - `@var \App\Model\Entity\Meet $meet` (or `Meet[]`, `iterable<Meet>`) types a variable;
 * - `foreach ($meets as $m)` types `$m` when `$meets` is a typed list, and
 *   `foreach ($meet->meet_sessions as $s)` when `meet_sessions` is an association;
 * - `$meet->field` and `$meet->association->field` are checked along the way;
 * - `Form->control('field'` after `Form->create($meet` is checked against `$meet`;
 * - `List->index('Meets', $fields` checks the dotted paths in the `$fields` array.
 *
 * A variable it cannot type is skipped, so it under-reports rather than guesses.
 */
final class TemplateScan
{
    /**
     * @var array<class-string, \Cake\ORM\Table>
     */
    private array $tablesByEntity = [];

    /**
     * @var array<string, \Cake\ORM\Table>
     */
    private array $tablesByAlias = [];

    /**
     * @param iterable<\Cake\ORM\Table> $tables Every table of the application and its plugins.
     */
    public function __construct(iterable $tables)
    {
        foreach ($tables as $table) {
            $this->tablesByAlias[$table->getRegistryAlias()] = $table;
            $this->tablesByEntity[$table->getEntityClass()] ??= $table;
        }
    }

    /**
     * Findings for one template, as "file:line: message".
     *
     * @return list<string>
     */
    public function file(string $path, string $label): array
    {
        $original = (string)file_get_contents($path);
        $findings = [];
        // Types come from the docblocks; everything else is read with comments blanked out
        // (same length, same lines), so that a note quoting an old name is not a finding.
        $types = $this->declaredTypes($original, $label, $findings);
        $source = $this->withoutComments($original);
        $types += $this->loopTypes($source, $types);

        foreach ($types as $var => $class) {
            // Whole chains only (possessive), then a trailing method call is dropped: in
            // `$report->created->i18nFormat(` the fields are `created`, not `i18nFormat`.
            $pattern = '/\$' . preg_quote($var, '/') . '\b((?:\??->[A-Za-z_]\w*+)++)(\s*\()?/';
            if (!preg_match_all($pattern, $source, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($m as $match) {
                [$chain, $offset] = $match[1];
                $parts = $this->parts($chain);
                if (isset($match[2]) && $match[2][0] !== '') {
                    array_pop($parts);
                }
                $problem = $this->checkChain($class, $parts);
                if ($problem !== null) {
                    $line = $this->line($source, $offset);
                    $findings[] = sprintf('%s:%d: $%s%s — %s', $label, $line, $var, $chain, $problem);
                }
            }
        }

        foreach ($this->formControls($source, $types) as [$class, $field, $offset]) {
            if (!$this->knows($class, $field)) {
                $findings[] = sprintf(
                    '%s:%d: form control `%s` — %s has no such field, so what is typed is not saved',
                    $label,
                    $this->line($source, $offset),
                    $field,
                    $this->short($class),
                );
            }
        }

        foreach ($this->listPaths($source) as [$alias, $path, $offset]) {
            $table = $this->tablesByAlias[$alias] ?? null;
            if ($table === null) {
                continue;
            }
            $problem = $this->checkChain($table->getEntityClass(), explode('.', $path));
            if ($problem !== null) {
                $line = $this->line($source, $offset);
                $findings[] = sprintf('%s:%d: list column `%s` — %s', $label, $line, $path, $problem);
            }
        }

        return array_values(array_unique($findings));
    }

    /**
     * Variables a docblock types as an entity or a list of one.
     *
     * @param list<string> $findings
     * @return array<string, class-string>
     */
    private function declaredTypes(string $source, string $label, array &$findings): array
    {
        $types = [];
        $re = '/@var\s+([^\s$]+)\s+\$(\w+)/';
        if (!preg_match_all($re, $source, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return [];
        }
        foreach ($m as $match) {
            $type = $match[1][0];
            $var = $match[2][0];
            if (!preg_match('/\\\\?((?:[A-Z]\w*\\\\)+Model\\\\Entity\\\\\w+)/', $type, $t)) {
                continue;
            }
            $class = $t[1];
            if (!class_exists($class)) {
                $findings[] = sprintf(
                    '%s:%d: @var names %s, which does not exist',
                    $label,
                    $this->line($source, $match[0][1]),
                    $class,
                );
                continue;
            }
            $types[$var] = $class;
        }

        return $types;
    }

    /**
     * Loop variables over typed lists and over association properties of typed entities.
     *
     * @param array<string, class-string> $types
     * @return array<string, class-string>
     */
    private function loopTypes(string $source, array $types): array
    {
        $found = [];
        $re = '/foreach\s*\(\s*\$(\w+)((?:\??->\w+)*)\s+as\s+(?:\$\w+\s*=>\s*)?\$(\w+)\s*\)/';
        if (!preg_match_all($re, $source, $m, PREG_SET_ORDER)) {
            return [];
        }
        foreach ($m as [, $var, $chain, $item]) {
            $class = $types[$var] ?? $found[$var] ?? null;
            if ($class === null || isset($types[$item])) {
                continue;
            }
            $parts = $this->parts($chain);
            $target = $this->follow($class, $parts);
            if ($target !== null) {
                $found[$item] = $target;
            }
        }

        return $found;
    }

    /**
     * The entity class at the end of a chain of association properties, or null.
     *
     * @param class-string $class
     * @param list<string> $parts
     * @return class-string|null
     */
    private function follow(string $class, array $parts): ?string
    {
        foreach ($parts as $part) {
            $association = $this->association($class, $part);
            if ($association === null) {
                return null;
            }
            $class = $association->getTarget()->getEntityClass();
        }

        return $class;
    }

    /**
     * Problem with reading this chain of fields from an entity of this class, or null.
     *
     * Stops quietly at anything it cannot follow: a column holding an object (a date), a field of
     * a list (hasMany), an accessor.
     *
     * @param class-string $class
     * @param list<string> $parts
     */
    private function checkChain(string $class, array $parts): ?string
    {
        foreach ($parts as $i => $part) {
            if (!$this->tableFor($class)) {
                return null;
            }
            if (!$this->knows($class, $part)) {
                return sprintf('%s has no field `%s`%s', $this->short($class), $part, $this->suggest($class, $part));
            }
            $association = $this->association($class, $part);
            if ($association === null || !isset($parts[$i + 1])) {
                return null;
            }
            if (in_array($association->type(), [Association::ONE_TO_MANY, Association::MANY_TO_MANY], true)) {
                return null;
            }
            $class = $association->getTarget()->getEntityClass();
        }

        return null;
    }

    /**
     * `Form->control/hidden/checkbox('name'` after `Form->create($var`, with $var typed.
     *
     * @param array<string, class-string> $types
     * @return list<array{class-string, string, int}>
     */
    private function formControls(string $source, array $types): array
    {
        $out = [];
        $re = '/Form->create\(\s*\$(\w+)(.*?)(?:Form->end\(|\z)/s';
        if (!preg_match_all($re, $source, $forms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return [];
        }
        foreach ($forms as $form) {
            $class = $types[$form[1][0]] ?? null;
            if ($class === null) {
                continue;
            }
            $body = $form[2][0];
            $start = $form[2][1];
            $controlRe = '/Form->(?:control|hidden|checkbox|select|textarea|text|radio|date)'
                . '\(\s*[\'"]([A-Za-z_]\w*)[\'"]/';
            if (preg_match_all($controlRe, $body, $c, PREG_OFFSET_CAPTURE)) {
                foreach ($c[1] as [$field, $offset]) {
                    $out[] = [$class, $field, $start + $offset];
                }
            }
        }

        return $out;
    }

    /**
     * The dotted paths of a `$fields` array handed to `List->index('Alias', $fields`.
     *
     * @return list<array{string, string, int}>
     */
    private function listPaths(string $source): array
    {
        if (!preg_match('/List->index\(\s*[\'"]([\w.]+)[\'"]\s*,\s*\$(\w+)/', $source, $call)) {
            return [];
        }
        $re = '/\$' . preg_quote($call[2], '/') . '\s*=\s*\[(.*?)\n\];/s';
        if (!preg_match($re, $source, $array, PREG_OFFSET_CAPTURE)) {
            return [];
        }
        // The columns are the array's own keys, at its shallowest indent; deeper keys are a
        // column's options ('label', 'format', a badge map).
        $out = [];
        $keyRe = '/^([ \t]*)[\'"]([a-z_][\w.]*)[\'"]\s*=>/m';
        if (!preg_match_all($keyRe, $array[1][0], $keys, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return [];
        }
        $indent = min(array_map(fn($k) => strlen($k[1][0]), $keys));
        foreach ($keys as $key) {
            if (strlen($key[1][0]) === $indent) {
                $out[] = [$call[1], $key[2][0], $array[1][1] + $key[2][1]];
            }
        }

        return $out;
    }

    /**
     * The source with every comment replaced by spaces, keeping each newline where it was.
     */
    private function withoutComments(string $source): string
    {
        $out = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $out .= preg_replace('/[^\n]/', ' ', $token[1]);
                continue;
            }
            $out .= is_array($token) ? $token[1] : $token;
        }

        return $out;
    }

    /**
     * `->a?->b->c` as ['a', 'b', 'c'].
     *
     * @return list<string>
     */
    private function parts(string $chain): array
    {
        return preg_split('/\??->/', $chain, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * @param class-string $class
     */
    private function knows(string $class, string $field): bool
    {
        $table = $this->tableFor($class);
        if ($table === null || $field[0] === '_') {
            return true;
        }
        $known = KnownFields::forTable($table);

        return isset($known[$field])
            || isset(KnownFields::declaredByEntity($class)[$field])
            || method_exists($class, '_get' . str_replace('_', '', ucwords($field, '_')));
    }

    /**
     * @param class-string $class
     */
    private function association(string $class, string $property): ?Association
    {
        $table = $this->tableFor($class);
        if ($table === null) {
            return null;
        }
        foreach ($table->associations() as $association) {
            if ($association->getProperty() === $property) {
                return $association;
            }
        }

        return null;
    }

    /**
     * @param class-string $class
     */
    private function tableFor(string $class): ?Table
    {
        return $this->tablesByEntity[$class] ?? null;
    }

    /**
     * @param class-string $class
     */
    private function suggest(string $class, string $field): string
    {
        $table = $this->tableFor($class);
        if ($table === null) {
            return '';
        }
        $best = null;
        $bestDistance = 4;
        foreach (array_keys(KnownFields::forTable($table)) as $name) {
            $name = (string)$name;
            $distance = str_ends_with($name, '_' . $field) ? 1 : levenshtein($field, $name);
            if ($distance < $bestDistance) {
                [$best, $bestDistance] = [$name, $distance];
            }
        }

        return $best === null ? '' : sprintf(' (did you mean `%s`?)', $best);
    }

    private function short(string $class): string
    {
        return substr($class, (int)strrpos($class, '\\') + 1);
    }

    private function line(string $source, int $offset): int
    {
        return substr_count($source, "\n", 0, $offset) + 1;
    }
}
