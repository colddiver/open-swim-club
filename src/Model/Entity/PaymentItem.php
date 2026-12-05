<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * PaymentItem Entity
 *
 * @property int $id
 * @property string $payment_id
 * @property string $model
 * @property string $foreign_key
 * @property float|string $amount
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\Payment $payment
 */
class PaymentItem extends Entity
{
    protected array $_accessible = [
        'payment_id'  => true,
        'model'       => true,
        'foreign_key' => true,
        'amount'      => true,
        'payment'     => true,
    ];
}
