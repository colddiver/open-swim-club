<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Lib\LocalDate;
use Cake\Database\Expression\CaseStatementExpression;
use Cake\Datasource\EntityInterface;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\ORM\Query;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;
use DateTimeImmutable;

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

    /**
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        // It would never be running, and its accounts would read as closed.
        $rules->add(
            fn(EntityInterface $season): bool => !$season->get('start_date') || !$season->get('end_date')
                || $season->get('end_date') >= $season->get('start_date'),
            'endsAfterItStarts',
            ['errorField' => 'end_date', 'message' => __('The season must end on or after the day it starts.')],
        );
        $rules->addDelete(
            function (EntityInterface $season): bool|string {
                $holds = $this->holds((int)$season->get('id'));

                return $holds === [] ? true : __('It has {0}.', implode(', ', $holds));
            },
            'holdsNothing',
            ['errorField' => 'id'],
        );

        return $rules;
    }

    /**
     * What a season has that deleting it would take along, and that is somebody's, or the books':
     * the database and the associations above cascade to all of it, and the payments would be left
     * for nothing. Its schedule, packages and people are only its setup.
     *
     * @return list<string> Each said with its number, "12 memberships".
     */
    public function holds(int $id): array
    {
        $count = fn(string $table): int => $this->getAssociation($table)->find()
            ->where([$this->getAssociation($table)->getAlias() . '.season_id' => $id])
            ->count();
        $ledger = fn(string $table): int => $this->getAssociation($table)->find()
            ->where([$table . '.model' => 'Seasons', $table . '.foreign_key' => (string)$id])
            ->count();
        $members = $count('SeasonMemberships');
        $orders = $count('StoreOrders');
        // Joined by table name: some of these are translated, which a join through them breaks.
        $within = fn(Table $table, string $key, string $parent, array $where = []): int => $table->find()
            ->innerJoin(['p' => $parent], ['p.id = ' . $table->getAlias() . '.' . $key, 'p.season_id' => $id] + $where)
            ->count();
        $locator = TableRegistry::getTableLocator();
        $groupOrders = $within($locator->get('StoreGroupOrderUserItems'), 'store_group_order_id', 'store_group_orders');
        $entries = $ledger('ClubExpenses') + $ledger('ClubRevenues');
        $awards = $count('ClubAwardRecipients');
        $signUps = $within($locator->get('ClubEventParticipants'), 'club_event_id', 'club_events');
        $coached = $within(
            $locator->get('ClubCoachesSeasonPractices'),
            'season_practice_id',
            'season_practices',
            ['p.date <' => DateTime::now()->format('Y-m-d')],
        );

        return array_values(array_filter([
            $members ? __n('{0} membership', '{0} memberships', $members, $members) : '',
            $orders + $groupOrders
                ? __n('{0} store order', '{0} store orders', $orders + $groupOrders, $orders + $groupOrders) : '',
            $entries ? __n('{0} entry in its accounts', '{0} entries in its accounts', $entries, $entries) : '',
            $awards ? __n('{0} award', '{0} awards', $awards, $awards) : '',
            $signUps ? __n('{0} event sign-up', '{0} event sign-ups', $signUps, $signUps) : '',
            $coached ? __n('{0} practice somebody coached', '{0} practices somebody coached', $coached, $coached) : '',
        ]));
    }

    //Custom finder methods

    /**
     * The season a day falls in. Where two overlap, the one that started last: it is the one the club
     * has moved on to, and every screen must name the same.
     *
     * @param \Cake\ORM\Query\SelectQuery $query The query to narrow.
     * @param \Cake\I18n\Date|string $day The day, as a date or `Y-m-d`.
     */
    public function findCovering(SelectQuery $query, Date|string $day): SelectQuery
    {
        return $query
            ->where(['Seasons.start_date <=' => $day, 'Seasons.end_date >=' => $day])
            ->orderBy(['Seasons.start_date' => 'DESC', 'Seasons.id' => 'DESC'], true)
            ->limit(1);
    }

    /**
     * The season each row's day falls in, as a CASE over every season: findCovering() for a query over
     * many rows, with the same answer where two overlap. Null when the club has no season.
     *
     * An instant is stored in UTC while a season's days are the club's, so it is compared with the moments
     * the first one begins and the last one ends: DATE() of a payment made at 23:30 on a season's last
     * evening already says the next day.
     *
     * @param bool $isInstant Whether the column is one of those stored in UTC.
     */
    public function caseCovering(
        SelectQuery $query,
        string $column,
        bool $isInstant = false,
    ): ?CaseStatementExpression {
        $timezone = $isInstant ? TableRegistry::getTableLocator()->get('SiteSettings')->timezone() : null;
        $seasons = $this->unhydratedFind()
            ->select(['Seasons.id', 'Seasons.start_date', 'Seasons.end_date'])
            ->orderBy(['Seasons.start_date' => 'DESC', 'Seasons.id' => 'DESC'])
            ->all();

        $case = null;
        foreach ($seasons as $season) {
            $from = $season['start_date']->format('Y-m-d');
            $until = $season['end_date']->addDays(1)->format('Y-m-d');
            if ($timezone !== null) {
                $from = new DateTimeImmutable($from, $timezone);
                $until = new DateTimeImmutable($until, $timezone);
            }
            $case ??= $query->expr()->case();
            $case
                ->when(
                    [$column . ' >=' => $from, $column . ' <' => $until],
                    [$column => $isInstant ? 'datetimeutc' : 'string'],
                )
                ->then((int)$season['id'], 'integer');
        }

        return $case;
    }

    /**
     * The seasons somebody can register for, the latest first. One that has ended is not, though nobody
     * ticked the box that closes it.
     */
    public function findOpenForRegistration(SelectQuery $query): SelectQuery
    {
        return $query
            ->where([
                'Seasons.is_closed_for_registration' => false,
                'Seasons.end_date >=' => DateTime::now()->format('Y-m-d'),
            ])
            ->orderBy(['Seasons.start_date' => 'DESC', 'Seasons.id' => 'DESC'], true);
    }

    /**
     * Of those, the latest.
     */
    public function findCurrentRegistrationSeason(SelectQuery $query): SelectQuery
    {
        return $this->findOpenForRegistration($query)->limit(1);
    }

    /**
     * The season running and the one open for registration, when there are.
     *
     * @return list<int>
     */
    public function active(): array
    {
        return array_values(array_unique(array_filter([
            (int)$this->find('currentSeason')->first()?->get('id'),
            (int)$this->find('currentRegistrationSeason')->first()?->get('id'),
        ])));
    }

    public function findRecentSeasons(Query $query)
    {
        return $query
            ->orderBy(['Seasons.id' => 'DESC'])
            ->limit(5);
    }

    /**
     * The season running today.
     */
    public function findCurrentSeason(SelectQuery $query): SelectQuery
    {
        return $this->findCovering($query, DateTime::now()->format('Y-m-d'));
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
                'reason'   => (string)__(
                    'The accounts for this season were closed on {0}.',
                    LocalDate::day($lockedAt),
                ),
            ];
        }

        if ($unlockedAt !== null) {
            return [
                'locked'   => false,
                'explicit' => true,
                'at'       => $unlockedAt,
                'reason'   => (string)__(
                    'The accounts for this season were reopened on {0}.',
                    LocalDate::day($unlockedAt),
                ),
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

    /**
     * Whether a season's new dates, not yet saved, would open accounts that are closed. Reopening them
     * is a superuser's to do, and a later end did it without saying so.
     */
    public function datesReopenAccounts(EntityInterface $season): bool
    {
        if (!$season->isDirty('end_date')) {
            return false;
        }
        $before = clone $season;
        $before->set('end_date', $season->getOriginal('end_date'));

        return $this->financialsLocked($before) && !$this->financialsLocked($season);
    }

    /** Shorthand for the common check. */
    public function financialsLocked(object $season): bool
    {
        return $this->financialLockState($season)['locked'];
    }
}
