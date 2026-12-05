<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetRoles Model
 *
 * @property \App\Model\Table\MeetSessionRoleRequirementsTable&\Cake\ORM\Association\HasMany $MeetSessionRoleRequirements
 * @property \App\Model\Table\MeetVolunteerAssignmentsTable&\Cake\ORM\Association\HasMany $MeetVolunteerAssignments
 * @method \App\Model\Entity\MeetRole newEmptyEntity()
 * @method \App\Model\Entity\MeetRole newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetRole> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetRole get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetRole findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetRole patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetRole> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetRole|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetRole saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRole>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRole>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRole>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRole> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRole>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRole>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRole>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRole> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class MeetRolesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_roles');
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

        $this->hasMany('MeetSessionRoleRequirements', [
            'foreignKey' => 'meet_role_id',
        ]);

        $this->hasMany('MeetVolunteerAssignments', [
            'foreignKey' => 'meet_role_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->boolean('is_core_official')
            ->allowEmptyString('is_core_official');

        $validator
            ->nonNegativeInteger('number_required')
            ->allowEmptyString('number_required');

        $validator
            ->boolean('per_session')
            ->notEmptyString('per_session');

        $validator
            ->boolean('per_pool_lane')
            ->notEmptyString('per_pool_lane');

        return $validator;
    }
}
