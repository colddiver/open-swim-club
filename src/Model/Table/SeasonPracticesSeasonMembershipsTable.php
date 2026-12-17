<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SeasonPracticesSeasonMemberships Model
 *
 * Junction table between season_practices and season_memberships.
 * Tracks attendance and, optionally, which lane the swimmer used.
 *
 * @property \App\Model\Table\SeasonPracticesTable&\Cake\ORM\Association\BelongsTo $SeasonPractices
 * @property \App\Model\Table\SeasonMembershipsTable&\Cake\ORM\Association\BelongsTo $SeasonMemberships
 */
class SeasonPracticesSeasonMembershipsTable extends Table
{
    use OnceOnlyTrait;

    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('season_practices_season_memberships');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->belongsTo('SeasonPractices', [
            'foreignKey' => 'season_practice_id',
            'joinType'   => 'INNER',
        ]);

        $this->belongsTo('SeasonMemberships', [
            'foreignKey' => 'season_membership_id',
            'joinType'   => 'INNER',
        ]);
    }

    /**
     * Default validation rules.
     *
     * NOTE: Upper-bound lane validation (lane <= facility.lanes) must be performed
     * at the controller/service level after loading the associated facility.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->nonNegativeInteger('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->nonNegativeInteger('season_practice_id')
            ->requirePresence('season_practice_id', 'create')
            ->notEmptyString('season_practice_id');

        $validator
            ->uuid('season_membership_id')
            ->requirePresence('season_membership_id', 'create')
            ->notEmptyString('season_membership_id');

        $validator
            ->nonNegativeInteger('lane')
            ->allowEmptyString('lane');

        return $validator;
    }

    /**
     * Returns a rules checker object that will be used for validating
     * application integrity.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn('season_practice_id', 'SeasonPractices'), ['errorField' => 'season_practice_id']);
        $rules->add($rules->existsIn('season_membership_id', 'SeasonMemberships'), ['errorField' => 'season_membership_id']);

        return $rules;
    }

    protected function onceOnlyField(string $message): string
    {
        return 'season_membership_id';
    }
}
