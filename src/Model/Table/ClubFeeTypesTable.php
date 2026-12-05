<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ClubFeeTypes Model
 *
 * @property \App\Model\Table\ClubFeeSchedulesTable&\Cake\ORM\Association\HasMany $ClubFeeSchedules
 * @method \App\Model\Entity\ClubFeeType newEmptyEntity()
 * @method \App\Model\Entity\ClubFeeType newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubFeeType> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubFeeType get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubFeeType findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubFeeType patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubFeeType> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubFeeType|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubFeeType saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubFeeType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubFeeType>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubFeeType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubFeeType> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubFeeType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubFeeType>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubFeeType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubFeeType> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubFeeTypesTable extends Table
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

        $this->setTable('club_fee_types');
        $this->setDisplayField('code');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['description'],
        ]);

        $this->hasMany('ClubFeeSchedules', [
            'foreignKey' => 'club_fee_type_id',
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
            ->scalar('code')
            ->maxLength('code', 50)
            ->requirePresence('code', 'create')
            ->notEmptyString('code');

        $validator
            ->inList('applies_to', ['club', 'coach', 'swimmer'])
            ->requirePresence('applies_to', 'create')
            ->notEmptyString('applies_to');

        $validator
            ->boolean('is_governing_body_fee')
            ->allowEmptyString('is_governing_body_fee');

        return $validator;
    }
}
