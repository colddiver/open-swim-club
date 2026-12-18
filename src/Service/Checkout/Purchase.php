<?php
declare(strict_types=1);

namespace App\Service\Checkout;

use App\Model\Entity\CardCheckout;
use App\Service\SandboxStripe;
use App\Service\StoreStockService;
use App\Service\StripeService;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * One kind of thing a card pays for: what it costs, and how it is delivered.
 *
 * due() and deliver() run in CardCheckouts' transaction, so what they throw undoes everything they
 * did. Nothing is swallowed: a payment whose goods could not be written down is not recorded either,
 * the webhook comes back to it, and the club hears of it.
 */
abstract class Purchase
{
    use LocatorAwareTrait;

    public function __construct(protected readonly CardCheckout $checkout)
    {
    }

    /**
     * What its payment is created with, and checked against when it has been made.
     *
     * @return array<string, string>
     */
    abstract public function metadata(): array;

    /**
     * What it costs now: what was agreed to, with whatever can still have changed. Zero when it was paid
     * for already.
     */
    abstract public function due(object $intent): float;

    /**
     * Hand over what was paid for, and record the payment.
     *
     * @param array{amount: float, method: string, providerTransactionId: string, providerIntentId: string, fee: ?float, rawMetadata: ?array, actorId: ?string} $payment
     *     As PaymentLedgerService takes it, without what it was for.
     * @return string The id of what it made or completed, for the page that thanks the buyer.
     */
    abstract public function deliver(array $payment): string;

    /** Tell the buyer, once it is all written down. Never throws: it is delivered, told or not. */
    abstract public function announce(): void;

    /**
     * Whether it is paid on the processor's sandbox: a rehearsal, whose payment is recorded as a test.
     * Asked once, when the payment is started, and kept on the checkout from then on.
     */
    public function isTest(): bool
    {
        return false;
    }

    /** Where it is paid: the sandbox for a rehearsal, the club's account otherwise. */
    public function stripe(): StripeService|SandboxStripe
    {
        return $this->isTest() ? new SandboxStripe() : new StripeService();
    }

    /**
     * How many of each variant this purchase can have.
     *
     * @param list<int> $variantIds
     * @return array<int, int>
     */
    public function available(array $variantIds): array
    {
        return (new StoreStockService())->availableForVariants(
            $this->fetchTable('StoreProductVariants')->find()
                ->where(['StoreProductVariants.id IN' => $variantIds])
                ->all(),
        );
    }

    /**
     * @return list<array{variant_id: int, qty: int, unit_price: float, name?: string, size?: ?string}>
     */
    protected function lines(string $which): array
    {
        return array_values($this->checkout->payload[$which] ?? []);
    }

    protected function buyer(): ?EntityInterface
    {
        return $this->checkout->user_id === null ? null : $this->fetchTable('Users')->find()
            ->where(['Users.id' => $this->checkout->user_id])
            ->first();
    }
}
