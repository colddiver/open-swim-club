<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Throwable;

/**
 * Turns a reported phrase back into the translation key it came from.
 *
 * Where an application keeps its text in `.po` catalogues — as this one does — a bad-translation
 * report is mechanically resolvable in a way no other kind is. Somebody writes *"« Assistants »
 * should be « Assistants de configuration »"*, and this answers with the msgid, the catalogue and,
 * where the extractor recorded locations, the files that use it. A subjective complaint becomes a
 * file, a key and a one-line change.
 *
 * ## What it does not do
 *
 * It does not guess. Where several entries match it returns all of them, because picking one and
 * being wrong sends somebody to edit the wrong string — and where nothing matches it says so
 * plainly, which is itself the answer: the wording is in the database rather than the catalogue,
 * true here of status names, activity types and room types.
 */
class MsgidResolver
{
    /** Stop looking once this many entries match; more than a handful is not a shortlist. */
    private const MAX_MATCHES = 5;

    /**
     * The catalogue matches for a report, if it is the kind that has any.
     *
     * Which phrase to resolve is a rule, not a detail: a translation report carries the wording as
     * it stands in `current_text`, and falls back to the summary for somebody who described the
     * problem instead of pasting the string. Stated here rather than at each caller, because the
     * triage screen and the machine API both build the same brief and a rule stated twice drifts.
     *
     * @return list<array{msgid: string, msgstr: string, catalogue: string, locale: string, how: string}>
     */
    public static function forReport(EntityInterface $report): array
    {
        if ($report->get('kind') !== 'translation') {
            return [];
        }

        return self::find((string)($report->get('current_text') ?: $report->get('summary')));
    }

    /**
     * The matches, as the two or three lines that belong in a brief.
     *
     * Every candidate, never a guess: picking one and being wrong sends somebody to edit the wrong
     * string, which is worse than handing over three to check.
     *
     * @param list<array{msgid: string, catalogue: string, locale: string, how: string}> $hits
     */
    public static function hint(array $hits): ?string
    {
        if (!$hits) {
            return null;
        }

        $lines = [];
        foreach ($hits as $hit) {
            $lines[] = sprintf(
                '- msgid `%s` in `%s.po` (%s, %s match)',
                $hit['msgid'],
                $hit['catalogue'],
                $hit['locale'],
                $hit['how'],
            );
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<array{msgid: string, msgstr: string, catalogue: string, locale: string, how: string}>
     */
    public static function find(string $phrase): array
    {
        $phrase = trim($phrase);
        if (mb_strlen($phrase) < 3) {
            return [];
        }

        $entries = self::entries();
        if (!$entries) {
            return [];
        }

        // Exact first, then case- and accent-insensitively, then containment. Stopping at the first
        // tier that produces anything, because a weaker match alongside a strong one only makes the
        // reader wonder which to trust.
        foreach (['exact', 'loose', 'contains'] as $how) {
            $matches = [];
            foreach ($entries as $entry) {
                if (self::matches($how, $phrase, $entry['msgstr']) && $entry['msgstr'] !== '') {
                    $matches[] = $entry + ['how' => $how];
                    if (count($matches) >= self::MAX_MATCHES) {
                        break;
                    }
                }
            }
            if ($matches) {
                return $matches;
            }
        }

        return [];
    }

    private static function matches(string $how, string $needle, string $haystack): bool
    {
        return match ($how) {
            'exact' => $haystack === $needle,
            'loose' => self::fold($haystack) === self::fold($needle),
            // Long enough to be distinctive: a three-character phrase is inside half the catalogue.
            default => mb_strlen($needle) >= 8 && str_contains(self::fold($haystack), self::fold($needle)),
        };
    }

    /** Lowercased, accent-stripped, punctuation-normalised — how a person would compare two phrases. */
    private static function fold(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = strtr($text, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e',
            'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u',
            'ü' => 'u', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae',
            // Typographic punctuation, which a reporter copying from the screen will bring with
            // them and a developer typing the same phrase will not.
            '’' => "'", '‘' => "'", '“' => '"', '”' => '"', '«' => '', '»' => '', '…' => '...',
            '—' => '-', '–' => '-', ' ' => ' ',
        ]);

        return (string)preg_replace('/\s+/u', ' ', $text);
    }

    /**
     * Every translated entry in every configured catalogue.
     *
     * @return list<array{msgid: string, msgstr: string, catalogue: string, locale: string}>
     */
    private static function entries(): array
    {
        $roots = (array)Configure::read('Feedback.catalogues');
        if (!$roots) {
            return [];
        }

        $out = [];
        foreach (array_filter($roots) as $root) {
            foreach (self::catalogueFiles((string)$root) as $file) {
                try {
                    $out = array_merge($out, self::parse($file));
                } catch (Throwable) {
                    // A catalogue that cannot be read is one fewer place to look, not a failure of
                    // the triage screen that called this.
                    continue;
                }
            }
        }

        return $out;
    }

    /** @return list<string> */
    private static function catalogueFiles(string $root): array
    {
        $files = glob(rtrim($root, '/\\') . '/*/*.po') ?: [];

        // Plugins ship their own, and a phrase from a plugin page is exactly the kind of thing
        // somebody reports.
        foreach (glob(dirname($root, 2) . '/plugins/*/resources/locales/*/*.po') ?: [] as $pluginFile) {
            $files[] = $pluginFile;
        }

        return $files;
    }

    /**
     * A minimal `.po` reader.
     *
     * Deliberately not a general one: it needs `msgid`/`msgstr` pairs including the multi-line and
     * continuation forms, and nothing else. Contexts, plurals beyond the first form, and comments
     * are skipped rather than half-understood.
     *
     * @return list<array{msgid: string, msgstr: string, catalogue: string, locale: string}>
     */
    private static function parse(string $file): array
    {
        $catalogue = basename($file, '.po');
        $locale = basename(dirname($file));
        $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];

        $entries = [];
        $current = ['msgid' => '', 'msgstr' => ''];
        $field = null;

        $flush = function () use (&$entries, &$current, $catalogue, $locale): void {
            if ($current['msgid'] !== '' && $current['msgstr'] !== '') {
                $entries[] = $current + ['catalogue' => $catalogue, 'locale' => $locale];
            }
            $current = ['msgid' => '', 'msgstr' => ''];
        };

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                $flush();
                $field = null;
                continue;
            }
            if (str_starts_with($line, 'msgid_plural') || str_starts_with($line, 'msgctxt')) {
                $field = null;
                continue;
            }
            if (preg_match('/^msgid\s+"(.*)"$/s', $line, $m)) {
                $flush();
                $field = 'msgid';
                $current['msgid'] = self::unescape($m[1]);
                continue;
            }
            if (preg_match('/^msgstr(?:\[0\])?\s+"(.*)"$/s', $line, $m)) {
                $field = 'msgstr';
                $current['msgstr'] = self::unescape($m[1]);
                continue;
            }
            if (str_starts_with($line, 'msgstr[')) {
                $field = null;
                continue;
            }
            // A bare quoted line continues whichever field was last named.
            if ($field !== null && preg_match('/^"(.*)"$/s', $line, $m)) {
                $current[$field] .= self::unescape($m[1]);
            }
        }
        $flush();

        return $entries;
    }

    private static function unescape(string $value): string
    {
        return strtr($value, ['\\n' => "\n", '\\t' => "\t", '\\"' => '"', '\\\\' => '\\']);
    }
}
