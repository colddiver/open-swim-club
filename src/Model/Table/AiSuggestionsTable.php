<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * AiSuggestions Model: what a model found and what a person did with it (Docs/ai-assistance.md,
 * section 5.4). A finding is `proposed` until someone decides; `nothing_found` records that a
 * campaign was read and announced nothing, so it is not read again.
 *
 * @property \App\Model\Table\ClubEventsTable&\Cake\ORM\Association\BelongsTo $ClubEvents
 * @property \App\Model\Table\SeasonPracticesTable&\Cake\ORM\Association\BelongsTo $SeasonPractices
 * @property \App\Model\Table\EmailLogsTable&\Cake\ORM\Association\BelongsTo $EmailLogs
 * @property \App\Model\Table\AiRunsTable&\Cake\ORM\Association\BelongsTo $AiRuns
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Deciders
 * @method \App\Model\Entity\AiSuggestion newEmptyEntity()
 * @method \App\Model\Entity\AiSuggestion newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\AiSuggestion> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\AiSuggestion get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\AiSuggestion findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\AiSuggestion patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\AiSuggestion> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\AiSuggestion|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\AiSuggestion saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \Cake\Datasource\ResultSetInterface<\App\Model\Entity\AiSuggestion>|false saveMany(iterable $entities, array $options = [])
 * @method \Cake\Datasource\ResultSetInterface<\App\Model\Entity\AiSuggestion> saveManyOrFail(iterable $entities, array $options = [])
 * @method \Cake\Datasource\ResultSetInterface<\App\Model\Entity\AiSuggestion>|false deleteMany(iterable $entities, array $options = [])
 * @method \Cake\Datasource\ResultSetInterface<\App\Model\Entity\AiSuggestion> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class AiSuggestionsTable extends Table
{
    public const PROPOSED = 'proposed';
    public const CREATED = 'created';
    public const LINKED = 'linked';
    public const DISMISSED = 'dismissed';
    public const NOTHING_FOUND = 'nothing_found';
    /** A proposed practice cancellation that was made (SeasonClosures). */
    public const APPLIED = 'applied';

    public const STATUSES = [
        self::PROPOSED, self::CREATED, self::LINKED, self::DISMISSED, self::NOTHING_FOUND, self::APPLIED,
    ];

    /** Why a finding was set aside: not a club event (or practice), someone else's, or to be created later. */
    public const REASONS = ['not_club_event', 'someone_else', 'later'];

    /**
     * The reasons, in the reader's language, worded for the kind of finding: an extra practice is
     * set aside as "not an extra practice" under the same key.
     *
     * @return array<string, string>
     */
    public static function reasonOptions(string $kind = 'club_event'): array
    {
        if ($kind === 'extra_practice') {
            return [
                'not_club_event' => __('Not an extra practice'),
                'someone_else' => __('Organized by someone else'),
                'later' => __('I will add it later'),
            ];
        }

        return [
            'not_club_event' => __('Not a club event'),
            'someone_else' => __('Organized by someone else'),
            'later' => __('I will create it later'),
        ];
    }

    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('ai_suggestions');
        $this->setDisplayField('status');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);
        $this->belongsTo('ClubEvents', ['foreignKey' => 'club_event_id', 'joinType' => 'LEFT']);
        $this->belongsTo('SeasonPractices', ['foreignKey' => 'season_practice_id', 'joinType' => 'LEFT']);
        $this->belongsTo('AiRuns', ['foreignKey' => 'ai_run_id', 'joinType' => 'LEFT']);
        // The subject is an email log for every task so far (the campaign check).
        $this->belongsTo('EmailLogs', [
            'foreignKey' => 'subject_id',
            'conditions' => ['AiSuggestions.subject_source' => 'email_logs'],
            'joinType' => 'LEFT',
        ]);
        $this->belongsTo('Deciders', [
            'className' => 'Users',
            'foreignKey' => 'decided_by',
            'propertyName' => 'decider',
            'joinType' => 'LEFT',
        ]);
        $this->getSchema()->setColumnType('payload', 'json');
    }

    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->scalar('task')->maxLength('task', 64)->requirePresence('task', 'create')->notEmptyString('task')
            ->scalar('subject_source')->maxLength('subject_source', 64)->requirePresence('subject_source', 'create')
            ->inList('status', self::STATUSES)
            ->allowEmptyString('kind')
            ->maxLength('kind', 32)
            ->allowEmptyString('reason')
            ->inList('reason', self::REASONS);
    }
}
