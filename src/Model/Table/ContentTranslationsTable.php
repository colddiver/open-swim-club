<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Service\HtmlSanitizer;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Table;

/**
 * The translation store behind TranslateBehavior (EavStrategy) — every translated value for every
 * model lands here as one (model, field, locale, content) row, the default locale included, because
 * the translated columns do not exist on the parent tables.
 *
 * That makes this the one place to clean the rich-text fields on their way in (audit finding F7):
 * whatever route a save arrives by -- an admin form, a wizard, an import, a direct entity set -- it
 * is persisted through here, so sanitising the `content` of the known rich-text fields here catches
 * all of them, in every language, without a behaviour on each parent table.
 */
class ContentTranslationsTable extends Table
{
    /**
     * The (model → fields) that carry editor HTML and are printed to the site unescaped. Only these
     * are sanitised; a plain-text `name`, `title` or `url` translation is left exactly as typed.
     *
     * A model listed here sets `'translationTable' => 'ContentTranslations'` on its Translate behaviour.
     * With the table's own name, `content_translations`, its saves go through a plain table and past
     * this class.
     *
     * @var array<string, list<string>>
     */
    public const RICH_TEXT = [
        'Seasons' => ['description'],
        'Meets' => ['description'],
        'SeasonMembershipPackages' => ['description'],
        'StoreProducts' => ['description'],
        'CmsPages' => ['content'],
        // Rich-text editors on the committee and award forms, printed unescaped on their detail
        // pages and the season manager's tabs, and missed when this list was first drawn up.
        'ClubCommittees' => ['description'],
        'ClubCommitteeObjectives' => ['description'],
        'ClubAwards' => ['description'],
        'ClubAwardRecipients' => ['message'],
        // Written by coaches, read by every member.
        'ClubWorkouts' => ['description'],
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

    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('content_translations');
        $this->setPrimaryKey('id');
    }

    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $model = (string)$entity->get('model');
        $field = (string)$entity->get('field');
        if (in_array($field, self::RICH_TEXT[$model] ?? [], true) && $entity->isDirty('content')) {
            $entity->set('content', HtmlSanitizer::clean((string)$entity->get('content')));
        }
    }
}
