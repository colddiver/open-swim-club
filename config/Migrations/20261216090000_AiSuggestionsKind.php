<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * What kind of thing a finding is (`club_event`, `meet`, `practice_change`), as a column.
 *
 * The follow-up of sent campaigns counts the club events still waiting for a decision on every
 * admin page (the setup issue), so the count has to be one indexed query rather than a read of
 * every payload. Rows written before this are filled in from their payload.
 */
class AiSuggestionsKind extends BaseMigration
{
    public function up(): void
    {
        $this->table('ai_suggestions')
            ->addColumn('kind', 'string', ['limit' => 32, 'null' => true, 'default' => null, 'after' => 'subject_id'])
            ->addIndex(['task', 'kind', 'status'])
            ->update();

        $rows = $this->getQueryBuilder('select')->select(['id', 'payload'])->from('ai_suggestions')->execute()->fetchAll('assoc');
        foreach ($rows as $row) {
            $kind = json_decode((string)$row['payload'], true)['kind'] ?? null;
            if (is_string($kind)) {
                $this->getQueryBuilder('update')->update('ai_suggestions')
                    ->set('kind', $kind)->where(['id' => $row['id']])->execute();
            }
        }
    }

    public function down(): void
    {
        $this->table('ai_suggestions')
            ->removeIndex(['task', 'kind', 'status'])
            ->removeColumn('kind')
            ->update();
    }
}
