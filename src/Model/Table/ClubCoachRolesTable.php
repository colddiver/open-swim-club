<?php
declare(strict_types=1);
namespace App\Model\Table;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ClubCoachRoles Model
 *
 * @method \App\Model\Entity\ClubCoachRole newEmptyEntity()
 * @method \App\Model\Entity\ClubCoachRole newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubCoachRole> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubCoachRole get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubCoachRole findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubCoachRole patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubCoachRole> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubCoachRole|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubCoachRole saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCoachRole>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCoachRole>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCoachRole>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCoachRole> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCoachRole>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCoachRole>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubCoachRole>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubCoachRole> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubCoachRolesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('club_coach_roles');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['name'],
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        return $validator;
    }
}
