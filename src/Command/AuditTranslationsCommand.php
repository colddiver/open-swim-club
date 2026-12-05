<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Cake\Database\Expression\QueryExpression;
use Cake\ORM\TableRegistry;
use Cake\Utility\Inflector;

/**
 * Structural audit of the translation setup.
 *
 *   bin/cake audit_translations            # report, non-zero exit if anything found
 *   bin/cake audit_translations --quiet    # exit code only
 *
 * This looks for *mismatches between the four places translation state lives* —
 * the table's Translate behaviour, the entity's TranslateTrait, the actual
 * columns, and the rows in content_translations. Those mismatches fail silently,
 * which is why they survive: a form field that discards what you type, a name
 * that never localises, a panel that never renders.
 *
 * Every check here corresponds to a bug already found in this codebase:
 *
 *  1. Table translates a field but the entity lacks TranslateTrait.
 *     element/translation-row.php calls $entity->translation($locale), so the
 *     form fatals. (Was true of SwimEventType and CmsMediaItemType.)
 *  2. Entity has TranslateTrait but the table does not translate anything.
 *     translation() then returns an empty entity and any _translations posted are
 *     silently dropped. (Was true of StoreProductVariant after `color` was
 *     removed — the form still rendered a Color field that saved nowhere.)
 *  3. A template renders a translation-row for a field no table declares as
 *     translatable. Same silent discard.
 *  4. content_translations rows for a model/field no longer declared. Dead data,
 *     and a sign a field was un-translated without cleanup.
 *  5. content_translations rows whose parent record is gone.
 *  6. Locales in content_translations that are not configured.
 *  7. Hardcoded locale literals in application queries — the reason swimmer meet
 *     history never localised.
 *  8. Strings passed to __() that are absent from a locale's .po. Those fall back
 *     to English silently, so the UI is half-translated with no error anywhere.
 */
class AuditTranslationsCommand extends Command
{
    private array $findings = [];

    private int $ignoredCount = 0;

    public static function defaultName(): string
    {
        return 'audit_translations';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Find structural mismatches in the translation setup.')
            ->addOption('quiet', ['boolean' => true, 'help' => 'Exit code only, no report.']);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $tables = $this->translatedTables();
        $declaredFields = [];
        foreach ($tables as $alias => $info) {
            foreach ($info['fields'] as $f) {
                $declaredFields[$f] = true;
            }
        }

        $this->checkTraitMismatches($tables);
        $this->checkTranslationRowFields(array_keys($declaredFields));
        $this->checkStoredData($tables);
        $this->checkHardcodedLocales();
        $this->checkPoCoverage();

        if ($args->getOption('quiet')) {
            return $this->findings ? static::CODE_ERROR : static::CODE_SUCCESS;
        }

        $suffix = $this->ignoredCount
            ? sprintf(' (%d finding(s) suppressed by config/audit_ignore.php)', $this->ignoredCount)
            : '';

        if (!$this->findings) {
            $io->success('Translation setup is consistent.' . $suffix);

            return static::CODE_SUCCESS;
        }

        $bySection = [];
        foreach ($this->findings as [$section, $detail]) {
            $bySection[$section][] = $detail;
        }
        foreach ($bySection as $section => $details) {
            $io->out('');
            $io->out("<warning>{$section}</warning> (" . count($details) . ')');
            foreach ($details as $d) {
                $io->out('  ' . $d);
            }
        }
        $io->out('');
        $io->out(count($this->findings) . ' finding(s).' . $suffix);

        return static::CODE_ERROR;
    }

    private function add(string $section, string $detail): void
    {
        foreach ($this->ignored() as $needle) {
            if (str_contains($detail, $needle)) {
                $this->ignoredCount++;

                return;
            }
        }
        $this->findings[] = [$section, $detail];
    }

    /**
     * Substrings from config/audit_ignore.php that suppress a finding. Each is
     * documented there with the reason it is acceptable.
     *
     * @return string[]
     */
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

