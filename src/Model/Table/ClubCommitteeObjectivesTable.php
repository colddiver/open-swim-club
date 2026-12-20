<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Rule\Given;
use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * CommitteeObjectives Model
 *
 * @property \App\Model\Table\ClubCommitteesTable&\Cake\ORM\Association\BelongsTo $ClubCommittees
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @property \App\Model\Table\ClubEventsTable&\Cake\ORM\Association\HasMany $ClubEvents
 * @method \App\Model\Entity\ClubCommitteeObjective newEmptyEntity()
 * @method \App\Model\Entity\ClubCommitteeObjective newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubCommitteeObjective> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubCommitteeObjective get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubCommitteeObjective findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubCommitteeObjective patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubCommitteeObjective> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubCommitteeObjective|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubCommitteeObjective saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCommitteeObjective>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCommitteeObjective>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCommitteeObjective>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCommitteeObjective> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCommitteeObjective>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCommitteeObjective>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCommitteeObjective>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCommitteeObjective> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubCommitteeObjectivesTable extends Table
{
    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('club_committee_objectives');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'ContentTranslations',
            'fallbackLocale' => true,
            'fields' => ['title', 'description'],
        ]);

        $this->belongsTo('ClubCommittees', [
            'foreignKey' => 'club_committee_id',
            'joinType' => 'INNER',
        ]);

        $this->belongsTo('Seasons', [
            'foreignKey' => 'season_id',
            'joinType' => 'INNER',
        ]);

        // The column is club_committee_objective_id.
        $this->hasMany('ClubEvents', [
            'foreignKey' => 'club_committee_objective_id',
        ]);
    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): \Cake\Validation\Validator
    {
        $validator
            ->nonNegativeInteger('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->nonNegativeInteger('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->nonNegativeInteger('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }
    /**
     * Returns a rules checker object that will be used for validating
     * application integrity.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): \Cake\ORM\RulesChecker
    {
        $rules->add(new Given('club_committee_id'), [
            'errorField' => 'club_committee_id',
            'message' => __d('cake', 'This field is required'),
        ]);
        $rules->add(new Given('season_id'), [
            'errorField' => 'season_id',
            'message' => __d('cake', 'This field is required'),
        ]);
        $rules->add($rules->existsIn('club_committee_id', 'ClubCommittees'), ['errorField' => 'club_committee_id']);
        $rules->add($rules->existsIn('season_id', 'Seasons'), ['errorField' => 'season_id']);

        return $rules;
    }
}
