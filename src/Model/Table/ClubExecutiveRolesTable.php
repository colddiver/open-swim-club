<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ClubRoles Model
 *
 * @property \App\Model\Table\ClubExecutivesTable&\Cake\ORM\Association\HasMany $ClubExecutives
 * @method \App\Model\Entity\ClubExecutiveRole newEmptyEntity()
 * @method \App\Model\Entity\ClubExecutiveRole newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubExecutiveRole> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubExecutiveRole get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubExecutiveRole findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubExecutiveRole patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubExecutiveRole> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubExecutiveRole|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubExecutiveRole saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExecutiveRole>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExecutiveRole>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExecutiveRole>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExecutiveRole> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExecutiveRole>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExecutiveRole>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExecutiveRole>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExecutiveRole> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubExecutiveRolesTable extends Table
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

        $this->setTable('club_executive_roles');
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

        // The column is club_executive_role_id; `club_role_id` does not exist.
        $this->hasMany('ClubExecutives', [
            'foreignKey' => 'club_executive_role_id',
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
}
