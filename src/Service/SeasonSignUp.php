<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\SeasonMembership;
use App\Service\Checkout\StoreLines;
use App\Service\Email\EmailDispatcher;
use App\Service\Email\EmailTokenBuilder;
use Cake\Datasource\EntityInterface;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use IntlDateFormatter;
use Throwable;

/**
 * What a season registration comes to once the wizard is through: the membership, the merchandise
 * chosen on the way, and the confirmation.
 *
 * The wizard calls it when there is nothing to pay or the member will pay by cheque, and
 * {@see \App\Service\Checkout\SeasonPurchase} when a card has paid.
 */
class SeasonSignUp
{
    use LocatorAwareTrait;

    /**
     * The merchandise of a wizard's step 4, priced, as finish() and place() take it.
     *
     * @param array<string, mixed> $wizardData
     * @return array{regular: list<array<string, mixed>>, group: list<array<string, mixed>>, group_order_id: ?string}
     */
    public function lines(array $wizardData, int $seasonId, ?string $membershipId): array
    {
        $lines = new StoreLines();
        // Open or not: what is in the selection was chosen while it was.
        $groupOrder = WizardStore::forSeason($seasonId, null, $membershipId)->lastGroupOrder();

        return [
            'regular' => $lines->priced((array)($wizardData['step4']['store_regular'] ?? [])),
            'group' => $groupOrder === null
                ? []
                : $lines->priced((array)($wizardData['step4']['store_group'] ?? [])),
            'group_order_id' => $groupOrder === null ? null : (string)$groupOrder->id,
        ];
    }

    /**
     * Complete a registration that owes nothing more, with its merchandise: all of it, or none.
     *
     * @param array<string, mixed> $lines From lines().
     * @param string $orderStatus `paid` when a payment has just covered the store order.
     * @return array{order: ?\Cake\Datasource\EntityInterface}
     */
    public function finish(SeasonMembership $membership, array $lines, string $orderStatus = 'pending'): array
    {
        $memberships = $this->fetchTable('SeasonMemberships');

        return $memberships->getConnection()->transactional(
            function () use ($memberships, $membership, $lines, $orderStatus): array {
                // Before the membership is saved as paid, which marks its group items paid. What was
                // chosen before paying by cheque would then look bought already, and be ordered twice.
                $placed = $this->place($membership, $lines, $orderStatus);
                $membership->patch([
                    'is_paid' => true,
                    'is_complete' => true,
                    'wizard_step' => 99,
                    'modified_by' => $membership->user_id,
                ], ['guard' => false]);
                $memberships->saveOrFail($membership);

                return $placed;
            },
        );
    }

    /**
     * Write down the merchandise of a registration, in place of what an earlier pass chose.
     *
     * @param array<string, mixed> $lines From lines().
     * @return array{order: ?\Cake\Datasource\EntityInterface}
     */
    public function place(SeasonMembership $membership, array $lines, string $orderStatus = 'pending'): array
    {
        $userId = $membership->user_id;

        return $this->fetchTable('SeasonMemberships')->getConnection()->transactional(
            function () use ($membership, $lines, $orderStatus, $userId): array {
                if ($lines['group_order_id'] !== null) {
                    $this->placeGroupItems($membership, (string)$lines['group_order_id'], $lines['group']);
                }

                return ['order' => (new StoreLines())->orderOf(
                    ['season_membership_id' => (string)$membership->id],
                    ['season_id' => $membership->season_id, 'user_id' => $userId],
                    $lines['regular'],
                    $orderStatus,
                    $userId,
                )];
            },
        );
    }

    /**
     * Replaces what an earlier pass chose for this membership and nobody has paid for or handed over.
     * Everything else the member has in the order stays: bought in the storefront, or with another
     * membership.
     *
     * @param list<array<string, mixed>> $lines
     */
    private function placeGroupItems(SeasonMembership $membership, string $groupOrderId, array $lines): void
    {
        $items = $this->fetchTable('StoreGroupOrderUserItems');
        $unpaid = [
            'store_group_order_id' => $groupOrderId,
            'season_membership_id' => (string)$membership->id,
            'is_paid' => false,
            'status' => 'active',
        ];
        // Change History has what replaces them.
        $items->deleteAll($unpaid + ['is_received' => false]);

        // Handed over before it was paid for: part of what is chosen here, not more of it.
        $handedOver = [];
        foreach ($items->find()->where($unpaid + ['is_received' => true])->all() as $item) {
            $variantId = (int)$item->get('store_product_variant_id');
            $handedOver[$variantId] = ($handedOver[$variantId] ?? 0) + (int)$item->get('quantity');
        }

        foreach ($lines as $line) {
            $quantity = (int)$line['qty'] - ($handedOver[(int)$line['variant_id']] ?? 0);
            if ($quantity <= 0) {
                continue;
            }
            $items->saveOrFail($items->newEntity([
                'store_group_order_id' => $groupOrderId,
                'season_membership_id' => (string)$membership->id,
                'user_id' => $membership->user_id,
                'store_product_variant_id' => $line['variant_id'],
                'quantity' => $quantity,
                'unit_price' => $line['unit_price'],
                // Paid with the membership, whose own save says so when it is. Marked paid on sight, a
                // registration still waiting for its cheque offered to refund money nobody had.
                'is_paid' => (bool)$membership->is_paid,
                'is_received' => false,
            ]));
        }
    }

