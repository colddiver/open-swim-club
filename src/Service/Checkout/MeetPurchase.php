<?php
declare(strict_types=1);

namespace App\Service\Checkout;

use App\Service\MeetEntries\TestMeets;
use App\Service\MeetSignUp;
use App\Service\PaymentLedgerService;
use App\Service\WizardStore;
use Cake\Datasource\EntityInterface;
use DateTime;

/**
 * A meet entry, whose registration is the checkout's foreign key, with the merchandise chosen on the
 * way. Payload: `meet_id`, `email`, and MeetSignUp::lines().
 */
final class MeetPurchase extends Purchase
{
    public const KIND = 'meet';

    private ?EntityInterface $registration = null;

    /**
     * @inheritDoc
     */
    public function metadata(): array
    {
        return [
            'meet_id' => (string)$this->checkout->payload['meet_id'],
            'registration_id' => (string)$this->checkout->foreign_key,
        ];
    }

    /**
     * The price of the entry as it stands, with the late fee of the moment the payment was started: a
     * deadline may pass while somebody types a card number.
     */
    public function due(object $intent): float
    {
        $registrations = $this->fetchTable('MeetSwimmerRegistrations');
        $registrations->find()
            ->select(['id'])
            ->where(['MeetSwimmerRegistrations.id' => $this->checkout->foreign_key])
            ->epilog('FOR UPDATE')
            ->all()
            ->toList();
        $registration = $registrations->get($this->checkout->foreign_key, contain: ['MeetSwimmers']);
        if (
            $registration->get('payment_status') === 'paid'
            || !in_array($registration->get('registration_status'), MeetSignUp::IN_PROGRESS, true)
        ) {
            return 0.0;
        }
        $this->registration = $registration;
        $agreedAt = (new DateTime())->setTimestamp((int)($intent->created ?? time()));

        return (new MeetSignUp())->savedEntryFee(
            (int)$this->checkout->payload['meet_id'],
            (string)$this->checkout->foreign_key,
            $agreedAt,
        ) + StoreLines::total($this->lines('regular')) + StoreLines::total($this->lines('group'));
    }

    /**
     * @inheritDoc
     */
    public function deliver(array $payment): string
    {
        $id = (string)$this->checkout->foreign_key;
        $this->registration->patch([
            'total_amount' => $payment['amount'],
            'provider_payment_reference' => $payment['providerIntentId'],
        ], ['guard' => false]);
        $order = (new MeetSignUp())->finish($this->registration, $this->checkout->payload, 'paid');

        $regular = StoreLines::total($this->lines('regular'));
        $group = StoreLines::total($this->lines('group'));
        $items = [
            ['model' => 'MeetSwimmerRegistrations', 'foreign_key' => $id,
                'amount' => round($payment['amount'] - $regular - $group, 2)],
            ['model' => 'StoreGroupOrders', 'foreign_key' => (string)($this->checkout->payload['group_order_id'] ?? ''),
                'amount' => $group],
            ['model' => 'StoreOrders', 'foreign_key' => (string)$order?->get('id'), 'amount' => $regular],
        ];
        (new PaymentLedgerService())->record([
            'userId' => $this->registration->get('meet_swimmer')?->user_id,
            'items' => array_values(array_filter($items, fn(array $item): bool => $item['amount'] > 0)),
            'notes' => 'meet_registration:' . $id,
            // As the payment was started, whatever the meet is now.
            'isTest' => $this->isTest(),
        ] + $payment);

        return $id;
    }

    public function announce(): void
    {
        (new MeetSignUp())->confirm($this->registration, (string)($this->checkout->payload['email'] ?? ''));
    }

    /**
     * @inheritDoc
     */
    public function available(array $variantIds): array
    {
        return WizardStore::forMeet(
            (int)$this->checkout->payload['meet_id'],
            null,
            (string)$this->checkout->foreign_key,
        )->withOwnOrder(parent::available($variantIds));
    }

    /**
     * A test meet is paid on the processor's sandbox, and refuses rather than use the live keys. Once
     * started, the checkout says: the meet may have gone live while its last rehearsal was being paid.
     */
    public function isTest(): bool
    {
        return $this->checkout->isNew()
            ? TestMeets::meetIsTest((int)$this->checkout->payload['meet_id'])
            : $this->checkout->is_test;
    }
}
