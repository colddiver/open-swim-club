<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetFees Model
 *
 * @property \App\Model\Table\MeetsTable&\Cake\ORM\Association\BelongsTo $Meets
 * @method \App\Model\Entity\MeetFee newEmptyEntity()
 * @method \App\Model\Entity\MeetFee newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetFee> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetFee get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetFee findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetFee patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetFee> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetFee|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetFee saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetFee>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetFee>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetFee>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetFee> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetFee>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetFee>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetFee>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetFee> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class MeetFeesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_fees');
        $this->setDisplayField('fee_type');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('Meets', [
            'foreignKey' => 'meet_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('meet_id')
            ->requirePresence('meet_id', 'create')
            ->notEmptyString('meet_id');

        $validator
            ->scalar('fee_type')
            ->requirePresence('fee_type', 'create')
            ->notEmptyString('fee_type');

        $validator
            ->numeric('amount')
            ->requirePresence('amount', 'create')
            ->notEmptyString('amount');

        $validator
            ->scalar('label')
            ->maxLength('label', 200)
            ->allowEmptyString('label');

        return $validator;
    }
}
