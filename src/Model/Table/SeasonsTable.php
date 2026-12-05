<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Database\Expression\QueryExpression;
use Cake\I18n\DateTime;
use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Seasons Model
 *
 * @property \App\Model\Table\ClubAwardRecipientsTable&\Cake\ORM\Association\HasMany $ClubAwardRecipients
 * @property \App\Model\Table\ClubExecutivesTable&\Cake\ORM\Association\HasMany $ClubExecutives
 * @property \App\Model\Table\ClubCoachesTable&\Cake\ORM\Association\HasMany $ClubCoaches
 * @property \App\Model\Table\ClubCommitteesTable&\Cake\ORM\Association\HasMany $ClubCommittees
 * @property \App\Model\Table\ClubCommitteeMembersTable&\Cake\ORM\Association\HasMany $ClubCommitteeMembers
 * @property \App\Model\Table\ClubCommitteeObjectivesTable&\Cake\ORM\Association\HasMany $ClubCommitteeObjectives
 * @property \App\Model\Table\ClubEventsTable&\Cake\ORM\Association\HasMany $ClubEvents
 * @property \App\Model\Table\SeasonMembershipPackagesTable&\Cake\ORM\Association\HasMany $SeasonMembershipPackages
 * @property \App\Model\Table\SeasonMembershipsTable&\Cake\ORM\Association\HasMany $SeasonMemberships
 * @property \App\Model\Table\ClubNewsArticlesTable&\Cake\ORM\Association\HasMany $ClubNewsArticles
 * @property \App\Model\Table\SeasonPracticesTable&\Cake\ORM\Association\HasMany $SeasonPractices
 * @property \App\Model\Table\StoreOrdersTable&\Cake\ORM\Association\HasMany $StoreOrders
 * @property \App\Model\Table\ClubExpensesTable&\Cake\ORM\Association\HasMany $ClubExpenses
 * @property \App\Model\Table\ClubRevenuesTable&\Cake\ORM\Association\HasMany $ClubRevenues
 * @property \App\Model\Table\StoreGroupOrdersTable&\Cake\ORM\Association\HasMany $StoreGroupOrders
 * @property \App\Model\Table\CmsWidgetsTable&\Cake\ORM\Association\HasMany $CmsWidgets
 * @property \App\Model\Table\ClubFeeSchedulesTable&\Cake\ORM\Association\HasMany $ClubFeeSchedules
 * @property \App\Model\Table\ClubLiabilityWaiversTable&\Cake\ORM\Association\BelongsTo $ClubLiabilityWaivers
 * @property \App\Model\Table\ClubGoverningBodyYearsTable&\Cake\ORM\Association\BelongsTo $ClubGoverningBodyYears
 * @property \App\Model\Table\StoreProductsTable&\Cake\ORM\Association\BelongsToMany $StoreProducts
 * @method \App\Model\Entity\Season newEmptyEntity()
 * @method \App\Model\Entity\Season newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\Season> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\Season get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Season findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\Season patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\Season> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\Season|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Season saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\Season>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Season>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Season>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Season> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Season>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Season>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Season>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Season> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class SeasonsTable extends Table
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

        $this->setTable('seasons');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'ContentTranslations',
            'fallbackLocale' => true,
            'fields' => ['name', 'description'],
        ]);

        $this->hasMany('ClubAwardRecipients', [
            'foreignKey'       => 'season_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('ClubExecutives', [
            'foreignKey'       => 'season_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('ClubCoaches', [
            'foreignKey'       => 'season_id',
            'propertyName'     => 'coaches',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('ClubCommittees', [
            'foreignKey'       => 'season_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('ClubCommitteeMembers', [
            'foreignKey'       => 'season_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('ClubCommitteeObjectives', [
            'foreignKey'       => 'season_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('ClubEvents', [
            'foreignKey'       => 'season_id',
            'propertyName'     => 'events',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('SeasonMembershipPackages', [
            'foreignKey'       => 'season_id',
            'propertyName'     => 'membership_packages',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('SeasonMemberships', [
            'foreignKey'       => 'season_id',
            'propertyName'     => 'memberships',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('ClubNewsArticles', [
            'foreignKey'       => 'season_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('SeasonPractices', [
            'foreignKey'       => 'season_id',
            'propertyName'     => 'practices',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('StoreOrders', [
            'foreignKey'       => 'season_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        // The ledger names its owner rather than assuming a season, so these join
        // on the polymorphic key and say which kind of owner they mean.
        $this->hasMany('ClubExpenses', [
            'foreignKey'       => 'foreign_key',
            'conditions'       => ['ClubExpenses.model' => 'Seasons'],
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('ClubRevenues', [
            'foreignKey'       => 'foreign_key',
            'conditions'       => ['ClubRevenues.model' => 'Seasons'],
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('StoreGroupOrders', [
            'foreignKey'       => 'season_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('CmsWidgets', [
            'foreignKey'       => 'season_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('ClubFeeSchedules', [
            'foreignKey'   => 'season_id',
            'propertyName' => 'fee_schedules',
            'dependent'    => true,
        ]);

        $this->belongsTo('ClubLiabilityWaivers', [
            'foreignKey' => 'club_liability_waiver_id',
        ]);

        $this->belongsTo('ClubGoverningBodyYears', [
            'foreignKey' => 'club_governing_body_year_id',
        ]);

        $this->belongsToMany('StoreProducts', [
            'joinTable'        => 'store_products_seasons',
            'foreignKey'       => 'season_id',
            'targetForeignKey' => 'store_product_id',
        ]);
    }

    /**
     * Auto-link a season to the governing-body year whose date range covers the
     * season's start date, unless one was already chosen explicitly (override).
     * Governing-body years are the "swim year" (e.g. Sept 1 – Aug 31); a club
     * season always falls within exactly one.
     */
    public function beforeSave(\Cake\Event\EventInterface $event, \Cake\Datasource\EntityInterface $entity, \ArrayObject $options): void
    {
        if (!$entity->get('club_governing_body_year_id') && $entity->get('start_date')) {
            $start = $entity->get('start_date');
            $start = $start instanceof \DateTimeInterface ? $start->format('Y-m-d') : (string)$start;
            $year  = $this->ClubGoverningBodyYears->find()
                ->select(['id'])
                ->where(['start_date <=' => $start, 'end_date >=' => $start])
                ->orderBy(['start_date' => 'DESC'])
                ->first();
            if ($year) {
                $entity->set('club_governing_body_year_id', $year->id);
            }
        }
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
            ->date('start_date')
            ->requirePresence('start_date', 'create')
            ->notEmptyDate('start_date');

        $validator
            ->date('end_date')
            ->requirePresence('end_date', 'create')
            ->notEmptyDate('end_date');

        $validator
            ->boolean('is_closed_for_registration')
            ->allowEmptyString('is_closed_for_registration');

        $validator
            ->nonNegativeInteger('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->nonNegativeInteger('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }

    //Custom finder methods

    public function findCurrentRegistrationSeason(Query $query)
    {
        return $query
            ->where(['Seasons.is_closed_for_registration' => 0,])
            ->orderBy(['Seasons.id' => 'DESC'])
            ->limit(1);
    }

    public function findRecentSeasons(Query $query)
    {
        return $query
            ->orderBy(['Seasons.id' => 'DESC'])
            ->limit(5);
    }

    public function findCurrentSeason(Query $query)
    {
        $now = DateTime::now();

        return $query
          ->where(function (QueryExpression $exp) use ($now) {
              return $exp
                ->lte('Seasons.start_date', $now)
                ->gte('Seasons.end_date', $now);
          })
          ->orderBy(['Seasons.id' => 'DESC'])
          ->limit(1);
    }

    /**
     * How long a season's accounts stay open after it ends, when nobody has
     * ruled on them. Refunds genuinely trail a season -- a cancellation in the
     * final week, a bounced cheque, a late governing-body credit -- so closing
     * on the end date itself would make routine work need a superuser.
     */
    public const FINANCIAL_GRACE_DAYS = 90;

    /**
     * Whether a season's money may still be changed, and why.
     *
     * An explicit decision always wins over the calendar: the committee closes
     * the books when the accounts have been presented, and a superuser reopens
     * them deliberately. Only a season nobody has ruled on falls back to the
     * grace period.
     *
     * @return array{locked: bool, explicit: bool, at: ?\Cake\I18n\DateTime, reason: string}
     */
    public function financialLockState(object $season): array
    {
        $lockedAt   = $season->get('financials_locked_at');
        $unlockedAt = $season->get('financials_unlocked_at');

        if ($lockedAt !== null) {
            return [
                'locked'   => true,
                'explicit' => true,
                'at'       => $lockedAt,
                'reason'   => (string)__('The accounts for this season were closed on {0}.',
                    $lockedAt->i18nFormat(\IntlDateFormatter::MEDIUM)),
            ];
        }

        if ($unlockedAt !== null) {
            return [
                'locked'   => false,
                'explicit' => true,
                'at'       => $unlockedAt,
                'reason'   => (string)__('The accounts for this season were reopened on {0}.',
                    $unlockedAt->i18nFormat(\IntlDateFormatter::MEDIUM)),
            ];
        }

        $end = $season->get('end_date');
        if ($end === null) {
            return ['locked' => false, 'explicit' => false, 'at' => null, 'reason' => ''];
        }

        $closesOn = $end->addDays(self::FINANCIAL_GRACE_DAYS);
        $locked   = $closesOn->isPast();

        return [
            'locked'   => $locked,
            'explicit' => false,
            'at'       => null,
            'reason'   => $locked
                ? (string)__('This season ended on {0}, and its accounts closed automatically {1} days later.',
                    $end->i18nFormat(\IntlDateFormatter::MEDIUM), self::FINANCIAL_GRACE_DAYS)
                : (string)__('Its accounts close automatically on {0}.',
                    $closesOn->i18nFormat(\IntlDateFormatter::MEDIUM)),
        ];
    }

    /** Shorthand for the common check. */
    public function financialsLocked(object $season): bool
    {
        return $this->financialLockState($season)['locked'];
    }
}
