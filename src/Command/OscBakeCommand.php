<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Utility\Inflector;

/**
 * OscBakeCommand
 *
 * Wraps `bin/cake bake all` and post-processes the generated files to:
 *   - Add TranslateBehavior + WhoDidIt to the Table class
 *   - Inject translation-row elements into add/edit templates
 *   - Insert translated field <dt>/<dd> rows into the view template
 *
 * Usage:
 *   bin/cake osc_bake ModelName
 *   bin/cake osc_bake ModelName --translated-fields=name,description:rich,title:text
 *
 * Translated field format: fieldName[:type]
 *   Supported types: text (default), textarea, rich, url
 *
 * The command runs inside Docker via `docker exec open-swim-club bin/cake ...`.
 * Call it from the host or from inside the container.
 *
 * @see templates/bake/  for the custom bake Twig templates
 */
class OscBakeCommand extends Command
{
    public static function defaultName(): string
    {
        return 'osc_bake';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser
            ->setDescription('Bake a full CRUD scaffold using the house templates, with TranslateBehavior support.')
            ->addArgument('model', [
                'help'     => 'Model name in PascalCase singular (e.g. CoachRole).',
                'required' => true,
            ])
            ->addOption('translated-fields', [
                'short'   => 't',
                'help'    => 'Comma-separated translated field specs: name,description:rich,summary:textarea,website:url',
                'default' => '',
            ])
            ->addOption('no-bake', [
                'help'    => 'Skip the bake step; only post-process existing files.',
                'boolean' => true,
            ]);

        return $parser;
    }

    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $model  = (string)$args->getArgument('model');
        // It is put in a shell command, and in the names of files.
        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $model) !== 1) {
            $io->error('The model is a PascalCase name, e.g. CoachRole.');

            return Command::CODE_ERROR;
        }
        $plural = Inflector::pluralize($model); // e.g. "CoachRoles"

        // ── Parse --translated-fields ─────────────────────────────────────────
        $translatedFields = $this->parseTranslatedFields((string)$args->getOption('translated-fields'));

        // ── Run bake all ──────────────────────────────────────────────────────
        if (!$args->getOption('no-bake')) {
            $io->out("<info>Baking {$plural}…</info>");
            $this->runBake($model, $io);
        }

        // ── Post-process generated files ──────────────────────────────────────
        $this->postProcessTable($plural, $translatedFields, $io);
        $this->postProcessEntity($model, $translatedFields, $io);
        $this->postProcessAddTemplate($model, $plural, $translatedFields, $io);
        $this->postProcessEditTemplate($model, $plural, $translatedFields, $io);
        $this->postProcessViewTemplate($model, $plural, $translatedFields, $io);

        $io->success("Done. Files updated for {$model}.");
        if ($translatedFields) {
            $io->out('');
            $io->out('<warning>Remember to clear the ORM metadata cache:</warning>');
            $io->out('  docker exec open-swim-club bin/cake cache clear_all');
        }

        return Command::CODE_SUCCESS;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Parse "name,description:rich,title" → [['field'=>'name','type'=>'text'], ...]
     *
     * @param string $raw
     * @return array<array{field: string, type: string}>
     */
    private function parseTranslatedFields(string $raw): array
    {
        if ($raw === '') {
            return [];
        }

        $result = [];
        foreach (explode(',', $raw) as $spec) {
            $spec = trim($spec);
            if ($spec === '') {
                continue;
            }
            [$field, $type] = array_pad(explode(':', $spec, 2), 2, 'text');
            $type = in_array($type, ['text', 'textarea', 'rich', 'url'], true) ? $type : 'text';
            $result[] = ['field' => $field, 'type' => $type];
        }

        return $result;
    }

    /**
     * Shell out to individual bake commands and then move template files into
     * templates/Admin/Plural/ (where the controller expects them).
     *
     * Steps:
     *   1. bake model   → src/Model/Table/ + src/Model/Entity/
     *   2. bake controller → src/Controller/
     *   3. bake template   → templates/Plural/ (then moved to templates/Admin/Plural/)
     */
    private function runBake(string $model, ConsoleIo $io): void
    {
        $inDocker = file_exists('/.dockerenv');
        $prefix   = $inDocker ? 'bin/cake' : 'docker exec open-swim-club bin/cake';

        foreach (["bake model {$model}", "bake controller {$model}", "bake template {$model}"] as $sub) {
            $cmd = "{$prefix} {$sub} 2>&1";
            $io->out("  $ {$cmd}");
            passthru($cmd, $exitCode);
            if ($exitCode !== 0) {
                $io->warning("  Exited with code {$exitCode} — continuing.");
            }
        }

        // ── Move templates/Plural/ → templates/Admin/Plural/ ──────────────
        $plural  = Inflector::pluralize($model);
        $srcDir  = ROOT . '/templates/' . $plural;
        $destDir = ROOT . '/templates/Admin/' . $plural;

        if (is_dir($srcDir) && !is_dir($destDir)) {
            if (!is_dir(ROOT . '/templates/Admin')) {
                mkdir(ROOT . '/templates/Admin', 0755, true);
            }
            rename($srcDir, $destDir);
            $io->out("  → Moved templates/{$plural}/ to templates/Admin/{$plural}/");
        } elseif (is_dir($srcDir) && is_dir($destDir)) {
            // Destination exists: copy individual files and remove source
            foreach (glob($srcDir . '/*.php') as $file) {
                rename($file, $destDir . '/' . basename($file));
            }
            rmdir($srcDir);
            $io->out("  → Merged templates/{$plural}/ into templates/Admin/{$plural}/");
        }
    }

    // ── Table post-processing ─────────────────────────────────────────────────

    /**
     * Inject WhoDidIt + TranslateBehavior (when translated fields given)
     * into the generated Table file.
     */
    private function postProcessTable(string $plural, array $translatedFields, ConsoleIo $io): void
    {
        $path = ROOT . '/src/Model/Table/' . $plural . 'Table.php';
        if (!file_exists($path)) {
            $io->warning("  Table file not found: {$path}");
            return;
        }

        $content = file_get_contents($path);

        // ── WhoDidIt ──────────────────────────────────────────────────────────
        if (!str_contains($content, "addBehavior('WhoDidIt')")) {
            // Insert after Timestampable or after setDisplayField / setPrimaryKey block
            $content = $this->insertAfterLastBehavior($content, "        \$this->addBehavior('WhoDidIt');");
            $io->out("  + WhoDidIt behavior added to {$plural}Table");
        }

        // ── TranslateBehavior ─────────────────────────────────────────────────
        if ($translatedFields && !str_contains($content, "addBehavior('Translate'")) {
            $fieldList = implode(', ', array_map(
                fn($f) => "'" . $f['field'] . "'",
                $translatedFields
            ));
            $translateBlock = <<<PHP

        \$this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            'fields'           => [{$fieldList}],
        ]);
