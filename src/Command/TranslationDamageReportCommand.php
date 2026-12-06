<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Throwable;

/**
 * Lists the translations CakePHP 5.4.4 overwrote with another record's text. Writes nothing.
 *
 *   bin/cake translation_damage_report
 *
 * Every translated table keeps its translations in `content_translations`, told apart by `model`.
 * 5.4.4 lost the `model` condition when it looked for the row a save should update, so saving one
 * record's translation in a language updated whatever row had the same id, language and field,
 * whichever model it belonged to (a meet's English name went into email trigger 14's). The record
 * being saved got no translation at all. 5.4.5 fixed it.
 *
 * The change history says which rows: it logs every write to `content_translations` with the table
 * of the record being saved as `parent_source`. A row of one model updated while another table's
 * record was saved is a damaged one. Two things are wrong for each: the row now holds the other
 * record's text, and that other record (same id, in the parent table) is missing it. The log keeps
 * the new text only, so the old one has to come from a backup or be typed in again.
 */
class TranslationDamageReportCommand extends Command
{
    public static function defaultName(): string
    {
        return 'translation_damage_report';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription(
            'List the translations CakePHP 5.4.4 overwrote with another record\'s text, from the change '
            . 'history. Writes nothing.',
        );
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $logs = $this->fetchTable('AuditLogs')->find()
            ->where([
                'source' => 'content_translations',
                'type' => 'update',
                'parent_source IS NOT' => null,
            ])
            ->orderBy(['created' => 'ASC', 'id' => 'ASC'])
            ->all();
        $rows = $this->fetchTable('ContentTranslations');
        $tables = [];
        $damaged = 0;

        foreach ($logs as $log) {
            $row = $rows->find()->where(['id' => (int)$log->get('primary_key')])->first();
            if ($row === null) {
                continue;
            }
            $model = (string)$row->get('model');
            $tables[$model] ??= $this->tableOf($model);
            if ($tables[$model] === $log->get('parent_source')) {
                continue;
            }
            $damaged++;
            $io->out(sprintf(
                '%s  %s #%d %s [%s] now reads "%s"',
                $log->get('created')?->format('Y-m-d H:i') ?? '?',
                $model,
                (int)$row->get('foreign_key'),
                (string)$row->get('field'),
                (string)$row->get('locale'),
                mb_strimwidth((string)$row->get('content'), 0, 80, '…'),
            ));
            $io->out(sprintf(
                '    written while saving %s #%d, which has no %s [%s] of its own from that save (by %s, %s)',
                (string)$log->get('parent_source'),
                (int)$row->get('foreign_key'),
                (string)$row->get('field'),
                (string)$row->get('locale'),
                (string)($log->get('user_name') ?? '?'),
                (string)(json_decode((string)$log->get('meta'), true)['url'] ?? '?'),
            ));
        }

        if ($damaged === 0) {
            $io->success('No translation was overwritten by another record\'s save.');

            return static::CODE_SUCCESS;
        }
        $io->warning(sprintf(
            '%d translation(s) overwritten. Take the old text from a backup made before the first one, '
            . 'or type it in again; and give each record saved its own translation again.',
            $damaged,
        ));

        return static::CODE_SUCCESS;
    }

    /** The table a translation's model keeps its records in; '' if the model cannot be loaded. */
    private function tableOf(string $model): string
    {
        try {
            return $this->fetchTable($model)->getTable();
        } catch (Throwable) {
            return '';
        }
    }
}
