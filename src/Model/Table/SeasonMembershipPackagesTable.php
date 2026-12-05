<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MembershipPackages Model
 *
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @property \App\Model\Table\SeasonMembershipsTable&\Cake\ORM\Association\HasMany $SeasonMemberships
 * @property \App\Model\Table\SeasonMembershipPackageFeesTable&\Cake\ORM\Association\HasMany $SeasonMembershipPackageFees
 * @property \App\Model\Table\ClubFeeSchedulesTable&\Cake\ORM\Association\BelongsToMany $ClubFeeSchedules
 * @property \App\Model\Table\ClubPracticeGroupsTable&\Cake\ORM\Association\BelongsToMany $ClubPracticeGroups
 * @method \App\Model\Entity\SeasonMembershipPackage newEmptyEntity()
 * @method \App\Model\Entity\SeasonMembershipPackage newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonMembershipPackage> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipPackage get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SeasonMembershipPackage findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipPackage patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonMembershipPackage> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipPackage|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipPackage saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipPackage>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipPackage>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipPackage>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipPackage> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipPackage>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipPackage>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipPackage>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipPackage> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class SeasonMembershipPackagesTable extends Table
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

        $this->setTable('season_membership_packages');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'ContentTranslations',
            'fallbackLocale' => true,
            'fields' => ['name', 'description'],
        ]);

        $this->belongsTo('Seasons', [
            'foreignKey' => 'season_id',
            'joinType' => 'INNER',
        ]);

        $this->hasMany('SeasonMemberships', [
            'foreignKey'       => 'season_membership_package_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('SeasonMembershipPackageFees', [
            'foreignKey'       => 'season_membership_package_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->belongsToMany('ClubFeeSchedules', [
            'through'          => 'SeasonMembershipPackageFees',
            'foreignKey'       => 'season_membership_package_id',
            'targetForeignKey' => 'club_fee_schedule_id',
            'dependent'        => true,
        ]);

        $this->belongsToMany('ClubPracticeGroups', [
            'joinTable'        => 'season_membership_package_practice_groups',
            'foreignKey'       => 'season_membership_package_id',
            'targetForeignKey' => 'club_practice_group_id',
            'dependent'        => true,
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
            ->date('available_start_date')
            ->requirePresence('available_start_date', 'create')
            ->notEmptyDate('available_start_date');

        $validator
            ->date('available_end_date')
            ->requirePresence('available_end_date', 'create')
            ->notEmptyDate('available_end_date');

        // Validity is optional: null means the package covers the whole season,
        // which is what every package did before these columns existed.
        $validator
            ->date('validity_start_date')
            ->allowEmptyDate('validity_start_date');

        $validator
            ->date('validity_end_date')
            ->allowEmptyDate('validity_end_date')
            ->add('validity_end_date', 'afterValidityStart', [
                'rule' => function ($value, $context) {
                    $start = $context['data']['validity_start_date'] ?? null;
                    if (empty($start) || empty($value)) {
                        return true;
                    }

                    return (string)$value >= (string)$start;
                },
                'message' => __('The validity end date must not be before the start date.'),
            ]);

        $validator
            ->dateTime('expiry_date')
            ->allowEmptyDateTime('expiry_date');

        $validator
            ->decimal('fee')
            ->allowEmptyString('fee');

        $validator
            ->boolean('is_coach_package')
            ->allowEmptyString('is_coach_package');

        $validator
            ->boolean('is_for_new_swimmers')
            ->allowEmptyString('is_for_new_swimmers');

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

        return $rules;
    }
}
