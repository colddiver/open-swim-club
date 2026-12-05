<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ClubBylawDocs Model
 *
 * @method \App\Model\Entity\ClubBylawDoc newEmptyEntity()
 * @method \App\Model\Entity\ClubBylawDoc newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubBylawDoc> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubBylawDoc get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubBylawDoc findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubBylawDoc patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubBylawDoc> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubBylawDoc|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubBylawDoc saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubBylawDoc>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubBylawDoc>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubBylawDoc>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubBylawDoc> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubBylawDoc>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubBylawDoc>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubBylawDoc>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubBylawDoc> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubBylawDocsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('club_bylaw_docs');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            'fields'           => ['title', 'body'],
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->nonNegativeInteger('id')
            ->allowEmptyString('id', null, 'create');

        return $validator;
    }
}
