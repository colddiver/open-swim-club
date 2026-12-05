<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\ORM\RulesChecker;
use Cake\Validation\Validator;

/**
 * MeetRelayTeamMembers Model
 *
 * @property \App\Model\Table\MeetRelayTeamsTable&\Cake\ORM\Association\BelongsTo $MeetRelayTeams
 * @property \App\Model\Table\MeetSwimmersTable&\Cake\ORM\Association\BelongsTo $MeetSwimmers
 * @method \App\Model\Entity\MeetRelayTeamMember newEmptyEntity()
 * @method \App\Model\Entity\MeetRelayTeamMember newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetRelayTeamMember> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetRelayTeamMember get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetRelayTeamMember findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetRelayTeamMember patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetRelayTeamMember> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetRelayTeamMember|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetRelayTeamMember saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRelayTeamMember>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRelayTeamMember>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRelayTeamMember>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRelayTeamMember> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRelayTeamMember>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRelayTeamMember>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRelayTeamMember>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRelayTeamMember> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class MeetRelayTeamMembersTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_relay_team_members');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('MeetRelayTeams', [
            'foreignKey' => 'meet_relay_team_id',
            'joinType'   => 'INNER',
        ]);

        $this->belongsTo('MeetSwimmers', [
            'foreignKey' => 'meet_swimmer_id',
            'joinType'   => 'INNER',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->nonNegativeInteger('meet_relay_team_id')
            ->requirePresence('meet_relay_team_id', 'create')
            ->notEmptyString('meet_relay_team_id');

        $validator
            ->uuid('meet_swimmer_id')
            ->requirePresence('meet_swimmer_id', 'create')
            ->notEmptyString('meet_swimmer_id');

        $validator
            ->nonNegativeInteger('position')
            ->range('position', [1, 10])
            ->requirePresence('position', 'create')
            ->notEmptyString('position');

        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn('meet_relay_team_id', 'MeetRelayTeams'));
        $rules->add($rules->existsIn('meet_swimmer_id',    'MeetSwimmers'));

        // Enforce unique position within a team (no two swimmers in the same slot)
        $rules->addCreate($rules->isUnique(['meet_relay_team_id', 'position']));

        return $rules;
    }
}