    /**
     * Alias => ['fields' => string[], 'entity' => class, 'strategy' => string]
     * for every table declaring the Translate behaviour.
     */
    private function translatedTables(): array
    {
        // Plugin tables count too: HereGeocoding's Locations translates seven
        // fields, and omitting it reported 5,000 legitimate rows as orphaned.
        $files = glob(APP . 'Model/Table/*Table.php') ?: [];
        foreach (glob(ROOT . '/plugins/*/src/Model/Table/*Table.php') ?: [] as $pluginTable) {
            $files[] = $pluginTable;
        }

        $out = [];
        foreach ($files as $file) {
            $src = (string)file_get_contents($file);
            if (!str_contains($src, "addBehavior('Translate'")) {
                continue;
            }
            $alias = basename($file, 'Table.php');
            preg_match("/'fields'\s*=>\s*\[([^\]]*)\]/", $src, $m);
            $fields = [];
            if ($m) {
                preg_match_all("/'(\w+)'/", $m[1], $fm);
                $fields = $fm[1];
            }
            preg_match('/strategyClass[^:]*::class/', $src, $sm);
            $out[$alias] = [
                'fields' => $fields,
                'entityFile' => dirname($file, 2) . '/Entity/' . Inflector::singularize($alias) . '.php',
                'file' => str_replace(ROOT . '/', '', $file),
            ];
        }

        return $out;
    }

    /** 1 + 2: behaviour and trait must agree. */
    private function checkTraitMismatches(array $tables): void
    {
        foreach ($tables as $alias => $info) {
            $entityFile = $info['entityFile'];
            if (!is_file($entityFile)) {
                $this->add('Table translates but its entity class is missing', "{$alias} → " . basename($entityFile));
                continue;
            }
            if (!str_contains((string)file_get_contents($entityFile), 'TranslateTrait')) {
                $this->add(
                    'Table translates but entity lacks TranslateTrait (translation() will fatal)',
                    "{$alias} → " . basename($entityFile) . ' — fields: ' . implode(', ', $info['fields'])
                );
            }
        }

        // The inverse: trait present, behaviour absent.
        // entity name => table alias, derived from the table files that exist.
        // Guessing with Inflector::pluralize() is wrong for irregular names such
        // as SeasonMembershipGroupHistoryTable.
        $aliasFor = [];
        $allTableFiles = glob(APP . 'Model/Table/*Table.php') ?: [];
        foreach (glob(ROOT . '/plugins/*/src/Model/Table/*Table.php') ?: [] as $t) {
            $allTableFiles[] = $t;
        }
        foreach ($allTableFiles as $t) {
            $a = basename($t, 'Table.php');
            $aliasFor[Inflector::singularize($a)] = $a;
        }

        $entityFiles = glob(APP . 'Model/Entity/*.php') ?: [];
        foreach (glob(ROOT . '/plugins/*/src/Model/Entity/*.php') ?: [] as $pluginEntity) {
            $entityFiles[] = $pluginEntity;
        }
        foreach ($entityFiles as $file) {
            if (!str_contains((string)file_get_contents($file), 'TranslateTrait')) {
                continue;
            }
            $entity = basename($file, '.php');
            $alias = $aliasFor[$entity] ?? null;
            if ($alias === null) {
                $this->add('Entity with TranslateTrait has no matching table class', $entity);
                continue;
            }
            if (!isset($tables[$alias])) {
                $this->add(
                    'Entity has TranslateTrait but its table translates nothing (posted _translations are silently dropped)',
                    "{$entity} → {$alias}Table"
                );
            }
        }
    }

    /** 3: translation-row asking for a field nothing declares translatable. */
    private function checkTranslationRowFields(array $declaredFields): void
    {
        foreach ($this->templateFiles() as $file) {
            $src = (string)file_get_contents($file);
            if (!str_contains($src, "element('translation-row'")) {
                continue;
            }
            // Each translation-row block declares a 'field' => '...'
            preg_match_all("/element\('translation-row'.{0,400}?'field'\s*=>\s*'(\w+)'/s", $src, $m);
            foreach (array_unique($m[1]) as $field) {
                if (!in_array($field, $declaredFields, true)) {
                    $this->add(
                        'Template renders a translation-row for a field no table declares translatable',
                        str_replace(ROOT . '/', '', $file) . " → '{$field}'"
                    );
                }
            }
        }
    }

