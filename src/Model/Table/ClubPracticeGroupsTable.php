<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ClubPracticeGroups Model
 *
 * @property \App\Model\Table\SeasonPracticesTable&\Cake\ORM\Association\BelongsToMany $SeasonPractices
 * @property \App\Model\Table\SeasonMembershipPackagesTable&\Cake\ORM\Association\BelongsToMany $SeasonMembershipPackages
 * @property \App\Model\Table\SeasonMembershipsTable&\Cake\ORM\Association\HasMany $SeasonMemberships
 * @method \App\Model\Entity\ClubPracticeGroup newEmptyEntity()
 * @method \App\Model\Entity\ClubPracticeGroup newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubPracticeGroup> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubPracticeGroup get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubPracticeGroup findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubPracticeGroup patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubPracticeGroup> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubPracticeGroup|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubPracticeGroup saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubPracticeGroup>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubPracticeGroup>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubPracticeGroup>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubPracticeGroup> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubPracticeGroup>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubPracticeGroup>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubPracticeGroup>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubPracticeGroup> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubPracticeGroupsTable extends Table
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

        $this->setTable('club_practice_groups');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['name', 'description'],
        ]);

        $this->belongsToMany('SeasonPractices', [
            'through'          => 'ClubPracticeGroupsSeasonPractices',
            'foreignKey'       => 'club_practice_group_id',
            'targetForeignKey' => 'season_practice_id',
        ]);

        $this->belongsToMany('SeasonMembershipPackages', [
            'joinTable'        => 'season_membership_package_practice_groups',
            'foreignKey'       => 'club_practice_group_id',
            'targetForeignKey' => 'season_membership_package_id',
        ]);

        $this->hasMany('SeasonMemberships', [
            'foreignKey' => 'club_practice_group_id',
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
        // 'name' and 'description' are translatable (EAV only — no physical column).
        // Validation for their content is handled at the form/element level.

        $validator
            ->nonNegativeInteger('sort_order')
            ->allowEmptyString('sort_order');

        $validator
            ->scalar('color')
            ->maxLength('color', 7)
            ->allowEmptyString('color');

        return $validator;
    }
}
