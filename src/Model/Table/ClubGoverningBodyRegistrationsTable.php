<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Locator\LocatorAwareTrait;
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
    use LocatorAwareTrait;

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

    /**
     * Who has been filed for a governing-body year, by the person's id.
     *
     * @return array<\Cake\Datasource\EntityInterface>
     */
    public function filedFor(int $yearId): array
    {
        return $this->find()
            ->where(['ClubGoverningBodyRegistrations.club_governing_body_year_id' => $yearId])
            ->all()
            ->indexBy('user_id')
            ->toArray();
    }

    public function isFiled(string $userId, int $yearId): bool
    {
        return $this->exists(['user_id' => $userId, 'club_governing_body_year_id' => $yearId]);
    }

    /**
     * File somebody for a year, or take the filing back. Every screen that does either does it here.
     *
     * A number of null is a screen that did not ask for one, and leaves the one on record; an empty
     * one was cleared.
     *
     * @return bool Whether anything changed.
     * @throws \Cake\ORM\Exception\PersistenceFailedException When the number cannot be stored.
     */
    public function record(int $yearId, string $userId, bool $registered, ?string $number = null): bool
    {
        $filed = $this->find()
            ->where(['user_id' => $userId, 'club_governing_body_year_id' => $yearId])
            ->first();
        if (!$registered) {
            if ($filed !== null) {
                $this->deleteOrFail($filed);
            }

            return $filed !== null;
        }

        $given = $number === null ? [] : ['registration_number' => trim($number) !== '' ? trim($number) : null];
        $filed = $filed !== null ? $this->patchEntity($filed, $given) : $this->newEntity($given + [
            'user_id' => $userId,
            'club_governing_body_year_id' => $yearId,
            'registered_on' => date('Y-m-d'),
        ]);
        $changed = $filed->isNew() || $filed->isDirty() || $filed->hasErrors();
        $this->saveOrFail($filed);

        return $changed;
    }

    /**
     * Each membership carries a copy of the answer, for the lists that show it on every row. This
     * writes it again for every season the year covers.
     */
    public function copyToMemberships(int $yearId): void
    {
        $memberships = $this->fetchTable('SeasonMemberships');
        $seasons = $memberships->getAssociation('Seasons')->find()
            ->select(['Seasons.id'])
            ->where(['Seasons.club_governing_body_year_id' => $yearId]);
        $filed = $this->find()->select(['user_id'])->where(['club_governing_body_year_id' => $yearId]);

        foreach ([[true, 'IN'], [false, 'NOT IN']] as [$registered, $in]) {
            // Only those it changes, each saved: what a member is charged for is in Change History.
            $changed = $memberships->find()->where([
                'SeasonMemberships.season_id IN' => $seasons,
                'SeasonMemberships.user_id ' . $in => $filed,
                // One that was never asked is neither yes nor no.
                'OR' => [
                    'SeasonMemberships.is_registered_with_governing_body' => !$registered,
                    'SeasonMemberships.is_registered_with_governing_body IS' => null,
                ],
            ])->all();
            foreach ($changed as $membership) {
                $memberships->saveOrFail(
                    $membership->set('is_registered_with_governing_body', $registered),
                    ['checkRules' => false],
                );
            }
        }
    }
}
