<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SeasonMembershipGroupHistory Model
 *
 * @property \App\Model\Table\SeasonMembershipsTable&\Cake\ORM\Association\BelongsTo $SeasonMemberships
 * @property \App\Model\Table\ClubPracticeGroupsTable&\Cake\ORM\Association\BelongsTo $FromClubPracticeGroup
 * @property \App\Model\Table\ClubPracticeGroupsTable&\Cake\ORM\Association\BelongsTo $ToClubPracticeGroup
 * @method \App\Model\Entity\SeasonMembershipGroupHistory newEmptyEntity()
 * @method \App\Model\Entity\SeasonMembershipGroupHistory newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonMembershipGroupHistory> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipGroupHistory get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SeasonMembershipGroupHistory findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipGroupHistory patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonMembershipGroupHistory> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipGroupHistory|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipGroupHistory saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipGroupHistory>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipGroupHistory>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipGroupHistory>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipGroupHistory> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipGroupHistory>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipGroupHistory>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipGroupHistory>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipGroupHistory> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class SeasonMembershipGroupHistoryTable extends Table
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

        $this->setTable('season_membership_group_history');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['reason'],
        ]);

        $this->belongsTo('SeasonMemberships', [
            'foreignKey' => 'season_membership_id',
        ]);

        $this->belongsTo('FromClubPracticeGroup', [
            'className'  => 'ClubPracticeGroups',
            'foreignKey' => 'from_group_id',
        ]);

        $this->belongsTo('ToClubPracticeGroup', [
            'className'  => 'ClubPracticeGroups',
            'foreignKey' => 'to_group_id',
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
            ->uuid('season_membership_id')
            ->requirePresence('season_membership_id', 'create')
            ->notEmptyString('season_membership_id');

        $validator
            ->dateTime('changed_at')
            ->requirePresence('changed_at', 'create')
            ->notEmptyDateTime('changed_at');

        return $validator;
    }
}
