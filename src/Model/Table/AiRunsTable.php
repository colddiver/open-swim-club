<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * AiRuns Model: one row per call to an AI model, written by App\Service\Ai\AiClient.
 *
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @method \App\Model\Entity\AiRun newEmptyEntity()
 * @method \App\Model\Entity\AiRun newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\AiRun> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\AiRun get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\AiRun findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\AiRun patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\AiRun> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\AiRun|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\AiRun saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \Cake\Datasource\ResultSetInterface<\App\Model\Entity\AiRun>|false saveMany(iterable $entities, array $options = [])
 * @method \Cake\Datasource\ResultSetInterface<\App\Model\Entity\AiRun> saveManyOrFail(iterable $entities, array $options = [])
 * @method \Cake\Datasource\ResultSetInterface<\App\Model\Entity\AiRun>|false deleteMany(iterable $entities, array $options = [])
 * @method \Cake\Datasource\ResultSetInterface<\App\Model\Entity\AiRun> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class AiRunsTable extends Table
{
    public const OUTCOME_OK = 'ok';
    public const OUTCOME_ERROR = 'error';
    public const OUTCOME_REFUSED = 'refused';
    public const OUTCOME_OFF = 'off';

    /**
     * Outcome names, in the reader's language.
     *
     * @return array<string, string>
     */
    public static function outcomeOptions(): array
    {
        return [
            self::OUTCOME_OK => __('Done'),
            self::OUTCOME_ERROR => __('Error'),
            self::OUTCOME_REFUSED => __('Refused'),
            self::OUTCOME_OFF => __('Off'),
        ];
    }

    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('ai_runs');
        $this->setDisplayField('task');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);
        $this->belongsTo('Users', ['foreignKey' => 'user_id', 'joinType' => 'LEFT']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->scalar('task')->maxLength('task', 64)->requirePresence('task', 'create')->notEmptyString('task')
            ->scalar('category')->maxLength('category', 32)->requirePresence('category', 'create')
            ->inList('outcome', [self::OUTCOME_OK, self::OUTCOME_ERROR, self::OUTCOME_REFUSED, self::OUTCOME_OFF]);
    }

    /**
     * Calls and tokens by category, for the run log's summary.
     *
     * @param \Cake\ORM\Query\SelectQuery<\App\Model\Entity\AiRun> $query
     * @return \Cake\ORM\Query\SelectQuery<\App\Model\Entity\AiRun>
     */
    public function findTotals(SelectQuery $query): SelectQuery
    {
        return $query
            ->select([
                'category',
                'calls' => $query->func()->count('*'),
                'input' => $query->func()->sum('input_tokens'),
                'output' => $query->func()->sum('output_tokens'),
            ])
            ->groupBy(['category'])
            ->orderBy(['category' => 'ASC']);
    }
}
