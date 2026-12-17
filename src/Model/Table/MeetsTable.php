<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Rule\AllowedAddress;
use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;

/**
 * Meets Model
 *
 * @property \App\Model\Table\PlaceTypesTable&\Cake\ORM\Association\BelongsTo $PlaceTypes
 * @property \App\Model\Table\PlacesTable&\Cake\ORM\Association\BelongsTo $Places
 * @property \App\Model\Table\SwimCoursesTable&\Cake\ORM\Association\BelongsTo $SwimCourses
 * @property \App\Model\Table\MeetSessionsTable&\Cake\ORM\Association\HasMany $MeetSessions
 * @property \App\Model\Table\MeetFeesTable&\Cake\ORM\Association\HasMany $MeetFees
 * @property \App\Model\Table\MeetRuleGroupsTable&\Cake\ORM\Association\HasMany $MeetRuleGroups
 * @property \App\Model\Table\MeetSwimmersTable&\Cake\ORM\Association\HasMany $MeetSwimmers
 * @property \App\Model\Table\SwimTimeEntriesTable&\Cake\ORM\Association\HasMany $SwimTimeEntries
 * @property \App\Model\Table\MeetFilesTable&\Cake\ORM\Association\HasMany $MeetFiles
 * @property \App\Model\Table\MeetExternalIdsTable&\Cake\ORM\Association\HasMany $MeetExternalIds
 * @property \App\Model\Table\MeetVolunteersTable&\Cake\ORM\Association\HasMany $MeetVolunteers
 * @property \App\Model\Table\MeetParticipantsTable&\Cake\ORM\Association\HasMany $MeetParticipants
 * @property \App\Model\Table\StoreGroupOrdersTable&\Cake\ORM\Association\HasMany $StoreGroupOrders
 * @property \App\Model\Table\StoreProductsTable&\Cake\ORM\Association\BelongsToMany $StoreProducts
 * @method \App\Model\Entity\Meet newEmptyEntity()
 * @method \App\Model\Entity\Meet newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\Meet> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\Meet get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Meet findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\Meet patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\Meet> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\Meet|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Meet saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\Meet>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Meet>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Meet>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Meet> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Meet>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Meet>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Meet>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Meet> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Proffer\Model\Behavior\ProfferBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class MeetsTable extends Table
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

        $this->setTable('meets');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Proffer.Proffer', [
            'meet_package_file' => [
                'root'      => WWW_ROOT . 'files',
                'dir'       => 'meet_package_dir',
                'skipEmpty' => true,
                // The meet's other files, and its earlier versions, are in the same place (MeetFiles).
                'othersFolders' => fn(): array => TableRegistry::getTableLocator()->get('MeetFiles')->unhydratedFind()
                    ->select(['dir'])->where(['dir IS NOT' => null])->all()->extract('dir')->toList(),
            ],
        ]);
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'ContentTranslations',
            'fallbackLocale' => true,
            'fields' => ['name', 'description', 'url'],
        ]);

        $this->belongsTo('PlaceTypes', [
            'foreignKey' => 'place_type_id',
            'joinType'   => 'LEFT',
        ]);

        $this->belongsTo('Places', [
            'foreignKey' => 'place_id',
            'joinType'   => 'LEFT',
        ]);

        $this->belongsTo('SwimCourses', [
            'foreignKey' => 'swim_course_id',
            'joinType'   => 'LEFT',
        ]);

        $this->hasMany('MeetSessions', [
            'foreignKey' => 'meet_id',
            'dependent' => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('MeetFees', [
            'foreignKey'       => 'meet_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        // MeetEventCombos moved to MeetSession context — see MeetSessionsTable

        $this->hasMany('MeetRuleGroups', [
            'foreignKey'       => 'meet_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('MeetSwimmers', [
            'foreignKey'       => 'meet_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        // Read-side associations only — deliberately NOT dependent, so meet
        // deletion behaviour is unchanged: swim_time_entries still holds a
        // RESTRICT foreign key to meets, and meet_external_ids has none at all.
        // They exist so swim-entry lookups can be expressed as joins instead of
        // raw SQL; marking them dependent would silently start cascading.
        $this->hasMany('SwimTimeEntries', [
            'foreignKey' => 'meet_id',
        ]);

        $this->hasMany('MeetExternalIds', [
            'foreignKey' => 'meet_id',
        ]);

        // The host's files: deleted with the meet, each taking its folder (MeetFilesTable::afterDelete).
        $this->hasMany('MeetFiles', [
            'foreignKey'       => 'meet_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('MeetVolunteers', [
            'foreignKey'       => 'meet_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('MeetParticipants', [
            'foreignKey'       => 'meet_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('StoreGroupOrders', [
            'foreignKey'       => 'meet_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->belongsToMany('StoreProducts', [
            'joinTable'        => 'store_products_meets',
            'foreignKey'       => 'meet_id',
            'targetForeignKey' => 'store_product_id',
            'dependent'        => true,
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
            ->dateTime('start_datetime')
            ->allowEmptyDateTime('start_datetime');

        $validator
            ->dateTime('end_datetime')
            ->allowEmptyDateTime('end_datetime');

        $validator
            ->dateTime('registration_deadline')
            ->allowEmptyDateTime('registration_deadline');

        $validator
            ->dateTime('registration_change_deadline')
            ->allowEmptyDateTime('registration_change_deadline');

        $validator
            ->scalar('manager_name')
            ->maxLength('manager_name', 200)
            ->allowEmptyString('manager_name');

        $validator
            ->email('manager_email')
            ->maxLength('manager_email', 200)
            ->allowEmptyString('manager_email');

        $validator
            ->inList('age_rule', ['age_on_dec31', 'age_on_start_date', 'age_on_specific_date'])
            ->allowEmptyString('age_rule');

        $validator
            ->date('age_rule_date')
            ->allowEmptyDate('age_rule_date');

        $validator
            ->allowEmptyString('place_id')
            ->nonNegativeInteger('place_id');

        $validator
            ->allowEmptyString('swim_course_id')
            ->nonNegativeInteger('swim_course_id');

        $validator
            ->boolean('is_externally_hosted')
            ->notEmptyString('is_externally_hosted');

        $validator
            ->boolean('has_club_registration')
            ->notEmptyString('has_club_registration');

        $validator
            ->scalar('url')
            ->maxLength('url', 500)
            ->allowEmptyString('url');

        $validator
            ->decimal('per_meet_sanction_fee')
            ->allowEmptyString('per_meet_sanction_fee');

        $validator
            ->decimal('per_swimmer_fee')
            ->allowEmptyString('per_swimmer_fee');

        $validator
            ->boolean('is_published')
            ->allowEmptyString('is_published');

        $validator
            ->boolean('is_test')
            ->allowEmptyString('is_test');

        $validator
            ->scalar('meet_package_file')
            ->maxLength('meet_package_file', 255)
            ->allowEmptyString('meet_package_file');

        $validator
            ->scalar('meet_package_dir')
            ->maxLength('meet_package_dir', 255)
            ->allowEmptyString('meet_package_dir');

        $validator
            ->nonNegativeInteger('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->nonNegativeInteger('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(new AllowedAddress('url'), 'urlIsAnAddress', [
            'errorField' => 'url',
            'message' => __('Use a web address that starts with https://.'),
        ]);

        return $rules;
    }
}
