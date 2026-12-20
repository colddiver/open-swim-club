<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\StoreGroupOrder;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;

/**
 * The merchandise a registration wizard sells: what it offers, and what of a selection it will take.
 *
 * The season wizard and the meet wizard both show products with a registration, and both used to
 * price whatever ids came back from the page. One class now answers both questions, so what is
 * shown and what is accepted cannot differ: products on sale, attached to this season or meet, that
 * this person may order, in quantities the club has, and the group order's own items while it is open.
 *
 * Check a selection when it is made and again before asking for money. Not when the payment comes
 * back: by then it has been paid for, and what was charged is what has to be recorded.
 */
class WizardStore
{
    use LocatorAwareTrait;

    /**
     * @var list<\App\Model\Entity\StoreProduct>|null
     */
    private ?array $products = null;

    private ?bool $sells = null;

    /**
     * @param string $association The products' link to what is being registered for: Seasons or Meets.
     * @param string $ownerField The group order's column for it.
     * @param list<string> $audiences From StoreProductsTable::audiencesFor().
     * @param array<string, string|null> $registration The column and id orders of this registration carry.
     * @param string|null $userId Whose own payment under way holds nothing from them.
     */
    private function __construct(
        private string $association,
        private string $ownerField,
        private int $ownerId,
        private array $audiences,
        private array $registration,
        private ?string $userId = null,
    ) {
    }

    /** Somebody joining is about to be a member, so what is for members is for them. */
    public static function forSeason(int $seasonId, ?object $identity, ?string $membershipId): self
    {
        $audiences = array_values(array_unique([...self::audiences($identity), 'member']));

        return new self('Seasons', 'season_id', $seasonId, $audiences, [
            'season_membership_id' => $membershipId,
        ], self::idOf($identity));
    }

    public static function forMeet(int $meetId, ?object $identity, ?string $registrationId): self
    {
        return new self('Meets', 'meet_id', $meetId, self::audiences($identity), [
            'meet_swimmer_registration_id' => $registrationId,
        ], self::idOf($identity));
    }

    private static function idOf(?object $identity): ?string
    {
        $id = $identity?->get('id');

        return $id === null ? null : (string)$id;
    }

    /**
     * @return list<string>
     */
    private static function audiences(?object $identity): array
    {
        /** @var \App\Model\Table\StoreProductsTable $products */
        $products = (new self('', '', 0, [], []))->fetchTable('StoreProducts');

        return array_values($products->audiencesFor($identity));
    }

    /** Whether the club sells anything here at all: not at a meet another club hosts. */
    private function sells(): bool
    {
        return $this->sells ??= $this->association !== 'Meets' || !$this->fetchTable('Meets')
            ->exists(['Meets.id' => $this->ownerId, 'Meets.is_externally_hosted' => true]);
    }

    /** Whether there is anything to show a step for. */
    public function isOpen(): bool
    {
        return $this->products() !== [] || $this->groupProducts() !== [];
    }

    /**
     * The in-stock products on sale here to this person, with their variants and photos.
     *
     * @return list<\App\Model\Entity\StoreProduct>
     */
    public function products(): array
    {
        if (!$this->sells()) {
            return [];
        }
        if ($this->products === null) {
            $this->products = $this->orderable($this->fetchTable('StoreProducts')->find('translations')
                ->matching($this->association, fn($q) => $q->where([$this->association . '.id' => $this->ownerId])));
        }

        return $this->products;
    }

    /**
     * How many of each variant this person can have, counting what is already kept for this registration.
     *
     * @return array<int, int>
     */
    public function available(): array
    {
        $variants = [];
        foreach ($this->products() as $product) {
            $variants = [...$variants, ...$product->store_product_variants];
        }
        $buyer = [$this->userId, ...array_values($this->registration)];

        return $this->withOwnOrder((new StoreStockService(...$buyer))->availableForVariants($variants));
    }

    /**
     * What is available, with what is already kept for this registration added to it.
     *
     * @param array<int, int> $available By variant.
     * @return array<int, int>
     */
    public function withOwnOrder(array $available): array
    {
        foreach ($this->alreadyOrdered() as $variantId => $quantity) {
            if (isset($available[$variantId])) {
                $available[$variantId] += $quantity;
            }
        }

        return $available;
    }