    /**
     * The confirmation email, with the recap and the next practices.
     *
     * @param bool $force Send it again although it has been sent.
     */
    public function confirm(SeasonMembership $membership, bool $force = false): void
    {
        try {
            (new EmailDispatcher())->dispatch('season_registration.completed', $membership, [
                'actor_id' => $membership->user_id,
                'force' => $force,
                'tokens' => fn(): array => [
                    'membership.order_recap' => $this->recap($membership),
                    'membership.next_practices' => EmailTokenBuilder::practicesHtml(
                        $this->nextPractices((int)$membership->season_id),
                    ),
                ],
            ]);
        } catch (Throwable $e) {
            Log::error('[SeasonReg] confirmation dispatch failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /** Itemised as the wizard's payment step does: the regular fee, each rebate, then the store. */
    private function recap(SeasonMembership $membership): string
    {
        /** @var \App\Model\Entity\SeasonMembership $details */
        $details = $this->fetchTable('SeasonMemberships')->get($membership->id, contain: [
            'Seasons',
            'SeasonMembershipPackages',
            'SeasonMembershipRebates' => ['SeasonRebateTypes'],
        ]);
        $rebates = [];
        foreach ($details->season_membership_rebates ?? [] as $rebate) {
            $rebates[] = [
                'label' => $rebate->season_rebate_type->name ?? $rebate->season_rebate_type->code ?? __('Rebate'),
                'amount' => (float)$rebate->amount,
            ];
        }

        return EmailTokenBuilder::orderRecapHtml(
            $details->season->name ?? '',
            (float)($details->season_membership_package->fee ?? $membership->total_cost ?? 0),
            $rebates,
            $this->purchases((int)$membership->season_id, (string)$membership->user_id, (string)$membership->id),
        );
    }

    /**
     * @return list<\Cake\Datasource\EntityInterface>
     */
    public function nextPractices(int $seasonId, int $limit = 3): array
    {
        return $this->fetchTable('SeasonPractices')->find()
            ->contain(['Places'])
            ->where([
                'SeasonPractices.season_id' => $seasonId,
                'SeasonPractices.date >=' => date('Y-m-d'),
                'SeasonPractices.is_cancelled' => false,
            ])
            ->orderBy(['SeasonPractices.date' => 'ASC', 'SeasonPractices.start_time' => 'ASC'])
            ->limit($limit)
            ->all()
            ->toList();
    }

    /**
     * What a member has bought for a season, from what is written down: the wizard's session is gone by
     * the confirmation page. Store order items and group order items, each with priced lines.
     *
     * @return array{regular: list<array<string, mixed>>, group: list<array<string, mixed>>, regularTotal: float, groupTotal: float, deadline: ?string}
     */
    public function purchases(int $seasonId, string $userId, ?string $membershipId = null): array
    {
        $withProduct = [
            'StoreProductVariants' => ['StoreProducts' => ['StoreProductPhotos'], 'StoreProductPhotos'],
        ];

        // By the membership when it is known, so that orders of other or earlier attempts at the same
        // season do not show up in this confirmation.
        $regular = array_map($this->purchased(...), $this->fetchTable('StoreOrderItems')->find()
            ->contain($withProduct)
            ->matching('StoreOrders', fn($q) => $q->where(
                ['StoreOrders.season_id' => $seasonId, 'StoreOrders.user_id' => $userId]
                + ($membershipId === null ? [] : ['StoreOrders.season_membership_id' => $membershipId]),
            ))
            ->all()->toList());

        $group = [];
        $groupOrder = $this->fetchTable('StoreGroupOrders')->find()->where(['season_id' => $seasonId])->first();
        if ($groupOrder !== null) {
            $group = array_map($this->purchased(...), $this->fetchTable('StoreGroupOrderUserItems')->find()
                ->contain($withProduct)
                ->where(
                    ['store_group_order_id' => $groupOrder->get('id'), 'StoreGroupOrderUserItems.user_id' => $userId]
                    + ($membershipId === null ? [] : ['season_membership_id' => $membershipId]),
                )
                ->all()->toList());
        }

        return [
            'regular' => $regular,
            'group' => $group,
            'regularTotal' => (float)array_sum(array_column($regular, 'line_total')),
            'groupTotal' => (float)array_sum(array_column($group, 'line_total')),
            'deadline' => $groupOrder?->get('deadline')?->i18nFormat(IntlDateFormatter::LONG),
        ];
    }

    /**
     * @return array{name: string, size: ?string, qty: int, unit_price: float, line_total: float, image: ?string}
     */
    private function purchased(EntityInterface $item): array
    {
        $variant = $item->get('store_product_variant');
        // What it was sold for; its price now only for what was sold before that was kept.
        $price = (float)($item->get('unit_price') ?? $variant->effective_price ?? 0);
        $quantity = (int)$item->get('quantity');

        return [
            'name' => $variant->store_product->name ?? __('Store item'),
            'size' => $variant?->variant_name,
            'qty' => $quantity,
            'unit_price' => $price,
            'line_total' => $price * $quantity,
            'image' => $variant?->store_product_photos[0]->file_path
                ?? $variant?->store_product?->store_product_photos[0]->file_path
                ?? null,
        ];
    }
}
