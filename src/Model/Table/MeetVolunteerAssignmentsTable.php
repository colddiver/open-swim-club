<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetVolunteerAssignments Model
 *
 * @property \App\Model\Table\MeetVolunteersTable&\Cake\ORM\Association\BelongsTo $MeetVolunteers
 * @property \App\Model\Table\MeetSessionsTable&\Cake\ORM\Association\BelongsTo $MeetSessions
 * @property \App\Model\Table\MeetRolesTable&\Cake\ORM\Association\BelongsTo $MeetRoles
 * @method \App\Model\Entity\MeetVolunteerAssignment newEmptyEntity()
 * @method \App\Model\Entity\MeetVolunteerAssignment newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetVolunteerAssignment> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetVolunteerAssignment get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetVolunteerAssignment findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetVolunteerAssignment patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetVolunteerAssignment> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetVolunteerAssignment|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetVolunteerAssignment saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetVolunteerAssignment>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetVolunteerAssignment>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetVolunteerAssignment>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetVolunteerAssignment> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetVolunteerAssignment>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetVolunteerAssignment>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetVolunteerAssignment>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetVolunteerAssignment> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class MeetVolunteerAssignmentsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_volunteer_assignments');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('MeetVolunteers', [
            'foreignKey' => 'meet_volunteer_id',
        ]);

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
            ->integer('meet_volunteer_id')
            ->requirePresence('meet_volunteer_id', 'create')
            ->notEmptyString('meet_volunteer_id');

        $validator
            ->integer('meet_session_id')
            ->requirePresence('meet_session_id', 'create')
            ->notEmptyString('meet_session_id');

        $validator
            ->integer('meet_role_id')
            ->requirePresence('meet_role_id', 'create')
            ->notEmptyString('meet_role_id');

        $validator
            ->boolean('require_evaluation')
            ->allowEmptyString('require_evaluation');

        return $validator;
    }
}
