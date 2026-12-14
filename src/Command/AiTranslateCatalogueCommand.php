<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\Task\TranslateCatalogue;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * Draft the interface strings `i18n_gaps` reports missing, into the catalogue, marked fuzzy
 * (Docs/ai-assistance.md, section 4.4).
 *
 *   bin/cake ai_translate_catalogue              # fr, every domain
 *   bin/cake ai_translate_catalogue fr --domain feedback --batch 20
 *   bin/cake ai_translate_catalogue --dry-run    # show the drafts, write nothing
 *
 * A developer tool, run on a machine whose database has a model connected for translation; it
 * never runs in the gate. Every draft is appended as `#, fuzzy`: msgfmt leaves it out of the .mo,
 * and `i18n_gaps` fails until someone has read it, corrected it and deleted the flag. Each batch
 * is written as soon as it comes back, so an interrupted run keeps what it drafted.
 */
class AiTranslateCatalogueCommand extends I18nGapsCommand
{
    public static function defaultName(): string
    {
        return 'ai_translate_catalogue';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser->setDescription('Draft missing catalogue entries with the translation model, marked fuzzy for review.');
        $parser->addArgument('locale', ['help' => 'Locale to draft (default: fr).', 'default' => 'fr']);
        $parser->addOption('domain', ['help' => 'Only this domain (default, cake, feedback, ...).']);
        $parser->addOption('batch', ['help' => 'Strings per request.', 'default' => '40']);
        $parser->addOption('limit', ['help' => 'At most this many strings in all.', 'default' => '0']);
        $parser->addOption('dry-run', ['help' => 'Print the drafts; write nothing.', 'boolean' => true]);

        return $parser;
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $locale = (string)$args->getArgument('locale');
        $client = AiClient::fromSettings();
        if (!$client->isEnabled('translation')) {
            $io->error('No model is connected for translation in this database (Admin → Site → AI assistance).');

            return self::CODE_ERROR;
        }
        $batch = max(1, (int)$args->getOption('batch'));
        $limit = max(0, (int)$args->getOption('limit'));
        $only = $args->getOption('domain');
        $dryRun = $args->getOption('dry-run') === true;

        $task = new TranslateCatalogue($client, $this->fetchTable('AiGlossaryTerms'));
        $drafted = 0;
        $failed = [];
        foreach ($this->extractTemplates() as $domain => $pot) {
            if ($only !== null && $only !== $domain) {
                continue;
            }
            $path = $this->catalogue($domain, $locale);
            if ($path === null) {
                $io->warning("{$domain}: no {$locale} catalogue to draft into; skipped.");
                continue;
            }
            $po = $this->parse($path);
            $items = self::missing($pot, $po);
            if ($limit > 0) {
                $items = array_slice($items, 0, max(0, $limit - $drafted));
            }
            if ($items === []) {
                continue;
            }
            $io->out(sprintf('<info>%s</info>: %d to draft', $domain, count($items)));

            foreach (array_chunk($items, $batch) as $chunk) {
                try {
                    $examples = self::examples($po, $chunk);
                    $result = $task->translate($chunk, 'en', $locale, $examples, 'catalogue:' . $domain);
                } catch (AiRefusedException | AiUnavailableException $e) {
                    $io->error(sprintf(
                        '%s: %s Stopped; what was drafted so far is in the catalogue.',
                        $domain,
                        $e->getMessage(),
                    ));

                    return self::CODE_ERROR;
                }
                $text = '';
                foreach ($result['done'] as $i => $msgstr) {
                    $text .= self::entry($chunk[$i], $msgstr);
                }
                foreach ($result['failed'] as $i => $why) {
                    $failed[] = sprintf('%s: %s (%s)', $domain, $chunk[$i]['msgid'], $why);
                }
                if ($dryRun) {
                    $io->out($text);
                } elseif ($text !== '') {
                    file_put_contents($path, "\n" . rtrim($text, "\n") . "\n", FILE_APPEND);
                }
                $drafted += count($result['done']);
                $io->out(sprintf('  %d drafted, %d left out', count($result['done']), count($result['failed'])));
            }
        }

        foreach ($failed as $line) {
            $io->out('  <warning>left out</warning> ' . $line);
        }
        if ($drafted === 0 && $failed === []) {
            $io->success("Nothing missing for '{$locale}'.");

            return self::CODE_SUCCESS;
        }
        $io->out('');
        $io->out(sprintf(
            '%d draft(s) %s, marked fuzzy. Read each one, correct it, delete its "#, fuzzy" line, then',
            $drafted,
            $dryRun ? 'shown (dry run)' : 'appended',
        ));
        $io->out("recompile with msgfmt --no-hash and run bin/cake i18n_gaps {$locale}. Until then the gate fails.");

        return self::CODE_SUCCESS;
    }

