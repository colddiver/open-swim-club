<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * EmailTemplates Model
 *
 * @property \App\Model\Table\EmailLogsTable&\Cake\ORM\Association\HasMany $EmailLogs
 * @method \App\Model\Entity\EmailTemplate newEmptyEntity()
 * @method \App\Model\Entity\EmailTemplate newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\EmailTemplate> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\EmailTemplate get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\EmailTemplate findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\EmailTemplate patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\EmailTemplate> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\EmailTemplate|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\EmailTemplate saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\EmailTemplate>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailTemplate>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\EmailTemplate>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailTemplate> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\EmailTemplate>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailTemplate>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\EmailTemplate>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailTemplate> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class EmailTemplatesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('email_templates');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'translationTable' => 'content_translations',
            'defaultLocale'    => '',
            'fallbackLocale'   => true,
            'fields'           => ['subject', 'default_body'],
        ]);

        $this->hasMany('EmailLogs', [
            'foreignKey' => 'email_template_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('slug')
            ->maxLength('slug', 100)
            ->requirePresence('slug', 'create')
            ->notEmptyString('slug')
            ->add('slug', 'unique', [
                'rule'     => 'validateUnique',
                'provider' => 'table',
                'message'  => __('A template with this slug already exists.'),
            ]);

        $validator
            ->scalar('name')
            ->maxLength('name', 200)
            ->requirePresence('name', 'create')
            ->notEmptyString('name');

        $validator
            ->inList('category', ['system', 'group', 'newsletter'])
            ->requirePresence('category', 'create')
            ->notEmptyString('category');

        $validator
            ->scalar('description')
            ->allowEmptyString('description');

        $validator
            ->scalar('body_html')
            ->requirePresence('body_html', 'create')
            ->notEmptyString('body_html')
            ->add('body_html', 'hasBodyToken', [
                'rule'    => function ($value) { return str_contains($value, '{{body}}'); },
                'message' => __('The template shell must contain the {{body}} token where message content will be injected.'),
            ]);

        $validator
            ->scalar('subject')
            ->maxLength('subject', 300)
            ->allowEmptyString('subject');

        $validator
            ->scalar('default_body')
            ->allowEmptyString('default_body');

        $validator
            ->boolean('is_active');

        return $validator;
    }

    /**
     * Load a template by slug, including all locale translations.
     * Returns null if not found or inactive.
     */
    public function findBySlug(string $slug, bool $includeInactive = false): ?\App\Model\Entity\EmailTemplate
    {
        $conditions = ['EmailTemplates.slug' => $slug];
        if (!$includeInactive) {
            $conditions['EmailTemplates.is_active'] = true;
        }
        return $this->find('translations')
            ->where($conditions)
            ->first();
    }
}
