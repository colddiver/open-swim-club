<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ClubGoverningBodyYears Model
 *
 * @property \App\Model\Table\ClubGoverningBodiesTable&\Cake\ORM\Association\BelongsTo $ClubGoverningBodies
 * @property \App\Model\Table\ClubFeeSchedulesTable&\Cake\ORM\Association\HasMany $ClubFeeSchedules
 * @property \App\Model\Table\ClubGoverningBodyRegistrationsTable&\Cake\ORM\Association\HasMany $ClubGoverningBodyRegistrations
 * @method \App\Model\Entity\ClubGoverningBodyYear newEmptyEntity()
 * @method \App\Model\Entity\ClubGoverningBodyYear newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubGoverningBodyYear> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubGoverningBodyYear get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubGoverningBodyYear findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubGoverningBodyYear patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubGoverningBodyYear> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubGoverningBodyYear|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubGoverningBodyYear saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubGoverningBodyYear>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubGoverningBodyYear>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubGoverningBodyYear>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubGoverningBodyYear> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubGoverningBodyYear>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubGoverningBodyYear>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubGoverningBodyYear>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubGoverningBodyYear> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class ClubGoverningBodyYearsTable extends Table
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

        $this->setTable('club_governing_body_years');
        $this->setDisplayField('year_label');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('ClubGoverningBodies', [
            'foreignKey' => 'club_governing_body_id',
        ]);

        $this->hasMany('ClubFeeSchedules', [
            'foreignKey' => 'club_governing_body_year_id',
        ]);

        $this->hasMany('ClubGoverningBodyRegistrations', [
            'foreignKey' => 'club_governing_body_year_id',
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
            ->nonNegativeInteger('club_governing_body_id')
            ->requirePresence('club_governing_body_id', 'create')
            ->notEmptyString('club_governing_body_id');

        $validator
            ->scalar('year_label')
            ->requirePresence('year_label', 'create')
            ->notEmptyString('year_label');

        $validator
            ->date('start_date')
            ->requirePresence('start_date', 'create')
            ->notEmptyDate('start_date');

        $validator
            ->date('end_date')
            ->requirePresence('end_date', 'create')
            ->notEmptyDate('end_date');

        return $validator;
    }
}
