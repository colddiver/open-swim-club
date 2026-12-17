<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Service\Email\EmailEventRegistry;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\Validation\Validation;
use Cake\Validation\Validator;

/**
 * EmailTriggers model.
 *
 * Admin-configurable rules that drive the EmailDispatcher. `name` and
 * `description` are translatable (EavStrategy → content_translations), matching
 * the rest of the app's i18n.
 *
 * @property \App\Model\Table\EmailTemplatesTable&\Cake\ORM\Association\BelongsTo $EmailTemplates
 * @method \App\Model\Entity\EmailTrigger newEmptyEntity()
 * @method \App\Model\Entity\EmailTrigger newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\EmailTrigger> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\EmailTrigger get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\EmailTrigger findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\EmailTrigger patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\EmailTrigger> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\EmailTrigger|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\EmailTrigger saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\EmailTrigger>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailTrigger>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\EmailTrigger>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailTrigger> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\EmailTrigger>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailTrigger>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\EmailTrigger>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailTrigger> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class EmailTriggersTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('email_triggers');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'translationTable' => 'content_translations',
            'defaultLocale'    => '',
            'fallbackLocale'   => true,
            'fields'           => ['name'],
        ]);

        $this->belongsTo('EmailTemplates', [
            'foreignKey' => 'email_template_id',
            'joinType'   => 'LEFT',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('event_key')
            ->maxLength('event_key', 100)
            ->requirePresence('event_key', 'create')
            ->notEmptyString('event_key');

        // name + description are translatable: the real value arrives via
        // _translations, not the base column, so don't require the base field
        // (the Translate behavior overlays the locale value on read). The admin
        // form makes the primary-locale name required client-side.
        $validator
            ->scalar('name')
            ->maxLength('name', 200)
            ->allowEmptyString('name');

        $validator
            ->integer('email_template_id')
            ->allowEmptyString('email_template_id');

        // recipient_roles + condition are JSON strings produced by the admin form.
        $validator
            ->scalar('recipient_roles')
            ->allowEmptyString('recipient_roles')
            ->add('recipient_roles', 'offered', [
                'rule' => function (mixed $value, array $context): bool {
                    $event = EmailEventRegistry::get((string)($context['data']['event_key'] ?? ''));
                    $roles = json_decode((string)$value, true);

                    return $event === null || (is_array($roles) && array_diff($roles, $event['recipients']) === []);
                },
                'message' => __('This email is not for all of the groups chosen.'),
            ]);

        $validator
            ->scalar('recipient_emails')
            ->allowEmptyString('recipient_emails')
            ->add('recipient_emails', 'addresses', [
                'rule' => function (mixed $value): bool {
                    $emails = json_decode((string)$value, true);

                    return is_array($emails) && array_filter($emails, fn($e) => !Validation::email($e)) === [];
                },
                'message' => __('One of these is not a valid email address.'),
            ]);

        $validator
            ->scalar('conditions')
            ->allowEmptyString('conditions');

        $validator
            ->boolean('is_active');

        return $validator;
    }

    /**
     * Active triggers for an event, with their template (loaded with translations).
     */
    public function findActiveForEvent(SelectQuery $query, string $eventKey): SelectQuery
    {
        return $query
            ->where([
                'EmailTriggers.event_key' => $eventKey,
                'EmailTriggers.is_active' => true,
            ])
            ->contain([
                'EmailTemplates' => fn(SelectQuery $q) => $q->find('translations'),
            ]);
    }
}
