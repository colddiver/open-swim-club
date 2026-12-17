<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Database\Expression\CaseStatementExpression;
use Cake\Database\Expression\FunctionExpression;
use Cake\Database\Expression\QueryExpression;
use Cake\Database\Expression\UnaryExpression;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;

/**
 * PaymentItems Model
 *
 * @property \App\Model\Table\PaymentsTable&\Cake\ORM\Association\BelongsTo $Payments
 * @method \App\Model\Entity\PaymentItem newEmptyEntity()
 * @method \App\Model\Entity\PaymentItem newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\PaymentItem> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\PaymentItem get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\PaymentItem findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\PaymentItem patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\PaymentItem> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\PaymentItem|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\PaymentItem saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\PaymentItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PaymentItem>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\PaymentItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PaymentItem> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\PaymentItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PaymentItem>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\PaymentItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PaymentItem> deleteManyOrFail(iterable $entities, array $options = [])
 * @method \Cake\ORM\Query\SelectQuery findItemTotals(\Cake\ORM\Query\SelectQuery $query)
 * @method \Cake\ORM\Query\SelectQuery findPaymentSeasons(\Cake\ORM\Query\SelectQuery $query)
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class PaymentItemsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('payment_items');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Payments', ['foreignKey' => 'payment_id']);
    }

    /**
     * The store's three shapes of purchase: an order, a group order, and a variant bought loose
     * alongside a meet registration.
     */
    public const STORE_MODELS = ['StoreOrders', 'StoreGroupOrders', 'StoreProductVariants'];

    /**
     * The models whose money is the club's revenue from members: memberships and the store.
     *
     * Named rather than derived as "everything but", because an outbound payment is not always a
     * refund -- paying a coach is one too, and its items are the practices it paid for.
     */
    public const MEMBER_REVENUE_MODELS = ['SeasonMemberships', ...self::STORE_MODELS];

    /**
     * Each payment's total over all its items, `payment_id` and `item_total`, to join as a
     * derived table.
     *
     * One charge can cover a membership and a team jacket, so a payment's processing fee is shared
     * out by each item's part of this total -- see feeShare().
     */
    public function findItemTotals(SelectQuery $query): SelectQuery
    {
        return $query
            ->select([
                'payment_id' => 'PaymentItems.payment_id',
                'item_total' => $query->func()->sum('PaymentItems.amount'),
            ])
            ->groupBy(['PaymentItems.payment_id']);
    }

    /**
     * The season each payment belongs to, `payment_id` and `season_id`, resolved once for the
     * whole payment rather than per item, to join as a derived table.
     *
     * A payment is a single transaction and belongs to one season, but its items do not all know
     * that. A membership names its season and a store order names the season the checkout stamped
     * on it; a store *variant* is a catalogue row with no season at all. Attributing item by item
     * therefore dropped every variant line on the floor -- so a swimmer's meet merchandise
     * contributed its share of the Stripe fee to nothing.
     *
     * Precedence, not proximity: any item that names a season outright decides the payment, and
     * only when none of them does is the payment placed by the date it was taken. That order
     * matters, because a membership for the coming season is routinely paid during the previous
     * one -- letting the date win would file next year's registration fees under this year.
     * Where seasons overlap, the date places a payment in the one that started last, as everywhere else.
     * The date is the club's, not UTC's: see SeasonsTable::caseCovering().
     *
     * A payment falling in a gap between seasons and naming none belongs to no season, and is
     * counted in none.
     */
    public function findPaymentSeasons(SelectQuery $query): SelectQuery
    {
        $named = $query->func()->min($query->func()->coalesce([
            'sm.season_id' => 'identifier',
            'so.season_id' => 'identifier',
            'sgo.season_id' => 'identifier',
        ]));
        /** @var \App\Model\Table\SeasonsTable $seasons */
        $seasons = TableRegistry::getTableLocator()->get('Seasons');
        $byDate = $seasons->caseCovering($query, 'p.created', isInstant: true);

        return $query
            ->select([
                'payment_id' => 'PaymentItems.payment_id',
                'season_id' => $byDate === null
                    ? $named
                    : $query->func()->coalesce([$named, $query->func()->min($byDate)]),
            ])
            // A test meet's payment belongs to no season, so every season figure leaves it out.
            ->innerJoin(['p' => 'payments'], [
                'p.id' => $query->identifier('PaymentItems.payment_id'),
                'p.is_test' => false,
            ], ['p.is_test' => 'boolean'])
            ->leftJoin(['sm' => 'season_memberships'], [
                'PaymentItems.model' => 'SeasonMemberships',
                'sm.id' => $query->identifier('PaymentItems.foreign_key'),
            ])
            ->leftJoin(['so' => 'store_orders'], [
                'PaymentItems.model' => 'StoreOrders',
                'so.id' => $query->identifier('PaymentItems.foreign_key'),
            ])
            ->leftJoin(['sgo' => 'store_group_orders'], [
                'PaymentItems.model' => 'StoreGroupOrders',
                'sgo.id' => $query->identifier('PaymentItems.foreign_key'),
            ])
            ->groupBy(['PaymentItems.payment_id']);
    }

    /**
     * An item's amount signed by the direction of its payment: money in counts up, money handed
     * back counts down.
     *
     * @param string $payment Alias the payment is joined under.
     */
    public function signedAmount(SelectQuery $query, string $payment = 'p'): CaseStatementExpression
    {
        $amount = $query->identifier('PaymentItems.amount');

        return $query->expr()->case()
            ->when([$payment . '.direction' => 'outbound'])
            ->then(new UnaryExpression('-', $amount))
            ->else($amount);
    }

    /**
     * This item's share of its payment's processing fee: the fee, times the item's part of the
     * payment's item total.
     *
     * @param string $payment Alias the payment is joined under.
     * @param string $totals Alias findItemTotals() is joined under.
     */
    public function feeShare(SelectQuery $query, string $payment = 'p', string $totals = 't'): QueryExpression
    {
        $part = $query->expr()
            ->add([
                $query->identifier('PaymentItems.amount'),
                new FunctionExpression('NULLIF', [$totals . '.item_total' => 'identifier', 0], [1 => 'integer']),
            ])
            ->setConjunction('/');

        return $query->expr()
            ->add([$query->identifier($payment . '.fee'), $part])
            ->setConjunction('*');
    }

    /**
     * What each record has been paid, net of anything handed back, keyed by foreign key.
     *
     * Only payments that went through count; a record with none is absent rather than zero.
     *
     * @param list<string> $foreignKeys
     * @return array<string, float>
     */
    public function netPaidFor(string $model, array $foreignKeys): array
    {
        if ($foreignKeys === []) {
            return [];
        }

        $query = $this->unhydratedFind();

        return $query
            ->select([
                'foreign_key' => 'PaymentItems.foreign_key',
                'total' => $query->func()->sum($this->signedAmount($query, 'Payments')),
            ])
            ->innerJoinWith('Payments')
            ->where([
                'PaymentItems.model' => $model,
                'PaymentItems.foreign_key IN' => $foreignKeys,
                'Payments.status' => 'succeeded',
            ])
            ->groupBy('PaymentItems.foreign_key')
            ->all()
            ->combine('foreign_key', fn(array $row) => round((float)$row['total'], 2))
            ->toArray();
    }

    /**
     * Every payment recorded against one record, whatever kind of record it is.
     *
     * payment_items is polymorphic, so a membership, a store order and a meet
     * registration all reach their money the same way. This is the one query
     * behind the shared `admin/payment_ledger` element, so a screen showing what
     * something cost does not have to grow its own copy of it.
     *
     * @return array<int, \App\Model\Entity\PaymentItem>
     */
    public function forRecord(string $model, string $foreignKey): array
    {
        if ($foreignKey === '') {
            return [];
        }

        return $this->find()
            ->contain(['Payments' => ['PaymentTypes']])
            ->where([
                'PaymentItems.model'       => $model,
                'PaymentItems.foreign_key' => $foreignKey,
            ])
            ->orderBy(['Payments.created' => 'DESC'])
            ->all()
            ->filter(fn($i) => $i->payment !== null)
            ->toList();
    }

    /**
     * One record's money, read once: the full history of every payment and
     * refund, and how much of each payment can still be given back.
     *
     * Refunds are outbound rows pointing at the inbound payment they reverse.
     * Refunds recorded before that link existed point at nothing, so they are
     * applied to the oldest payments first: the allocation is arbitrary, but it
     * keeps the invariant that matters -- the refundable amounts add up to
     * amountPaid() and never to more than the club actually received.
     *
     * @return array{
     *     history: array<int, array{payment: \App\Model\Entity\Payment, amount: float, settled: bool}>,
     *     refundable: array<int, array{payment: \App\Model\Entity\Payment, amount: float, refunded: float, refundable: float}>
     * } Both newest first.
     */
    public function ledgerFor(string $model, string $foreignKey): array
    {
        $rows = $this->find()
            ->contain(['Payments' => ['PaymentTypes', 'PaymentRefundReasons']])
            ->where([
                'PaymentItems.model'       => $model,
                'PaymentItems.foreign_key' => $foreignKey,
            ])
            ->orderBy(['Payments.created' => 'ASC', 'PaymentItems.id' => 'ASC'])
            ->all()
            ->filter(fn($i) => $i->payment !== null)
            ->toList();

        // Amount comes off the payment_item, not the payment: one Stripe charge
        // can cover a membership and a store order, and only the membership's
        // share of it is refundable from here.
        $history  = [];
        $inbound  = [];
        $refunded = [];   // payment_id => refunded so far
        $unlinked = [];   // refunds that name no payment, by whose they can be
        // Many members pay into one group order: a refund to one of them is not out of another's payment.
        $whose = fn($payment) => $model === 'StoreGroupOrders' ? (string)$payment->user_id : '';

        foreach ($rows as $item) {
            $payment = $item->payment;
            $amount  = (float)$item->amount;
            $settled = $payment->status === 'succeeded';

            $history[] = ['payment' => $payment, 'amount' => round($amount, 2), 'settled' => $settled];

            if ($payment->direction === 'outbound') {
                if (!$settled) {
                    continue;
                }
                $target = $payment->refunded_payment_id;
                if ($target !== null) {
                    $refunded[$target] = ($refunded[$target] ?? 0) + $amount;
                } else {
                    $unlinked[$whose($payment)] = ($unlinked[$whose($payment)] ?? 0.0) + $amount;
                }
                continue;
            }
            // A pending or failed charge stays in the history but is not
            // refundable: nothing has settled to give back.
            $inbound[] = ['payment' => $payment, 'amount' => $amount, 'settled' => $settled];
        }

        $refundable = [];
        foreach ($inbound as $entry) {
            $payment = $entry['payment'];
            $against = round((float)($refunded[$payment->id] ?? 0), 2);

            // Oldest first, because $inbound is in ascending date order.
            $loose = $unlinked[$whose($payment)] ?? 0.0;
            if ($entry['settled'] && $loose > 0) {
                $take     = min($loose, max(0, $entry['amount'] - $against));
                $against  = round($against + $take, 2);
                $unlinked[$whose($payment)] = round($loose - $take, 2);
            }

            $refundable[] = [
                'payment'    => $payment,
                'amount'     => round($entry['amount'], 2),
                'refunded'   => $against,
                'refundable' => $entry['settled'] ? max(0.0, round($entry['amount'] - $against, 2)) : 0.0,
            ];
        }

        return [
            'history'    => array_reverse($history),
            'refundable' => array_reverse($refundable),
        ];
    }

    /**
     * Just the refundable side of ledgerFor(), for callers issuing a refund
     * rather than drawing the history.
     *
     * @return array<int, array{payment: \App\Model\Entity\Payment, amount: float, refunded: float, refundable: float}>
     */
    public function refundableFor(string $model, string $foreignKey): array
    {
        return $this->ledgerFor($model, $foreignKey)['refundable'];
    }
}
