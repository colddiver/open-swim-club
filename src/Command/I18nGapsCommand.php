<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Command\I18nExtractCommand;
use Cake\Console\Arguments;
use Cake\Console\ConsoleInput;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Console\TestSuite\StubConsoleOutput;

/**
 * Report msgids the code uses that have no
 * translation — or an empty translation — in a locale's catalogues,
 * translations that only got half done, and drafts nobody has reviewed yet (`#, fuzzy`, which
 * msgfmt leaves out of the compiled catalogue, so the site shows the English).
 *
 * The half-done ones are the reason this grew a third check. An automated pass
 * once translated the leading verb of every action label and left the noun in
 * English: "Edit User" became "Modifier User", "New Season" became "Nouveau
 * Season". Those entries are present and non-empty, so the two checks above
 * reported a clean catalogue while 272 screens read as half-English.
 *
 * The msgids come from a fresh `i18n extract` of src/, templates/ and every plugin's src/ and
 * templates/ into a temporary directory, made on every run, and each domain is checked against
 * the catalogue that serves it. This used to read the tracked resources/locales/default.pot,
 * which nothing regenerated: a fresh extract rewrites every line reference, so each commit
 * hand-appended its own new strings instead, and a commit that forgot left them invisible.
 * The gate then reported a clean catalogue while the French screens showed English.
 *
 *   bin/cake i18n_gaps          # checks fr
 *   bin/cake i18n_gaps es       # checks another locale
 *   bin/cake i18n_gaps --list   # also print every gap
 *
 * Exit code is non-zero when gaps exist, so it can gate CI.
 */
class I18nGapsCommand extends Command
{
    /**
     * Words a language takes from English unchanged.
     *
     * The heuristic below cannot tell these from an untranslated noun, because
     * they only ever appear beside the same English word they came from. They
     * are listed rather than guessed, and the list is short on purpose: a word
     * belongs here only when leaving it in English *is* the translation.
     */
    private const LOANWORDS = [
        'fr' => ['combo', 'note', 'notes', 'jumbotron', 'css', 'html', 'url', 'distance',
                 'photo', 'photos', 'document', 'documents', 'mode', 'sessions', 'session',
                 'widget', 'widgets', 'hero', 'menu', 'images', 'image', 'sport', 'test',
                 'format', 'version', 'service', 'budget', 'article', 'articles', 'option',
                 'options', 'page', 'pages', 'style', 'styles', 'type', 'types', 'question',
                 'questions', 'conversation', 'conversations', 'club', 'instagram', 'facebook', 'stripe', 'paypal',
                 // Place names that French spells the same.
                 'brunswick'],
    ];

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser->addArgument('locale', [
            'help' => 'Locale to check (default: fr).',
            'default' => 'fr',
        ]);
        $parser->addOption('list', [
            'help' => 'Print every missing/empty msgid, not just the counts.',
            'boolean' => true,
        ]);

        return $parser;
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $locale = (string)$args->getArgument('locale');
        $defaultPo = ROOT . DS . 'resources' . DS . 'locales' . DS . $locale . DS . 'default.po';
        if (!is_file($defaultPo)) {
            $io->error("Not found: {$defaultPo}");

            return self::CODE_ERROR;
        }

        $templates = $this->extractTemplates();
        if (!isset($templates['default'])) {
            $io->error('Could not extract the msgids from src/, templates/ and plugins/ (bin/cake i18n extract).');

            return self::CODE_ERROR;
        }

        $failed = false;
        foreach ($templates as $domain => $pot) {
            $failed = $this->checkDomain($domain, $pot, $locale, $args->getOption('list') === true, $io) || $failed;
        }

        if ($failed) {
            return self::CODE_ERROR;
        }

        $io->success("No untranslated strings for '{$locale}'.");

