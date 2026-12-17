<?php
declare(strict_types=1);

use App\Service\HtmlSanitizer;
use Migrations\BaseMigration;

/**
 * Cleans the rich text already stored for the fields that joined ContentTranslationsTable's list with
 * this release, so the editors that load it are given what a save would now keep. A text that only
 * differs in how it is written down is left as it is: waivers, bylaws and policies among them.
 */
class CleanStoredStaffText extends BaseMigration
{
    private const FIELDS = [
        'ClubNewsArticles' => ['message'],
        'ClubEvents' => ['description'],
        'ClubCoaches' => ['biography'],
        'ClubLiabilityWaivers' => ['waiver_body'],
        'ClubBylawDocs' => ['body'],
        'ClubPrivacyPolicies' => ['description'],
        'ClubExecutiveRoles' => ['description'],
        'ClubRevenues' => ['description'],
        'ClubExpenses' => ['description'],
        'MeetSessions' => ['event_notes', 'additional_instructions'],
    ];

    public function up(): void
    {
        foreach (self::FIELDS as $model => $fields) {
            $rows = $this->getSelectBuilder()
                ->select(['id', 'content'])
                ->from('content_translations')
                ->where(['model' => $model, 'field IN' => $fields])
                ->execute()
                ->fetchAll('assoc');
            foreach ($rows as $row) {
                $stored = (string)$row['content'];
                $clean = (string)HtmlSanitizer::clean($stored);
                if (!HtmlSanitizer::sameMeaning($stored, $clean)) {
                    $this->getUpdateBuilder()
                        ->update('content_translations')
                        ->set(['content' => $clean])
                        ->where(['id' => $row['id']])
                        ->execute();
                }
            }
        }
    }

    /** What was removed is gone. */
    public function down(): void
    {
    }
}
