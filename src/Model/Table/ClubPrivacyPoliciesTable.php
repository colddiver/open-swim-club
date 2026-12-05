<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * PrivacyReleases Model
 *
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\HasMany $Users
 * @method \App\Model\Entity\ClubPrivacyPolicy newEmptyEntity()
 * @method \App\Model\Entity\ClubPrivacyPolicy newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubPrivacyPolicy> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubPrivacyPolicy get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubPrivacyPolicy findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubPrivacyPolicy patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubPrivacyPolicy> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubPrivacyPolicy|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubPrivacyPolicy saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubPrivacyPolicy>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubPrivacyPolicy>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubPrivacyPolicy>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubPrivacyPolicy> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubPrivacyPolicy>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubPrivacyPolicy>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubPrivacyPolicy>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubPrivacyPolicy> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubPrivacyPoliciesTable extends Table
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

        $this->setTable('club_privacy_policies');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['description'],
        ]);

        $this->hasMany('Users', [
            'foreignKey' => 'club_privacy_policy_id',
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
            ->nonNegativeInteger('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->nonNegativeInteger('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->nonNegativeInteger('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }

    //Custom finder methods
    /** Returns the most recently published policy version. */
    public function findLatest(Query $query): Query
    {
        return $query->orderByDesc('ClubPrivacyPolicies.id')->limit(1);
    }
}
