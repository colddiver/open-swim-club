<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The practice a finding became: an extra practice a group email announced, added to the schedule
 * from it or found there already. `club_event_id` does the same for club events.
 */
class AiSuggestionsPractice extends BaseMigration
{
    public function up(): void
    {
        $this->table('ai_suggestions')
            ->addColumn('season_practice_id', 'integer', [
                'null' => true, 'default' => null, 'signed' => false, 'after' => 'club_event_id',
            ])
            ->addIndex(['season_practice_id'])
            ->addForeignKey('season_practice_id', 'season_practices', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->update();
    }

    public function down(): void
    {
        $this->table('ai_suggestions')
            ->dropForeignKey('season_practice_id')
            ->removeIndex(['season_practice_id'])
            ->removeColumn('season_practice_id')
            ->update();
    }
}