    /** The group order people can still add to, or null. */
    public function groupOrder(): ?StoreGroupOrder
    {
        $order = $this->sells() ? $this->lastGroupOrder() : null;
        if ($order === null) {
            return null;
        }
        $statuses = $this->fetchTable('StoreOrderStatuses');
        foreach (StoreStockService::CLOSED_CODES as $code) {
            $closed = $statuses->idForCode($code);
            if ($closed !== null && $closed === $order->get('store_order_status_id')) {
                return null;
            }
        }
        $deadline = $order->get('deadline');

        return $deadline === null || $deadline->getTimestamp() > DateTime::now()->getTimestamp() ? $order : null;
    }

    /** The season's or the meet's group order, open or not: what was paid for before it closed is still in it. */
    public function lastGroupOrder(): ?StoreGroupOrder
    {
        $order = $this->fetchTable('StoreGroupOrders')->find()->where([$this->ownerField => $this->ownerId])->first();

        return $order instanceof StoreGroupOrder ? $order : null;
    }

    /**
     * The products of the open group order this person may have, each with the variants it offers.
     *
     * @return list<\App\Model\Entity\StoreProduct>
     */
    public function groupProducts(): array
    {
        $order = $this->groupOrder();
        $offered = $order === null ? [] : $this->fetchTable('StoreGroupOrderItems')->find()
            ->where(['store_group_order_id' => $order->get('id')])
            ->all()->extract('store_product_variant_id')->toList();
        if ($offered === []) {
            return [];
        }
        $ids = $this->fetchTable('StoreProductVariants')->find()
            ->where(['StoreProductVariants.id IN' => $offered])
            ->all()->extract('store_product_id')->toList();

        return $this->orderable(
            $this->fetchTable('StoreProducts')->find('translations')->where(['StoreProducts.id IN' => $ids]),
            $offered,
        );
    }

    /**
     * What of a selection can be sold, and what to say about the rest.
     *
     * @param array<mixed> $regular [product id => [variant id => quantity]], or the older [product id => variant id]
     * @param array<mixed> $group The same, for the group order.
     * @return array{regular: array<int, array<int, int>>, group: array<int, array<int, int>>, problems: list<string>}
     */
    public function check(array $regular, array $group): array
    {
        $problems = [];
        $regular = $this->accept(
            self::flatten($regular),
            $this->products(),
            $this->available(),
            $this->alreadyOrdered(),
            $problems,
        );
        $group = $this->accept(
            self::flatten($group),
            $this->groupProducts(),
            null,
            $this->alreadyInGroupOrder(),
            $problems,
        );

        return ['regular' => $regular, 'group' => $group, 'problems' => array_values(array_unique($problems))];
    }

    /**
     * @param array<int, int> $chosen By variant.
     * @param list<\App\Model\Entity\StoreProduct> $products What is offered.
     * @param array<int, int>|null $available How many there are of each, or null for no limit.
     * @param array<int, int> $kept What this registration has ordered already, theirs whatever has changed since.
     * @param list<string> $problems
     * @return array<int, array<int, int>>
     */
    private function accept(array $chosen, array $products, ?array $available, array $kept, array &$problems): array
    {
        $offered = [];
        foreach ($products as $product) {
            foreach ($product->store_product_variants as $variant) {
                $offered[(int)$variant->id] = $product;
            }
        }

        $accepted = [];
        foreach ($chosen as $variantId => $quantity) {
            $product = $offered[$variantId] ?? null;
            $most = $product === null ? ($kept[$variantId] ?? 0) : ($available[$variantId] ?? $quantity);
            if ($most <= 0) {
                $problems[] = (string)__('Something you chose is no longer available, so it was taken off your order.');
                continue;
            }
            if ($quantity > $most) {
                $problems[] = $product === null
                    ? (string)__('Something you chose is no longer available, so it was taken off your order.')
                    : (string)__('Only {0} of "{1}" remain in stock.', $most, $product->name ?? '');
            }
            $productId = $product === null ? $this->productOf($variantId) : (int)$product->id;
            $accepted[$productId][$variantId] = min($quantity, $most);
        }

        return $accepted;
    }

