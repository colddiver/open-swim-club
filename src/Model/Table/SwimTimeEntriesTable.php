<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Service\Cms\Wording;
use Cake\Database\Expression\FunctionExpression;
use Cake\Database\ExpressionInterface;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;

/**
 * SwimTimeEntries Model
 *
 * @property \App\Model\Table\SwimAgeGroupsTable&\Cake\ORM\Association\BelongsTo $SwimAgeGroups
 * @property \App\Model\Table\SwimGendersTable&\Cake\ORM\Association\BelongsTo $SwimGenders
 * @property \App\Model\Table\MeetsTable&\Cake\ORM\Association\BelongsTo $Meets
 * @property \App\Model\Table\SeasonPracticesTable&\Cake\ORM\Association\BelongsTo $SeasonPractices
 * @property \App\Model\Table\MeetSessionEventsTable&\Cake\ORM\Association\BelongsTo $MeetSessionEvents
 * @property \App\Model\Table\MeetRelayTeamsTable&\Cake\ORM\Association\BelongsTo $MeetRelayTeams
 * @property \App\Model\Table\SwimEventsTable&\Cake\ORM\Association\BelongsTo $SwimEvents
 * @property \App\Model\Table\SwimCoursesTable&\Cake\ORM\Association\BelongsTo $SwimCourses
 * @property \App\Model\Table\SwimTimeEntrySwimmersTable&\Cake\ORM\Association\HasMany $SwimTimeEntrySwimmers
 * @property \App\Model\Table\SwimTimeEntrySplitsTable&\Cake\ORM\Association\HasMany $SwimTimeEntrySplits
 * @method \App\Model\Entity\SwimTimeEntry newEmptyEntity()
 * @method \App\Model\Entity\SwimTimeEntry newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimTimeEntry> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SwimTimeEntry get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SwimTimeEntry findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SwimTimeEntry patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimTimeEntry> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SwimTimeEntry|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SwimTimeEntry saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SwimTimeEntry>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimTimeEntry>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimTimeEntry>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimTimeEntry> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimTimeEntry>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimTimeEntry>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimTimeEntry>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimTimeEntry> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class SwimTimeEntriesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('swim_time_entries');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('SwimAgeGroups',  ['foreignKey' => 'swim_age_group_id']);
        $this->belongsTo('SwimGenders',    ['foreignKey' => 'swim_gender_id']);
        $this->belongsTo('Meets',          ['foreignKey' => 'meet_id']);
        $this->belongsTo('SeasonPractices', ['foreignKey' => 'practice_id']);
        // From the timekeeper sheet only: which swim of the event it was, the heats' or the final's.
        $this->belongsTo('MeetSessionEvents', ['foreignKey' => 'meet_session_event_id']);
        // The same, for a relay: its time is the team's, and its swimmers are linked to it.
        $this->belongsTo('MeetRelayTeams', ['foreignKey' => 'meet_relay_team_id']);
        $this->belongsTo('SwimEvents',     ['foreignKey' => 'swim_event_id']);
        // Practice times only; a meet result takes its course from the meet.
        $this->belongsTo('SwimCourses', ['foreignKey' => 'swim_course_id']);

        $this->hasMany('SwimTimeEntrySwimmers', [
            'foreignKey'       => 'swim_time_entry_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('SwimTimeEntrySplits', [
            'foreignKey' => 'swim_time_entry_id',
            'dependent'  => true,
            'sort'       => ['SwimTimeEntrySplits.distance' => 'ASC'],
        ]);
    }

    /**
     * Delete the times one swim-service identity brought a swimmer, for when it turns out to be
     * somebody else's. Only those: what was entered here stays, and so does what another identity,
     * or the club's results page, brought. Times imported before their source was recorded
     * (January 2027) say nothing of it, and stay too.
     *
     * Bulk delete on purpose: neither this table nor its children define delete callbacks, and
     * swim_time_entry_swimmers / _splits both cascade at the database level.
     *
     * @return int rows deleted
     */
    public function deleteBroughtBy(string $userId, string $serviceIdentifier, string $externalId): int
    {
        $entryIds = $this->unhydratedFind()
            ->select(['SwimTimeEntries.id'])
            ->innerJoinWith(
                'SwimTimeEntrySwimmers',
                fn($q) => $q->where(['SwimTimeEntrySwimmers.user_id' => $userId]),
            )
            ->where([
                'SwimTimeEntries.source_service' => $serviceIdentifier,
                'SwimTimeEntries.source_external_id' => $externalId,
            ])
            ->all()
            ->extract('id')
            ->toList();

        // Hundreds at once. Change History has the identity that brought them being removed.
        return $entryIds ? $this->deleteAll(['id IN' => $entryIds]) : 0;
    }

    /**
     * Entry and distinct-swimmer counts for a set of meets, as
     * [[meetId => entryCount], [meetId => swimmerCount]].
     *
     * @param int[] $meetIds
     * @return array{0: array<int,int>, 1: array<int,int>}
     */
    public function resultCountsByMeet(array $meetIds): array
    {
        if (!$meetIds) {
            return [[], []];
        }

        $query = $this->unhydratedFind();
        $rows = $query
            ->select([
                'SwimTimeEntries.meet_id',
                // Distinct: a relay has several swimmers.
                'entry_count'   => $query->func()->count($query->expr('DISTINCT SwimTimeEntries.id')),
                'swimmer_count' => $query->func()->count(
                    $query->expr('DISTINCT SwimTimeEntrySwimmers.user_id')
                ),
            ])
            ->innerJoinWith('SwimTimeEntrySwimmers')
            ->where(['SwimTimeEntries.meet_id IN' => $meetIds])
            ->groupBy('SwimTimeEntries.meet_id')
            ->all();

        $entries  = [];
        $swimmers = [];
        foreach ($rows as $row) {
            $entries[(int)$row['meet_id']]  = (int)$row['entry_count'];
            $swimmers[(int)$row['meet_id']] = (int)$row['swimmer_count'];
        }

        return [$entries, $swimmers];
    }

    /**
     * Re-derives which entries count towards club records, from each entry's club code.
     *
     * The importer resolves this as it writes, so this is for when the answer changes
     * underneath existing rows: a club code added to or removed from the own-club list,
     * or club codes corrected by hand. Rows with club_records_locked set are skipped —
     * that flag exists so an admin decision survives a recompute.
     *
     * @return array{eligible: array<string, int>, excluded: array<string, int>, to_eligible: int, to_excluded: int, locked: int}
     */
    public function recomputeClubRecordEligibility(bool $dryRun = false): array
    {
        $clubs    = TableRegistry::getTableLocator()->get('SwimServiceClubs');
        $ownCodes = $clubs->ownClubCodes();

        $rows = $this->unhydratedFind()
            ->select(['id', 'club_code', 'counts_for_club_records'])
            ->where(['club_records_locked' => false])
            ->all();

        $result  = ['eligible' => [], 'excluded' => [], 'to_eligible' => 0, 'to_excluded' => 0, 'locked' => 0];
        $flip    = ['to_eligible' => [], 'to_excluded' => []];

        foreach ($rows as $row) {
            $code   = strtoupper(trim((string)$row['club_code']));
            $label  = $code === '' ? '(none)' : $code;
            $counts = $clubs->isOwnClubCode($row['club_code'], null, $ownCodes);
            $bucket = $counts ? 'eligible' : 'excluded';
            $result[$bucket][$label] = ($result[$bucket][$label] ?? 0) + 1;

            if ((bool)$row['counts_for_club_records'] !== $counts) {
                $flip[$counts ? 'to_eligible' : 'to_excluded'][] = (int)$row['id'];
            }
        }

        $result['to_eligible'] = count($flip['to_eligible']);
        $result['to_excluded'] = count($flip['to_excluded']);
        $result['locked']     = $this->find()->where(['club_records_locked' => true])->count();

        if (!$dryRun) {
            foreach ([1 => 'to_eligible', 0 => 'to_excluded'] as $value => $key) {
                if ($flip[$key]) {
                    // Worked out again from the club's codes, not an edit: not in Change History.
                    $this->updateAll(
                        ['counts_for_club_records' => (bool)$value],
                        ['id IN' => $flip[$key]]
                    );
                }
            }
        }

        return $result;
    }

    /**
     * Club records: the official events only — those distances are what the board shows per stroke.
     * 100 IM is short course only (impossible in a 50 m pool); its long-course cells stay empty.
     */
    public const OFFICIAL_DISTANCES = [
        'FR' => [50, 100, 200, 400, 800, 1500],
        'BK' => [50, 100, 200],
        'BR' => [50, 100, 200],
        'FL' => [50, 100, 200],
        'IM' => [100, 200, 400],
    ];

    /**
     * The club's records, open and per age group, from meet results swum for this club.
     *
     * Practice times are never among them: the query reads meets only. Shared by the records board
     * and the practice-time comparisons, so the two cannot disagree about what the record is.
     *
     * @param string $locale Language for meet names ('en' | 'fr').
     * @return array{absolute: array<string, mixed>, by_age_group: array<string, mixed>}
     *         [strokeCode][distance][genderId][courseId] => record, and the same with
     *         [ageGroupId] under it; a record is ['time', 'swimmer', 'meet', 'year'].
     */
    public function clubRecords(string $locale): array
    {
        // counts_for_club_records excludes times a member swam representing another
        // club: imported MSO entries carry the club code from the meet they were swum
        // at, and only our own codes qualify for a club record. Those times still
        // count towards the swimmer's personal bests — see SwimmerStats, which
        // deliberately does not filter on this.
        //
        // One sweep of every valid individual entry, ordered so the first row of each
        // stroke/distance/course/age-group bucket *is* the record: time ASC last.
        // Strokes and meets are translated tables: strokes are followed only as far as
        // their id and mapped to codes, meets are joined by table name, and meet names
        // come in a second query.
        $strokes = $this->strokeCodes();
        if (!$strokes) {
            return ['absolute' => [], 'by_age_group' => []];
        }

        $query = $this->unhydratedFind();
        $rows = $query
            ->select([
                'stroke_id'         => 'SwimEventDefinitions.swim_stroke_id',
                'distance'          => $this->wholeMetres($query),
                'swim_gender_id'    => 'SwimEvents.swim_gender_id',
                'swim_course_id'    => 'Meets.swim_course_id',
                'swim_age_group_id' => 'SwimTimeEntries.swim_age_group_id',
                'time'              => 'SwimTimeEntries.time',
                'first_name'        => 'Users.first_name',
                'last_name'         => 'Users.last_name',
                'meet_id'           => 'SwimTimeEntries.meet_id',
                'meet_year'         => $query->func()->extract('YEAR', 'Meets.start_datetime'),
            ])
            ->innerJoinWith('SwimEvents.SwimEventDefinitions', fn(SelectQuery $q) => $q
                ->where([
                    'SwimEventDefinitions.is_relay' => false,
                    'SwimEventDefinitions.swim_stroke_id IN' => array_keys($strokes),
                ]))
            ->innerJoin(['Meets' => 'meets'], [
                'Meets.id' => $query->identifier('SwimTimeEntries.meet_id'),
                'Meets.swim_course_id IS NOT' => null,
            ])
            ->innerJoinWith('SwimTimeEntrySwimmers.Users')
            ->where([
                'SwimTimeEntries.is_valid' => true,
                'SwimTimeEntries.counts_for_club_records' => true,
                'SwimTimeEntries.time IS NOT' => null,
                'SwimTimeEntries.time >' => 0,
            ])
            ->orderBy([
                'SwimEventDefinitions.swim_stroke_id' => 'ASC',
                'SwimEventDefinitions.distance' => 'ASC',
                'SwimEvents.swim_gender_id' => 'ASC',
                'SwimTimeEntries.time' => 'ASC',
                // Who swam it first keeps it; a time equalled is not a record broken.
                'SwimTimeEntries.date' => 'ASC',
                'SwimTimeEntries.id' => 'ASC',
            ])
            ->all()
            ->toList();

        $meetNames = $this->meetNames(array_column($rows, 'meet_id'), $locale);

        $officialDistances = self::OFFICIAL_DISTANCES;

        // Build absolute records [strokeCode][distance][genderId][courseId]
        // and per-age-group records [strokeCode][distance][genderId][courseId][ageGroupId].
        $absRecords = [];
        $agRecords  = [];

        foreach ($rows as $row) {
            $sc = $strokes[(int)$row['stroke_id']];
            $d  = (int)$row['distance'];
            $g  = (int)$row['swim_gender_id'];
            $c  = (int)$row['swim_course_id'];
            $ag = (int)$row['swim_age_group_id'];

            // Ignore distances outside the official grid
            if (!in_array($d, $officialDistances[$sc] ?? [], true)) {
                continue;
            }

            $entry = [
                'time'    => (int)$row['time'],
                'swimmer' => $row['last_name'] . ', ' . $row['first_name'],
                'meet'    => $meetNames[(int)$row['meet_id']] ?? '' ?: __('Unknown meet'),
                'year'    => $row['meet_year'],
            ];

            if (!isset($absRecords[$sc][$d][$g][$c])) {
                $absRecords[$sc][$d][$g][$c] = $entry;
            }
            if (!isset($agRecords[$sc][$d][$g][$c][$ag])) {
                $agRecords[$sc][$d][$g][$c][$ag] = $entry;
            }
        }

        return ['absolute' => $absRecords, 'by_age_group' => $agRecords];
    }

    /**
     * The strokes in the order the sport lists them: freestyle, back, breast, fly, medley.
     */
    public const STROKE_ORDER = ['FR', 'BK', 'BR', 'FL', 'IM'];

    /**
     * The strokes of STROKE_ORDER, as id => code.
     *
     * Through the id because `swim_strokes` is translated: joining it from here would have the
     * Translate behaviour turn the join into an eager load that fails. See
     * SwimStrokesTable::codesById().
     *
     * @return array<int, string>
     */
    public function strokeCodes(): array
    {
        /** @var \App\Model\Table\SwimStrokesTable $strokes */
        $strokes = TableRegistry::getTableLocator()->get('SwimStrokes');

        return array_filter(
            $strokes->codesById(),
            fn(string $code): bool => in_array($code, self::STROKE_ORDER, true),
        );
    }

    /**
     * An ORDER BY term putting strokes in STROKE_ORDER, on a query that has
     * `SwimEventDefinitions` joined; any other stroke sorts first.
     *
     * @param array<int, string> $strokeCodes From strokeCodes().
     */
    public function strokeOrder(SelectQuery $query, array $strokeCodes): ExpressionInterface
    {
        if ($strokeCodes === []) {
            // No stroke is set up: nothing to put in order, and a case with no branch is an error.
            return $query->identifier('SwimEventDefinitions.swim_stroke_id');
        }
        $case = $query->expr()->case();
        foreach (self::STROKE_ORDER as $position => $code) {
            $ids = array_keys($strokeCodes, $code, true);
            if ($ids) {
                $case->when(['SwimEventDefinitions.swim_stroke_id IN' => $ids])->then($position + 1);
            }
        }

        return $case->else(0);
    }

    /**
     * An event's distance in whole metres -- `swim_event_definitions.distance` is a decimal.
     */
    public function wholeMetres(SelectQuery $query): FunctionExpression
    {
        return $query->func()->cast('SwimEventDefinitions.distance', 'UNSIGNED')->setReturnType('integer');
    }

    /**
     * Meet names by id, in the reader's language, falling back to English.
     *
     * A name present but empty in the reader's language falls back too; one missing in both
     * is an empty string, for the caller to say "Unknown meet".
     *
     * @param array<int|string|null> $meetIds
     * @return array<int, string>
     */
    public function meetNames(array $meetIds, string $locale): array
    {
        $meetIds = array_values(array_unique(array_filter(array_map('intval', $meetIds))));
        if (!$meetIds) {
            return [];
        }

        $names = [];
        $wording = new Wording($locale);
        $meets = $this->Meets->find('translations', locales: [$locale, ...Wording::languages()])
            ->select(['Meets.id'])
            ->where(['Meets.id IN' => $meetIds])
            ->all();
        foreach ($meets as $meet) {
            $names[(int)$meet->get('id')] = $wording->among(array_map(
                fn(EntityInterface $translation): string => (string)$translation->get('name'),
                (array)$meet->get('_translations'),
            ));
        }

        return $names;
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->nonNegativeInteger('swim_age_group_id')
            ->allowEmptyString('swim_age_group_id');

        $validator
            ->nonNegativeInteger('swim_gender_id')
            ->requirePresence('swim_gender_id', 'create')
            ->notEmptyString('swim_gender_id');

        $validator
            ->nonNegativeInteger('meet_id')
            ->allowEmptyString('meet_id');

        $validator
            ->nonNegativeInteger('practice_id')
            ->allowEmptyString('practice_id');

        $validator
            ->nonNegativeInteger('swim_event_id')
            ->requirePresence('swim_event_id', 'create')
            ->notEmptyString('swim_event_id');

        $validator
            ->nonNegativeInteger('swim_course_id')
            ->allowEmptyString('swim_course_id');

        $validator
            ->scalar('sub_event_name')
            ->maxLength('sub_event_name', 150)
            ->allowEmptyString('sub_event_name');

        $validator
            ->scalar('club_name')
            ->maxLength('club_name', 250)
            ->allowEmptyString('club_name');

        $validator
            ->scalar('club_code')
            ->maxLength('club_code', 10)
            ->allowEmptyString('club_code');

        $validator
            ->date('date')
            ->requirePresence('date', 'create')
            ->notEmptyDate('date');

        $validator
            ->nonNegativeInteger('time')
            ->allowEmptyString('time');

        $validator
            ->boolean('is_valid')
            ->notEmptyString('is_valid');

        $validator
            ->scalar('invalid_reason_code')
            ->maxLength('invalid_reason_code', 10)
            ->allowEmptyString('invalid_reason_code');

        $validator
            ->date('seed_time_date')
            ->allowEmptyDate('seed_time_date');

        $validator
            ->nonNegativeInteger('seed_time')
            ->allowEmptyString('seed_time');

        $validator
            ->integer('seed_time_improvement')
            ->allowEmptyString('seed_time_improvement');

        $validator
            ->scalar('notes')
            ->allowEmptyString('notes');

        $validator
            ->nonNegativeInteger('place')
            ->allowEmptyString('place');

        $validator
            ->boolean('is_personal_best')
            ->notEmptyString('is_personal_best');

        $validator
            ->boolean('counts_for_club_records')
            ->notEmptyString('counts_for_club_records');

        $validator
            ->boolean('club_records_locked')
            ->notEmptyString('club_records_locked');

        $validator
            ->boolean('splits_fetched')
            ->notEmptyString('splits_fetched');

        $validator
            ->boolean('is_editable')
            ->notEmptyString('is_editable');

        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        // At least one of meet_id or practice_id must be set
        $rules->add(
            function ($entity) {
                return !empty($entity->meet_id) || !empty($entity->practice_id);
            },
            'sourceRequired',
            [
                'errorField' => 'meet_id',
                'message'    => __('A time entry must be linked to a meet or a practice.'),
            ]
        );

        $rules->add($rules->existsIn('swim_age_group_id', 'SwimAgeGroups'));
        $rules->add($rules->existsIn('swim_gender_id',    'SwimGenders'));
        $rules->add($rules->existsIn('swim_event_id',     'SwimEvents'));
        $rules->add($rules->existsIn('meet_id',           'Meets'),           ['allowNullableNulls' => true]);
        $rules->add($rules->existsIn('practice_id',       'SeasonPractices'), ['allowNullableNulls' => true]);
        $rules->add($rules->existsIn('swim_course_id', 'SwimCourses'), ['allowNullableNulls' => true]);

        return $rules;
    }
}