        return self::CODE_SUCCESS;
    }

    /**
     * Report one domain's gaps against the catalogue that serves it. True when there are any.
     *
     * @param array<string, array<string, string>> $pot
     */
    private function checkDomain(string $domain, array $pot, string $locale, bool $list, ConsoleIo $io): bool
    {
        $poPath = $this->catalogue($domain, $locale);
        $po = $poPath !== null ? $this->parse($poPath) : [];

        $missing = [];
        $empty   = [];
        $fuzzy   = [];
        $halves  = $this->halfTranslated($po, $locale);
        foreach ($pot as $msgid => $_) {
            if ($msgid === '') {
                continue; // header
            }
            if (!isset($po[$msgid])) {
                $missing[] = $msgid;
            } elseif (self::isFuzzy($po[$msgid])) {
                $fuzzy[] = $msgid;
            } elseif (!$this->isTranslated($po[$msgid])) {
                $empty[] = $msgid;
            }
        }

        $where = $poPath !== null ? substr($poPath, strlen(ROOT) + 1) : 'no catalogue';
        $io->out(sprintf('<info>%s</info> (%s)', $domain, $where));
        $io->out(sprintf('Template msgids: %d', count(array_filter(array_keys($pot), 'strlen'))));
        $io->out(sprintf('%s catalog:    %d', strtoupper($locale), count(array_filter(array_keys($po), 'strlen'))));
        $io->out('');
        $io->out(sprintf(
            '<comment>Missing</comment>: %d   <comment>Empty</comment>: %d   <comment>Fuzzy</comment>: %d'
                . '   <comment>Half-translated</comment>: %d',
            count($missing),
            count($empty),
            count($fuzzy),
            count($halves)
        ));

        if ($list) {
            foreach ($missing as $m) {
                $io->out('  <error>missing</error> ' . $this->readable($m));
            }
            foreach ($empty as $m) {
                $io->out('  <warning>empty</warning>   ' . $this->readable($m));
            }
            foreach ($fuzzy as $m) {
                $io->out('  <warning>fuzzy</warning>   ' . $this->readable($m));
            }
            foreach ($halves as $msgid => $msgstr) {
                $io->out(sprintf('  <warning>half</warning>    %s  →  %s', $this->readable($msgid), $msgstr));
            }
        } elseif ($missing || $empty || $fuzzy || $halves) {
            $io->out('Re-run with --list to see each one.');
        }
        if ($fuzzy) {
            // A draft (ai_translate_catalogue writes them) is not a translation until someone reads it.
            $io->out('Fuzzy entries are drafts: read each one, correct it, delete its "#, fuzzy" line, recompile.');
        }
        $io->out('');

        return (bool)($missing || $empty || $fuzzy || $halves);
    }

    /**
     * The catalogue a domain is read from: a plugin's own (`plugins/X/resources/locales/fr/x.po`)
     * when one has it, else the application's. CakePHP looks in the same two places.
     */
    protected function catalogue(string $domain, string $locale): ?string
    {
        $candidates = glob(ROOT . DS . 'plugins' . DS . '*' . DS . 'resources' . DS . 'locales' . DS
            . $locale . DS . $domain . '.po') ?: [];
        $candidates[] = ROOT . DS . 'resources' . DS . 'locales' . DS . $locale . DS . $domain . '.po';
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Every msgid the code uses today, by domain, from a fresh extract into a throwaway directory.
     *
     * The application's src/ and templates/, and each plugin's. The plugins used to be left out, so
     * HereGeocoding's address widget reached French readers in English with the gate green, and
     * nothing would have noticed the next string missing from Feedback's own catalogue. A plugin that
     * calls plain __() lands in `default` and is checked against the application's catalogue, which
     * is where CakePHP finds it too.
     *
     * No core strings, no merging into an existing file, no line references since nothing reads
     * them. The extract's own output -- a progress bar, and the marker warnings for `__($variable)`
     * calls it cannot read -- goes to memory rather than into the gate's log.
     *
     * @return array<string, array<string, array<string, string>>> domain => entries
     */
    protected function extractTemplates(): array
    {
        $dir = sys_get_temp_dir() . DS . 'i18n_gaps_' . bin2hex(random_bytes(6));
        if (!mkdir($dir, 0700)) {
            return [];
        }

        $paths = [ROOT . DS . 'src', ROOT . DS . 'templates'];
        foreach (glob(ROOT . DS . 'plugins' . DS . '*', GLOB_ONLYDIR) ?: [] as $plugin) {
            foreach (['src', 'templates'] as $sub) {
                if (is_dir($plugin . DS . $sub)) {
                    $paths[] = $plugin . DS . $sub;
                }
            }
        }

        try {
            // Cake's stub rather than a ConsoleOutput on php://memory: the real one asks
            // posix_isatty() about its stream, and a memory stream answers with a PHP warning.
            $quiet = new ConsoleIo(
                new StubConsoleOutput(),
                new StubConsoleOutput(),
                new ConsoleInput('php://memory'),
            );
            $this->executeCommand(I18nExtractCommand::class, [
                '--paths', implode(',', $paths),
                '--output', $dir,
                '--extract-core', 'no',
                '--merge', 'no',
                '--no-location',
                '--overwrite',
            ], $quiet);

            $templates = [];
            foreach (glob($dir . DS . '*.pot') ?: [] as $potPath) {
                $templates[basename($potPath, '.pot')] = $this->parse($potPath);
            }
            ksort($templates);

            return $templates;
        } finally {
            foreach (glob($dir . DS . '*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }

    /**
     * Action labels whose noun never made it into the target language.
     *
     * The shape is always the same: a verb the translator knew followed by a
     * noun it did not, left standing word for word. Detecting it needs no
     * dictionary -- a word belongs to the target language if any other entry
     * uses it where the English does not, and a word that only ever appears
     * echoing its own msgid has never been translated anywhere. That is how
     * "document", "photo" and "jumbotron" pass while "User" and "Season" do
     * not.
     *
     * @param array<string, array<string, string>> $po
     * @return array<string, string> msgid => msgstr
     */
    private function halfTranslated(array $po, string $locale = 'fr'): array
    {
        $loanwords = self::LOANWORDS[$locale] ?? [];

        // Words the catalogue introduces on its own account are real words of
        // the target language, whatever they look like: "document" and "photo"
        // are French too.
        $vocabulary = [];
        foreach ($po as $msgid => $entry) {
            $msgstr = $entry['msgstr'] ?? ($entry['msgstr[0]'] ?? '');
            if ($msgstr === '') {
                continue;
            }
            $source = array_map('mb_strtolower', $this->words($entry['msgid']));
            foreach ($this->words($msgstr) as $word) {
                $word = mb_strtolower($word);
                if (!in_array($word, $source, true)) {
                    $vocabulary[$word] = ($vocabulary[$word] ?? 0) + 1;
                }
            }
        }

        $verbs   = 'New|Save|Edit|Add|Delete|Manage|Create|Update|Remove|Assign|Import|Export';
        $flagged = [];
        foreach ($po as $msgid => $entry) {
            $msgstr = $entry['msgstr'] ?? ($entry['msgstr[0]'] ?? '');
            if ($msgstr === '' || !preg_match('/^(?:' . $verbs . ')\s+(.+)$/', $entry['msgid'], $m)) {
                continue;
            }

            $tail = $this->words($m[1]);
            $run  = 0;
            foreach ($tail as $word) {
                $survived = mb_strlen($word) >= 3
                    && !in_array(mb_strtolower($word), $loanwords, true)
                    && ($vocabulary[mb_strtolower($word)] ?? 0) === 0
                    && preg_match('/\b' . preg_quote($word, '/') . '\b/u', $msgstr);

                // A short label is the "Modifier User" shape: one English word
                // left standing is the whole fault. A sentence needs two in a
                // row before it means anything -- French borrows "photo",
                // "document" and "jumbotron" one word at a time.
                $run = $survived ? $run + 1 : 0;
                if ($run >= (count($tail) <= 4 ? 1 : 2)) {
                    $flagged[$msgid] = $msgstr;
                    break;
                }
            }
        }

        return $flagged;
    }

    /**
     * The words of a string: markup, placeholders and punctuation left out.
     *
     * Tags count as neither language -- <kbd> survives translation because it
     * is not a word, and comparing it as one reports a sentence as half-done
     * when only its markup came through unchanged.
     *
     * @return list<string>
     */
    private function words(string $text): array
    {
        $text = strip_tags(preg_replace('/\{\d+\}/', ' ', $text) ?? '');
        preg_match_all('/[\p{L}\']{2,}/u', $text, $m);

        return $m[0];
    }

    /**
     * True when an entry has a non-empty msgstr (or both plural forms filled).
     *
     * @param array<string,string> $entry
     */
    protected function isTranslated(array $entry): bool
    {
        // msgfmt leaves a fuzzy entry out of the compiled catalogue: the site shows the English.
        if (self::isFuzzy($entry)) {
            return false;
        }
        if (isset($entry['msgid_plural']) || isset($entry['msgstr[0]'])) {
            return trim($entry['msgstr[0]'] ?? '') !== '' && trim($entry['msgstr[1]'] ?? '') !== '';
        }

        return trim($entry['msgstr'] ?? '') !== '';
    }

    /**
     * Minimal gettext .po/.pot parser → [key => [field => unescaped value]].
     * Concatenates multi-line string continuations and unescapes \" \\ \n \t.
     *
     * The key is the msgid, or `context\x04msgid` for an entry with a `msgctxt`, as in a compiled
     * catalogue: `__x('software', 'Package')` and `__('Package')` are two strings to translate, and
     * keying both on the msgid let one stand in for the other.
     *
     * An entry ends where the next `msgctxt`, or the next `msgid` after a `msgstr`, begins -- not
     * at a blank line. That is how msgfmt reads it, and so how the site does. A `msgctxt` left
     * behind when its entry was deleted attaches itself to the entry below, blank line or not, and
     * an audit that split on blank lines reported that entry as fine while the site showed it in
     * English ("Not activated", October 2026).
     *
     * An entry's flags, when it has any, are in `flags` (`fuzzy`, `php-format`, ...).
     *
     * @return array<string, array<string, string>>
     */
    protected function parse(string $path): array
    {
        $entries = [];
        $cur = [];
        $key = null;
        $flags = '';
        $flush = function (array $entry) use (&$entries): void {
            if (array_key_exists('msgid', $entry)) {
                $id = isset($entry['msgctxt']) ? $entry['msgctxt'] . "\x04" . $entry['msgid'] : $entry['msgid'];
                $entries[$id] = $entry;
            }
        };

        foreach (file($path) as $raw) {
            $line = rtrim($raw, "\r\n");
            // Flags (`#, fuzzy`) belong to the entry that follows them; other comments to nobody.
            if (str_starts_with($line, '#,')) {
                $flags .= ',' . substr($line, 2);
                continue;
            }
            if (trim($line) === '' || $line[0] === '#') {
                continue;
            }
            if (preg_match('/^(msgctxt|msgid_plural|msgid|msgstr\[\d\]|msgstr)\s+"(.*)"$/', $line, $m)) {
                $starts = $m[1] === 'msgctxt'
                    || ($m[1] === 'msgid' && (isset($cur['msgstr']) || isset($cur['msgstr[0]'])));
                if ($starts && $cur) {
                    $flush($cur);
                    $cur = [];
                }
                if ($cur === [] && $flags !== '') {
                    $cur['flags'] = implode(',', array_filter(array_map('trim', explode(',', $flags))));
                    $flags = '';
                }
                $key = $m[1];
                $cur[$key] = $this->unescape($m[2]);
                continue;
            }
            if ($key !== null && preg_match('/^"(.*)"$/', $line, $m)) {
                $cur[$key] .= $this->unescape($m[1]);
            }
        }
        if ($cur) {
            $flush($cur);
        }

        return $entries;
    }

    /**
     * True when an entry is marked `#, fuzzy`: drafted, not yet reviewed.
     *
     * @param array<string, string> $entry
     */
    public static function isFuzzy(array $entry): bool
    {
        return in_array('fuzzy', array_map('trim', explode(',', $entry['flags'] ?? '')), true);
    }

    /** A catalogue key as a person reads it: the msgid, then any context in brackets. */
    private function readable(string $key): string
    {
        $parts = explode("\x04", $key, 2);
        $text = str_replace("\n", '\\n', end($parts));

        return count($parts) === 2 ? $text . '  [' . $parts[0] . ']' : $text;
    }

    private function unescape(string $s): string
    {
        return strtr($s, ['\\\\' => "\x00", '\\"' => '"', '\\n' => "\n", '\\t' => "\t", "\x00" => '\\']);
    }
}