    /** 4, 5, 6: what is actually stored. */
    private function checkStoredData(array $tables): void
    {
        $translations = $this->fetchTable('ContentTranslations');
        try {
            $query = $translations->unhydratedFind();
            $rows = $query
                ->select(['model', 'field', 'locale', 'n' => $query->func()->count('*')])
                ->groupBy(['model', 'field', 'locale'])
                ->all()
                ->toList();
        } catch (\Throwable) {
            return;
        }

        $configured = $this->configuredLocales();

        foreach ($rows as $row) {
            $model = $row['model'];
            $field = $row['field'];

            if (!isset($tables[$model])) {
                $this->add(
                    'content_translations holds rows for a model that translates nothing',
                    "{$model}.{$field} ({$row['n']} row(s), locale {$row['locale']})"
                );
                continue;
            }
            if (!in_array($field, $tables[$model]['fields'], true)) {
                $this->add(
                    'content_translations holds rows for a field no longer declared translatable',
                    "{$model}.{$field} locale '{$row['locale']}' ({$row['n']} row(s))"
                );
            }
            if (!in_array($row['locale'], $configured, true)) {
                $this->add(
                    'content_translations holds an unconfigured locale',
                    "{$model}.{$field} locale '{$row['locale']}' ({$row['n']} row(s)); configured: " . implode(', ', $configured)
                );
            }
        }

        // 5: parentless rows.
        foreach (array_keys($tables) as $alias) {
            try {
                $table = TableRegistry::getTableLocator()->get($alias);
                /*
                 * TranslateBehavior's EAV strategy keys a translation on the *first* primary-key
                 * column only (`current((array)$table->getPrimaryKey())` in EavStrategy), so that
                 * is the column a parent is looked for by -- for a composite key too, rather than
                 * concatenating an array into the SQL and skipping the table when it failed.
                 */
                $key = (string)current((array)$table->getPrimaryKey());

                /*
                 * The parent is probed on the connection, by table name, not through its Table:
                 * this asks whether the row physically exists, and a Table's beforeFind -- its own
                 * Translate behaviour joining content_translations back in, WhoDidIt, a scope --
                 * has no business in that answer. The builder still binds and compiles it.
                 */
                $parent = $translations->getConnection()->selectQuery()
                    ->select(['one' => 1])
                    ->from(['parent' => $table->getTable()])
                    ->where(fn(QueryExpression $exp) => $exp
                        ->equalFields('parent.' . $key, 'ContentTranslations.foreign_key'));

                $n = $translations->find()
                    ->where(['ContentTranslations.model' => $alias])
                    ->where(fn(QueryExpression $exp) => $exp->notExists($parent))
                    ->count();
                if ($n > 0) {
                    $this->add('Orphaned content_translations rows (parent record gone)', "{$alias}: {$n} row(s)");
                }
            } catch (\Throwable) {
                continue;
            }
        }
    }

    /** 7: locale literals baked into queries. */
    private function checkHardcodedLocales(): void
    {
        foreach ($this->phpFiles([APP, ROOT . '/templates']) as $file) {
            foreach (explode("\n", (string)file_get_contents($file)) as $i => $line) {
                // A locale literal next to a content_translations reference.
                if (!preg_match("/locale\s*(=|=>)\s*'(\w{2})'/", $line, $m)) {
                    continue;
                }
                if (!str_contains(strtolower($line), 'locale')) {
                    continue;
                }
                // Skip legitimate shapes: an explicit English fallback column and a
                // `string $locale = 'en'` parameter default (callers pass the real
                // locale).
                if (str_contains($line, 'fallback') || str_contains($line, '_en')
                    || str_contains($line, 'function ')
                    // `string $locale = 'en',` on its own line is a parameter
                    // default in a multi-line signature, not a query.
                    || preg_match("/\\\$locale\s*=\s*'\w+'\s*,?\s*$/", $line)
                    || str_contains($file, 'AuditTranslationsCommand')
                ) {
                    continue;
                }
                $this->add(
                    'Hardcoded locale in a query (will not follow the request locale)',
                    str_replace(ROOT . '/', '', $file) . ':' . ($i + 1) . " — " . trim($line)
                );
            }
        }
    }

    /**
     * Locales the site is actually configured for. App.configuredLocales is
     * written by AppController per request and is absent on the CLI, so read the
     * site_settings row the way SeedCommand does.
     *
     * @return string[]
     */
    private function configuredLocales(): array
    {
        $locales = Configure::read('App.configuredLocales');
        if (!$locales) {
            try {
                $setting = TableRegistry::getTableLocator()->get('SiteSettings')
                    ->find()->where(['setting_key' => 'locales'])->first();
                $locales = $setting ? json_decode((string)$setting->setting_value, true) : null;
            } catch (\Throwable) {
                $locales = null;
            }
        }

        return $locales ?: ['en'];
    }

