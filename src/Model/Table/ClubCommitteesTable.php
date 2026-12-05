<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Committees Model
 *
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @property \App\Model\Table\ClubCommitteeMembersTable&\Cake\ORM\Association\HasMany $ClubCommitteeMembers
 * @property \App\Model\Table\ClubCommitteeObjectivesTable&\Cake\ORM\Association\HasMany $ClubCommitteeObjectives
 * @property \App\Model\Table\ClubEventsTable&\Cake\ORM\Association\HasMany $ClubEvents
 * @method \App\Model\Entity\ClubCommittee newEmptyEntity()
 * @method \App\Model\Entity\ClubCommittee newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubCommittee> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubCommittee get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubCommittee findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubCommittee patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubCommittee> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubCommittee|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubCommittee saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCommittee>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCommittee>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCommittee>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCommittee> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCommittee>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCommittee>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCommittee>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCommittee> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubCommitteesTable extends Table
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

        $this->setTable('club_committees');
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

        $this->belongsTo('Seasons', [
            'foreignKey' => 'season_id',
            'joinType'   => 'LEFT',
        ]);

        $this->hasMany('ClubCommitteeMembers', [
            'foreignKey'       => 'club_committee_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('ClubCommitteeObjectives', [
            'foreignKey'       => 'club_committee_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('ClubEvents', [
            'foreignKey'       => 'club_committee_id',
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
            ->nonNegativeInteger('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->nonNegativeInteger('season_id')
            ->allowEmptyString('season_id');

        $validator
            ->nonNegativeInteger('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->nonNegativeInteger('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }
}