PHP;
            $content = $this->insertAfterLastBehavior($content, $translateBlock);
            $io->out("  + TranslateBehavior added to {$plural}Table");
        }

        file_put_contents($path, $content);
        $io->out("  ✓ {$plural}Table.php updated");
    }

    /**
     * Insert $snippet after the last existing addBehavior() call,
     * or before the closing brace of initialize() if none exist.
     */
    private function insertAfterLastBehavior(string $content, string $snippet): string
    {
        // Find the last addBehavior call inside initialize()
        $pos = strrpos($content, "\$this->addBehavior(");
        if ($pos !== false) {
            // Find end of that line
            $eol = strpos($content, "\n", $pos);
            if ($eol !== false) {
                return substr($content, 0, $eol + 1) . $snippet . "\n" . substr($content, $eol + 1);
            }
        }

        // Fallback: insert before closing brace of initialize()
        $initEnd = strpos($content, "    }\n", strpos($content, 'public function initialize('));
        if ($initEnd !== false) {
            return substr($content, 0, $initEnd) . $snippet . "\n" . substr($content, $initEnd);
        }

        return $content . $snippet;
    }

    // ── Entity post-processing ────────────────────────────────────────────────

    /**
     * Inject TranslateTrait into the entity when translated fields are present.
     */
    private function postProcessEntity(string $model, array $translatedFields, ConsoleIo $io): void
    {
        if (!$translatedFields) {
            return;
        }

        $path = ROOT . '/src/Model/Entity/' . $model . '.php';
        if (!file_exists($path)) {
            $io->warning("  Entity file not found: {$path}");
            return;
        }

        $content = file_get_contents($path);

        if (str_contains($content, 'TranslateTrait')) {
            $io->out("  · TranslateTrait already present in {$model}");
            return;
        }

        // Add use import after the last existing use statement
        $traitImport = 'use Cake\\ORM\\Behavior\\Translate\\TranslateTrait;';
        if (preg_match('/^(use [^;]+;)(?!.*^use [^;]+;)/ms', $content)) {
            $content = preg_replace(
                '/(^use [^\n]+;\n)(?!use )/m',
                "$1{$traitImport}\n",
                $content,
                1,
            );
        } else {
            // No use statements — insert after opening <?php / declare line
            $content = preg_replace(
                '/(declare\(strict_types=1\);\n)/',
                "$1\n{$traitImport}\n",
                $content,
            );
        }

        // Add "use TranslateTrait;" as the first line inside the class body
        $content = preg_replace(
            '/(class \w+ extends Entity[^\{]*\{)(\s*)/s',
            "$1\n    use TranslateTrait;\n$2",
            $content,
            1,
        );

        file_put_contents($path, $content);
        $io->out("  + TranslateTrait added to {$model}");
    }

    // ── Template post-processing ──────────────────────────────────────────────

    private function postProcessAddTemplate(string $model, string $plural, array $translatedFields, ConsoleIo $io): void
    {
        $path = ROOT . '/templates/Admin/' . $plural . '/add.php';
        if (!file_exists($path)) {
            $io->warning("  add.php not found: {$path}");
            return;
        }

        $this->injectTranslatedFieldCards($path, $model, $plural, $translatedFields, isEdit: false, io: $io);
    }

    private function postProcessEditTemplate(string $model, string $plural, array $translatedFields, ConsoleIo $io): void
    {
        $path = ROOT . '/templates/Admin/' . $plural . '/edit.php';
        if (!file_exists($path)) {
            $io->warning("  edit.php not found: {$path}");
            return;
        }

        $this->injectTranslatedFieldCards($path, $model, $plural, $translatedFields, isEdit: true, io: $io);
    }

    /**
     * Replace the MH_BAKE:TRANSLATED_FIELDS placeholder with actual
     * translation-row card elements.
     */
    private function injectTranslatedFieldCards(
        string $path,
        string $model,
        string $plural,
        array $translatedFields,
        bool $isEdit,
        ConsoleIo $io,
    ): void {
        $content = file_get_contents($path);
        $placeholder = '<?php /* MH_BAKE:TRANSLATED_FIELDS */ ?>';

        if (!str_contains($content, $placeholder)) {
            $io->warning("  Placeholder not found in {$path} — skipping translated fields injection.");
            return;
        }

        if (!$translatedFields) {
            // Remove the placeholder comment cleanly
            $content = str_replace("    {$placeholder}\n", '', $content);
            file_put_contents($path, $content);
            return;
        }

        $singularVar = Inflector::variable(Inflector::singularize($plural));
        $blocks = [];

        foreach ($translatedFields as $tf) {
            $field    = $tf['field'];
            $type     = $tf['type'];
            $label    = Inflector::humanize($field);
            $required = ($field === 'name' || $field === 'title') ? 'true' : 'false';
            $colClass = $type === 'rich' ? 'col-12' : 'col-md-6';

            $block  = "    <div class=\"{$colClass}\">\n";
            $block .= "        <div class=\"card\">\n";
            $block .= "            <div class=\"card-header fw-semibold\"><?= __('{$label}') ?></div>\n";
            $block .= "            <div class=\"card-body\">\n";
            $block .= "                <?= \$this->element('translation-row', [\n";
            $block .= "                    'entity'   => \${$singularVar},\n";
            $block .= "                    'field'    => '{$field}',\n";
            $block .= "                    'label'    => __('{$label}'),\n";
            $block .= "                    'type'     => '{$type}',\n";
            $block .= "                    'required' => {$required},\n";
            $block .= "                ]) ?>\n";
            $block .= "            </div>\n";
            $block .= "        </div>\n";
            $block .= "    </div>";
            $blocks[] = $block;
        }

        $replacement = implode("\n", $blocks);
        $content     = str_replace("    {$placeholder}", $replacement, $content);

        file_put_contents($path, $content);
        $filename = $isEdit ? 'edit.php' : 'add.php';
        $io->out("  ✓ {$plural}/{$filename} — injected " . count($translatedFields) . " translated field(s)");
    }

    /**
     * Replace the MH_BAKE:TRANSLATED_FIELDS placeholder in view.php with
     * <dt>/<dd> rows that output translated field values.
     */
    private function postProcessViewTemplate(string $model, string $plural, array $translatedFields, ConsoleIo $io): void
    {
        $path = ROOT . '/templates/Admin/' . $plural . '/view.php';
        if (!file_exists($path)) {
            $io->warning("  view.php not found: {$path}");
            return;
        }

        $content     = file_get_contents($path);
        $placeholder = '<?php /* MH_BAKE:TRANSLATED_FIELDS */ ?>';

        if (!str_contains($content, $placeholder)) {
            $io->warning("  Placeholder not found in {$path} — skipping.");
            return;
        }

        if (!$translatedFields) {
            $content = str_replace("                    {$placeholder}\n", '', $content);
            file_put_contents($path, $content);
            return;
        }

        $singularVar = Inflector::variable(Inflector::singularize($plural));
        $rows        = [];

        foreach ($translatedFields as $tf) {
            $field = $tf['field'];
            $type  = $tf['type'];
            $label = Inflector::humanize($field);

            if ($type === 'rich') {
                // Rich-text fields get their own card (full width), not a dl row.
                // We'll add them after the dl card block — mark them for separate handling.
                // For now, include as a decoded div row inside the card.
                $rows[] = "                    <dt class=\"col-sm-4\"><?= __('{$label}') ?></dt>";
                $rows[] = '                    <dd class="col-sm-8">'
                    . "<?= \$this->RichText->html(\${$singularVar}->{$field}) ?></dd>";
            } else {
                $rows[] = "                    <dt class=\"col-sm-4\"><?= __('{$label}') ?></dt>";
                $rows[] = "                    <dd class=\"col-sm-8\"><?= hd(\${$singularVar}->{$field} ?? '') ?></dd>";
            }
        }

        $replacement = implode("\n", $rows);
        $content     = str_replace("                    {$placeholder}", $replacement, $content);

        file_put_contents($path, $content);
        $io->out("  ✓ {$plural}/view.php — injected " . count($translatedFields) . " translated field(s)");
    }
}
