<?php
declare(strict_types=1);

use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Migrations\BaseMigration;

/**
 * An API token's expiry, revocation and last use become instants, stored UTC like every other.
 *
 * They were written in the club's time while `created` beside them was UTC, so one row held two
 * clocks, and the hour after a clock change happens twice in one of them. App\Model\InstantColumns
 * now names the three columns; this moves what is already stored onto UTC so nothing shifts when
 * that change is read.
 *
 * Through the query builder with typed binds, and one row at a time: the table holds a few rows.
 */
class FeedbackTokenTimesInUtc extends BaseMigration
{
    private const COLUMNS = ['expires_at', 'revoked_at', 'last_used_at'];

    public function up(): void
    {
        $this->convert((string)Configure::read('App.clubTimezone', 'UTC'), 'UTC');
    }

    public function down(): void
    {
        $this->convert('UTC', (string)Configure::read('App.clubTimezone', 'UTC'));
    }

    private function convert(string $from, string $to): void
    {
        if ($from === $to || !$this->hasTable('feedback_api_tokens')) {
            return;
        }

        $rows = $this->getSelectBuilder()
            ->select(array_merge(['id'], self::COLUMNS))
            ->from('feedback_api_tokens')
            ->execute()
            ->fetchAll('assoc');

        foreach ($rows as $row) {
            $values = [];
            foreach (self::COLUMNS as $column) {
                if ($row[$column] !== null) {
                    $values[$column] = (new DateTime((string)$row[$column], $from))
                        ->setTimezone($to)
                        ->format('Y-m-d H:i:s');
                }
            }
            if ($values === []) {
                continue;
            }
            $this->getUpdateBuilder()
                ->update('feedback_api_tokens')
                ->set($values, array_fill_keys(array_keys($values), 'string'))
                ->where(['id' => $row['id']], ['id' => 'integer'])
                ->execute();
        }
    }
}
