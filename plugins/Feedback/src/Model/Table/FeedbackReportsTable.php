<?php
declare(strict_types=1);

namespace Feedback\Model\Table;

use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * The reports themselves.
 *
 * @property \Feedback\Model\Table\FeedbackReportOccurrencesTable&\Cake\ORM\Association\HasMany $FeedbackReportOccurrences
 * @property \Feedback\Model\Table\FeedbackReportEventsTable&\Cake\ORM\Association\HasMany $FeedbackReportEvents
 * @property \Feedback\Model\Table\FeedbackScreenshotsTable&\Cake\ORM\Association\HasMany $FeedbackScreenshots
 * @property \Feedback\Model\Table\FeedbackReportsTable&\Cake\ORM\Association\BelongsTo $DuplicateOf
 * @method \Feedback\Model\Entity\FeedbackReport newEmptyEntity()
 * @method \Feedback\Model\Entity\FeedbackReport newEntity(array $data, array $options = [])
 * @method array<\Feedback\Model\Entity\FeedbackReport> newEntities(array $data, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackReport get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Feedback\Model\Entity\FeedbackReport findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackReport patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\Feedback\Model\Entity\FeedbackReport> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackReport|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackReport saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackReport>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackReport>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackReport>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackReport> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackReport>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackReport>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackReport>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackReport> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class FeedbackReportsTable extends Table
{
    public const KINDS = ['bug', 'translation', 'enhancement', 'feature'];

    /**
     * `resolved` (the change is made) is separate from `released` (the reporter can see it),
     * because in most deployments those are different days and "it's fixed" means the second one.
     *
     * `cannot_reproduce` is a real outcome rather than a polite decline; keeping them apart is what
     * keeps the decline rate honest.
     */
    public const STATUSES = [
        'new', 'triaged', 'accepted', 'in_progress', 'resolved', 'released',
        'declined', 'duplicate', 'cannot_reproduce',
    ];

    /** Statuses that end a report's life, for the board's open-first ordering. */
    public const CLOSED_STATUSES = ['released', 'declined', 'duplicate', 'cannot_reproduce'];

    /**
     * Statuses nobody may set without saying why.
     *
     * Each is the end of the line for a report somebody took the trouble to file, and the sentence
     * is the answer they will read. Held here rather than spelled inline in the controller because
     * `Feedback\Service\Triage` has to know the same thing to enforce it — and two lists would
     * drift the first time a status was added to one of them.
     */
    public const NEEDS_REASON_STATUSES = ['declined', 'duplicate', 'cannot_reproduce'];
    /**
     * A decline has to say which kind of no it is.
     *
     * `works_as_intended` is the dangerous one — "the user held it wrong" is usually true and
     * rarely the whole story, so the triage screen follows it with an offer to raise a wording or
     * documentation change instead.
     */
    public const DECLINE_REASONS = [
        'needs_detail', 'already_exists', 'works_as_intended',
        'out_of_scope', 'not_feasible', 'superseded',
    ];

    public const PRIORITIES = ['low', 'normal', 'high', 'critical'];

    /**
     * crash = the app broke; blocked_action = it refused what it offered; broken_link = it pointed at
     * nothing; long_list = it offered a dropdown too long to choose from; payment = the host's payment
     * code saw money move that its books cannot account for.
     */
    public const AUTO_CLASSES = ['crash', 'blocked_action', 'broken_link', 'long_list', 'payment'];

    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('feedback_reports');
        $this->setDisplayField('title');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');

        $this->hasMany('FeedbackReportOccurrences', [
            'className' => 'Feedback.FeedbackReportOccurrences',
            'foreignKey' => 'report_id',
            'dependent' => true,
        ]);
        $this->hasMany('FeedbackReportEvents', [
            'className' => 'Feedback.FeedbackReportEvents',
            'foreignKey' => 'report_id',
            'dependent' => true,
        ]);
        $this->hasMany('FeedbackScreenshots', [
            'className' => 'Feedback.FeedbackScreenshots',
            'foreignKey' => 'report_id',
            'dependent' => true,
        ]);
        $this->belongsTo('DuplicateOf', [
            'className' => 'Feedback.FeedbackReports',
            'foreignKey' => 'duplicate_of_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('title')
            ->maxLength('title', 200)
            ->notEmptyString('title', __d('feedback', 'Give the report a short title.'))

            ->inList('kind', self::KINDS)
            ->inList('status', self::STATUSES)

            // Long enough that "it is broken" does not pass, short enough not to be a wall. The
            // form's own advice does the real work; this is only the floor.
            ->scalar('summary')
            ->minLength('summary', 20, __d(
                'feedback',
                'Please add a little more detail — a sentence or two about what happened.',
            ))
            ->notEmptyString('summary', __d('feedback', 'Describe what happened or what you need.'));

        $validator
            ->allowEmptyString('expected')
            ->allowEmptyString('steps')
            ->allowEmptyString('current_text')
            ->allowEmptyString('suggested_text')
            ->allowEmptyString('benefit')
            ->allowEmptyString('public_title')
            ->allowEmptyString('priority')
            ->allowEmptyString('decline_reason');

        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        // A report cannot be its own duplicate, which is easy to do from a bulk-triage checkbox.
        $rules->add(
            fn($entity): bool => $entity->duplicate_of_id === null
                || (int)$entity->duplicate_of_id !== (int)$entity->id,
            'notSelfDuplicate',
            ['errorField' => 'duplicate_of_id', 'message' => 'A report cannot duplicate itself.'],
        );

        return $rules;
    }

    /** Reports one person filed, newest first. */
    public function findMine(SelectQuery $query, string $userId): SelectQuery
    {
        return $query->where(['FeedbackReports.user_id' => $userId])
            ->orderBy(['FeedbackReports.created' => 'DESC']);
    }

    /**
     * The shared board: everything not withheld, open work first.
     *
     * Open-first rather than newest-first because the board's job is to answer "is this already
     * known", and a fortnight-old bug still being worked on is a better answer than yesterday's
     * suggestion.
     */
    public function findBoard(SelectQuery $query): SelectQuery
    {
        // newExpr()->case(), not func()->case() — the latter is not the CakePHP 5 API and fails at
        // runtime rather than at lint.
        $closed = $query->expr()
            ->case()
            ->when(['FeedbackReports.status IN' => self::CLOSED_STATUSES])
            ->then(1)
            ->else(0);

        return $query
            ->select($query->getRepository())
            ->select(['is_closed' => $closed])
            ->where(['FeedbackReports.is_public' => true])
            // Sorted by the expression itself. An alias cannot be used as an array key in orderBy
            // without becoming a quoted identifier, which is a different bug in the same place.
            ->orderByAsc($closed)
            ->orderByDesc('FeedbackReports.modified');
    }
}
