<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Service\ServableImage;
use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ClubAssets Model
 *
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @method \App\Model\Entity\ClubAsset newEmptyEntity()
 * @method \App\Model\Entity\ClubAsset newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubAsset> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubAsset get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubAsset findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubAsset patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubAsset> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubAsset|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubAsset saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubAsset>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubAsset>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubAsset>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubAsset> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubAsset>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubAsset>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubAsset>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubAsset> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 * @mixin \App\Model\Behavior\PhotoCleanupBehavior
 * @mixin \Proffer\Model\Behavior\ProfferBehavior
 */
class ClubAssetsTable extends Table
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

        $this->setTable('club_assets');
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
        $this->addBehavior('PhotoCleanup', ['priority' => 5]);
        $this->addBehavior('Proffer.Proffer', [
            'photo' => [
                'root'            => WWW_ROOT . 'files',
                'dir'             => 'photo_dir',
                'skipEmpty'       => true,
                // Stored under the type its bytes say, by a name Proffer chooses.
                'accept'          => [ServableImage::class, 'extensionOfFile'],
                // Photographs of people: no GPS position, no camera serial, on any route in.
                'stripMetadata'   => true,
                'uncleanMessage'  => ServableImage::uncleanMessage(...),
                'thumbnailSizes'  => [
                    'square' => ['w' => 300, 'h' => 300, 'jpeg_quality' => 90],
                ],
                'thumbnailMethod' => 'gd',
            ],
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
    public function validationDefault(Validator $validator): \Cake\Validation\Validator
    {
        $validator
            ->nonNegativeInteger('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->nonNegativeInteger('quantity')
            ->requirePresence('quantity', 'create')
            ->notEmptyString('quantity');

        $validator
            ->numeric('unit_purchase_price')
            ->allowEmptyString('unit_purchase_price');

        $validator
            ->date('purchase_date')
            ->allowEmptyDate('purchase_date');

        $validator
            ->scalar('serial_number')
            ->maxLength('serial_number', 100)
            ->allowEmptyString('serial_number');

        $validator
            ->boolean('is_discarded')
            ->allowEmptyString('is_discarded');

        $validator
            ->date('discarded_date')
            ->allowEmptyDate('discarded_date');

        // An upload at this point, not the stored name: `scalar` refused every photo ever chosen.
        $validator
            ->allowEmptyString('photo')
            ->add('photo', 'received', [
                'rule' => fn($value): bool => ServableImage::wasReceived($value),
                'message' => __('The photo did not arrive whole. It may be larger than the limit; try a smaller one.'),
                'last' => true,
            ])
            ->add('photo', 'image', [
                'rule' => fn($value): bool => ServableImage::isAcceptableUpload($value),
                'message' => __('The photo must be a JPEG, PNG, GIF or WebP image.'),
            ]);

        $validator
            ->scalar('user_id')
            ->requirePresence('user_id', 'create')
            ->notEmptyString('user_id');

        $validator
            ->nonNegativeInteger('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->nonNegativeInteger('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }
    /**
     * Returns a rules checker object that will be used for validating
     * application integrity.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): \Cake\ORM\RulesChecker
    {
        $rules->add($rules->existsIn('user_id', 'Users'), ['errorField' => 'user_id']);

        return $rules;
    }
}
