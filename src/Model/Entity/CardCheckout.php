<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * CardCheckout Entity
 *
 * @property int $id
 * @property string $payment_intent_id
 * @property string $kind
 * @property bool $is_test
 * @property string|null $user_id
 * @property string|null $foreign_key
 * @property array $payload
 * @property string|null $locale
 * @property \Cake\I18n\DateTime|null $held_until
 * @property \Cake\I18n\DateTime|null $settled_at
 * @property string|null $result_key
 * @property \Cake\I18n\DateTime $created
 */
class CardCheckout extends AppEntity
{
    /**
     * Nothing a form may fill in.
     */
    protected array $_accessible = [];
}
