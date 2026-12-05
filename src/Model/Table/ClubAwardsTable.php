<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Awards Model
 *
 * @property \App\Model\Table\ClubAwardRecipientsTable&\Cake\ORM\Association\HasMany $ClubAwardRecipients
 * @method \App\Model\Entity\ClubAward newEmptyEntity()
 * @method \App\Model\Entity\ClubAward newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubAward> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubAward get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubAward findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubAward patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubAward> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubAward|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubAward saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubAward>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubAward>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubAward>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubAward> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubAward>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubAward>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubAward>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubAward> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubAwardsTable extends Table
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

        $this->setTable('club_awards');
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

        $this->hasMany('ClubAwardRecipients', [
            'foreignKey' => 'club_award_id',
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
