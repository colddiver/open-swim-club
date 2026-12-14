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
use Cake\Validation\Validator;
use DateTimeImmutable;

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
     * Where seasons overlap, the date places a payment in the earliest-created of them. The date
     * is the club's, not UTC's: see seasonAt().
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
        $byDate = $this->seasonAt($query, 'p.created');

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
     * Which season an instant falls in, as a CASE over every season -- or null when there are none.
     *
     * A season's dates are the club's days, and an instant column is stored in UTC. Comparing
     * DATE() of the column with the season's dates therefore put a payment taken at 23:30 on a
     * season's last evening -- already the next morning in UTC -- into the next season. So each
     * season's first and last days are turned into the instants they begin and end at in the
     * club's timezone, and the column is compared with those, bound as UTC.
     *
     * The seasons are tried in id order, so where two overlap the earlier-created one wins, as
     * MIN() over a join to them used to decide.
     */
    private function seasonAt(SelectQuery $query, string $instantColumn): ?CaseStatementExpression
    {
        $locator  = TableRegistry::getTableLocator();
        $timezone = $locator->get('SiteSettings')->timezone();
        $seasons  = $locator->get('Seasons')->unhydratedFind()
            ->select(['Seasons.id', 'Seasons.start_date', 'Seasons.end_date'])
            ->orderBy(['Seasons.id' => 'ASC'])
            ->all();

        $case = null;
        foreach ($seasons as $season) {
            $from  = new DateTimeImmutable($season['start_date']->format('Y-m-d'), $timezone);
            $until = new DateTimeImmutable($season['end_date']->format('Y-m-d') . ' +1 day', $timezone);

            $case ??= $query->expr()->case();
            $case->when(
                [$instantColumn . ' >=' => $from, $instantColumn . ' <' => $until],
                [$instantColumn => 'datetimeutc'],
            )->then((int)$season['id'], 'integer');
        }

        return $case;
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
        $unlinked = 0.0;  // refunds that predate refunded_payment_id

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
                    $unlinked += $amount;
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
            if ($entry['settled'] && $unlinked > 0) {
                $take     = min($unlinked, max(0, $entry['amount'] - $against));
                $against  = round($against + $take, 2);
                $unlinked = round($unlinked - $take, 2);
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
