<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SeasonPracticeGuestDismissals Model
 *
 * Guest attendance somebody has looked at and decided is not the member it resembles; see
 * {@see \App\Service\GuestAttendanceMatches}. One row per guest row and member.
 *
 * @property \App\Model\Table\SeasonPracticeGuestsTable&\Cake\ORM\Association\BelongsTo $SeasonPracticeGuests
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @method \App\Model\Entity\SeasonPracticeGuestDismissal newEmptyEntity()
 * @method \App\Model\Entity\SeasonPracticeGuestDismissal newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonPracticeGuestDismissal> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SeasonPracticeGuestDismissal get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SeasonPracticeGuestDismissal findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SeasonPracticeGuestDismissal patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonPracticeGuestDismissal> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SeasonPracticeGuestDismissal|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SeasonPracticeGuestDismissal saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonPracticeGuestDismissal>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonPracticeGuestDismissal>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonPracticeGuestDismissal>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonPracticeGuestDismissal> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonPracticeGuestDismissal>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonPracticeGuestDismissal>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonPracticeGuestDismissal>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonPracticeGuestDismissal> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class SeasonPracticeGuestDismissalsTable extends Table
{
    /**
     * Initialize method
     *
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('season_practice_guest_dismissals');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        // `created` only: a dismissal is never edited, and the table has no `modified`.
        $this->addBehavior('Timestamp', [
            'events' => ['Model.beforeSave' => ['created' => 'new']],
        ]);

        $this->belongsTo('SeasonPracticeGuests', [
            'foreignKey' => 'season_practice_guest_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
            'joinType' => 'INNER',
        ]);
    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->nonNegativeInteger('season_practice_guest_id')
            ->requirePresence('season_practice_guest_id', 'create')
            ->notEmptyString('season_practice_guest_id');

        $validator
            ->scalar('user_id')
            ->maxLength('user_id', 36)
            ->requirePresence('user_id', 'create')
            ->notEmptyString('user_id');

        $validator
            ->scalar('created_by')
            ->maxLength('created_by', 36)
            ->allowEmptyString('created_by');

        return $validator;
    }

    /**
     * Returns a rules checker object that will be used for validating
     * application integrity.
     *
     * One answer per guest row and member: the same question asked twice is already answered.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            $rules->isUnique(['season_practice_guest_id', 'user_id']),
            ['errorField' => 'user_id'],
        );

        return $rules;
    }
}
