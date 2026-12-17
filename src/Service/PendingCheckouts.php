<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\CardCheckout;
use App\Service\Checkout\CardCheckouts;
use Cake\Http\Session;

/**
 * The card payments a visitor has started and not yet heard of, in their session.
 *
 * A payment can be made and delivered without their browser, whose cart is then still full of what
 * they have bought. Asked at every look at the cart, this says what has been paid for since.
 */
final class PendingCheckouts
{
    /** Opening the payment page starts a payment, so most are abandoned; only the latest matter. */
    private const KEEP = 5;

    public function __construct(
        private readonly Session $session,
        private readonly string $key,
        private readonly string $kind,
    ) {
    }

    public function add(string $intentId): void
    {
        $this->session->write($this->key, array_slice([...$this->all(), $intentId], -self::KEEP));
    }

    /**
     * Those that have been paid for, each told of once.
     *
     * @return list<\App\Model\Entity\CardCheckout>
     */
    public function paid(): array
    {
        $paid = $waiting = [];
        foreach ($this->all() as $intentId) {
            $checkout = (new CardCheckouts())->find($intentId, $this->kind);
            if ($checkout instanceof CardCheckout && $checkout->settled_at !== null) {
                $paid[] = $checkout;
            } else {
                $waiting[] = $intentId;
            }
        }
        if ($paid !== []) {
            $this->session->write($this->key, $waiting);
        }

        return $paid;
    }

    /**
     * @return list<string>
     */
    private function all(): array
    {
        return array_values(array_filter((array)$this->session->read($this->key), is_string(...)));
    }
}
