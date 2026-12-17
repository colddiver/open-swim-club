<?php
declare(strict_types=1);

namespace App\Service\Checkout;

use App\Model\Entity\SeasonMembership;
use App\Service\MembershipPaymentService;
use App\Service\SeasonSignUp;
use App\Service\WizardStore;

/**
 * A season's membership, which is the checkout's foreign key, with the merchandise chosen on the way.
 * Payload: `season_id`, and SeasonSignUp::lines().
 */
final class SeasonPurchase extends Purchase
{
    public const KIND = 'season';

    private ?SeasonMembership $membership = null;

    private float $membershipDue = 0.0;

    /**
     * @inheritDoc
     */
    public function metadata(): array
    {
        return [
            'season_membership_id' => (string)$this->checkout->foreign_key,
            'season_id' => (string)$this->checkout->payload['season_id'],
            'user_id' => (string)$this->checkout->user_id,
        ];
    }

    /**
     * What the membership owes now: a dearer package chosen since the payment was started, or money
     * the club has received since, and it is not what was paid for.
     */
    public function due(object $intent): float
    {
        /** @var \App\Model\Table\SeasonMembershipsTable $memberships */
        $memberships = $this->fetchTable('SeasonMemberships');
        // Two payments for one membership are two checkouts, so this is what keeps them apart.
        $memberships->find()
            ->select(['id'])
            ->where(['SeasonMemberships.id' => $this->checkout->foreign_key])
            ->epilog('FOR UPDATE')
            ->all()
            ->toList();
        /** @var \App\Model\Entity\SeasonMembership $membership */
        $membership = $memberships->get(
            $this->checkout->foreign_key,
            contain: ['Seasons', 'SeasonMembershipPackages'],
        );
        if ($membership->is_complete || $membership->is_cancelled) {
            return 0.0;
        }
        $this->membership = $membership;
        $this->membershipDue = max(0.0, $memberships->amountDue($membership));

        return $this->membershipDue
            + StoreLines::total($this->lines('regular')) + StoreLines::total($this->lines('group'));
    }

    /**
     * One charge is one payment, with a line for each thing it paid for: the store's sales used to be
     * missing from the books, and the whole charge's fee sat on the membership.
     *
     * @inheritDoc
     */
    public function deliver(array $payment): string
    {
        $placed = (new SeasonSignUp())->finish($this->membership, $this->checkout->payload, 'paid');
        $extraItems = [];
        if ($placed['order'] !== null && (float)$placed['order']->get('total') > 0) {
            $extraItems[] = [
                'model' => 'StoreOrders',
                'foreign_key' => (string)$placed['order']->get('id'),
                'amount' => (float)$placed['order']->get('total'),
            ];
        }
        $group = StoreLines::total($this->lines('group'));
        if ($group > 0) {
            $extraItems[] = [
                'model' => 'StoreGroupOrders',
                'foreign_key' => (string)$this->checkout->payload['group_order_id'],
                'amount' => $group,
            ];
        }
        (new MembershipPaymentService())->record(
            $this->membership,
            ['amount' => $this->membershipDue, 'extraItems' => $extraItems] + $payment,
        );

        return (string)$this->membership->id;
    }

    public function announce(): void
    {
        (new SeasonSignUp())->confirm($this->membership);
    }

    /**
     * @inheritDoc
     */
    public function available(array $variantIds): array
    {
        return WizardStore::forSeason(
            (int)$this->checkout->payload['season_id'],
            null,
            (string)$this->checkout->foreign_key,
        )->withOwnOrder(parent::available($variantIds));
    }
}
