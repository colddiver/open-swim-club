<?php
declare(strict_types=1);

namespace App\Model\Behavior;

use ArrayObject;
use App\Service\Email\EmailDispatcher;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Log\Log;
use Cake\ORM\Behavior;

/**
 * Fires configurable email triggers when a record is created (or updated),
 * routed through EmailDispatcher. Standard behavior API only — no dependency on
 * WhoDidIt or any service registry.
 *
 * Attach with the event keys this table owns:
 *   $this->addBehavior('EmailTrigger', [
 *       'createdEvent' => 'club_executive.assigned',
 *       'updatedEvent' => null,   // null = don't notify on update
 *   ]);
 *
 * Behaviour:
 *  - beforeSave captures isNew() (lost by afterSave/Commit).
 *  - afterSaveCommit (NOT afterSave) fires only once the transaction commits, so
 *    we never send-then-rollback or hold a transaction open on SMTP.
 *  - Honours Configure 'App.emailTriggers.suppress' so seeds/imports/CLI bulk
 *    operations don't blast notifications.
 *
 * Do NOT attach to Users — a Users afterSave fires on password resets and
 * profile edits, not just registration.
 */
class EmailTriggerBehavior extends Behavior
{
    protected array $_defaultConfig = [
        'createdEvent' => null,
        'updatedEvent' => null,
    ];

    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        // Stash new-ness; afterSaveCommit sees isNew() === false.
        $entity->set('_emailTriggerWasNew', $entity->isNew(), ['guard' => false]);
    }

    public function afterSaveCommit(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (Configure::read('App.emailTriggers.suppress')) {
            return;
        }

        $wasNew   = (bool)$entity->get('_emailTriggerWasNew');
        $eventKey = $wasNew ? $this->getConfig('createdEvent') : $this->getConfig('updatedEvent');
        if (empty($eventKey)) {
            return;
        }

        $actorId = $wasNew
            ? ($entity->has('created_by') ? $entity->get('created_by') : null)
            : ($entity->has('modified_by') ? $entity->get('modified_by') : null);

        try {
            (new EmailDispatcher())->dispatch($eventKey, $entity, ['actor_id' => $actorId]);
        } catch (\Throwable $e) {
            Log::error('[EmailTrigger behavior] dispatch failed for ' . $eventKey . ': ' . $e->getMessage());
        }
    }
}
