<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * CommitteeMembers Model
 *
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @property \App\Model\Table\ClubCommitteesTable&\Cake\ORM\Association\BelongsTo $ClubCommittees
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @method \App\Model\Entity\ClubCommitteeMember newEmptyEntity()
 * @method \App\Model\Entity\ClubCommitteeMember newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubCommitteeMember> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubCommitteeMember get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubCommitteeMember findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubCommitteeMember patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubCommitteeMember> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubCommitteeMember|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubCommitteeMember saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCommitteeMember>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCommitteeMember>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCommitteeMember>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCommitteeMember> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCommitteeMember>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCommitteeMember>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCommitteeMember>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCommitteeMember> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class ClubCommitteeMembersTable extends Table
{
    use OnceOnlyTrait;

    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('club_committee_members');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');


        $this->belongsTo('Seasons', [
            'foreignKey' => 'season_id',
            'joinType' => 'INNER',
        ]);

        $this->belongsTo('ClubCommittees', [
            'foreignKey' => 'club_committee_id',
            'joinType' => 'INNER',
        ]);

        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
            'joinType' => 'INNER',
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
            ->nonNegativeInteger('season_id')
            ->requirePresence('season_id', 'create')
            ->notEmptyString('season_id');

        $validator
            ->nonNegativeInteger('club_committee_id')
            ->requirePresence('club_committee_id', 'create')
            ->notEmptyString('club_committee_id');

        $validator
            ->scalar('user_id')
            ->requirePresence('user_id', 'create')
            ->notEmptyString('user_id');

        $validator
            ->boolean('is_chair')
            ->allowEmptyString('is_chair');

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
        $rules->add($rules->existsIn('season_id', 'Seasons'), ['errorField' => 'season_id']);
        $rules->add($rules->existsIn('club_committee_id', 'ClubCommittees'), ['errorField' => 'club_committee_id']);
        $rules->add($rules->existsIn('user_id', 'Users'), ['errorField' => 'user_id']);

        $rules->add(
            $rules->isUnique(
                ['user_id', 'season_id', 'club_committee_id'],
                __('This person is already on that committee this season.'),
            ),
            ['errorField' => 'user_id'],
        );

        return $rules;
    }

    protected function onceOnlyField(string $message): string
    {
        return 'user_id';
    }
}
