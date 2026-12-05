<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * PaymentTypes Model
 *
 * @property \App\Model\Table\PaymentsTable&\Cake\ORM\Association\HasMany $Payments
 * @method \App\Model\Entity\PaymentType newEmptyEntity()
 * @method \App\Model\Entity\PaymentType newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\PaymentType> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\PaymentType get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\PaymentType findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\PaymentType patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\PaymentType> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\PaymentType|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\PaymentType saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\PaymentType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PaymentType>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\PaymentType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PaymentType> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\PaymentType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PaymentType>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\PaymentType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PaymentType> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class PaymentTypesTable extends Table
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

        $this->setTable('payment_types');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['name'],
        ]);

        $this->hasMany('Payments', [
            'foreignKey' => 'payment_type_id',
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
            ->nonNegativeInteger('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->nonNegativeInteger('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }

    /**
     * Prevent deletion of built-in (system) payment types. Only additional
     * types created by admins (is_system_type = false) may be removed.
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->addDelete(
            fn($entity) => !$entity->get('is_system_type'),
            'notSystemType',
            ['errorField' => 'is_system_type', 'message' => __('Built-in payment types cannot be deleted.')]
        );

        return $rules;
    }

    /**
     * Resolve a payment type's id from its stable machine code (e.g. 'stripe',
     * 'etransfer', 'cash'). Cached per request. Returns null if unknown.
     */
    public function idForCode(string $code): ?int
    {
        static $cache = [];
        if (array_key_exists($code, $cache)) {
            return $cache[$code];
        }
        $row = $this->find()->select(['id'])->where(['code' => $code])->first();

        return $cache[$code] = $row?->id;
    }
}
