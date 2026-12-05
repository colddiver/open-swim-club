<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetVolunteers Model
 *
 * @property \App\Model\Table\MeetsTable&\Cake\ORM\Association\BelongsTo $Meets
 * @property \App\Model\Table\MeetVolunteerAssignmentsTable&\Cake\ORM\Association\HasMany $MeetVolunteerAssignments
 * @method \App\Model\Entity\MeetVolunteer newEmptyEntity()
 * @method \App\Model\Entity\MeetVolunteer newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetVolunteer> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetVolunteer get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetVolunteer findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetVolunteer patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetVolunteer> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetVolunteer|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetVolunteer saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetVolunteer>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetVolunteer>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetVolunteer>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetVolunteer> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetVolunteer>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetVolunteer>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetVolunteer>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetVolunteer> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class MeetVolunteersTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_volunteers');
        $this->setDisplayField('last_name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Meets', [
            'foreignKey' => 'meet_id',
        ]);

        $this->hasMany('MeetVolunteerAssignments', [
            'foreignKey' => 'meet_volunteer_id',
            'dependent' => true,
            'cascadeCallbacks' => true,
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('meet_id')
            ->requirePresence('meet_id', 'create')
            ->notEmptyString('meet_id');

        $validator
            ->scalar('first_name')
            ->maxLength('first_name', 80)
            ->requirePresence('first_name', 'create')
            ->notEmptyString('first_name');

        $validator
            ->scalar('last_name')
            ->maxLength('last_name', 80)
            ->requirePresence('last_name', 'create')
            ->notEmptyString('last_name');

        $validator
            ->email('email')
            ->maxLength('email', 150)
            ->requirePresence('email', 'create')
            ->notEmptyString('email');

        $validator
            ->scalar('city')
            ->allowEmptyString('city');

        $validator
            ->scalar('phone')
            ->allowEmptyString('phone');

        $validator
            ->scalar('comments')
            ->allowEmptyString('comments');

        return $validator;
    }
}
