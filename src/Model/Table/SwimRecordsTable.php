<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SwimRecords Model
 *
 * @property \App\Model\Table\RecordSetsTable&\Cake\ORM\Association\BelongsTo $RecordSets
 * @method \App\Model\Entity\SwimRecord newEmptyEntity()
 * @method \App\Model\Entity\SwimRecord newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimRecord> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SwimRecord get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SwimRecord findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SwimRecord patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimRecord> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SwimRecord|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SwimRecord saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SwimRecord>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimRecord>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimRecord>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimRecord> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimRecord>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimRecord>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimRecord>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimRecord> deleteManyOrFail(iterable $entities, array $options = [])
 */
class SwimRecordsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('swim_records');
        $this->setDisplayField('holder_name');
        $this->setPrimaryKey('id');

        $this->belongsTo('RecordSets', [
            'foreignKey' => 'record_set_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->nonNegativeInteger('record_set_id');
        $validator->nonNegativeInteger('min_age');
        $validator->allowEmptyString('max_age');
        $validator->nonNegativeInteger('distance');
        $validator->scalar('stroke')->maxLength('stroke', 30)->notEmptyString('stroke');
        $validator->scalar('course')->maxLength('course', 5)->notEmptyString('course');
        $validator->scalar('holder_name')->maxLength('holder_name', 150)->notEmptyString('holder_name');
        $validator->allowEmptyString('holder_club');
        $validator->allowEmptyString('holder_external_id');
        $validator->allowEmptyString('meet_name');
        $validator->nonNegativeInteger('time');
        $validator->allowEmptyDate('record_date');
        $validator->allowEmptyString('record_year');
        return $validator;
    }
}
