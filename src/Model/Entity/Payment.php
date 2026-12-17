<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * Payment Entity
 *
 * @property string $id
 * @property string $direction
 * @property int $payment_type_id
 * @property string|null $user_id
 * @property string $amount
 * @property string|null $fee
 * @property string|null $notes
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string $provider
 * @property string $provider_transaction_id
 * @property string|null $provider_payment_intent_id
 * @property string|null $refunded_payment_id
 * @property int|null $payment_refund_reason_id
 * @property string|null $raw_metadata
 * @property string|null $provider_transfer_id
 * @property string|null $provider_transfer_status
 * @property string|null $provider_payout_account_id
 * @property string|null $status
 * @property bool $is_test
 * @property \App\Model\Entity\PaymentType $payment_type
 * @property \App\Model\Entity\User $user
 * @property \App\Model\Entity\PaymentRefundReason $payment_refund_reason
 * @property \App\Model\Entity\PaymentItem[] $payment_items
 */
class Payment extends AppEntity
{
    protected array $_accessible = [
        'payment_type_id'         => true,
        'user_id'                 => true,
        'direction'               => true,
        'amount'                  => true,
        'fee'                     => true,
        'provider'                => true,
        'provider_transaction_id' => true,
        'provider_payment_intent_id' => true,
        'refunded_payment_id'     => true,
        'payment_refund_reason_id' => true,
        'raw_metadata'            => true,
        'status'                  => true,
        'notes'                   => true,
        'provider_transfer_id'      => true,
        'provider_transfer_status'  => true,
        'provider_payout_account_id' => true,
        'created_by'              => false,
        'modified_by'             => false,
        'payment_type'            => true,
        'user'                    => false,
        'payment_items'           => true,
        'payment_refund_reason'   => true,
    ];
}
