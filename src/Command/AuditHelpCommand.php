<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\Help\HelpTopics;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Exception;

/**
 * Is the manual complete, and complete in every language?
 *
 *   bin/cake audit_help            # report, non-zero exit if anything is missing
 *   bin/cake audit_help --quiet    # exit code only
 *
 * Help content is files rather than rows, which buys a manual that ships with the code that it
 * describes — and costs the safety net a database gives you. Nothing stops a topic being added in
 * English and never translated, or a figure being renamed and its reference left behind. A French
 * reader finds out; nobody else does.
 *
 * So the checks here are the ones the application cannot make at render time without a reader
 * present to inconvenience:
 *
 *  1. A topic missing a language the club has configured. The page falls back and says so, which is
 *     honest but is not a plan.
 *  2. A topic whose file has no `# heading`, so the index shows a slug where a title belongs.
 *  3. A figure referenced by a topic that is not in its `figures/` directory.
 *  4. A figure label token — `{{Lane}}` — that is not in the translation catalogue, so the drawing
 *     captions a button in English while the button itself is in French.
 *  5. A section name from the manifest that is not in the catalogue. `audit_translations` cannot
 *     see these: they are data, and they reach `__()` through a variable.
 */
class AuditHelpCommand extends Command
{
    /**
     * @var list<array{0: string, 1: string}>
     */
    private array $findings = [];

    public static function defaultName(): string
    {
        return 'audit_help';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Check the help topics are complete, and complete in every language.')
            ->addOption('quiet', ['boolean' => true, 'help' => 'Exit code only, no report.']);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $locales = $this->configuredLocales();
        $topics = HelpTopics::all();

        if (!$topics) {
            $io->warning('No help topics are installed.');

            return static::CODE_SUCCESS;
        }

        $catalogue = $this->catalogueMsgids();

        foreach ($topics as $slug => $topic) {
            $written = HelpTopics::locales($slug);

            foreach ($locales as $locale) {
                if (!in_array($locale, $written, true)) {
                    $this->add('Topic missing a configured language', $slug . ' → ' . $locale . '.md');
                }
            }

            foreach ($written as $locale) {
                $this->checkFile($slug, $locale, $catalogue);
            }

            // The topic that explains how to connect a model has to be readable before one is.
            if ($slug === 'ai-assistance' && $topic['requires'] !== null) {
                $this->add('A topic that must always show has a requires', $slug);
            }
            if ($topic['requires'] !== null && !HelpTopics::knownRequirement($topic['requires'])) {
                $this->add('Unknown requires in the manifest', $slug . ' → ' . $topic['requires']);
            }

            if (!in_array($topic['section'], $catalogue, true) && $topic['section'] !== '') {
                $this->add(
                    'Section name missing from the fr catalogue',
                    $slug . ' → "' . $topic['section'] . '"',
                );
            }
        }

        if ($args->getOption('quiet')) {
            return $this->findings ? static::CODE_ERROR : static::CODE_SUCCESS;
        }

        if (!$this->findings) {
            $io->success(sprintf(
                '%d help topic(s) complete in %s.',
                count($topics),
                implode(', ', $locales),
            ));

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
        $io->out(count($this->findings) . ' finding(s).');

        return static::CODE_ERROR;
    }

    /**
     * One localised file: its heading, its figures, and their labels.
     *
     * @param list<string> $catalogue
     */
    private function checkFile(string $slug, string $locale, array $catalogue): void
    {
        $path = ROOT . '/resources/help/' . $slug . '/' . $locale . '.md';
        $body = (string)file_get_contents($path);
        $where = $slug . '/' . $locale . '.md';

        if (!preg_match('/^\#\s+\S/m', $body)) {
            $this->add('Topic file has no heading, so the index shows its slug', $where);
        }

        preg_match_all('~!\[[^\]]*\]\(figures/([A-Za-z0-9._-]+)\)~', $body, $m);
        foreach (array_unique($m[1]) as $figure) {
            $figurePath = ROOT . '/resources/help/' . $slug . '/figures/' . $figure;
            if (!is_file($figurePath)) {
                $this->add('Topic references a figure that is not there', $where . ' → ' . $figure);
                continue;
            }

            // A figure's labels are tokens resolved through the application's own catalogue, so a
            // token nobody translated draws an English caption onto a French page.
            // Comments first: they are stripped before rendering, so a token inside one is a note
            // to the next author rather than a label anybody will read.
            $svgSource = preg_replace('~<!--.*?-->~s', '', (string)file_get_contents($figurePath));
            preg_match_all('~\{\{(.+?)\}\}~', (string)$svgSource, $tokens);
            foreach (array_unique($tokens[1]) as $token) {
                // `{{msgid|arg}}` — only the msgid is in the catalogue; the arguments are sample
                // values the figure supplies.
                $token = html_entity_decode($token, ENT_QUOTES | ENT_XML1, 'UTF-8');
                $token = trim(explode('|', $token)[0]);
                if (!in_array($token, $catalogue, true)) {
                    $this->add(
                        'Figure label missing from the fr catalogue',
                        $slug . '/figures/' . $figure . ' → "' . $token . '"',
                    );
                }
            }
        }
    }

    private function add(string $section, string $detail): void
    {
        // Repeats are common and uninteresting: the same figure is referenced from every language's
        // file, so a missing token would otherwise be reported once per locale.
        if (!in_array([$section, $detail], $this->findings, true)) {
            $this->findings[] = [$section, $detail];
        }
    }

    /**
     * The msgids in the French catalogue.
     *
     * French is the only non-source language this application ships, so it is the one checked.
     * A club adding a third locale is checked by the per-topic file test above; its catalogue
     * coverage is `audit_translations`' business, not this command's.
     *
     * @return list<string>
     */
    private function catalogueMsgids(): array
    {
        $po = ROOT . '/resources/locales/fr/default.po';
        if (!is_file($po)) {
            return [];
        }

        preg_match_all('/\nmsgid\s+((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)/', (string)file_get_contents($po), $m);

        $ids = [];
        foreach ($m[1] as $raw) {
            preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $raw, $parts);
            $id = str_replace(['\\"', '\\n', '\\t', '\\\\'], ['"', "\n", "\t", '\\'], implode('', $parts[1]));
            if ($id !== '') {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * The languages this club runs, from `site_settings.locales`.
     *
     * Falls back to English alone rather than to a guess: on a database that has not been set up,
     * demanding a French translation of every topic would be a finding about nothing.
     *
     * @return list<string>
     */
    private function configuredLocales(): array
    {
        try {
            $settings = $this->fetchTable('SiteSettings')->findAsKeyValue();
            $decoded = json_decode((string)($settings['locales'] ?? ''), true);
            if (is_array($decoded) && $decoded !== []) {
                return array_values(array_map('strval', $decoded));
            }
        } catch (Exception) {
            // No database yet. English it is.
        }

        return ['en'];
    }
}
