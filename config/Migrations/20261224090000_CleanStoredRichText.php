<?php
declare(strict_types=1);

use App\Service\HtmlSanitizer;
use Migrations\BaseMigration;

/**
 * Cleans the rich text already stored for the models whose saves went past the cleaning: workouts,
 * which were not on ContentTranslationsTable's list, and committees and awards, which were on it but
 * saved their translations through a table that did not read it.
 */
class CleanStoredRichText extends BaseMigration
{
    private const FIELDS = [
        'ClubWorkouts' => 'description',
        'ClubCommittees' => 'description',
        'ClubCommitteeObjectives' => 'description',
        'ClubAwards' => 'description',
        'ClubAwardRecipients' => 'message',
    ];

    public function up(): void
    {
        foreach (self::FIELDS as $model => $field) {
            $this->clean($model, $field);
        }
    }

    /** What was removed is gone. */
    public function down(): void
    {
    }

    private function clean(string $model, string $field): void
    {
        $rows = $this->getSelectBuilder()
            ->select(['id', 'content'])
            ->from('content_translations')
            ->where(['model' => $model, 'field' => $field])
            ->execute()
            ->fetchAll('assoc');
        foreach ($rows as $row) {
            $clean = HtmlSanitizer::clean($row['content']);
            if ($clean !== $row['content']) {
                $this->getUpdateBuilder()
                    ->update('content_translations')
                    ->set(['content' => $clean])
                    ->where(['id' => $row['id']])
                    ->execute();
            }
        }
    }
}
