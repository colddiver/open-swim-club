<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ClubFeeSchedules Model
 *
 * @property \App\Model\Table\ClubFeeTypesTable&\Cake\ORM\Association\BelongsTo $ClubFeeTypes
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @property \App\Model\Table\ClubGoverningBodyYearsTable&\Cake\ORM\Association\BelongsTo $ClubGoverningBodyYears
 * @property \App\Model\Table\SeasonMembershipPackageFeesTable&\Cake\ORM\Association\HasMany $SeasonMembershipPackageFees
 * @method \App\Model\Entity\ClubFeeSchedule newEmptyEntity()
 * @method \App\Model\Entity\ClubFeeSchedule newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubFeeSchedule> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubFeeSchedule get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubFeeSchedule findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubFeeSchedule patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubFeeSchedule> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubFeeSchedule|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubFeeSchedule saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubFeeSchedule>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubFeeSchedule>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubFeeSchedule>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubFeeSchedule> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubFeeSchedule>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubFeeSchedule>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubFeeSchedule>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubFeeSchedule> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class ClubFeeSchedulesTable extends Table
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

        $this->setTable('club_fee_schedules');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('ClubFeeTypes', [
            'foreignKey' => 'club_fee_type_id',
        ]);

        $this->belongsTo('Seasons', [
            'foreignKey' => 'season_id',
        ]);

        $this->belongsTo('ClubGoverningBodyYears', [
            'foreignKey' => 'club_governing_body_year_id',
        ]);

        $this->hasMany('SeasonMembershipPackageFees', [
            'foreignKey'       => 'club_fee_schedule_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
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
            ->nonNegativeInteger('club_fee_type_id')
            ->requirePresence('club_fee_type_id', 'create')
            ->notEmptyString('club_fee_type_id');

        $validator
            // Not decimal(), which takes "12,50" for a number and leaves the database to refuse it.
            ->numeric('amount')
            ->greaterThanOrEqual('amount', 0)
            ->requirePresence('amount', 'create')
            ->notEmptyString('amount');

        $validator
            ->decimal('non_refundable_amount')
            ->allowEmptyString('non_refundable_amount');

        $validator
            ->nonNegativeInteger('season_id')
            ->allowEmptyString('season_id');

        $validator
            ->nonNegativeInteger('club_governing_body_year_id')
            ->allowEmptyString('club_governing_body_year_id');

        return $validator;
    }
}
