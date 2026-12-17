<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Payments Model
 *
 * @property \App\Model\Table\PaymentTypesTable&\Cake\ORM\Association\BelongsTo $PaymentTypes
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @property \App\Model\Table\PaymentRefundReasonsTable&\Cake\ORM\Association\BelongsTo $PaymentRefundReasons
 * @property \App\Model\Table\PaymentItemsTable&\Cake\ORM\Association\HasMany $PaymentItems
 * @method \App\Model\Entity\Payment newEmptyEntity()
 * @method \App\Model\Entity\Payment newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\Payment> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\Payment get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Payment findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\Payment patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\Payment> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\Payment|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Payment saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\Payment>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Payment>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Payment>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Payment> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Payment>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Payment>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Payment>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Payment> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class PaymentsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('payments');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('PaymentTypes', [
            'foreignKey' => 'payment_type_id',
        ]);

        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
        ]);

        // Only an outbound refund carries one, hence nullable.
        $this->belongsTo('PaymentRefundReasons', [
            'foreignKey' => 'payment_refund_reason_id',
        ]);

        $this->hasMany('PaymentItems', [
            'foreignKey' => 'payment_id',
            'dependent'  => false,
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        /*
         * A payment may legitimately belong to nobody with an account.
         *
         * A guest swimmer registers for a meet without ever creating one, and the club still takes
         * their money and sometimes gives it back. The column has always allowed null and there are
         * such rows in the ledger; only this rule disagreed, so refunding a guest failed on
         * validation and the money went unrecorded while the cancellation went through -- the worst
         * of both, and silent until the refund path started logging.
         */
        $validator
            ->scalar('user_id')
            ->allowEmptyString('user_id');

        $validator
            ->decimal('amount')
            ->requirePresence('amount', 'create')
            ->notEmptyString('amount');

        $validator
            ->decimal('fee')
            ->allowEmptyString('fee');

        $validator
            ->scalar('provider')
            ->maxLength('provider', 50)
            ->allowEmptyString('provider');

        $validator
            ->scalar('provider_transaction_id')
            ->maxLength('provider_transaction_id', 255)
            ->allowEmptyString('provider_transaction_id');

        $validator
            ->scalar('direction')
            ->inList('direction', ['inbound', 'outbound'])
            ->notEmptyString('direction');

        $validator
            ->scalar('status')
            ->inList('status', ['pending', 'succeeded', 'failed', 'refunded'])
            ->allowEmptyString('status');

        $validator
            ->scalar('notes')
            ->allowEmptyString('notes');

        $validator
            ->scalar('provider_transfer_id')
            ->allowEmptyString('provider_transfer_id');

        $validator
            ->scalar('provider_payout_account_id')
            ->allowEmptyString('provider_payout_account_id');

        return $validator;
    }

    public function findInbound(SelectQuery $query): SelectQuery
    {
        return $query->where(['Payments.direction' => 'inbound']);
    }

    public function findOutbound(SelectQuery $query): SelectQuery
    {
        return $query->where(['Payments.direction' => 'outbound']);
    }

    /**
     * Money received by card, found by either id the processor has for it: the intent's or the
     * charge's. A row may hold the one, the other or both, depending on when and how it was written.
     *
     * @param string|null ...$ids In any order; those that are missing are left out.
     */
    public function findByProcessorId(SelectQuery $query, ?string ...$ids): SelectQuery
    {
        $ids = array_values(array_filter($ids, fn(?string $id): bool => (string)$id !== ''));
        if ($ids === []) {
            return $query->where(['1 = 0']);
        }

        return $query
            ->where([
                'Payments.direction' => 'inbound',
                'OR' => [
                    'Payments.provider_transaction_id IN' => $ids,
                    'Payments.provider_payment_intent_id IN' => $ids,
                ],
            ])
            ->orderBy(['Payments.created' => 'DESC']);
    }
}