    /**
     * The template entries a catalogue has no entry for, in the shape the task takes.
     *
     * @param array<string, array<string, string>> $pot
     * @param array<string, array<string, string>> $po
     * @return list<array{msgid: string, plural: string|null, context: string|null}>
     */
    public static function missing(array $pot, array $po): array
    {
        $items = [];
        foreach ($pot as $key => $entry) {
            if ($key === '' || isset($po[$key])) {
                continue;
            }
            $items[] = [
                'msgid' => $entry['msgid'],
                'plural' => $entry['msgid_plural'] ?? null,
                'context' => $entry['msgctxt'] ?? null,
            ];
        }

        return $items;
    }

    /**
     * Up to fifteen reviewed translations that share the most words with a batch, so the drafts
     * use the catalogue's own vocabulary ("Enregistrer", not "Sauvegarder").
     *
     * @param array<string, array<string, string>> $po
     * @param list<array{msgid: string, plural: string|null, context: string|null}> $chunk
     * @return array<string, string>
     */
    public static function examples(array $po, array $chunk, int $max = 15): array
    {
        $words = fn(string $text): array => array_unique(array_map(
            'mb_strtolower',
            preg_match_all('/\p{L}{4,}/u', strip_tags($text), $m) ? $m[0] : [],
        ));
        $wanted = array_flip($words(implode(' ', array_column($chunk, 'msgid'))));
        $scored = [];
        foreach ($po as $key => $entry) {
            $msgstr = (string)($entry['msgstr'] ?? '');
            if ($key === '' || $msgstr === '' || self::isFuzzy($entry) || mb_strlen($entry['msgid']) > 160) {
                continue;
            }
            $score = count(array_intersect_key(array_flip($words($entry['msgid'])), $wanted));
            if ($score > 0) {
                $scored[$entry['msgid']] = [$score, $msgstr];
            }
        }
        uasort($scored, fn(array $a, array $b): int => $b[0] <=> $a[0]);

        return array_map(fn(array $s): string => $s[1], array_slice($scored, 0, $max, true));
    }

    /**
     * One catalogue entry, flagged fuzzy, as gettext writes it.
     *
     * @param array{msgid: string, plural?: string|null, context?: string|null} $item
     * @param array{0: string, 1: string}|string $msgstr
     */
    public static function entry(array $item, string|array $msgstr): string
    {
        $out = "#, fuzzy\n";
        if (!empty($item['context'])) {
            $out .= 'msgctxt "' . self::escape($item['context']) . "\"\n";
        }
        $out .= 'msgid "' . self::escape($item['msgid']) . "\"\n";
        if (!empty($item['plural'])) {
            $forms = (array)$msgstr;
            $out .= 'msgid_plural "' . self::escape((string)$item['plural']) . "\"\n";
            $out .= 'msgstr[0] "' . self::escape((string)($forms[0] ?? '')) . "\"\n";
            $out .= 'msgstr[1] "' . self::escape((string)($forms[1] ?? '')) . "\"\n";
        } else {
            $out .= 'msgstr "' . self::escape(is_array($msgstr) ? (string)$msgstr[0] : $msgstr) . "\"\n";
        }

        return $out . "\n";
    }

    private static function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\t" => '\\t']);
    }
}
