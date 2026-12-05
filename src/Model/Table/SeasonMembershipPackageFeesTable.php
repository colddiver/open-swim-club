<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SeasonMembershipPackageFees Model
 *
 * @property \App\Model\Table\SeasonMembershipPackagesTable&\Cake\ORM\Association\BelongsTo $SeasonMembershipPackages
 * @property \App\Model\Table\ClubFeeSchedulesTable&\Cake\ORM\Association\BelongsTo $ClubFeeSchedules
 * @method \App\Model\Entity\SeasonMembershipPackageFee newEmptyEntity()
 * @method \App\Model\Entity\SeasonMembershipPackageFee newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonMembershipPackageFee> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipPackageFee get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SeasonMembershipPackageFee findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipPackageFee patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonMembershipPackageFee> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipPackageFee|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipPackageFee saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipPackageFee>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipPackageFee>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipPackageFee>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipPackageFee> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipPackageFee>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipPackageFee>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipPackageFee>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipPackageFee> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class SeasonMembershipPackageFeesTable extends Table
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

        $this->setTable('season_membership_package_fees');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('SeasonMembershipPackages', [
            'foreignKey' => 'season_membership_package_id',
        ]);

        $this->belongsTo('ClubFeeSchedules', [
            'foreignKey' => 'club_fee_schedule_id',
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
            ->nonNegativeInteger('season_membership_package_id')
            ->requirePresence('season_membership_package_id', 'create')
            ->notEmptyString('season_membership_package_id');

        $validator
            ->nonNegativeInteger('club_fee_schedule_id')
            ->requirePresence('club_fee_schedule_id', 'create')
            ->notEmptyString('club_fee_schedule_id');

        $validator
            ->nonNegativeInteger('sort_order')
            ->allowEmptyString('sort_order');

        return $validator;
    }
}