    /**
     * Of these products, the ones on sale that this person may order, with their variants and photos.
     *
     * @param list<int>|null $variantIds Only these variants, or all of them.
     * @return list<\App\Model\Entity\StoreProduct>
     */
    private function orderable(SelectQuery $products, ?array $variantIds = null): array
    {
        /** @var \App\Model\Table\StoreProductsTable $table */
        $table = $this->fetchTable('StoreProducts');
        $products
            ->contain(['StoreProductEntitlements', 'StoreProductPhotos'])
            ->contain('StoreProductVariants', function (SelectQuery $variants) use ($variantIds): SelectQuery {
                $variants->contain(['StoreProductPhotos']);

                return $variantIds === null
                    ? $variants
                    : $variants->where(['StoreProductVariants.id IN' => $variantIds]);
            })
            ->where(['StoreProducts.is_active' => true, 'StoreProducts.is_discontinued' => false]);

        $orderable = [];
        /** @var \App\Model\Entity\StoreProduct $product */
        foreach ($products->all() as $product) {
            if ($product->store_product_variants !== [] && $table->canOrder($product, $this->audiences)) {
                $orderable[] = $product;
            }
        }

        return $orderable;
    }

    /**
     * What an order of this registration is already holding, by variant: one made before choosing to
     * pay by cheque, say, which paying by card replaces.
     *
     * @return array<int, int>
     */
    private function alreadyOrdered(): array
    {
        $column = (string)array_key_first($this->registration);
        if (empty($this->registration[$column])) {
            return [];
        }
        $stock = new StoreStockService();
        $statuses = $this->fetchTable('StoreOrderStatuses');
        $closed = array_filter(array_map($statuses->idForCode(...), StoreStockService::CLOSED_CODES));
        $kept = [];
        $orders = $this->fetchTable('StoreOrders')->find()
            ->contain(['StoreOrderItems'])
            ->where(['StoreOrders.' . $column => $this->registration[$column]]);
        foreach ($orders->all() as $order) {
            if (in_array($order->get('store_order_status_id'), $closed, true)) {
                continue;
            }
            foreach ($stock->linesForOrder($order) as $variantId => $quantity) {
                $kept[$variantId] = ($kept[$variantId] ?? 0) + $quantity;
            }
        }

        return $kept;
    }

    /**
     * @return array<int, int>
     */
    private function alreadyInGroupOrder(): array
    {
        $column = (string)array_key_first($this->registration);
        $order = $this->lastGroupOrder();
        if ($order === null || empty($this->registration[$column])) {
            return [];
        }
        $kept = [];
        $items = $this->fetchTable('StoreGroupOrderUserItems')->find()->where([
            'store_group_order_id' => $order->get('id'),
            $column => $this->registration[$column],
            'status' => 'active',
        ]);
        foreach ($items->all() as $item) {
            $variantId = (int)$item->get('store_product_variant_id');
            $kept[$variantId] = ($kept[$variantId] ?? 0) + (int)$item->get('quantity');
        }

        return $kept;
    }

    private function productOf(int $variantId): int
    {
        return (int)$this->fetchTable('StoreProductVariants')->find()
            ->where(['StoreProductVariants.id' => $variantId])->firstOrFail()->get('store_product_id');
    }

    /**
     * A posted selection as [variant id => quantity], without the zeros.
     *
     * @param array<mixed> $selection
     * @return array<int, int>
     */
    public static function flatten(array $selection): array
    {
        $flat = [];
        foreach ($selection as $variants) {
            // Saved before quantities: the variant on its own, meaning one of it.
            foreach (is_array($variants) ? $variants : [(int)$variants => 1] as $variantId => $quantity) {
                if ((int)$variantId > 0 && is_numeric($quantity) && (int)$quantity > 0) {
                    $flat[(int)$variantId] = ($flat[(int)$variantId] ?? 0) + (int)$quantity;
                }
            }
        }

        return $flat;
    }
}
