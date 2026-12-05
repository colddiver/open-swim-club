<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ClubLiabilityWaivers Model
 *
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\HasMany $Seasons
 * @method \App\Model\Entity\ClubLiabilityWaiver newEmptyEntity()
 * @method \App\Model\Entity\ClubLiabilityWaiver newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubLiabilityWaiver> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubLiabilityWaiver get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubLiabilityWaiver findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubLiabilityWaiver patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubLiabilityWaiver> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubLiabilityWaiver|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubLiabilityWaiver saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubLiabilityWaiver>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubLiabilityWaiver>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubLiabilityWaiver>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubLiabilityWaiver> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubLiabilityWaiver>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubLiabilityWaiver>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubLiabilityWaiver>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubLiabilityWaiver> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubLiabilityWaiversTable extends Table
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

        $this->setTable('club_liability_waivers');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['waiver_body'],
        ]);

        $this->hasMany('Seasons', [
            'foreignKey' => 'club_liability_waiver_id',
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

        return $validator;
    }
}
