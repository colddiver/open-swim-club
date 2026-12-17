<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ClubExecutives Model
 *
 * @property \App\Model\Table\ClubExecutiveRolesTable&\Cake\ORM\Association\BelongsTo $ClubExecutiveRoles
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @method \App\Model\Entity\ClubExecutive newEmptyEntity()
 * @method \App\Model\Entity\ClubExecutive newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubExecutive> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubExecutive get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubExecutive findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubExecutive patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubExecutive> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubExecutive|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubExecutive saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExecutive>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExecutive>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExecutive>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExecutive> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExecutive>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExecutive>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExecutive>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExecutive> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \App\Model\Behavior\EmailTriggerBehavior
 */
class ClubExecutivesTable extends Table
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

        $this->setTable('club_executives');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('EmailTrigger', [
            'createdEvent' => 'club_executive.assigned',
            'updatedEvent' => null, // don't notify on role edits / wizard re-saves
        ]);

        $this->belongsTo('ClubExecutiveRoles', [
            'foreignKey' => 'club_executive_role_id',
            'joinType' => 'INNER',
        ]);

        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
            'joinType' => 'INNER',
        ]);

        $this->belongsTo('Seasons', [
            'foreignKey' => 'season_id',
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
            ->nonNegativeInteger('club_executive_role_id')
            ->requirePresence('club_executive_role_id', 'create')
            ->notEmptyString('club_executive_role_id');

        $validator
            ->scalar('user_id')
            ->requirePresence('user_id', 'create')
            ->notEmptyString('user_id');

        $validator
            ->nonNegativeInteger('season_id')
            ->requirePresence('season_id', 'create')
            ->notEmptyString('season_id');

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
        $rules->add($rules->existsIn('club_executive_role_id', 'ClubExecutiveRoles'), ['errorField' => 'club_executive_role_id']);
        $rules->add($rules->existsIn('user_id', 'Users'), ['errorField' => 'user_id']);
        $rules->add($rules->existsIn('season_id', 'Seasons'), ['errorField' => 'season_id']);

        $rules->add(
            $rules->isUnique(
                ['user_id', 'season_id', 'club_executive_role_id'],
                __('This person already holds that role this season.'),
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
