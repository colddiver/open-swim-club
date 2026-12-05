<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\Entity;

/**
 * PaymentRefundReason Entity
 *
 * @property int $id
 * @property string $code
 * @property string|null $provider_reason
 * @property bool $is_system_type
 * @property bool $is_active
 * @property int $sort_order
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $name
 * @property \App\Model\Entity\Payment[] $payments
 */
class PaymentRefundReason extends Entity
{
    use TranslateTrait;

    protected array $_accessible = [
        'code'          => true,
        'provider_reason' => true,
        'is_active'     => true,
        'sort_order'    => true,
        'name'          => true,
        '_translations' => true,
        // Set by the seed migration, never by a form: it is what stops a row
        // other code looks up by code from being deleted.
        'is_system_type' => false,
        'created_by'     => false,
        'modified_by'    => false,
    ];
}
