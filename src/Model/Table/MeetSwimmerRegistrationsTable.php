<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Service\MeetEntries\HostedEntriesImport;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;

/**
 * MeetSwimmerRegistrations Model
 *
 * @property \App\Model\Table\MeetSwimmersTable&\Cake\ORM\Association\BelongsTo $MeetSwimmers
 * @property \App\Model\Table\MeetRegistrationEventsTable&\Cake\ORM\Association\HasMany $MeetRegistrationEvents
 * @property \App\Model\Table\MeetRegistrationEventCombosTable&\Cake\ORM\Association\HasMany $MeetRegistrationEventCombos
 * @property \App\Model\Table\StoreGroupOrderUserItemsTable&\Cake\ORM\Association\HasMany $StoreGroupOrderUserItems
 * @method \App\Model\Entity\MeetSwimmerRegistration newEmptyEntity()
 * @method \App\Model\Entity\MeetSwimmerRegistration newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetSwimmerRegistration> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetSwimmerRegistration get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetSwimmerRegistration findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetSwimmerRegistration patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetSwimmerRegistration> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetSwimmerRegistration|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetSwimmerRegistration saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSwimmerRegistration>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSwimmerRegistration>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSwimmerRegistration>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSwimmerRegistration> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSwimmerRegistration>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSwimmerRegistration>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSwimmerRegistration>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSwimmerRegistration> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class MeetSwimmerRegistrationsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_swimmer_registrations');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('MeetSwimmers', [
            'foreignKey' => 'meet_swimmer_id',
        ]);

        $this->hasMany('MeetRegistrationEvents', [
            'foreignKey'       => 'meet_swimmer_registration_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('MeetRegistrationEventCombos', [
            'foreignKey'       => 'meet_swimmer_registration_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('StoreGroupOrderUserItems', [
            'foreignKey' => 'meet_swimmer_registration_id',
        ]);
    }

    /**
     * Swag ordered with a meet entry is paid for when the entry is.
     *
     * The same reasoning as on a season membership: the items are charged with
     * the registration, so they have no payment of their own to consult, and
     * saying they are paid before the money arrives makes the store screens lie
     * about what can be handed over.
     *
     * And an entry confirmed here takes the place of the same one from a club's file.
     */
    public function afterSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if ($entity->isDirty('registration_status') && $entity->get('registration_status') === 'confirmed') {
            HostedEntriesImport::entryTakenBack($entity);
        }

        if (!$entity->isDirty('payment_status')
            || !in_array($entity->get('payment_status'), ['paid', 'not_required'], true)
        ) {
            return;
        }

        // Change History has the registration being paid, which this follows.
        TableRegistry::getTableLocator()->get('StoreGroupOrderUserItems')->updateAll(
            ['is_paid' => true],
            ['meet_swimmer_registration_id' => (string)$entity->get('id'), 'is_paid' => false]
        );
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->uuid('meet_swimmer_id')
            ->requirePresence('meet_swimmer_id', 'create')
            ->notEmptyString('meet_swimmer_id');

        $validator
            ->scalar('registration_status')
            ->inList('registration_status', ['draft', 'pending_payment', 'confirmed', 'cancelled'])
            ->allowEmptyString('registration_status');

        $validator
            ->scalar('payment_status')
            ->inList('payment_status', ['not_required', 'pending', 'paid', 'failed', 'refunded'])
            ->allowEmptyString('payment_status');

        $validator
            ->decimal('total_amount')
            ->allowEmptyString('total_amount');

        $validator
            ->scalar('provider_payment_reference')
            ->maxLength('provider_payment_reference', 100)
            ->allowEmptyString('provider_payment_reference');

        return $validator;
    }
}
