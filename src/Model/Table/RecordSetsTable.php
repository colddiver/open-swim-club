<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * RecordSets Model
 *
 * @property \App\Model\Table\SwimRecordsTable&\Cake\ORM\Association\HasMany $SwimRecords
 * @method \App\Model\Entity\RecordSet newEmptyEntity()
 * @method \App\Model\Entity\RecordSet newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\RecordSet> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\RecordSet get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\RecordSet findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\RecordSet patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\RecordSet> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\RecordSet|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\RecordSet saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\RecordSet>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\RecordSet>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\RecordSet>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\RecordSet> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\RecordSet>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\RecordSet>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\RecordSet>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\RecordSet> deleteManyOrFail(iterable $entities, array $options = [])
 */
class RecordSetsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('swim_record_sets');
        $this->setDisplayField('region_name');
        $this->setPrimaryKey('id');

        $this->hasMany('SwimRecords', [
            'foreignKey' => 'record_set_id',
            'dependent'  => true,
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->scalar('service_identifier')->maxLength('service_identifier', 20)->notEmptyString('service_identifier');
        $validator->scalar('region_id')->maxLength('region_id', 5)->notEmptyString('region_id');
        $validator->scalar('region_name')->maxLength('region_name', 100)->notEmptyString('region_name');
        $validator->scalar('gender')->maxLength('gender', 1)->notEmptyString('gender');
        $validator->allowEmptyString('country');
        $validator->allowEmptyString('province');
        $validator->allowEmptyString('record_category');
        $validator->allowEmptyDateTime('last_fetched');
        return $validator;
    }
}
