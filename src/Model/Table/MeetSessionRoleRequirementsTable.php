<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetSessionRoleRequirements Model
 *
 * @property \App\Model\Table\MeetSessionsTable&\Cake\ORM\Association\BelongsTo $MeetSessions
 * @property \App\Model\Table\MeetRolesTable&\Cake\ORM\Association\BelongsTo $MeetRoles
 * @method \App\Model\Entity\MeetSessionRoleRequirement newEmptyEntity()
 * @method \App\Model\Entity\MeetSessionRoleRequirement newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetSessionRoleRequirement> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetSessionRoleRequirement get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetSessionRoleRequirement findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetSessionRoleRequirement patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetSessionRoleRequirement> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetSessionRoleRequirement|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetSessionRoleRequirement saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSessionRoleRequirement>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSessionRoleRequirement>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSessionRoleRequirement>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSessionRoleRequirement> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSessionRoleRequirement>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSessionRoleRequirement>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSessionRoleRequirement>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSessionRoleRequirement> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class MeetSessionRoleRequirementsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_session_role_requirements');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('MeetSessions', [
            'foreignKey' => 'meet_session_id',
        ]);

        $this->belongsTo('MeetRoles', [
            'foreignKey' => 'meet_role_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('meet_session_id')
            ->requirePresence('meet_session_id', 'create')
            ->notEmptyString('meet_session_id');

        $validator
            ->integer('meet_role_id')
            ->requirePresence('meet_role_id', 'create')
            ->notEmptyString('meet_role_id');

        $validator
            ->integer('required_count')
            ->greaterThanOrEqual('required_count', 1)
            ->requirePresence('required_count', 'create')
            ->notEmptyString('required_count');

        return $validator;
    }
}
