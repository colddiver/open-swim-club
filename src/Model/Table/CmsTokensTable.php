<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * CmsTokens Model
 *
 * @method \App\Model\Entity\CmsToken newEmptyEntity()
 * @method \App\Model\Entity\CmsToken newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsToken> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\CmsToken get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\CmsToken findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\CmsToken patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsToken> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\CmsToken|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\CmsToken saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\CmsToken>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsToken>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsToken>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsToken> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsToken>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsToken>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsToken>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsToken> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class CmsTokensTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('cms_tokens');
        $this->setDisplayField('token_key');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'translationTable' => 'content_translations',
            'defaultLocale'    => '',
            'fallbackLocale'   => true,
            'fields'           => ['value'],
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('token_key')
            ->maxLength('token_key', 100)
            ->requirePresence('token_key', 'create')
            ->notEmptyString('token_key')
            ->add('token_key', 'unique', [
                'rule'     => 'validateUnique',
                'provider' => 'table',
                'message'  => __('A token with this key already exists.'),
            ]);

        $validator
            ->scalar('type')
            ->maxLength('type', 10);

        $validator
            ->scalar('description')
            ->maxLength('description', 255)
            ->allowEmptyString('description');

        return $validator;
    }

    /**
     * Returns a [token_key => value] map for a given locale.
     */
    public function findAsTokenMap(\Cake\ORM\Query\SelectQuery $query, string $lang = 'en'): array
    {
        $result = [];
        foreach ($this->find('translations')->all() as $row) {
            $translations = $row->get('_translations') ?? [];
            $result[$row->token_key] =
                $translations[$lang]->value
                ?? $translations['en']->value
                ?? $row->value
                ?? '';
        }
        return $result;
    }
}
