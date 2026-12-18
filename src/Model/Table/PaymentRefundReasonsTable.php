<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * PaymentRefundReasons Model
 *
 * The club's own list of why a refund was issued. See the
 * AddPaymentRefundReasons migration for why this exists alongside Stripe's
 * fixed three.
 *
 * @property \App\Model\Table\PaymentsTable&\Cake\ORM\Association\HasMany $Payments
 * @method \App\Model\Entity\PaymentRefundReason newEmptyEntity()
 * @method \App\Model\Entity\PaymentRefundReason newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\PaymentRefundReason> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\PaymentRefundReason get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\PaymentRefundReason findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\PaymentRefundReason patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\PaymentRefundReason> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\PaymentRefundReason|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\PaymentRefundReason saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\PaymentRefundReason>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PaymentRefundReason>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\PaymentRefundReason>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PaymentRefundReason> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\PaymentRefundReason>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PaymentRefundReason>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\PaymentRefundReason>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PaymentRefundReason> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class PaymentRefundReasonsTable extends Table
{
    /**
     * The reason strings the payment provider's API accepts. Stripe's three
     * today; the column that stores them is provider_reason, so a different
     * processor changes this list and nothing else.
     */
    public const PROVIDER_REASONS = ['duplicate', 'fraudulent', 'requested_by_customer'];

    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('payment_refund_reasons');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            'fields'           => ['name'],
        ]);

        $this->hasMany('Payments', [
            'foreignKey' => 'payment_refund_reason_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('code')
            ->maxLength('code', 50)
            ->requirePresence('code', 'create')
            ->notEmptyString('code')
            ->add('code', 'unique', [
                'rule'    => 'validateUnique',
                'provider' => 'table',
                'message' => __('Another reason already uses this code.'),
            ]);

        $validator
            ->scalar('name')
            ->maxLength('name', 100)
            ->requirePresence('name', 'create')
            ->notEmptyString('name');

        // Empty is allowed and means "send no reason to Stripe", which the API
        // treats as unspecified rather than rejecting the refund.
        $validator
            ->scalar('provider_reason')
            ->inList('provider_reason', self::PROVIDER_REASONS, __('Stripe accepts only duplicate, fraudulent or requested_by_customer.'))
            ->allowEmptyString('provider_reason');

        $validator
            ->nonNegativeInteger('sort_order')
            ->allowEmptyString('sort_order');

        return $validator;
    }

    /**
     * A reason other code looks up by code must keep existing, and one already
     * written onto a refund must keep its meaning -- deleting it would leave
     * those rows pointing at nothing.
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->addDelete(
            fn($entity) => !$entity->get('is_system_type'),
            'notSystemType',
            ['errorField' => 'is_system_type', 'message' => __('Built-in refund reasons cannot be deleted.')]
        );

        $rules->addDelete(
            fn($entity) => !$this->Payments->find()->where(['Payments.payment_refund_reason_id' => $entity->id])->first(),
            'notInUse',
            ['errorField' => 'code', 'message' => __('This reason has been used on a refund, so it cannot be deleted. Deactivate it instead.')]
        );

        return $rules;
    }

    /** Reasons offered in the pickers, in the club's chosen order. */
    public function findActive(SelectQuery $query): SelectQuery
    {
        return $query
            ->where(['PaymentRefundReasons.is_active' => true])
            ->orderBy(['PaymentRefundReasons.sort_order' => 'ASC', 'PaymentRefundReasons.id' => 'ASC']);
    }

    /**
     * Reasons for a select, as [id => translated name]. Any reason already on
     * the refund being edited is included even when deactivated, so an existing
     * choice never silently changes.
     */
    public function listForPicker(?int $keepId = null): array
    {
        $query = $this->find('translations')
            ->orderBy(['PaymentRefundReasons.sort_order' => 'ASC', 'PaymentRefundReasons.id' => 'ASC']);
        $query->where($keepId !== null
            ? ['OR' => ['PaymentRefundReasons.is_active' => true, 'PaymentRefundReasons.id' => $keepId]]
            : ['PaymentRefundReasons.is_active' => true]);

        return $query->all()->combine('id', fn($r) => $r->name ?? $r->code)->toArray();
    }

    /** The reason a form chose, when it is one; null when none was. */
    public function chosen(mixed $submitted): ?int
    {
        $id = (int)$submitted;

        // Qualified, as below.
        return $id > 0 && $this->exists(['PaymentRefundReasons.id' => $id]) ? $id : null;
    }

    /**
     * Ids found by idForCode(), on the table and not in a function's `static`: a static outlived the
     * request in a test run, and a reason one test lacked stayed missing for every test after it.
     *
     * @var array<string, int|null>
     */
    private array $idsByCode = [];

    /** Resolve a reason's id from its stable code. Cached for as long as the table is, which is a request. */
    public function idForCode(string $code): ?int
    {
        if (array_key_exists($code, $this->idsByCode)) {
            return $this->idsByCode[$code];
        }
        // Qualified throughout: the Translate behaviour joins content_translations,
        // which carries its own `id`, and an unqualified one is ambiguous in SQL.
        $row = $this->find()
            ->select(['PaymentRefundReasons.id'])
            ->where(['PaymentRefundReasons.code' => $code])
            ->first();

        return $this->idsByCode[$code] = $row?->id;
    }
}
