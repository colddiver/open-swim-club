<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\I18n\DateTime;
use Cake\ORM\Query;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Memberships Model
 *
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @property \App\Model\Table\SeasonMembershipPackagesTable&\Cake\ORM\Association\BelongsTo $SeasonMembershipPackages
 * @property \App\Model\Table\SwimAgeGroupsTable&\Cake\ORM\Association\BelongsTo $SwimAgeGroups
 * @property \App\Model\Table\PaymentItemsTable&\Cake\ORM\Association\HasMany $PaymentItems
 * @property \App\Model\Table\SeasonPracticesTable&\Cake\ORM\Association\BelongsToMany $SeasonPractices
 * @property \App\Model\Table\ClubPracticeGroupsTable&\Cake\ORM\Association\BelongsTo $ClubPracticeGroups
 * @property \App\Model\Table\SeasonMembershipRebatesTable&\Cake\ORM\Association\HasMany $SeasonMembershipRebates
 * @property \App\Model\Table\SeasonMembershipGroupHistoryTable&\Cake\ORM\Association\HasMany $SeasonMembershipGroupHistory
 * @method \App\Model\Entity\SeasonMembership newEmptyEntity()
 * @method \App\Model\Entity\SeasonMembership newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonMembership> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SeasonMembership get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SeasonMembership findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SeasonMembership patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonMembership> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SeasonMembership|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SeasonMembership saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembership>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembership>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembership>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembership> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembership>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembership>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembership>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembership> deleteManyOrFail(iterable $entities, array $options = [])
 * @method \Cake\ORM\Query\SelectQuery findGoverningBodyFees(\Cake\ORM\Query\SelectQuery $query)
 * @method \Cake\ORM\Query\SelectQuery findPaidButUnrecorded(\Cake\ORM\Query\SelectQuery $query, int $seasonId)
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class SeasonMembershipsTable extends Table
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

        $this->setTable('season_memberships');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');


        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
            'joinType' => 'INNER',
        ]);

        $this->belongsTo('Seasons', [
            'foreignKey' => 'season_id',
            'joinType' => 'INNER',
        ]);

        // LEFT, not INNER: the club's first five seasons were sold without
        // packages at all, so those memberships legitimately point at nothing.
        // An INNER join silently dropped all 235 of them from every query that
        // contained the package — including members' own profiles.
        $this->belongsTo('SeasonMembershipPackages', [
            'foreignKey' => 'season_membership_package_id',
            'joinType' => 'LEFT',
        ]);

        $this->belongsTo('SwimAgeGroups', [
            'foreignKey' => 'swim_age_group_id',
            'joinType'   => 'LEFT',
        ]);

        $this->hasMany('PaymentItems', [
            'foreignKey'  => 'foreign_key',
            'conditions'  => ['PaymentItems.model' => 'SeasonMemberships'],
            'dependent'   => false,
        ]);

        $this->belongsToMany('SeasonPractices', [
            'foreignKey'       => 'season_membership_id',
            'targetForeignKey' => 'season_practice_id',
            'joinTable'        => 'season_practices_season_memberships',
            'dependent'        => true,
        ]);

        $this->belongsTo('ClubPracticeGroups', [
            'foreignKey' => 'club_practice_group_id',
        ]);

        $this->hasMany('SeasonMembershipRebates', [
            'foreignKey'       => 'season_membership_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('SeasonMembershipGroupHistory', [
            'foreignKey'       => 'season_membership_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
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
            ->uuid('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->scalar('user_id')
            ->requirePresence('user_id', 'create')
            ->notEmptyString('user_id');

        $validator
            ->nonNegativeInteger('season_id')
            ->requirePresence('season_id', 'create')
            ->notEmptyString('season_id');

        $validator
            ->nonNegativeInteger('season_membership_package_id')
            ->requirePresence('season_membership_package_id', 'create')
            ->notEmptyString('season_membership_package_id');

        $validator
            ->boolean('is_waiver_accepted')
            ->allowEmptyString('is_waiver_accepted');

        $validator
            ->boolean('is_paid')
            ->allowEmptyString('is_paid');

        $validator
            ->boolean('is_registered_with_governing_body')
            ->allowEmptyString('is_registered_with_governing_body');

        $validator
            ->boolean('is_complete')
            ->allowEmptyString('is_complete');

        $validator
            ->boolean('is_cancelled')
            ->notEmptyString('is_cancelled');

        $validator
            ->boolean('is_coach_membership')
            ->allowEmptyString('is_coach_membership');

        $validator
            ->decimal('total_cost')
            ->allowEmptyString('total_cost');

        $validator
            ->nonNegativeInteger('club_practice_group_id')
            ->allowEmptyString('club_practice_group_id');

        $validator
            ->nonNegativeInteger('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->nonNegativeInteger('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }
    /**
     * Returns a rules checker object that will be used for validating
     * application integrity.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): \Cake\ORM\RulesChecker
    {
        $rules->add($rules->existsIn('user_id', 'Users'), ['errorField' => 'user_id']);
        $rules->add($rules->existsIn('season_id', 'Seasons'), ['errorField' => 'season_id']);
        $rules->add($rules->existsIn('season_membership_package_id', 'SeasonMembershipPackages'), ['errorField' => 'season_membership_package_id']);

        return $rules;
    }

    /**
     * Net amount actually paid on a membership: the sum of succeeded inbound
     * payment_items minus succeeded outbound (refund) payment_items. This is the
     * single source of truth for "how much has this member paid", covering
     * Stripe charges, admin-recorded offline payments and refunds alike.
     */
    /**
     * Goods ordered with a membership are paid for when the membership is.
     *
     * Swag chosen during sign-up is charged with the registration, so its group
     * order items have no money of their own to look at. They used to be marked
     * paid the moment they were created, which was optimistic: a membership can
     * be registered now and paid weeks later, and the store screens would say
     * the shirts were paid for the whole time -- and offer to refund money that
     * had never been taken. Marking them here catches every route the flag can
     * flip: the wizard, an offline payment, an admin correction.
     */
    public function afterSave(\Cake\Event\EventInterface $event, \Cake\Datasource\EntityInterface $entity, \ArrayObject $options): void
    {
        if (!$entity->isDirty('is_paid') || !$entity->get('is_paid')) {
            return;
        }

        // Change History has the membership being paid, which this follows.
        \Cake\ORM\TableRegistry::getTableLocator()->get('StoreGroupOrderUserItems')->updateAll(
            ['is_paid' => true],
            ['season_membership_id' => (string)$entity->get('id'), 'is_paid' => false]
        );
    }

    /**
     * What the club owes its governing body for each membership, `id` and `owed`.
     *
     * A package reaches its governing-body fee through the fee schedules attached to it, so the
     * amount can differ per package within a season. Grouped per membership, so a package carrying
     * more than one governing-body fee counts as one swimmer owing their sum. A membership whose
     * package carries none -- or that has no package -- has no row.
     *
     * Fee types are translated, so they are joined by table name: the Translate behaviour cannot
     * turn the join into an eager load.
     */
    public function findGoverningBodyFees(SelectQuery $query): SelectQuery
    {
        $package = $query->identifier('SeasonMemberships.season_membership_package_id');

        return $query
            ->select([
                'id' => 'SeasonMemberships.id',
                'owed' => $query->func()->sum('fs.amount'),
            ])
            ->innerJoin(['pf' => 'season_membership_package_fees'], ['pf.season_membership_package_id' => $package])
            ->innerJoin(['fs' => 'club_fee_schedules'], ['fs.id' => $query->identifier('pf.club_fee_schedule_id')])
            ->innerJoin(
                ['ft' => 'club_fee_types'],
                ['ft.id' => $query->identifier('fs.club_fee_type_id'), 'ft.is_governing_body_fee' => true],
                ['ft.is_governing_body_fee' => 'boolean'],
            )
            ->groupBy(['SeasonMemberships.id']);
    }

    /**
     * Memberships somebody really holds: finished or paid for, and not cancelled.
     *
     * Not one that was only started, nor one to be paid by cheque that the club has not recorded:
     * anybody with an account can do either for nothing, so neither may open what is for members.
     */
    public function findHeld(SelectQuery $query): SelectQuery
    {
        return $query->where([
            'SeasonMemberships.is_cancelled' => false,
            ['OR' => ['SeasonMemberships.is_complete' => true, 'SeasonMemberships.is_paid' => true]],
        ]);
    }

    /**
     * Whether somebody is a member for one season.
     */
    public function isMemberOf(string $userId, int $seasonId): bool
    {
        return !$this->find('held')
            ->where(['SeasonMemberships.user_id' => $userId, 'SeasonMemberships.season_id' => $seasonId])
            ->all()
            ->isEmpty();
    }

    /**
     * Whether somebody is a member of the club today, for what is not about one season: of a season
     * running or still to come, or between two seasons, of the last one.
     */
    public function isMemberNow(string $userId): bool
    {
        $seasons = $this->getAssociation('Seasons')->getTarget();
        $today = DateTime::now()->format('Y-m-d');
        $ids = $seasons->find()->where(['Seasons.end_date >=' => $today])->all()->extract('id')->toList();
        $isRunning = $seasons->exists(['Seasons.start_date <=' => $today, 'Seasons.end_date >=' => $today]);
        if (!$isRunning) {
            $last = $seasons->find()->where(['Seasons.end_date <' => $today])
                ->orderBy(['Seasons.end_date' => 'DESC', 'Seasons.id' => 'DESC'])->first();
            if ($last !== null) {
                $ids[] = $last->get('id');
            }
        }

        return $ids !== [] && !$this->find('held')
            ->where(['SeasonMemberships.user_id' => $userId, 'SeasonMemberships.season_id IN' => $ids])
            ->all()
            ->isEmpty();
    }

    /**
     * A season's registrations flagged paid that hold no payment covering them, `id` and
     * `shortfall`, one row each.
     *
     * Marking one paid and recording the money are two separate acts, and the first can happen
     * without the second. This is the one definition of who that leaves short, so the season's
     * total and the flag beside a name cannot disagree about it.
     */
    public function findPaidButUnrecorded(SelectQuery $query, int $seasonId): SelectQuery
    {
        /** @var \App\Model\Table\PaymentItemsTable $items */
        $items = $this->getAssociation('PaymentItems')->getTarget();
        // Only a line whose payment went through has been paid. The payment is LEFT joined on its
        // status, so a failed one leaves `p` empty while its line is still there to be summed.
        $received = $query->expr()->case()
            ->when(['p.id IS NOT' => null])
            ->then($items->signedAmount($query))
            ->else(0, 'integer');
        $paid = $query->func()->coalesce([$query->func()->sum($received), 0], [1 => 'integer']);

        return $query
            ->select([
                'id' => 'SeasonMemberships.id',
                'shortfall' => $query->expr()
                    ->add([$query->identifier('SeasonMemberships.total_cost'), $paid])
                    ->setConjunction('-'),
            ])
            // By table name, not through the association: PaymentItems would be aliased as
            // itself, and signedAmount() reads it under that alias already.
            ->leftJoin(['PaymentItems' => 'payment_items'], [
                'PaymentItems.model' => 'SeasonMemberships',
                'PaymentItems.foreign_key' => $query->identifier('SeasonMemberships.id'),
            ])
            ->leftJoin(['p' => 'payments'], [
                'p.id' => $query->identifier('PaymentItems.payment_id'),
                'p.status' => 'succeeded',
            ])
            ->where([
                'SeasonMemberships.season_id' => $seasonId,
                'SeasonMemberships.is_paid' => true,
                'SeasonMemberships.is_cancelled' => false,
            ])
            ->groupBy(['SeasonMemberships.id', 'SeasonMemberships.total_cost'])
            ->having(fn($exp) => $exp->gt('shortfall', 0, 'integer'));
    }

    public function amountPaid(string $membershipId): float
    {
        return $this->paymentItems()->netPaidFor('SeasonMemberships', [$membershipId])[$membershipId] ?? 0.0;
    }

    /**
     * Outstanding balance on a membership: total_cost minus amountPaid, floored
     * at zero. Callers charge/collect this rather than the raw total_cost so
     * rebates and already-received (offline or partial) payments are honoured.
     */
    public function amountDue(\App\Model\Entity\SeasonMembership $membership): float
    {
        return max(0.0, round((float)($membership->total_cost ?? 0) - $this->amountPaid((string)$membership->id), 2));
    }

    /**
     * A membership's money. The arithmetic is the same for any record that takes
     * payments, so it lives on PaymentItemsTable; this names the owner.
     */
    public function paymentLedger(string $membershipId): array
    {
        return $this->getAssociation('PaymentItems')->getTarget()
            ->ledgerFor('SeasonMemberships', $membershipId);
    }

    /**
     * Just the refundable side, for callers issuing a refund.
     *
     * @return array<int, array{payment: \App\Model\Entity\Payment, amount: float, refunded: float, refundable: float}>
     */
    public function refundablePayments(string $membershipId): array
    {
        return $this->paymentLedger($membershipId)['refundable'];
    }

    /**
     * Net amount paid for several memberships at once, keyed by membership id.
     * Same arithmetic as amountPaid(), in one query, for list screens that would
     * otherwise run it per row.
     *
     * @param array<int, string> $membershipIds
     * @return array<string, float>
     */
    public function amountPaidForMany(array $membershipIds): array
    {
        return $this->paymentItems()->netPaidFor('SeasonMemberships', array_values($membershipIds));
    }

    private function paymentItems(): PaymentItemsTable
    {
        /** @var \App\Model\Table\PaymentItemsTable */
        return $this->getAssociation('PaymentItems')->getTarget();
    }
}