    /**
     * 8: every literal passed to __() should exist as a msgid in each non-English
     * locale's .po, otherwise it renders in English with nothing to indicate it.
     *
     * Note this compares against the .po; the .mo actually served must then be
     * recompiled (msgfmt --no-hash) or the change has no runtime effect.
     */
    private function checkPoCoverage(): void
    {
        $literals = [];
        foreach ($this->phpFiles([APP, ROOT . '/templates', CONFIG]) as $file) {
            // Code generators emit __('{$label}') into the templates they write;
            // those are generator source, not translatable strings.
            if (str_contains($file, 'OscBake') || str_contains($file, 'AuditTranslationsCommand')) {
                continue;
            }
            $src = (string)file_get_contents($file);
            // Each pattern captures the WHOLE argument, concatenation included: a message too long
            // for one line is written as `'first ' . 'second'`, and matching only up to the first
            // closing quote looked up half a sentence. That reported a present string as missing —
            // and would just as happily have missed an absent one.
            foreach ([
                "/\\b__\\(\\s*((?:'(?:[^'\\\\]|\\\\.)*'\\s*\\.?\\s*)+)/",
                '/\\b__\\(\\s*((?:"(?:[^"\\\\]|\\\\.)*"\\s*\\.?\\s*)+)/',
            ] as $pattern) {
                preg_match_all($pattern, $src, $m);
                foreach ($m[1] as $raw) {
                    // Join the pieces PHP would join, dropping the quotes and the dots between.
                    preg_match_all('/([\'"])((?:[^\\\\]|\\\\.)*?)\\1/s', $raw, $pieces);
                    $literal = implode('', $pieces[2]);
                    // Unescape what PHP itself would: a double-quoted "…\n…" literal
                    // reaches gettext with a real newline, and the catalogue stores
                    // it that way, so comparing raw source would never match.
                    $literal = str_replace(
                        ["\\'", '\\"', '\\n', '\\t', '\\\\'],
                        ["'", '"', "\n", "\t", '\\'],
                        $literal
                    );
                    if ($literal !== '') {
                        $literals[$literal] = true;
                    }
                }
            }
        }

        foreach ($this->configuredLocales() as $locale) {
            if ($locale === 'en') {
                continue;   // source language; no catalogue expected
            }
            $po = ROOT . '/resources/locales/' . $locale . '/default.po';
            if (!is_file($po)) {
                $this->add('Configured locale has no .po catalogue', $locale . ' → ' . str_replace(ROOT . '/', '', $po));
                continue;
            }
            $catalogue = (string)file_get_contents($po);
            // Parse msgid respecting escapes. A naive /"([^"]*)"/ splits on the
            // \" inside a string such as  msgid "\"{0}\" has been added"  and
            // reports already-translated strings as missing.
            $msgids = [];
            preg_match_all('/\nmsgid\s+((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)/', $catalogue, $m);
            foreach ($m[1] as $raw) {
                preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $raw, $parts);
                $id = implode('', $parts[1]);
                $id = str_replace(['\\"', "\\n", '\\t', '\\\\'], ['"', "\n", "\t", '\\'], $id);
                if ($id !== '') {
                    $msgids[$id] = true;
                }
            }

            $missing = array_keys(array_diff_key($literals, $msgids));
            if ($missing) {
                sort($missing);
                $this->add(
                    'Strings passed to __() are missing from a locale catalogue (they render in English)',
                    sprintf('%s: %d string(s) missing from default.po — e.g. %s',
                        $locale, count($missing), '"' . implode('", "', array_slice(array_map(
                            fn($x) => mb_substr($x, 0, 40), $missing), 0, 3)) . '"')
                );
            }
        }
    }

    private function templateFiles(): array
    {
        return $this->phpFiles([ROOT . '/templates']);
    }

    /** @param string[] $roots */
    private function phpFiles(array $roots): array
    {
        $out = [];
        foreach ($roots as $root) {
            if (!is_dir($root)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
            foreach ($it as $f) {
                if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
                    $out[] = $f->getRealPath();
                }
            }
        }
        sort($out);

        return $out;
    }
}
