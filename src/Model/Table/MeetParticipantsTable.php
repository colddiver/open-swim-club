<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;
use Cake\ORM\RulesChecker;

/**
 * MeetParticipants Model
 *
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @property \App\Model\Table\MeetsTable&\Cake\ORM\Association\BelongsTo $Meets
 * @method \App\Model\Entity\MeetParticipant newEmptyEntity()
 * @method \App\Model\Entity\MeetParticipant newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetParticipant> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetParticipant get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetParticipant findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetParticipant patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetParticipant> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetParticipant|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetParticipant saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetParticipant>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetParticipant>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetParticipant>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetParticipant> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetParticipant>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetParticipant>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetParticipant>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetParticipant> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class MeetParticipantsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_participants');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
            'joinType'   => 'INNER',
        ]);

        $this->belongsTo('Meets', [
            'foreignKey' => 'meet_id',
            'joinType'   => 'INNER',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->uuid('user_id')
            ->requirePresence('user_id', 'create')
            ->notEmptyString('user_id');

        $validator
            ->nonNegativeInteger('meet_id')
            ->requirePresence('meet_id', 'create')
            ->notEmptyString('meet_id');

        $validator->boolean('is_attending')->notEmptyString('is_attending');
        $validator->boolean('is_needing_transportation')->allowEmptyString('is_needing_transportation');
        $validator->boolean('is_providing_transportation')->allowEmptyString('is_providing_transportation');

        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn('user_id', 'Users'), ['errorField' => 'user_id']);
        $rules->add($rules->existsIn('meet_id', 'Meets'), ['errorField' => 'meet_id']);
        $rules->addCreate($rules->isUnique(['user_id', 'meet_id']), ['errorField' => 'user_id']);

        return $rules;
    }
}
