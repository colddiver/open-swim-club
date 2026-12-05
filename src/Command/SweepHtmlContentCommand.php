<?php
declare(strict_types=1);

namespace App\Command;

use App\Model\Table\ContentTranslationsTable;
use App\Service\HtmlSanitizer;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Clean the rich-text already in the database (audit finding F7).
 *
 * Sanitising on save protects every edit from here on, but content written before the sanitiser
 * existed was never checked. This runs each stored rich-text value through the same cleaner once,
 * so what is already there is as safe as what will be written next. Idempotent -- a value already
 * clean is left untouched -- so it is safe to run again.
 *
 *   bin/cake sweep_html_content            # show what would change
 *   bin/cake sweep_html_content --apply    # write the cleaned values
 */
class SweepHtmlContentCommand extends Command
{
    use LocatorAwareTrait;

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Re-clean the rich-text already stored in content_translations.')
            ->addOption('apply', [
                'boolean' => true,
                'help' => 'Write the cleaned values. Without it, only reports what would change.',
            ]);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $apply = (bool)$args->getOption('apply');
        $table = $this->fetchTable('ContentTranslations');
        $changed = 0;
        $scanned = 0;

        foreach (ContentTranslationsTable::RICH_TEXT as $model => $fields) {
            foreach ($fields as $field) {
                $rows = $table->find()
                    ->where(['model' => $model, 'field' => $field])
                    ->all();

                foreach ($rows as $row) {
                    $scanned++;
                    $clean = (string)HtmlSanitizer::clean((string)$row->get('content'));
                    // Ignore the differences that do not matter: the sanitiser normalises
                    // entity encoding and the whitespace between block tags, neither of which
                    // changes what renders. Only a row where something real was removed -- a tag,
                    // an attribute, text -- is worth rewriting, and only that is a finding.
                    if (self::sameMeaning((string)$row->get('content'), $clean)) {
                        continue;
                    }
                    $changed++;
                    $io->out(sprintf(
                        '  %s.%s #%s carried something the sanitiser removed',
                        $model,
                        $field,
                        $row->get('id'),
                    ));
                    if ($apply) {
                        // Saved, not updated in place: there is no reason to step around the
                        // save path, and it is the one ContentTranslationsTable::beforeSave()
                        // cleans on, so the sweep writes exactly what an edit would.
                        $row->set('content', $clean);
                        $table->saveOrFail($row);
                    }
                }
            }
        }

        $io->out('');
        if ($changed === 0) {
            $io->success(sprintf('Scanned %d rich-text values; all already clean.', $scanned));
        } elseif ($apply) {
            $io->success(sprintf('Cleaned %d of %d rich-text values.', $changed, $scanned));
        } else {
            $io->warning(sprintf(
                '%d of %d values would change. Re-run with --apply to write them.',
                $changed,
                $scanned,
            ));
        }

        return static::CODE_SUCCESS;
    }

    /**
     * Whether two fragments render the same, ignoring entity encoding and insignificant whitespace
     * between tags -- the only things the sanitiser changes on already-safe content.
     */
    private static function sameMeaning(string $a, string $b): bool
    {
        $normalise = static function (string $html): string {
            $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // A void element self-closed by the sanitiser (`<br />`) is the same as `<br>`.
            $html = (string)preg_replace('/\s*\/>/', '>', $html);
            $html = (string)preg_replace('/>\s+</', '><', $html);

            return trim((string)preg_replace('/\s+/', ' ', $html));
        };

        return $normalise($a) === $normalise($b);
    }
}
