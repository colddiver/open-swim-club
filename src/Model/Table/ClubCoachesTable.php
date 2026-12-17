<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Coaches Model
 *
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @property \App\Model\Table\ClubCoachRolesTable&\Cake\ORM\Association\BelongsTo $ClubCoachRoles
 * @property \App\Model\Table\SeasonPracticesTable&\Cake\ORM\Association\BelongsToMany $SeasonPractices
 * @method \App\Model\Entity\ClubCoach newEmptyEntity()
 * @method \App\Model\Entity\ClubCoach newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubCoach> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubCoach get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubCoach findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubCoach patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubCoach> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubCoach|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubCoach saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCoach>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCoach>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCoach>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCoach> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCoach>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCoach>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCoach>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCoach> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 * @mixin \App\Model\Behavior\EmailTriggerBehavior
 */
class ClubCoachesTable extends Table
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

        $this->setTable('club_coaches');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'ContentTranslations',
            'fallbackLocale'   => true,
            'fields'           => ['biography'],
        ]);
        $this->addBehavior('EmailTrigger', [
            'createdEvent' => 'club_coach.assigned',
            'updatedEvent' => null, // don't notify on edits / wizard re-saves
        ]);

        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
            'joinType' => 'INNER',
        ]);

        $this->belongsTo('Seasons', [
            'foreignKey' => 'season_id',
            'joinType' => 'INNER',
        ]);

        $this->belongsTo('ClubCoachRoles', [
            'foreignKey' => 'club_coach_role_id',
            'joinType' => 'LEFT',
        ]);

        $this->belongsToMany('SeasonPractices', [
            'foreignKey' => 'club_coach_id',
            'targetForeignKey' => 'season_practice_id',
            'joinTable' => 'club_coaches_season_practices',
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
            ->scalar('user_id')
            ->requirePresence('user_id', 'create')
            ->notEmptyString('user_id');

        $validator
            ->nonNegativeInteger('season_id')
            ->requirePresence('season_id', 'create')
            ->notEmptyString('season_id');

        $validator
            ->numeric('fee')
            ->greaterThanOrEqual('fee', 0)
            ->requirePresence('fee', 'create')
            ->notEmptyString('fee');

        $validator
            ->boolean('is_swimmer_registration_paid')
            ->allowEmptyString('is_swimmer_registration_paid');

        $validator
            ->boolean('is_coach_registration_paid')
            ->allowEmptyString('is_coach_registration_paid');

        $validator
            ->boolean('is_place_pass_provided')
            ->allowEmptyString('is_place_pass_provided');

        $validator
            ->boolean('is_club_membership_waived')
            ->allowEmptyString('is_club_membership_waived');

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
        $rules->add($rules->existsIn('user_id', 'Users'), ['errorField' => 'user_id']);
        $rules->add($rules->existsIn('season_id', 'Seasons'), ['errorField' => 'season_id']);

        $rules->add($rules->isUnique(['user_id', 'season_id'], __('This person already coaches this season.')), [
            'errorField' => 'user_id',
        ]);

        return $rules;
    }

    protected function onceOnlyField(string $message): string
    {
        return 'user_id';
    }
}
