<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ClubGoverningBodyRegistrations Model
 *
 * @property \App\Model\Table\ClubGoverningBodyYearsTable&\Cake\ORM\Association\BelongsTo $ClubGoverningBodyYears
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @method \App\Model\Entity\ClubGoverningBodyRegistration newEmptyEntity()
 * @method \App\Model\Entity\ClubGoverningBodyRegistration newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubGoverningBodyRegistration> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubGoverningBodyRegistration get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubGoverningBodyRegistration findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubGoverningBodyRegistration patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubGoverningBodyRegistration> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubGoverningBodyRegistration|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubGoverningBodyRegistration saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubGoverningBodyRegistration>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubGoverningBodyRegistration>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubGoverningBodyRegistration>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubGoverningBodyRegistration> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubGoverningBodyRegistration>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubGoverningBodyRegistration>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubGoverningBodyRegistration>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubGoverningBodyRegistration> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class ClubGoverningBodyRegistrationsTable extends Table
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

        $this->setTable('club_governing_body_registrations');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('ClubGoverningBodyYears', [
            'foreignKey' => 'club_governing_body_year_id',
        ]);

        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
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
            ->uuid('user_id')
            ->requirePresence('user_id', 'create')
            ->notEmptyString('user_id');

        $validator
            ->nonNegativeInteger('club_governing_body_year_id')
            ->requirePresence('club_governing_body_year_id', 'create')
            ->notEmptyString('club_governing_body_year_id');

        $validator
            ->date('registered_on')
            ->requirePresence('registered_on', 'create')
            ->notEmptyDate('registered_on');

        $validator
            ->scalar('registration_number')
            ->maxLength('registration_number', 100)
            ->allowEmptyString('registration_number');

        return $validator;
    }
}
